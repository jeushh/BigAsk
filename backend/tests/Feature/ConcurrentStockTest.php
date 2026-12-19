<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\RequiresRuntimeDatabase;
use Tests\Support\DatabaseIdentityVerifier;
use Tests\Support\ConcurrentWorkerResult;
use Tests\Support\ConcurrentFixtureCleanupPlan;
use Tests\Support\FixtureCleanupCoordinator;
use Tests\TestCase;
use Throwable;

class ConcurrentStockTest extends TestCase
{
    use RequiresRuntimeDatabase;

    private function race(bool $sameKey): void
    {
        if (! function_exists('pcntl_fork') || ! function_exists('pcntl_waitpid') || ! function_exists('pcntl_wifexited') || ! function_exists('pcntl_wexitstatus') || ! function_exists('pcntl_wifsignaled') || ! function_exists('pcntl_kill') || ! function_exists('stream_socket_pair')) {
            $this->markTestSkipped('Concurrent inventory tests require pcntl and socket-pair support.');
        }

        $fixture = [
            'owner_id' => null,
            'owner_email' => 'riceflow-concurrency-'.Str::uuid().'@example.test',
            'business_id' => null,
            'business_name' => 'RF concurrency '.Str::uuid(),
            'product_id' => null,
            'supplier_id' => null,
            'receipt_key' => (string) Str::uuid(),
            'sale_keys' => [(string) Str::uuid(), (string) Str::uuid()],
        ];
        $children = [];
        $signals = [];
        $failure = null;
        $cleanupFailure = null;

        try {
            $owner = User::factory()->create(['email' => $fixture['owner_email']]);
            $fixture['owner_id'] = $owner->id;
            $fixture['business_id'] = DB::table('businesses')->insertGetId(['name' => $fixture['business_name']]);
            DB::table('business_memberships')->insert(['business_id' => $fixture['business_id'], 'user_id' => $owner->id, 'role' => 'owner']);
            $fixture['product_id'] = DB::table('products')->insertGetId(['business_id' => $fixture['business_id'], 'name' => 'Jasmine '.Str::uuid(), 'sack_grams' => 25000, 'price_centavos' => 125000]);
            $fixture['supplier_id'] = DB::table('suppliers')->insertGetId(['business_id' => $fixture['business_id'], 'name' => 'Supplier '.Str::uuid()]);
            app(InventoryService::class)->record($owner, $fixture['business_id'], 'receipt', [
                'product_id' => $fixture['product_id'], 'supplier_id' => $fixture['supplier_id'],
                'grams' => 25000, 'total_centavos' => 100000, 'idempotency_key' => $fixture['receipt_key'],
            ]);

            DB::disconnect();
            for ($i = 0; $i < 2; $i++) {
                $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
                if ($pair === false) {
                    throw new RuntimeException('Could not create a concurrency worker signal.');
                }
                $pid = pcntl_fork();
                if ($pid === -1) {
                    fclose($pair[0]);
                    fclose($pair[1]);
                    throw new RuntimeException('Could not fork concurrency worker.');
                }
                if ($pid === 0) {
                    fclose($pair[0]);
                    fread($pair[1], 1);
                    fclose($pair[1]);
                    DB::purge();
                    try {
                        DatabaseIdentityVerifier::verifyRuntimeConnection();
                        app(InventoryService::class)->record(User::findOrFail($owner->id), $fixture['business_id'], 'sale', [
                            'product_id' => $fixture['product_id'], 'sacks' => 1,
                            'idempotency_key' => $sameKey ? $fixture['sale_keys'][0] : $fixture['sale_keys'][$i],
                        ]);
                        exit(0);
                    } catch (ValidationException) {
                        exit(2);
                    } catch (Throwable) {
                        fwrite(STDERR, 'Concurrency worker failed safely.');
                        exit(3);
                    }
                }
                fclose($pair[1]);
                $signals[] = $pair[0];
                $children[] = $pid;
            }

            $this->releaseWorkers($signals);
            $signals = [];
            $codes = $this->waitForWorkers($children);
            sort($codes);
            DB::purge();
            ConcurrentWorkerResult::assertExpected($codes, $sameKey ? [0, 0] : [0, 2]);
            $this->assertDatabaseHas('products', ['id' => $fixture['product_id'], 'physical_grams' => 0]);
            $this->assertSame(1, DB::table('stock_movements')->where('business_id', $fixture['business_id'])->where('kind', 'sale')->count());
        } catch (Throwable $error) {
            $failure = $error;
        }

        $this->releaseWorkers($signals);
        $workersStopped = $this->stopAndReapWorkers($children);
        if ($workersStopped) {
            try {
                DB::purge();
                FixtureCleanupCoordinator::clean(
                    true,
                    DatabaseIdentityVerifier::verifyRuntimeConnection(...),
                    fn () => $this->deleteOwnedFixtures($fixture),
                );
            } catch (Throwable $error) {
                $cleanupFailure = $error;
            }
        } else {
            $cleanupFailure = new RuntimeException('Workers did not stop; fixture cleanup was withheld.');
        }

        if ($failure !== null && $cleanupFailure !== null) {
            throw new RuntimeException(
                'Concurrent test failed and cleanup failed ('.$failure::class.'; '.$cleanupFailure::class.').',
                previous: $failure,
            );
        }
        if ($failure !== null) {
            throw $failure;
        }
        if ($cleanupFailure !== null) {
            throw new RuntimeException('Concurrent fixture cleanup failed safely ('.$cleanupFailure::class.').', previous: $cleanupFailure);
        }
    }

    /** @param array<int, resource> $signals */
    private function releaseWorkers(array $signals): void
    {
        foreach ($signals as $signal) {
            if (is_resource($signal)) {
                @fwrite($signal, 'x');
                fclose($signal);
            }
        }
    }

    /** @param list<int> $children @return list<int> */
    private function waitForWorkers(array &$children): array
    {
        $codes = [];
        $deadline = microtime(true) + 30;
        while ($children !== []) {
            foreach ($children as $index => $pid) {
                $waited = pcntl_waitpid($pid, $status, WNOHANG);
                if ($waited === -1) {
                    unset($children[$index]);
                    throw new RuntimeException('Concurrency worker termination could not be verified.');
                }
                if ($waited === 0) {
                    continue;
                }
                unset($children[$index]);
                if (! pcntl_wifexited($status)) {
                    throw new RuntimeException('Concurrency worker exited abnormally.');
                }
                $codes[] = pcntl_wexitstatus($status);
            }
            $children = array_values($children);
            if ($children !== [] && microtime(true) >= $deadline) {
                throw new RuntimeException('Concurrency workers exceeded the completion timeout.');
            }
            if ($children !== []) {
                usleep(20000);
            }
        }

        return $codes;
    }

    /** @param list<int> $children */
    private function stopAndReapWorkers(array $children): bool
    {
        foreach ($children as $pid) {
            @pcntl_kill($pid, SIGTERM);
        }
        $deadline = microtime(true) + 2;
        while ($children !== [] && microtime(true) < $deadline) {
            foreach ($children as $index => $pid) {
                $waited = pcntl_waitpid($pid, $status, WNOHANG);
                if ($waited === $pid || $waited === -1) {
                    unset($children[$index]);
                }
            }
            $children = array_values($children);
            if ($children !== []) {
                usleep(20000);
            }
        }

        foreach ($children as $pid) {
            @pcntl_kill($pid, SIGKILL);
        }
        $stopped = true;
        foreach ($children as $pid) {
            $waited = pcntl_waitpid($pid, $status);
            $stopped = $stopped && $waited === $pid
                && (pcntl_wifexited($status) || (function_exists('pcntl_wifsignaled') && pcntl_wifsignaled($status)));
        }

        return $stopped;
    }

    /** @param array<string, mixed> $fixture */
    private function deleteOwnedFixtures(array $fixture): void
    {
        foreach (ConcurrentFixtureCleanupPlan::forFixture($fixture) as $step) {
            $query = DB::table($step['table']);
            foreach ($step['equals'] as $column => $value) {
                $query->where($column, $value);
            }
            foreach ($step['in'] ?? [] as $column => $values) {
                $query->whereIn($column, $values);
            }
            $query->delete();
        }
    }

    public function test_competing_sales_cannot_sell_the_last_sack_twice(): void
    {
        $this->race(false);
    }

    public function test_simultaneous_identical_retry_creates_one_sale(): void
    {
        $this->race(true);
    }
}
