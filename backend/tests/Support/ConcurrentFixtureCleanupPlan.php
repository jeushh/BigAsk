<?php

namespace Tests\Support;

final class ConcurrentFixtureCleanupPlan
{
    /** @param array<string, mixed> $fixture @return list<array{table: string, equals: array<string, mixed>, in?: array<string, list<mixed>>}> */
    public static function forFixture(array $fixture): array
    {
        $steps = [];
        $businessId = $fixture['business_id'] ?? null;
        if ($businessId !== null) {
            $steps[] = [
                'table' => 'stock_movements',
                'equals' => ['business_id' => $businessId],
                'in' => ['idempotency_key' => array_merge([$fixture['receipt_key']], $fixture['sale_keys'])],
            ];
            if (($fixture['owner_id'] ?? null) !== null) {
                $steps[] = ['table' => 'business_memberships', 'equals' => ['business_id' => $businessId, 'user_id' => $fixture['owner_id']]];
            }
            if (($fixture['supplier_id'] ?? null) !== null) {
                $steps[] = ['table' => 'suppliers', 'equals' => ['business_id' => $businessId, 'id' => $fixture['supplier_id']]];
            }
            if (($fixture['product_id'] ?? null) !== null) {
                $steps[] = ['table' => 'products', 'equals' => ['business_id' => $businessId, 'id' => $fixture['product_id']]];
            }
            $steps[] = ['table' => 'businesses', 'equals' => ['id' => $businessId, 'name' => $fixture['business_name']]];
        }
        if (($fixture['owner_id'] ?? null) !== null) {
            $steps[] = ['table' => 'users', 'equals' => ['id' => $fixture['owner_id'], 'email' => $fixture['owner_email']]];
        }

        return $steps;
    }
}
