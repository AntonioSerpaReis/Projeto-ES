<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Um registo estruturado por pedido (canal `structured_json`, lido pelo Filebeat/Kibana).
 *
 * RGPD: o utilizador é identificado pelo `id` interno, nunca pelo email ou nome. As verificações de
 * saúde (`/up`, chamadas pelo Kubernetes a cada poucos segundos) não são registadas.
 */
class LogHttpRequests
{
    /** Caminhos que não se registam (só ruído). */
    private const SKIP = ['/up'];

    public function handle(Request $request, Closure $next): Response
    {
        if (config('e2e.enabled')) {
            return $next($request);
        }

        $start = hrtime(true);
        $response = $next($request);

        if (in_array('/'.ltrim($request->path(), '/'), self::SKIP, true)) {
            return $response;
        }
        $durationMs = round((hrtime(true) - $start) / 1_000_000, 2);

        $status = $response->getStatusCode();
        $path = '/'.ltrim($request->path(), '/');
        $errorType = match (true) {
            $status === 400 => 'BadRequestError',
            $status === 401 => 'UnauthorizedError',
            $status === 403 => 'ForbiddenError',
            $status === 404 => 'NotFoundError',
            $status === 409 => 'ConflictError',
            $status === 422 => 'ValidationError',
            $status === 429 => 'RateLimitError',
            $status >= 500 => 'InternalServerError',
            $status >= 400 => 'ClientError',
            default => null,
        };

        $context = [
            'http' => ['request' => ['method' => $request->method()]],
            'url' => ['path' => $path],
            'status_code' => $status,
            'duration_ms' => $durationMs,
            'user' => $request->user() !== null ? (string) $request->user()->getAuthIdentifier() : 'anonymous',
            'client' => ['ip' => $request->ip() ?? '127.0.0.1'],
            'error_type' => $errorType,
        ];

        $message = "{$request->method()} {$path} {$status}";

        if ($status >= 500) {
            Log::channel('structured_json')->error($message, $context);
        } elseif ($status >= 400) {
            Log::channel('structured_json')->warning($message, $context);
        } else {
            Log::channel('structured_json')->info($message, $context);
        }

        return $response;
    }
}
