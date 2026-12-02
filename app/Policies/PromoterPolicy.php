<?php

namespace App\Policies;

use App\Models\Promoter;
use App\Models\User;
use App\Support\DataScope;

/**
 * Autorización por registro para el directorio de promotores.
 * El permiso del módulo se valida en la ruta; aquí se valida el alcance.
 */
class PromoterPolicy
{
    public function view(User $user, Promoter $promoter): bool
    {
        return DataScope::canAccessPromoter($user, $promoter);
    }

    public function update(User $user, Promoter $promoter): bool
    {
        return DataScope::canAccessPromoter($user, $promoter);
    }

    public function delete(User $user, Promoter $promoter): bool
    {
        return DataScope::canAccessPromoter($user, $promoter);
    }
}
