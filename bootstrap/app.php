<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Alias de middlewares por ruta
        $middleware->alias([
            'active' => \App\Http\Middleware\EnsureUserIsActive::class,
            'admin' => \App\Http\Middleware\AdminOnly::class,
            'restrict.chatify' => \App\Http\Middleware\RestrictChatifyDms::class,
            'chat.desktop' => \App\Http\Middleware\ChatDesktopOnly::class,
            'api.v1.request-id' => \App\Http\Middleware\AssignApiV1RequestId::class,
            'api.v1.core-site' => \App\Http\Middleware\RequireConfiguredCoreSite::class,
            'api.v1.core-device' => \App\Http\Middleware\RequireConfiguredCoreDevice::class,
            'api.v1.access' => \App\Http\Middleware\RequireApiV1Access::class,
            'api.v1.edge' => \App\Http\Middleware\RequireEdgeApiV1Access::class,
        ]);

    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (
            \App\Exceptions\ApiV1Exception $exception,
            \Illuminate\Http\Request $request,
        ) {
            if (! $request->is('api/v1/*')) {
                return null;
            }

            return \App\Http\Responses\ApiV1Response::problem(
                $request,
                $exception->status,
                $exception->errorCode,
                $exception->title,
                $exception->getMessage(),
                $exception->errors,
            );
        });

        $exceptions->render(function (
            \Illuminate\Auth\AuthenticationException $exception,
            \Illuminate\Http\Request $request,
        ) {
            if (! $request->is('api/v1/*')) {
                return null;
            }

            return \App\Http\Responses\ApiV1Response::problem(
                $request,
                401,
                'auth.token_revoked',
                'Authentication required',
                'A valid bearer token is required.',
            );
        });

        $exceptions->render(function (
            \Illuminate\Http\Exceptions\ThrottleRequestsException $exception,
            \Illuminate\Http\Request $request,
        ) {
            if (! $request->is('api/v1/*')) {
                return null;
            }

            return \App\Http\Responses\ApiV1Response::problem(
                $request,
                429,
                'request.rate_limited',
                'Too many requests',
                'Too many requests were received. Retry later.',
            )->withHeaders($exception->getHeaders());
        });
    })->create();
