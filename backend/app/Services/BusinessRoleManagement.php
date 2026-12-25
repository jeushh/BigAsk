<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Narrow domain entry point; the database function rechecks actor and tenant authority. */
final class BusinessRoleManagement
{
    public function assign(User $actor, int $business, int $targetUser, string $role): bool
    {
        abort_unless(in_array($role, ['inventory_staff', 'cashier'], true), 422);

        return app(TenantContext::class)->run($actor, $business, function () use ($business, $targetUser, $role): bool {
            $row = DB::selectOne('SELECT riceflow_private.assign_business_role(?, ?, ?) AS assigned', [$business, $targetUser, $role]);

            return (bool) $row->assigned;
        });
    }

    public function revoke(User $actor, int $business, int $targetUser, string $role): bool
    {
        abort_unless(in_array($role, ['inventory_staff', 'cashier'], true), 422);

        return app(TenantContext::class)->run($actor, $business, function () use ($business, $targetUser, $role): bool {
            $row = DB::selectOne('SELECT riceflow_private.revoke_business_role(?, ?, ?) AS revoked', [$business, $targetUser, $role]);

            return (bool) $row->revoked;
        });
    }
}
