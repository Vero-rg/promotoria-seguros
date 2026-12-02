<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Obliga a los usuarios con contraseña temporal a cambiarla antes de
 * navegar en el sistema.
 */
class EnsurePasswordIsChanged
{
    /**
     * Rutas permitidas mientras la contraseña temporal sigue vigente.
     *
     * @var list<string>
     */
    private const ALLOWED_ROUTES = [
        'password.change',
        'password.change.update',
        'logout',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->must_change_password) {
            $currentRoute = $request->route()?->getName();

            if (! in_array($currentRoute, self::ALLOWED_ROUTES, true)) {
                return redirect()->route('password.change');
            }
        }

        return $next($request);
    }
}
