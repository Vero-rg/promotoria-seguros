<?php

namespace App\Policies;

use App\Models\Agent;
use App\Models\User;
use App\Support\DataScope;

/**
 * Autorización por registro para el directorio de agentes.
 */
class AgentPolicy
{
    public function view(User $user, Agent $agent): bool
    {
        return DataScope::canAccessAgent($user, $agent);
    }

    public function update(User $user, Agent $agent): bool
    {
        return DataScope::canAccessAgent($user, $agent);
    }

    public function delete(User $user, Agent $agent): bool
    {
        return DataScope::canAccessAgent($user, $agent);
    }
}
