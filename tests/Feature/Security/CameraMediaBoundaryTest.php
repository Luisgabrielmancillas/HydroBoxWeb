<?php

use App\Http\Middleware\SecurityHeaders;
use App\Services\Camera\CameraRelayOrigin;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;

function cameraPolicy(string $name = 'scada.index'): string
{
    $request = Request::create('/scada');
    $route = new Route(['GET'], '/scada', fn () => null);
    $route->name($name);
    $request->setRouteResolver(fn () => $route);
    $response = (new SecurityHeaders)->handle($request, fn () => response('synthetic'));

    return $response->headers->get('Content-Security-Policy');
}

test('SCADA only permits same-origin requests and the configured HTTPS relay', function () {
    config()->set('hydrobox.camera.relay_base_url', 'https://MEDIA.example.test:8443/prefix');
    expect(CameraRelayOrigin::configured())->toBe('https://media.example.test:8443')
        ->and(cameraPolicy())->toEndWith("connect-src 'self' https://media.example.test:8443")
        ->and(cameraPolicy('chatify'))->toBe("frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
});

test('unsafe relay configuration cannot inject or broaden the SCADA CSP', function (mixed $url) {
    config()->set('hydrobox.camera.relay_base_url', $url);
    expect(CameraRelayOrigin::configured())->toBeNull()
        ->and(cameraPolicy())->toEndWith("connect-src 'self'");
})->with([
    null, '', 'http://media.example.test', 'https://user:pass@media.example.test',
    'https://media.example.test?token=secret', 'https://media.example.test#fragment',
    "https://media.example.test\n; connect-src *", 'https://media.example.test:0',
    'https://media.example.test\\evil',
]);

test('origin normalization supports default HTTPS port and IPv6', function () {
    expect(CameraRelayOrigin::fromUrl('https://MEDIA.example.test:443/whep'))->toBe('https://media.example.test')
        ->and(CameraRelayOrigin::fromUrl('https://[::1]:8443/whep'))->toBe('https://[::1]:8443');
});

test('Vite HMR origins are confined to the explicit hot file and only local mode', function () {
    config()->set('hydrobox.camera.relay_base_url', 'https://media.example.test');
    $path = tempnam(sys_get_temp_dir(), 'hydrobox-vite-test-');
    $vite = app(Vite::class);
    $original = $vite->hotFile();
    $environment = app()->environment();
    try {
        file_put_contents($path, 'http://localhost:5173');
        $vite->useHotFile($path);
        app()->instance('env', 'local');
        expect(cameraPolicy())->toContain('http://localhost:5173 ws://localhost:5173');
        app()->instance('env', 'production');
        expect(cameraPolicy())->not->toContain('localhost');
        app()->instance('env', 'local');
        file_put_contents($path, "http://localhost:5173; connect-src *");
        expect(cameraPolicy())->toEndWith("connect-src 'self' https://media.example.test");
    } finally {
        $vite->useHotFile($original);
        app()->instance('env', $environment);
        unlink($path);
    }
});
