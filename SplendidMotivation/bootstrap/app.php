<?php

use App\Http\Middleware\EnsureProfileIsComplete;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogHttpRequests;
use App\Http\Middleware\StartSessionForFirstPartyApi;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Em produção a app está atrás do Ingress (Traefik no k3s), que termina o HTTPS:
        // confia nos cabeçalhos X-Forwarded-* para gerar URLs https:// (Auth0, Ziggy, redirects).
        // A porta do pod não está exposta fora do cluster, por isso só o Ingress os envia.
        $middleware->trustProxies(at: '*');

        $middleware->append(LogHttpRequests::class);

        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            EnsureProfileIsComplete::class,
        ]);

        // React (sessão + CSRF) e clientes externos (Bearer) na mesma API.
        $middleware->api(prepend: [
            StartSessionForFirstPartyApi::class,
        ]);

        $middleware->alias([
            'role' => EnsureRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A API responde sempre em JSON (401, 403, 404, 422...), mesmo sem Accept: application/json.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson()
        );

        // Mensagens da API em português (lang/pt_PT.json), sem expor nomes de models no 404.
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            return $request->is('api/*') || $request->expectsJson()
                ? response()->json(['message' => __('Unauthenticated.')], 401)
                : null;
        });
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $message = $e instanceof NotFoundHttpException
                ? __('Not Found')
                : __($e->getMessage() ?: (SymfonyResponse::$statusTexts[$e->getStatusCode()] ?? 'Error'));

            return response()->json(['message' => $message], $e->getStatusCode(), $e->getHeaders());
        });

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

        // Páginas de erro com o layout do site (Pages/Erro). 500/503 só sem debug, para não esconder
        // o erro em desenvolvimento. 419 (sessão expirada): volta atrás com aviso.
        $exceptions->respond(function (SymfonyResponse $response, Throwable $e, Request $request) {
            $status = $response->getStatusCode();

            if ($request->is('api/*') || $request->expectsJson()) {
                return $response;
            }

            if ($status === 419) {
                return back()->with('error', __('A sessão expirou. Tenta novamente.'));
            }

            $styled = [403, 404];
            if (! config('app.debug')) {
                array_push($styled, 500, 503);
            }

            if (! in_array($status, $styled, true)) {
                return $response;
            }

            return Inertia::render('Erro', ['status' => $status])
                ->toResponse($request)
                ->setStatusCode($status);
        });
    })->create();
