<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * RBAC por papel: role:admin, role:staff,admin.
 *
 * Sem sessão/token: 401 na API, redirect para o login nas páginas.
 * Papel insuficiente: 403 (JSON na API, página 403 nas páginas).
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if ($user === null) {
            if ($request->expectsJson()) {
                abort(401, __('Não autenticado.'));
            }

            return redirect()->guest(route('login'));
        }

        if (! in_array($user->role, $roles, true)) {
            abort(403, __('Não tem permissão para aceder a este recurso.'));
        }

        return $next($request);
    }
}
