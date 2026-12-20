<?php

use App\Console\Commands\QueueHealthCommand;
use App\Domain\Exceptions\F8ComplaintRuleViolation;
use App\Domain\Exceptions\DomainRuleViolation;
use App\Http\Middleware\ApiRequestContext;
use App\Http\Middleware\ApiSecurityHeaders;
use App\Console\Commands\PublishOutboxCommand;
use App\Console\Commands\PurgeWorkspaceFilesCommand;
use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\RequireFeatureEntitlement;
use App\Http\Middleware\ResolveWorkspace;
use App\Http\Middleware\RequireWorkspacePermission;
use App\Http\Middleware\RequireBusinessBranchScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([QueueHealthCommand::class, PublishOutboxCommand::class, PurgeWorkspaceFilesCommand::class])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(ApiRequestContext::class);
        $middleware->append(ApiSecurityHeaders::class);
        $middleware->alias([
            'api.token' => AuthenticateApiToken::class,
            'workspace' => ResolveWorkspace::class,
            'workspace.permission' => RequireWorkspacePermission::class,
            'business.branch.scope' => RequireBusinessBranchScope::class,
            'feature' => RequireFeatureEntitlement::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (\Throwable $exception): ?bool {
            if (! app()->environment('production')) {
                return null;
            }

            Log::error('api.exception.reported', [
                'exception_class' => $exception::class,
            ]);

            // Prevent Laravel's default reporter from emitting exception messages or traces
            // that may contain customer data, credentials or uploaded document content.
            return false;
        });

        $exceptions->respond(function ($response) {
            $correlationId = request()->attributes->get('correlation_id');
            if (is_string($correlationId)) {
                $response->headers->set('X-Request-ID', $correlationId);
            }
            $response->headers->set('X-Content-Type-Options', 'nosniff');
            $response->headers->set('X-Frame-Options', 'DENY');
            $response->headers->set('Referrer-Policy', 'no-referrer');
            $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
            if (request()->is('api/*')) {
                $response->headers->set('Cache-Control', 'no-store');
            }
            if (request()->isSecure() && app()->environment('production')) {
                $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
            }
            Log::withoutContext();

            return $response;
        });

        $exceptions->render(function (DomainRuleViolation $exception, Request $request) {
            if (! $request->is('api/*')) { return null; }
            return response()->json(['error' => ['code' => $exception->errorCode, 'message' => $exception->getMessage()]], $exception->httpHint);
        });

        $exceptions->render(function (F8ComplaintRuleViolation $exception, Request $request) {
            if (! $request->is('api/*')) { return null; }
            $status = $exception->httpHint;
            return response()->json(['error' => ['code' => $exception->errorCode, 'message' => $exception->getMessage()]], $status);
        });

        $exceptions->render(function (ValidationException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'error' => [
                    'code' => 'VALIDATION_FAILED',
                    'message' => 'One or more fields need attention.',
                    'details' => $exception->errors(),
                ],
            ], 422);
        });

        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'error' => ['code' => 'UNAUTHENTICATED', 'message' => 'Authentication is required.'],
            ], 401);
        });

        $exceptions->render(function (AuthorizationException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'error' => ['code' => 'FORBIDDEN', 'message' => 'This action is not permitted.'],
            ], 403);
        });

        $exceptions->render(function (NotFoundHttpException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'The requested resource was not found.'],
            ], 404);
        });

        $exceptions->render(function (HttpExceptionInterface $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $status = $exception->getStatusCode();

            return response()->json([
                'error' => [
                    'code' => match ($status) {
                        400 => 'BAD_REQUEST',
                        401 => 'UNAUTHENTICATED',
                        403 => 'FORBIDDEN',
                        404 => 'NOT_FOUND',
                        409 => 'CONFLICT',
                        422 => 'VALIDATION_FAILED',
                        413 => 'PAYLOAD_TOO_LARGE',
                        415 => 'UNSUPPORTED_MEDIA_TYPE',
                        429 => 'RATE_LIMITED',
                        default => 'HTTP_ERROR',
                    },
                    'message' => $status >= 500 ? 'The request could not be completed.' : ($exception->getMessage() ?: 'The request could not be completed.'),
                ],
            ], $status);
        });

        $exceptions->render(function (Throwable $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'error' => [
                    'code' => 'INTERNAL_ERROR',
                    'message' => 'The request could not be completed.',
                ],
            ], 500);
        });
    })
    ->create();
