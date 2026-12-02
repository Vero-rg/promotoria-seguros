<?php

namespace App\Support;

use App\Models\Agent;
use App\Models\Policy;
use App\Models\Promoter;
use App\Models\Role;
use App\Models\User;

/**
 * Resuelve el alcance de datos del usuario autenticado.
 *
 * - all  → ve toda la promotoría (Super Admin, Administrador, Consulta)
 * - team → ve su registro de promotor y los agentes de su equipo
 * - own  → ve únicamente su propio registro de agente y sus pólizas
 */
class DataScope
{
    /**
     * Alcance efectivo del usuario. Sin rol asignado se asume el más restrictivo.
     */
    public static function for(?User $user): string
    {
        return $user?->role?->data_scope ?? Role::SCOPE_OWN;
    }

    public static function isAll(?User $user): bool
    {
        return self::for($user) === Role::SCOPE_ALL;
    }

    /**
     * ¿Puede el usuario consultar el registro del promotor indicado?
     */
    public static function canAccessPromoter(?User $user, Promoter $promoter): bool
    {
        return match (self::for($user)) {
            Role::SCOPE_ALL => true,
            Role::SCOPE_TEAM, Role::SCOPE_OWN => $user?->promoter_id !== null
                && (int) $user->promoter_id === (int) $promoter->id,
            default => false,
        };
    }

    /**
     * ¿Puede el usuario consultar el registro del agente indicado?
     */
    public static function canAccessAgent(?User $user, Agent $agent): bool
    {
        return match (self::for($user)) {
            Role::SCOPE_ALL => true,
            Role::SCOPE_TEAM => $user?->promoter_id !== null
                && (int) $agent->promoter_id === (int) $user->promoter_id,
            Role::SCOPE_OWN => $user?->agent_id !== null
                && (int) $agent->id === (int) $user->agent_id,
            default => false,
        };
    }

    /**
     * ¿Puede el usuario consultar la póliza indicada?
     */
    public static function canAccessPolicy(?User $user, Policy $policy): bool
    {
        return match (self::for($user)) {
            Role::SCOPE_ALL => true,
            Role::SCOPE_TEAM => $user?->promoter_id !== null
                && $policy->agent !== null
                && (int) $policy->agent->promoter_id === (int) $user->promoter_id,
            Role::SCOPE_OWN => $user?->agent_id !== null
                && (int) $policy->agent_id === (int) $user->agent_id,
            default => false,
        };
    }
}
