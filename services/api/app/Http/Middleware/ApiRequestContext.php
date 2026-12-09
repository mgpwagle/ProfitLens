<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class ApiRequestContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $suppliedId = $request->header('X-Request-ID');
        $correlationId = is_string($suppliedId) && preg_match('/\A[A-Za-z0-9._:-]{1,64}\z/D', $suppliedId) === 1
            ? $suppliedId
            : (string) Str::uuid();

        $startedAt = microtime(true);
        $request->attributes->set('correlation_id', $correlationId);
        Log::withContext(['correlation_id' => $correlationId]);

        try {
            $response = $next($request);
        } catch (Throwable $exception) {
            Log::warning('api.request.failed', [
                'method' => $request->method(),
                'path' => '/'.ltrim($request->path(), '/'),
                'exception_class' => $exception::class,
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ]);

            // The exception response is created outside this middleware. Keep context
            // until the exception response callback adds the response header and clears it.
            throw $exception;
        }

        $response->headers->set('X-Request-ID', $correlationId);
        Log::info('api.request.completed', [
            'method' => $request->method(),
            'path' => '/'.ltrim($request->path(), '/'),
            'status' => $response->getStatusCode(),
            'workspace_id' => $request->attributes->get('workspace_id'),
            'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
        ]);

        Log::withoutContext();

        return $response;
    }
}
