<?php

use App\Exceptions\ApiV1Exception;
use App\Http\Middleware\AdminOnly;
use App\Http\Middleware\AssignApiV1RequestId;
use App\Http\Middleware\ChatDesktopOnly;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\RequireApiV1Access;
use App\Http\Middleware\RequireConfiguredCoreDevice;
use App\Http\Middleware\RequireConfiguredCoreSite;
use App\Http\Middleware\RequireEdgeApiV1Access;
use App\Http\Middleware\RestrictChatifyDms;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Responses\ApiV1Response;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);

        // Alias de middlewares por ruta
        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'admin' => AdminOnly::class,
            'restrict.chatify' => RestrictChatifyDms::class,
            'chat.desktop' => ChatDesktopOnly::class,
            'api.v1.request-id' => AssignApiV1RequestId::class,
            'api.v1.core-site' => RequireConfiguredCoreSite::class,
            'api.v1.core-device' => RequireConfiguredCoreDevice::class,
            'api.v1.access' => RequireApiV1Access::class,
            'api.v1.edge' => RequireEdgeApiV1Access::class,
        ]);

    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (
            ApiV1Exception $exception,
            Request $request,
        ) {
            if (! $request->is('api/v1/*')) {
                return null;
            }

            return ApiV1Response::problem(
                $request,
                $exception->status,
                $exception->errorCode,
                $exception->title,
                $exception->getMessage(),
                $exception->errors,
            );
        });

        $exceptions->render(function (
            AuthenticationException $exception,
            Request $request,
        ) {
            if (! $request->is('api/v1/*')) {
                return null;
            }

            return ApiV1Response::problem(
                $request,
                401,
                'auth.token_revoked',
                'Authentication required',
                'A valid bearer token is required.',
            );
        });

        $exceptions->render(function (
            ThrottleRequestsException $exception,
            Request $request,
        ) {
            if (! $request->is('api/v1/*')) {
                return null;
            }

            return ApiV1Response::problem(
                $request,
                429,
                'request.rate_limited',
                'Too many requests',
                'Too many requests were received. Retry later.',
            )->withHeaders($exception->getHeaders());
        });
    })->create();
