<?php

use App\Http\Middleware\EnsureProfileIsComplete;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            EnsureProfileIsComplete::class,
        ]);

        $middleware->alias([
            'role' => EnsureRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Erro no regresso do Auth0 (/callback): configuração do tenant, login cancelado, estado
        // expirado... Fica no log (reporting normal) e o utilizador volta ao início com um aviso,
        // em vez de uma página 500. Não redireciona para /login para não entrar em ciclo com o Auth0.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->routeIs('callback') || $e instanceof HttpExceptionInterface) {
                return null;
            }

            return redirect()->route('home')
                ->with('error', __('Não foi possível iniciar sessão. Tenta novamente.'));
        });
    })->create();
