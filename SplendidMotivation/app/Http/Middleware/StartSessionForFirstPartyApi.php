<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Session\Middleware\StartSession;
use Symfony\Component\HttpFoundation\Response;

/**
 * A API /api/v1 serve dois clientes:
 * - o nosso React (axios, mesmo domínio): autentica-se pela sessão do Auth0 → precisa de sessão e de CSRF;
 * - clientes externos: Bearer token do Auth0 → sem sessão nem CSRF.
 *
 * Só os pedidos sem Bearer token passam pelos middlewares de sessão (como o Sanctum faz).
 */
class StartSessionForFirstPartyApi
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->bearerToken() !== null) {
            return $next($request);
        }

        return (new Pipeline(app()))
            ->send($request)
            ->through([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ValidateCsrfToken::class,
            ])
            ->then($next);
    }
}
