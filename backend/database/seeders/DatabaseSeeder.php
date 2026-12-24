<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Fictional seed is restricted to local/testing.');
        }
        $password = env('DEMO_PASSWORD');
        if (! $password || strlen($password) < 12) {
            throw new \RuntimeException('Set DEMO_PASSWORD to at least 12 characters.');
        }
        DB::transaction(function () use ($password) {
            foreach (['Palay House — fictional', 'Bayan Rice Depot — fictional'] as $index => $name) {
                $business = DB::table('businesses')->where('name', $name)->value('id');
                if ($business) {
                    continue;
                }
                $handle = (Str::slug($name) ?: 'demo-business').'-demo-'.($index + 1);
                $business = DB::table('businesses')->insertGetId(['name' => $name, 'handle' => $handle, 'timezone' => 'Asia/Manila', 'is_demo' => true, 'created_at' => now(), 'updated_at' => now()]);
                $owner = User::firstOrCreate(['email' => 'owner'.($index + 1).'@riceflow.test'], ['name' => 'Fictional owner '.($index + 1), 'password' => $password]);
                $buyer = User::firstOrCreate(['email' => 'buyer'.($index + 1).'@riceflow.test'], ['name' => 'Fictional buyer '.($index + 1), 'password' => $password]);
                foreach ([[$owner, 'owner'], [$buyer, 'customer']] as [$user,$role]) {
                    DB::table('business_memberships')->insert(['business_id' => $business, 'user_id' => $user->id, 'role' => $role]);
                }
                $supplier = DB::table('suppliers')->insertGetId(['business_id' => $business, 'name' => 'Sample Growers Cooperative — fictional', 'created_at' => now(), 'updated_at' => now()]);
                foreach (['Jasmine', 'Dinorado', 'Sinandomeng'] as $i => $variety) {
                    $product = DB::table('products')->insertGetId(['business_id' => $business, 'name' => $variety, 'sack_grams' => 25000, 'price_centavos' => 125000 + $i * 5000, 'physical_grams' => 0, 'reserved_grams' => 0, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
                    app(InventoryService::class)->record($owner, $business, 'receipt', ['product_id' => $product, 'supplier_id' => $supplier, 'grams' => 250000, 'total_centavos' => 1000000, 'idempotency_key' => (string) Str::uuid()]);
                }
            }
        });
    }
}
