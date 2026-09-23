<?php

use Illuminate\Support\Facades\Route;

function mobileApiConsumerManifest(): array
{
    return json_decode(
        file_get_contents(__DIR__.'/../../../../docs/api/mobile_v1_operations.json'),
        true,
        512,
        JSON_THROW_ON_ERROR,
    );
}

function mobileApiOpenApiDocument(): array
{
    return json_decode(
        file_get_contents(__DIR__.'/../../../../docs/api/openapi.json'),
        true,
        512,
        JSON_THROW_ON_ERROR,
    );
}

test('Mobile API v1 consumer manifest is unique bounded and excludes planned domains', function () {
    $manifest = mobileApiConsumerManifest();
    $operations = $manifest['operations'];
    $ids = array_column($operations, 'id');
    $methodPaths = array_map(
        fn (array $operation): string => $operation['method'].' '.$operation['path'],
        $operations,
    );

    expect($manifest['schema'])->toBe('hydrobox.mobile-api-consumer.v1')
        ->and($manifest['api_version'])->toBe('1')
        ->and($manifest['base_path'])->toBe('/api/v1')
        ->and($operations)->toHaveCount(24)
        ->and(array_unique($ids))->toHaveCount(count($ids))
        ->and(array_unique($methodPaths))->toHaveCount(count($methodPaths));

    foreach ($operations as $operation) {
        expect($operation['path'])->toStartWith('/api/v1/')
            ->and($operation['id'])->not->toContain('alert')
            ->and($operation['id'])->not->toContain('health')
            ->and($operation['id'])->not->toContain('camera');
    }
});

test('every Mobile operation matches OpenAPI method security scopes and success status', function () {
    $manifest = mobileApiConsumerManifest();
    $openApi = mobileApiOpenApiDocument();

    foreach ($manifest['operations'] as $consumer) {
        $method = strtolower($consumer['method']);
        expect($openApi['paths'])->toHaveKey($consumer['path']);
        $operation = $openApi['paths'][$consumer['path']][$method] ?? null;
        expect($operation)->not->toBeNull();

        $effectiveSecurity = $operation['security'] ?? $openApi['security'] ?? [];
        if ($consumer['auth'] === 'public') {
            expect($effectiveSecurity)->toBe([]);
        } else {
            expect($effectiveSecurity)->toBe([['bearerAuth' => []]]);
        }

        expect($operation['x-required-scopes'] ?? [])->toBe($consumer['scopes'])
            ->and($operation['responses'])->toHaveKey((string) $consumer['success_status']);
    }
});

test('every documented Mobile operation has a registered Laravel route', function () {
    $registered = [];
    foreach (Route::getRoutes() as $route) {
        foreach ($route->methods() as $method) {
            if ($method !== 'HEAD') {
                $registered[$method.' /'.$route->uri()] = true;
            }
        }
    }

    foreach (mobileApiConsumerManifest()['operations'] as $operation) {
        expect($registered)->toHaveKey($operation['method'].' '.$operation['path']);
    }
});
