<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cierra la sesión de las cuentas que ya no pueden operar:
 *
 * - Promotores/agentes dados de baja en el directorio.
 * - Cuentas cuyo rol fue eliminado (quedan sin rol) o que nunca tuvieron uno.
 *
 * El bloqueo se aplica en cada petición, así que una sesión abierta se
 * invalida en cuanto el administrador desactiva al miembro o elimina su rol.
 */
class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        // El estado del miembro pudo cambiar desde que se guardó la relación.
        $user->unsetRelation('promoter')->unsetRelation('agent');

        $message = null;

        if (! $user->isAccountActive()) {
            $message = 'Tu cuenta está inactiva. Contacta al administrador de la promotoría.';
        } elseif ($user->requiresRoleAssignment()) {
            $message = 'Tu cuenta no tiene un rol asignado o su rol fue eliminado. Contacta al administrador.';
        }

        if ($message === null) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('error', $message);
    }
}
