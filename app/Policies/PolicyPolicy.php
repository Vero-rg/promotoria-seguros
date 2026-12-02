<?php

namespace App\Policies;

use App\Models\Policy;
use App\Models\User;
use App\Support\DataScope;

/**
 * Autorización por registro para pólizas.
 */
class PolicyPolicy
{
    public function view(User $user, Policy $policy): bool
    {
        return DataScope::canAccessPolicy($user, $policy);
    }

    public function update(User $user, Policy $policy): bool
    {
        return DataScope::canAccessPolicy($user, $policy);
    }

    public function delete(User $user, Policy $policy): bool
    {
        return DataScope::canAccessPolicy($user, $policy);
    }
}
