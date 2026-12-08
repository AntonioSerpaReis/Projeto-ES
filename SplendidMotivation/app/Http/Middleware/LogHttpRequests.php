<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class LogHttpRequests
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('e2e.enabled')) {
            return $next($request);
        }

        $start = hrtime(true);
        $response = $next($request);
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
            'user' => $request->user()?->email ?? 'anonymous',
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
