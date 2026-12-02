<?php

use Illuminate\Support\Facades\Route;

test('legacy and Chatify API surfaces are absent by default', function () {
    $routes = collect(Route::getRoutes()->getRoutes());
    $uris = $routes->map(fn ($route) => $route->uri())->values();

    expect(config('hydrobox.legacy_api_enabled'))->toBeFalse()
        ->and(config('hydrobox.chatify_api_enabled'))->toBeFalse()
        ->and($uris)->not->toContain('api/login')
        ->and($uris)->not->toContain('api/actuador/cambiar-estado')
        ->and($uris)->not->toContain('chatify/api/getContacts')
        ->and($uris)->toContain('api/v1/auth/token')
        ->and($uris)->toContain('chatify');

    $chatifyWeb = $routes->first(fn ($route) => $route->uri() === 'chatify');

    expect($chatifyWeb)->not->toBeNull()
        ->and($chatifyWeb->gatherMiddleware())->toContain(
            'web',
            'auth',
            'active',
            'verified',
            'restrict.chatify',
            'chat.desktop',
        );
});

test('Chatify API rollback requires an explicit opt in', function () {
    config(['hydrobox.chatify_api_enabled' => true]);

    Route::prefix('rollback-chatify')
        ->middleware('api')
        ->group(base_path('routes/chatify/api.php'));

    $uris = collect(Route::getRoutes()->getRoutes())
        ->map(fn ($route) => $route->uri())
        ->values();

    expect($uris)->toContain(
        'rollback-chatify/getContacts',
        'rollback-chatify/sendMessage',
        'rollback-chatify/deleteConversation',
    );
});
