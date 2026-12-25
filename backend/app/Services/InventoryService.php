<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class InventoryService
{
    public function __construct(private BusinessAccess $access, private TenantContext $tenantContext) {}

    public function record(User $user, int $business, string $kind, array $input): object
    {
        // Normalize validated values so JSON numbers and form strings have the same retry identity.
        $payload = ['actor' => $user->id, 'kind' => $kind, 'product' => (int) $input['product_id']];
        if ($kind === 'receipt') {
            $payload += ['supplier' => (int) $input['supplier_id'], 'grams' => (int) $input['grams'], 'total' => (int) $input['total_centavos']];
        } else {
            $payload += ['sacks' => (int) $input['sacks']];
        }
        $hash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));

        return $this->tenantContext->run($user, $business, function () use ($user, $business, $kind, $input, $payload, $hash) {
            $this->access->require($user, $business, $kind === 'receipt' ? 'inventory.receive' : 'pos.sales.create');
            // Advisory transaction lock preserves retry serialization without UPDATE rights on businesses.
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['riceflow:inventory:'.$business]);
            $existing = DB::table('stock_movements')->where('business_id', $business)->where('idempotency_key', $input['idempotency_key'])->first();
            if ($existing) {
                abort_unless(hash_equals($existing->request_hash, $hash), 409, 'Idempotency key was already used for another request.');

                return $existing;
            }
            $product = DB::table('products')->where('business_id', $business)->where('id', $payload['product'])->where('is_active', true)->lockForUpdate()->firstOrFail();
            if ($kind === 'receipt') {
                DB::table('suppliers')->where('business_id', $business)->where('id', $payload['supplier'])->firstOrFail();
                $grams = $payload['grams'];
                $total = $payload['total'];
                $price = null;
            } else {
                $grams = -$payload['sacks'] * (int) $product->sack_grams;
                $price = (int) $product->price_centavos;
                $total = $payload['sacks'] * $price;
                if (-$grams > $product->physical_grams - $product->reserved_grams) {
                    throw ValidationException::withMessages(['sacks' => 'Not enough available stock. Refresh inventory and reduce the quantity.']);
                }
            }
            $now = now();
            $id = DB::table('stock_movements')->insertGetId([
                'business_id' => $business, 'product_id' => $product->id, 'actor_id' => $user->id, 'supplier_id' => $payload['supplier'] ?? null,
                'kind' => $kind, 'grams' => $grams, 'total_centavos' => $total, 'unit_price_centavos' => $price,
                'idempotency_key' => $input['idempotency_key'], 'request_hash' => $hash, 'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::table('products')->where('business_id', $business)->where('id', $product->id)->update(['physical_grams' => (int) $product->physical_grams + $grams, 'updated_at' => $now]);

            return DB::table('stock_movements')->where('id', $id)->firstOrFail();
        }, 'seller', 3);
    }
}
