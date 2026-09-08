<?php

use App\Services\MqttV1\PhpMqttV1Publisher;
use App\Support\MqttV1\MqttPublication;
use App\Support\MqttV1\MqttPublishException;
use PhpMqtt\Client\ConnectionSettings;
use PhpMqtt\Client\Contracts\MqttClient as MqttClientContract;
use PhpMqtt\Client\Contracts\Repository;
use PhpMqtt\Client\PublishedMessage;

function mqttV1Publication(): MqttPublication
{
    return new MqttPublication(
        messageId: '11111111-1111-4111-8111-111111111111',
        correlationId: '11111111-1111-4111-8111-111111111111',
        siteKey: 'university-lab',
        deviceKey: 'edge-main',
        schema: 'hydrobox.command-request.v1',
        topic: 'hydrobox/v1/sites/university-lab/devices/edge-main/commands',
        payload: '{"schema":"hydrobox.command-request.v1"}',
        attempt: 1,
    );
}

beforeEach(function () {
    $this->mqttV1Files = [
        tempnam(sys_get_temp_dir(), 'hydrobox-ca-'),
        tempnam(sys_get_temp_dir(), 'hydrobox-cert-'),
        tempnam(sys_get_temp_dir(), 'hydrobox-key-'),
    ];
    config()->set('hydrobox_mqtt_v1.host', 'broker.test');
    config()->set('hydrobox_mqtt_v1.port', 8883);
    config()->set('hydrobox_mqtt_v1.client_id', 'hydrobox-web-v1');
    config()->set('hydrobox_mqtt_v1.ca_file', $this->mqttV1Files[0]);
    config()->set('hydrobox_mqtt_v1.cert_file', $this->mqttV1Files[1]);
    config()->set('hydrobox_mqtt_v1.key_file', $this->mqttV1Files[2]);
    config()->set('hydrobox_mqtt_v1.connect_timeout_seconds', 5);
    config()->set('hydrobox_mqtt_v1.socket_timeout_seconds', 5);
    config()->set('hydrobox_mqtt_v1.publish_timeout_seconds', 10);
    config()->set('hydrobox_mqtt_v1.keepalive_seconds', 30);
});

afterEach(function () {
    foreach ($this->mqttV1Files as $path) {
        @unlink($path);
    }
});

it('uses verified mutual TLS and returns only after the QoS 1 queue is acknowledged', function () {
    $client = Mockery::mock(MqttClientContract::class);
    $repository = null;
    $factory = function (string $host, int $port, string $clientId, Repository $store) use ($client, &$repository) {
        expect($host)->toBe('broker.test')
            ->and($port)->toBe(8883)
            ->and($clientId)->toBe('hydrobox-web-v1');
        $repository = $store;

        return $client;
    };

    $client->shouldReceive('connect')->once()->withArgs(function (ConnectionSettings $settings, bool $clean) {
        expect($clean)->toBeTrue()
            ->and($settings->shouldUseTls())->toBeTrue()
            ->and($settings->shouldTlsVerifyPeer())->toBeTrue()
            ->and($settings->shouldTlsVerifyPeerName())->toBeTrue()
            ->and($settings->isTlsSelfSignedAllowed())->toBeFalse()
            ->and($settings->getTlsCertificateAuthorityFile())->toBe($this->mqttV1Files[0])
            ->and($settings->getTlsClientCertificateFile())->toBe($this->mqttV1Files[1])
            ->and($settings->getTlsClientCertificateKeyFile())->toBe($this->mqttV1Files[2]);

        return true;
    });
    $client->shouldReceive('publish')->once()->withArgs(function ($topic, $payload, $qos, $retained) use (&$repository) {
        expect($qos)->toBe(1)->and($retained)->toBeFalse();
        $repository->addPendingOutgoingMessage(new PublishedMessage(1, $topic, $payload, $qos, $retained));

        return true;
    });
    $client->shouldReceive('loop')->once()->with(true, true, 10)->andReturnUsing(
        function () use (&$repository) {
            return $repository->removePendingOutgoingMessage(1);
        },
    );
    $client->shouldReceive('isConnected')->once()->andReturnTrue();
    $client->shouldReceive('disconnect')->once();

    (new PhpMqttV1Publisher($factory))->publish(mqttV1Publication());

    expect($repository->countPendingOutgoingMessages())->toBe(0);
});

it('reports a publish timeout when PUBACK does not drain the outgoing queue', function () {
    $client = Mockery::mock(MqttClientContract::class);
    $factory = function (string $_host, int $_port, string $_clientId, Repository $repository) use ($client) {
        $client->shouldReceive('connect')->once();
        $client->shouldReceive('publish')->once()->andReturnUsing(
            fn ($topic, $payload, $qos, $retained) => $repository->addPendingOutgoingMessage(
                new PublishedMessage(1, $topic, $payload, $qos, $retained),
            ),
        );
        $client->shouldReceive('loop')->once();
        $client->shouldReceive('isConnected')->once()->andReturnTrue();
        $client->shouldReceive('disconnect')->once();

        return $client;
    };

    try {
        (new PhpMqttV1Publisher($factory))->publish(mqttV1Publication());
        test()->fail('A missing PUBACK was accepted.');
    } catch (MqttPublishException $exception) {
        expect($exception->errorCode)->toBe('mqtt.publish_timeout');
    }
});

it('fails closed before opening a client when TLS files are incomplete', function () {
    config()->set('hydrobox_mqtt_v1.key_file', null);
    $called = false;

    try {
        (new PhpMqttV1Publisher(function () use (&$called) {
            $called = true;
        }))->publish(mqttV1Publication());
        test()->fail('Incomplete mutual TLS configuration was accepted.');
    } catch (MqttPublishException $exception) {
        expect($exception->errorCode)->toBe('mqtt.config_invalid')
            ->and($called)->toBeFalse();
    }
});

it('registers an isolated operational worker command which remains inert when disabled', function () {
    config()->set('hydrobox_mqtt_v1.enabled', false);

    $this->artisan('hydrobox:mqtt-v1-work', ['--once' => true, '--isolated' => true])
        ->expectsOutput('{"claimed":0,"accepted":0,"retried":0,"expired":0,"rejected":0,"disabled":true}')
        ->assertSuccessful();
});
