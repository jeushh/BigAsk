<?php

namespace App\Policies;

use App\Models\Business;
use App\Models\User;
use App\Services\RoleAuthorization;

final class BusinessPolicy
{
    public function __construct(private RoleAuthorization $roles) {}

    public function access(User $user, Business $business, string $permission): bool
    {
        return $this->roles->allows($user, (int) $business->getKey(), $permission);
    }
}
