<?php

namespace App\Services;

use App\Models\Business;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

final class BusinessAccess
{
    public function require(User $user, int $business, string $permission): Business
    {
        abort_unless($user->exists && $business > 0, 403);
        $candidate = new Business;
        $candidate->setAttribute('id', $business);
        Gate::forUser($user)->authorize('access', [$candidate, $permission]);

        return Business::query()->whereKey($business)->firstOrFail(['id', 'name', 'handle', 'timezone', 'is_demo']);
    }
}
