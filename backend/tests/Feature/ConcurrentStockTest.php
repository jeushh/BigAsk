<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\InventoryService;
use App\Services\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\RequiresRuntimeDatabase;
use Tests\Support\ConcurrentWorkerResult;
use Tests\Support\DatabaseIdentityVerifier;
use Tests\Support\RiceFlowFixtureIds;
use Tests\TestCase;
use Throwable;

class ConcurrentStockTest extends TestCase
{
    use RequiresRuntimeDatabase;

    private function race(bool $sameKey): void
    {
        if (! function_exists('pcntl_fork') || ! function_exists('pcntl_waitpid') || ! function_exists('pcntl_wifexited') || ! function_exists('pcntl_wexitstatus') || ! function_exists('pcntl_wifsignaled') || ! function_exists('posix_kill') || ! function_exists('stream_socket_pair')) {
            $this->markTestSkipped('Concurrent inventory tests require pcntl and socket-pair support.');
        }

        $email = $sameKey ? 'fixture-owner-a@riceflow.test' : 'fixture-owner-b@riceflow.test';
        $owner = User::query()->where('email', $email)->firstOrFail();
        $businessId = $sameKey ? RiceFlowFixtureIds::BUSINESS_A : RiceFlowFixtureIds::BUSINESS_B;
        $productId = $sameKey ? RiceFlowFixtureIds::SAME_KEY_PRODUCT : RiceFlowFixtureIds::DISTINCT_KEY_PRODUCT;
        $fixture = ['business_id' => $businessId, 'product_id' => $productId];
        $fixture['sale_keys'] = [(string) Str::uuid(), (string) Str::uuid()];
        if (! $fixture['business_id'] || ! $fixture['product_id']) {
            throw new RuntimeException('Pre-provisioned concurrency fixture is missing.');
        }
        $children = [];
        $signals = [];
        $failure = null;
        $workersStopped = true;

        try {
            // No PDO connection may be inherited by a worker. User models use
            // riceflow_auth while inventory operations use the default pgsql role.
            if (DB::connection('pgsql')->transactionLevel() !== 0 || DB::connection('riceflow_auth')->transactionLevel() !== 0) {
                throw new RuntimeException('Database transactions must be closed before concurrency workers are forked.');
            }
            DB::purge('pgsql');
            DB::purge('riceflow_auth');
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
                    DB::purge('pgsql');
                    DB::purge('riceflow_auth');
                    $exitCode = 3;
                    try {
                        DatabaseIdentityVerifier::verifyRuntimeConnection();
                        DatabaseIdentityVerifier::verifyAuthConnection();
                        app(InventoryService::class)->record(User::query()->whereKey($owner->id)->firstOrFail(), $fixture['business_id'], 'sale', [
                            'product_id' => $fixture['product_id'], 'sacks' => 1,
                            'idempotency_key' => $sameKey ? $fixture['sale_keys'][0] : $fixture['sale_keys'][$i],
                        ]);
                        $exitCode = 0;
                    } catch (ValidationException) {
                        $exitCode = 2;
                    } catch (Throwable) {
                        fwrite(STDERR, 'Concurrency worker failed safely.');
                    }
                    DB::purge('pgsql');
                    DB::purge('riceflow_auth');
                    exit($exitCode);
                }
                fclose($pair[1]);
                $signals[] = $pair[0];
                $children[] = $pid;
            }

            $this->releaseWorkers($signals);
            $signals = [];
            $codes = $this->waitForWorkers($children);
            sort($codes);
            DB::purge('pgsql');
            DB::purge('riceflow_auth');
            ConcurrentWorkerResult::assertExpected($codes, $sameKey ? [0, 0] : [0, 2]);
            app(TenantContext::class)->run($owner, $fixture['business_id'], function () use ($fixture): void {
                $this->assertDatabaseHas('products', ['id' => $fixture['product_id'], 'physical_grams' => 0]);
                $this->assertSame(1, DB::table('stock_movements')->where('business_id', $fixture['business_id'])
                    ->where('kind', 'sale')->whereIn('idempotency_key', $fixture['sale_keys'])->count());
            });
        } catch (Throwable $error) {
            $failure = $error;
        } finally {
            $this->releaseWorkers($signals);
            $workersStopped = $this->stopAndReapWorkers($children);
            DB::purge('pgsql');
            DB::purge('riceflow_auth');
            if ($workersStopped) {
                try {
                    DatabaseIdentityVerifier::verifyRuntimeConnection();
                    DatabaseIdentityVerifier::verifyAuthConnection();
                    $this->restoreConcurrencyFixture($owner, $fixture);
                } catch (Throwable $cleanupError) {
                    $failure ??= $cleanupError;
                } finally {
                    DB::purge('pgsql');
                    DB::purge('riceflow_auth');
                }
            }
        }
        if ($failure !== null) {
            throw $failure;
        }
        if (! $workersStopped) {
            throw new RuntimeException('Concurrency workers did not stop; disposable CI database cleanup is withheld.');
        }
    }

    /** Restore only the designated pre-provisioned product through authorized inventory operations. */
    private function restoreConcurrencyFixture(User $owner, array $fixture): void
    {
        $product = app(TenantContext::class)->run(
            $owner,
            $fixture['business_id'],
            fn () => DB::table('products')->where('business_id', $fixture['business_id'])
                ->where('id', $fixture['product_id'])->first(['physical_grams', 'reserved_grams', 'sack_grams']),
        );
        if ($product === null || (int) $product->reserved_grams !== 0) {
            throw new RuntimeException('Concurrency fixture cannot be safely restored.');
        }

        $baselineGrams = 25000;
        $difference = $baselineGrams - (int) $product->physical_grams;
        if ($difference === 0) {
            return;
        }

        if ($difference > 0) {
            app(InventoryService::class)->record($owner, $fixture['business_id'], 'receipt', [
                'product_id' => $fixture['product_id'],
                'supplier_id' => $fixture['business_id'] === RiceFlowFixtureIds::BUSINESS_A ? RiceFlowFixtureIds::SUPPLIER_A : RiceFlowFixtureIds::SUPPLIER_B,
                'grams' => $difference,
                'total_centavos' => max(1, $difference * 4),
                'idempotency_key' => (string) Str::uuid(),
            ]);

            return;
        }

        $sackGrams = (int) $product->sack_grams;
        if ($sackGrams <= 0 || (-$difference) % $sackGrams !== 0) {
            throw new RuntimeException('Concurrency fixture surplus is not an integral sack quantity.');
        }
        app(InventoryService::class)->record($owner, $fixture['business_id'], 'sale', [
            'product_id' => $fixture['product_id'],
            'sacks' => intdiv(-$difference, $sackGrams),
            'idempotency_key' => (string) Str::uuid(),
        ]);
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
            @posix_kill($pid, SIGTERM);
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
            @posix_kill($pid, SIGKILL);
        }
        $stopped = true;
        foreach ($children as $pid) {
            $waited = pcntl_waitpid($pid, $status);
            $stopped = $stopped && $waited === $pid
                && (pcntl_wifexited($status) || (function_exists('pcntl_wifsignaled') && pcntl_wifsignaled($status)));
        }

        return $stopped;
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
