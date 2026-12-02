<?php

namespace App\Services\MqttV1;

use App\Contracts\MqttV1Publisher;
use App\Support\MqttV1\MqttPublication;
use App\Support\MqttV1\MqttPublishException;
use Closure;
use PhpMqtt\Client\ConnectionSettings;
use PhpMqtt\Client\Contracts\MqttClient as MqttClientContract;
use PhpMqtt\Client\Contracts\Repository;
use PhpMqtt\Client\Exceptions\ConnectingToBrokerFailedException;
use PhpMqtt\Client\MqttClient;
use PhpMqtt\Client\Repositories\MemoryRepository;
use Throwable;

final class PhpMqttV1Publisher implements MqttV1Publisher
{
    private readonly Closure $clientFactory;

    public function __construct(?Closure $clientFactory = null)
    {
        $this->clientFactory = $clientFactory ?? static fn (
            string $host,
            int $port,
            string $clientId,
            Repository $repository,
        ): MqttClientContract => new MqttClient(
            $host,
            $port,
            $clientId,
            MqttClient::MQTT_3_1_1,
            $repository,
        );
    }

    public function publish(MqttPublication $publication): void
    {
        if ($publication->qos !== MqttClient::QOS_AT_LEAST_ONCE || $publication->retained) {
            throw new MqttPublishException('mqtt.config_invalid');
        }

        $configuration = $this->configuration();
        $repository = new MemoryRepository;
        $client = ($this->clientFactory)(
            $configuration['host'],
            $configuration['port'],
            $configuration['client_id'],
            $repository,
        );
        if (! $client instanceof MqttClientContract) {
            throw new MqttPublishException('mqtt.config_invalid');
        }

        $settings = (new ConnectionSettings)
            ->setUseTls(true)
            ->setTlsVerifyPeer(true)
            ->setTlsVerifyPeerName(true)
            ->setTlsSelfSignedAllowed(false)
            ->setTlsCertificateAuthorityFile($configuration['ca_file'])
            ->setTlsClientCertificateFile($configuration['cert_file'])
            ->setTlsClientCertificateKeyFile($configuration['key_file'])
            ->setConnectTimeout($configuration['connect_timeout'])
            ->setSocketTimeout($configuration['socket_timeout'])
            ->setResendTimeout($configuration['publish_timeout'])
            ->setKeepAliveInterval($configuration['keepalive'])
            ->setReconnectAutomatically(false);

        try {
            $client->connect($settings, true);
            $client->publish(
                $publication->topic,
                $publication->payload,
                MqttClient::QOS_AT_LEAST_ONCE,
                false,
            );
            $client->loop(true, true, $configuration['publish_timeout']);
            if ($repository->countPendingOutgoingMessages() !== 0) {
                throw new MqttPublishException('mqtt.publish_timeout');
            }
        } catch (MqttPublishException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw $this->translate($exception);
        } finally {
            if ($client->isConnected()) {
                try {
                    $client->disconnect();
                } catch (Throwable) {
                    // Transport acceptance is already known; cleanup failure is non-authoritative.
                }
            }
        }
    }

    private function configuration(): array
    {
        $configuration = [
            'host' => trim((string) config('hydrobox_mqtt_v1.host')),
            'port' => (int) config('hydrobox_mqtt_v1.port', 8883),
            'client_id' => trim((string) config('hydrobox_mqtt_v1.client_id')),
            'ca_file' => trim((string) config('hydrobox_mqtt_v1.ca_file')),
            'cert_file' => trim((string) config('hydrobox_mqtt_v1.cert_file')),
            'key_file' => trim((string) config('hydrobox_mqtt_v1.key_file')),
            'connect_timeout' => (int) config('hydrobox_mqtt_v1.connect_timeout_seconds', 5),
            'socket_timeout' => (int) config('hydrobox_mqtt_v1.socket_timeout_seconds', 5),
            'publish_timeout' => (int) config('hydrobox_mqtt_v1.publish_timeout_seconds', 10),
            'keepalive' => (int) config('hydrobox_mqtt_v1.keepalive_seconds', 30),
        ];

        if ($configuration['host'] === ''
            || ! preg_match('/^[a-z][a-z0-9_-]{2,63}$/', $configuration['client_id'])
            || $configuration['port'] < 1 || $configuration['port'] > 65535
            || $configuration['connect_timeout'] < 1 || $configuration['connect_timeout'] > 60
            || $configuration['socket_timeout'] < 1 || $configuration['socket_timeout'] > 60
            || $configuration['publish_timeout'] < 1 || $configuration['publish_timeout'] > 60
            || $configuration['keepalive'] < 10 || $configuration['keepalive'] > 300) {
            throw new MqttPublishException('mqtt.config_invalid');
        }

        foreach (['ca_file', 'cert_file', 'key_file'] as $key) {
            if (! $this->isAbsolutePath($configuration[$key])
                || ! is_file($configuration[$key])
                || ! is_readable($configuration[$key])) {
                throw new MqttPublishException('mqtt.config_invalid');
            }
        }

        return $configuration;
    }

    private function isAbsolutePath(string $path): bool
    {
        return str_starts_with($path, '/')
            || str_starts_with($path, '\\\\')
            || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1;
    }

    private function translate(Throwable $exception): MqttPublishException
    {
        if ($exception instanceof ConnectingToBrokerFailedException) {
            return new MqttPublishException(match ($exception->getCode()) {
                ConnectingToBrokerFailedException::EXCEPTION_CONNECTION_TLS_ERROR => 'mqtt.tls_failed',
                ConnectingToBrokerFailedException::EXCEPTION_CONNECTION_INVALID_CREDENTIALS => 'mqtt.auth_denied',
                ConnectingToBrokerFailedException::EXCEPTION_CONNECTION_UNAUTHORIZED => 'mqtt.acl_denied',
                default => 'mqtt.broker_unavailable',
            }, previous: $exception);
        }

        return new MqttPublishException('mqtt.broker_unavailable', previous: $exception);
    }
}
