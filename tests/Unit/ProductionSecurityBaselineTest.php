<?php

use App\Security\ProductionSecurityBaseline;
use Illuminate\Config\Repository;

function secureProductionConfiguration(array $overrides = []): Repository
{
    $values = [
        'app' => [
            'debug' => false,
            'key' => 'base64:synthetic-test-key',
            'url' => 'https://hydrobox.example.test',
        ],
        'session' => [
            'secure' => true,
            'http_only' => true,
            'encrypt' => true,
            'same_site' => 'lax',
        ],
        'hydrobox' => [
            'web_domain_source' => 'core',
            'core_connection' => 'hydrobox_core',
            'camera' => [
                'enabled' => true,
                'relay_base_url' => 'https://media.internal.example.test',
                'signing_key' => 'synthetic-camera-signing-key-32-chars',
                'session_ttl_seconds' => 300,
                'max_sessions_per_user' => 2,
            ],
        ],
        'database' => [
            'default' => 'mysql',
            'connections' => [
                'mysql' => [
                    'driver' => 'mysql',
                    'host' => '127.0.0.1',
                    'unix_socket' => '',
                    'ssl_ca' => null,
                ],
                'hydrobox_core' => [
                    'driver' => 'mariadb',
                    'host' => 'db.internal.example.test',
                    'unix_socket' => '',
                    'ssl_ca' => '/run/secrets/core-ca.pem',
                ],
            ],
        ],
        'hydrobox_mqtt_v1' => [
            'enabled' => true,
            'host' => 'mqtt.internal.example.test',
            'port' => 8883,
            'client_id' => 'hydrobox-web-v1',
            'ca_file' => '/run/secrets/mqtt-ca.pem',
            'cert_file' => '/run/secrets/mqtt-cert.pem',
            'key_file' => '/run/secrets/mqtt-key.pem',
        ],
    ];

    return new Repository(array_replace_recursive($values, $overrides));
}

test('secure production configuration has no baseline violations', function () {
    $baseline = new ProductionSecurityBaseline(secureProductionConfiguration());

    expect($baseline->violations())->toBe([]);
    $baseline->assertSatisfied();
});

test('unsafe production configuration fails closed without exposing values', function () {
    $baseline = new ProductionSecurityBaseline(secureProductionConfiguration([
        'app' => ['debug' => true, 'key' => null, 'url' => 'http://insecure.example.test'],
        'session' => ['secure' => false, 'http_only' => false, 'encrypt' => false, 'same_site' => 'none'],
        'hydrobox' => ['web_domain_source' => 'legacy'],
        'database' => [
            'connections' => [
                'hydrobox_core' => [
                    'ssl_ca' => null,
                    'password' => 'must-not-appear',
                ],
            ],
        ],
        'hydrobox_mqtt_v1' => [
            'key_file' => null,
        ],
    ]));

    $violations = $baseline->violations();
    expect($violations)->toContain(
        'APP_DEBUG must be false',
        'APP_KEY must not be empty',
        'APP_URL must use HTTPS',
        'SESSION_SECURE_COOKIE must be true',
        'SESSION_HTTP_ONLY must be true',
        'SESSION_ENCRYPT must be true',
        'SESSION_SAME_SITE must be lax or strict',
        'HYDROBOX_WEB_DOMAIN_SOURCE must be core',
        'hydrobox_core remote DB requires a CA',
        'MQTT v1 key_file must not be empty',
    );

    expect(fn () => $baseline->assertSatisfied())
        ->toThrow(LogicException::class)
        ->and(implode('; ', $violations))->not->toContain('must-not-appear');
});

test('enabled camera fails closed for insecure relay credentials and limits', function () {
    $baseline = new ProductionSecurityBaseline(secureProductionConfiguration([
        'hydrobox' => [
            'camera' => [
                'enabled' => true,
                'relay_base_url' => 'http://media.example.test',
                'signing_key' => 'short',
                'session_ttl_seconds' => 3600,
                'max_sessions_per_user' => 0,
            ],
        ],
    ]));

    expect($baseline->violations())->toContain(
        'Camera relay URL must use HTTPS',
        'Camera signing key must contain at least 32 characters',
        'Camera session TTL must be between 30 and 900 seconds',
        'Camera per-user session limit must be between 1 and 10',
    );
});
