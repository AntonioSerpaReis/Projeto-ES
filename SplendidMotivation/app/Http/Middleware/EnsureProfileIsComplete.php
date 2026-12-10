<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Depois do login pelo Auth0, quem ainda não tem NIF, telemóvel ou aceitação
 * dos termos é enviado para /completar-perfil (só páginas, não a API).
 */
class EnsureProfileIsComplete
{
    /** Rotas que continuam acessíveis com o perfil incompleto (os textos legais estão ligados no próprio Completar perfil). */
    private const ALLOWED = ['completar-perfil', 'completar-perfil.store', 'login', 'logout', 'callback', 'termos', 'privacidade'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null
            || $request->expectsJson()
            || $request->routeIs(...self::ALLOWED)
            || $user->hasCompletedProfile()) {
            return $next($request);
        }

        return $request->isMethod('GET')
            ? redirect()->guest(route('completar-perfil'))
            : redirect()->route('completar-perfil');
    }
}
