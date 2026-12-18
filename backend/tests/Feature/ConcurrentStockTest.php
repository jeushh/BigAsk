<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ConcurrentStockTest extends TestCase
{
    use DatabaseMigrations;

    private function race(bool $sameKey): void
    {
        if (! function_exists('pcntl_fork') || ! function_exists('pcntl_waitpid') || ! function_exists('pcntl_wifexited') || ! function_exists('pcntl_wexitstatus') || ! function_exists('stream_socket_pair')) {
            $this->markTestSkipped('Concurrent inventory tests require pcntl and socket-pair support.');
        }

        $owner = User::factory()->create();
        $business = DB::table('businesses')->insertGetId(['name' => 'Fictional concurrency test']);
        DB::table('business_memberships')->insert(['business_id' => $business, 'user_id' => $owner->id, 'role' => 'owner']);
        $product = DB::table('products')->insertGetId(['business_id' => $business, 'name' => 'Jasmine', 'sack_grams' => 25000, 'price_centavos' => 125000]);
        $supplier = DB::table('suppliers')->insertGetId(['business_id' => $business, 'name' => 'Fictional supplier']);
        app(InventoryService::class)->record($owner, $business, 'receipt', ['product_id' => $product, 'supplier_id' => $supplier, 'grams' => 25000, 'total_centavos' => 100000, 'idempotency_key' => (string) Str::uuid()]);
        $key = (string) Str::uuid();
        DB::disconnect();
        $children = [];
        $signals = [];
        for ($i = 0; $i < 2; $i++) {
            $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
            $pid = pcntl_fork();
            if ($pid === -1) {
                $this->fail('Could not fork concurrency worker.');
            }
            if ($pid === 0) {
                fclose($pair[0]);
                fread($pair[1], 1);
                fclose($pair[1]);
                DB::purge();
                try {
                    app(InventoryService::class)->record(User::findOrFail($owner->id), $business, 'sale', ['product_id' => $product, 'sacks' => 1, 'idempotency_key' => $sameKey ? $key : (string) Str::uuid()]);
                    exit(0);
                } catch (ValidationException) {
                    exit(2);
                } catch (\Throwable $error) {
                    fwrite(STDERR, $error->getMessage());
                    exit(3);
                }
            }
            fclose($pair[1]);
            $signals[] = $pair[0];
            $children[] = $pid;
        }
        foreach ($signals as $signal) {
            fwrite($signal, 'x');
            fclose($signal);
        }
        $codes = [];
        foreach ($children as $pid) {
            $waited = pcntl_waitpid($pid, $status);
            $this->assertSame($pid, $waited);
            $this->assertTrue(pcntl_wifexited($status));
            $codes[] = pcntl_wexitstatus($status);
        }
        sort($codes);
        DB::purge();
        $this->assertSame($sameKey ? [0, 0] : [0, 2], $codes);
        $this->assertDatabaseHas('products', ['id' => $product, 'physical_grams' => 0]);
        $this->assertSame(1, DB::table('stock_movements')->where('kind', 'sale')->count());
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
