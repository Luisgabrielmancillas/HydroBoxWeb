<?php

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

test('global responses include the compatible security headers', function () {
    $this->get('/up')
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
        ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
        ->assertHeader('Content-Security-Policy', "frame-ancestors 'none'; base-uri 'self'; form-action 'self'")
        ->assertHeaderMissing('Strict-Transport-Security');
});

test('secure responses include HSTS', function () {
    $this->get('https://localhost/up')
        ->assertOk()
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
});

test('legacy web utilities require an active verified session', function () {
    $this->getJson('/notificaciones')->assertUnauthorized();
    $this->postJson('/traducir', [
        'textos' => ['HydroBox'],
        'idioma' => 'es',
    ])->assertUnauthorized();
});

test('translation input is bounded before invoking the external provider', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/traducir', [
            'textos' => array_fill(0, 51, 'bounded'),
            'idioma' => 'es',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['textos']);

    $this->actingAs($user)
        ->postJson('/traducir', [
            'textos' => ['HydroBox'],
            'idioma' => 'unsupported',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['idioma']);
});

test('api routes use the rate bucket matching their risk', function () {
    $router = app('router');

    $physical = $router->getRoutes()->match(Request::create(
        '/api/v1/sites/university-lab/commands',
        'POST',
    ));
    $read = $router->getRoutes()->match(Request::create(
        '/api/v1/sites/university-lab/commands',
        'GET',
    ));
    $edge = $router->getRoutes()->match(Request::create(
        '/api/v1/sites/university-lab/sync/events',
        'POST',
    ));

    expect($physical->gatherMiddleware())->toContain('throttle:api-physical')
        ->and($read->gatherMiddleware())->toContain('throttle:api-read')
        ->and($edge->gatherMiddleware())->toContain('throttle:api-edge');

    $request = Request::create('/');
    expect(RateLimiter::limiter('api-physical')($request)->maxAttempts)->toBe(10)
        ->and(RateLimiter::limiter('api-write')($request)->maxAttempts)->toBe(30)
        ->and(RateLimiter::limiter('api-read')($request)->maxAttempts)->toBe(120)
        ->and(RateLimiter::limiter('api-edge')($request)->maxAttempts)->toBe(60);
});
