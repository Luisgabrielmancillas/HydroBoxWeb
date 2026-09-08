<?php

declare(strict_types=1);

use App\Contracts\MqttV1Publisher;
use App\Support\MqttV1\MqttPublication;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../vendor/autoload.php';

if ($argc !== 8) {
    fwrite(STDERR, "Usage: php scripts/mqtt-v1-publish-fixture.php <fixture> <host> <port> <ca> <cert> <key> <case>\n");
    exit(2);
}

[$script, $fixturePath, $host, $port, $caFile, $certFile, $keyFile, $caseName] = $argv;
unset($script);

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

try {
    $document = json_decode((string) file_get_contents($fixturePath), true, 512, JSON_THROW_ON_ERROR);
    $case = collect($document['valid'] ?? [])->firstWhere('name', $caseName);
    if (! is_array($case) || ! isset($case['topic'], $case['payload'])) {
        throw new RuntimeException('mqtt.test_fixture_invalid');
    }
    $payload = json_encode(
        $case['payload'],
        JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION,
    );
    $messageId = (string) $case['payload']['message_id'];

    config()->set([
        'hydrobox_mqtt_v1.enabled' => true,
        'hydrobox_mqtt_v1.host' => $host,
        'hydrobox_mqtt_v1.port' => (int) $port,
        'hydrobox_mqtt_v1.client_id' => 'hydrobox-web-test',
        'hydrobox_mqtt_v1.ca_file' => $caFile,
        'hydrobox_mqtt_v1.cert_file' => $certFile,
        'hydrobox_mqtt_v1.key_file' => $keyFile,
        'hydrobox_mqtt_v1.connect_timeout_seconds' => 5,
        'hydrobox_mqtt_v1.socket_timeout_seconds' => 5,
        'hydrobox_mqtt_v1.publish_timeout_seconds' => 5,
        'hydrobox_mqtt_v1.keepalive_seconds' => 30,
    ]);

    $app->make(MqttV1Publisher::class)->publish(new MqttPublication(
        messageId: $messageId,
        correlationId: (string) $case['payload']['correlation_id'],
        siteKey: (string) $case['payload']['site_key'],
        deviceKey: (string) $case['payload']['device_key'],
        schema: (string) $case['payload']['schema'],
        topic: (string) $case['topic'],
        payload: $payload,
        attempt: 1,
    ));

    fwrite(STDOUT, json_encode([
        'message_id' => $messageId,
        'payload_sha256' => hash('sha256', $payload),
        'transport_accepted' => true,
    ], JSON_THROW_ON_ERROR).PHP_EOL);
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage().PHP_EOL);
    exit(1);
}
