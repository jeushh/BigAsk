<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class RoleAuthorization
{
    /** @return list<string> */
    public function roles(User $user, int $business): array
    {
        $rows = DB::select('SELECT role FROM riceflow_private.effective_business_roles(?, ?)', [$user->getKey(), $business]);

        return array_map(static fn (object $row): string => $row->role, $rows);
    }

    public function allows(User $user, int $business, string $permission): bool
    {
        $permissions = [
            'owner' => ['inventory.view', 'inventory.receive', 'pos.sales.create', 'pos.products.view', 'suppliers.costs.view', 'products.manage', 'suppliers.manage', 'listings.manage', 'staff.manage', 'reports.financial.view', 'dss.view'],
            'inventory_staff' => ['inventory.view', 'inventory.receive'],
            'cashier' => ['pos.products.view', 'pos.sales.create'],
        ];
        foreach ($this->roles($user, $business) as $role) {
            if (in_array($permission, $permissions[$role] ?? [], true)) {
                return true;
            }
        }

        return false;
    }
}
