<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class BusinessAccess
{
    public function require(User $user, int $business, bool $staff = false): object
    {
        abort_unless($user->exists && $business > 0, 403);
        $membership = DB::table('business_memberships')
            ->where('business_id', $business)
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->first();
        abort_unless($membership && (! $staff || in_array($membership->role, ['owner', 'staff'], true)), 403);

        return DB::table('businesses')->where('id', $business)->firstOrFail(['id', 'name', 'handle', 'timezone', 'is_demo']);
    }
}
