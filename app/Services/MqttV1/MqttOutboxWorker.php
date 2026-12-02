<?php

namespace App\Services\MqttV1;

use App\Contracts\MqttV1Publisher;
use App\Repositories\Core\ControlAuthorityRepository;
use App\Repositories\Core\MqttOutboxRepository;
use App\Support\MqttV1\MqttContractException;
use App\Support\MqttV1\MqttEnvelope;
use App\Support\MqttV1\MqttPublication;
use App\Support\MqttV1\MqttPublishException;
use App\Support\SyncV1\ControlAuthority;
use App\Support\SyncV1\SyncContractException;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Log;
use JsonException;

final class MqttOutboxWorker
{
    public function __construct(
        private readonly MqttOutboxRepository $outbox,
        private readonly MqttV1Publisher $publisher,
        private readonly ?Closure $jitter = null,
    ) {}

    public function run(?CarbonImmutable $now = null): array
    {
        $summary = ['claimed' => 0, 'accepted' => 0, 'retried' => 0, 'expired' => 0, 'rejected' => 0];
        if (! config('hydrobox_mqtt_v1.enabled', false)) {
            return [...$summary, 'disabled' => true];
        }

        $clock = ($now ?? CarbonImmutable::now('UTC'))->utc();
        [$limit, $lease] = $this->workerConfiguration();
        $claimed = $this->outbox->claim($clock, $limit, $lease);
        $summary['claimed'] = count($claimed);
        foreach ($claimed as $event) {
            try {
                $envelope = json_decode($event['payload'], true, 512, JSON_THROW_ON_ERROR);
                if (! is_array($envelope)) {
                    throw new MqttContractException('mqtt.payload_invalid', 'MQTT outbox payload must be an object.');
                }
                $topic = $this->topic($event['event_type'], $envelope);
                $versioned = $envelope['schema'] === ControlAuthority::COMMAND_SCHEMA;
                if ($versioned) {
                    ControlAuthority::validateCommand($topic, $envelope, $clock);
                } else {
                    MqttEnvelope::validate($topic, $envelope, $clock);
                }
                $this->assertMetadata($event, $envelope);
                if (! $versioned && $event['event_type'] === 'mqtt.command.requested'
                    && app(ControlAuthorityRepository::class)->hasCommandPrecondition([$event['event_uuid'], $event['aggregate_key'], $envelope['message_id']])) {
                    throw new MqttContractException('mqtt.payload_conflict', 'A versioned command cannot be dispatched as v1.');
                }
                if ($event['event_type'] === 'mqtt.command.requested'
                    && $this->outbox->isLocalCommand([$event['event_uuid'], $event['aggregate_key'], $envelope['message_id']])) {
                    throw new MqttContractException('mqtt.local_command_not_dispatchable', 'Local history cannot be dispatched.');
                }
                if ($versioned) {
                    $original = app(ControlAuthorityRepository::class)->commandEnvelope($envelope['message_id'], $clock);
                    // V2 is produced only by this deterministic DB writer. Exact
                    // bytes also reject duplicate JSON keys hidden by json_decode.
                    if ($event['payload'] !== MqttEnvelope::encode($original)) {
                        throw new MqttContractException('mqtt.payload_conflict', 'Publication does not match the original intent and precondition.');
                    }
                }
                $this->publisher->publish(new MqttPublication(
                    messageId: $envelope['message_id'],
                    correlationId: $envelope['correlation_id'],
                    siteKey: $envelope['site_key'],
                    deviceKey: $envelope['device_key'],
                    schema: $envelope['schema'],
                    topic: $topic,
                    payload: $event['payload'],
                    attempt: $event['attempt'],
                ));
                if ($this->outbox->markTransportAccepted($event['event_uuid'], $clock)) {
                    $summary['accepted']++;
                    $this->logTransition(
                        'mqtt.v1.publish.accepted',
                        'info',
                        $event,
                        'accepted',
                        $envelope,
                    );
                }
            } catch (JsonException) {
                $this->outbox->markTerminal($event['event_uuid'], 'mqtt.payload_invalid', $clock);
                $summary['rejected']++;
                $this->logTransition(
                    'mqtt.v1.publish.rejected',
                    'warning',
                    $event,
                    'rejected',
                    errorCode: 'mqtt.payload_invalid',
                );
            } catch (MqttContractException|SyncContractException $exception) {
                $code = $exception instanceof SyncContractException && $exception->errorCode !== 'mqtt.message_expired'
                    ? 'mqtt.payload_invalid' : $exception->errorCode;
                $this->outbox->markTerminal($event['event_uuid'], $code, $clock);
                $summary[$code === 'mqtt.message_expired' ? 'expired' : 'rejected']++;
                $this->logTransition(
                    $code === 'mqtt.message_expired'
                        ? 'mqtt.v1.publish.expired'
                        : 'mqtt.v1.publish.rejected',
                    'warning',
                    $event,
                    $code === 'mqtt.message_expired' ? 'expired' : 'rejected',
                    errorCode: $code,
                );
            } catch (MqttPublishException $exception) {
                $this->retry($event, $exception->errorCode, $clock);
                $summary['retried']++;
                $this->logTransition(
                    'mqtt.v1.publish.retry_scheduled',
                    'warning',
                    $event,
                    'retry',
                    errorCode: $exception->errorCode,
                );
            }
        }

        if ($summary['claimed'] > 0) {
            Log::info('mqtt.v1.worker.completed', [
                'component' => 'mqtt_v1_outbox',
                'outcome' => 'completed',
                ...$summary,
            ]);
        }

        return [...$summary, 'disabled' => false];
    }

    private function logTransition(
        string $eventName,
        string $level,
        array $event,
        string $outcome,
        ?array $envelope = null,
        ?string $errorCode = null,
    ): void {
        $context = [
            'component' => 'mqtt_v1_outbox',
            'event_uuid' => $event['event_uuid'],
            'message_id' => $envelope['message_id'] ?? $event['event_uuid'],
            'correlation_id' => $envelope['correlation_id'] ?? $event['aggregate_key'],
            'operation' => $event['event_type'],
            'outcome' => $outcome,
            'attempts' => $event['attempt'],
        ];
        foreach (['site_key', 'device_key'] as $key) {
            if (isset($envelope[$key]) && is_string($envelope[$key])) {
                $context[$key] = $envelope[$key];
            }
        }
        if ($errorCode !== null) {
            $context['error_code'] = $errorCode;
        }

        if ($level === 'warning') {
            Log::warning($eventName, $context);

            return;
        }
        Log::info($eventName, $context);
    }

    private function topic(string $eventType, array $envelope): string
    {
        $schema = $envelope['schema'] ?? null;
        $siteKey = $envelope['site_key'] ?? null;
        $deviceKey = $envelope['device_key'] ?? null;
        if (! is_string($siteKey) || ! is_string($deviceKey)) {
            throw new MqttContractException('mqtt.payload_invalid', 'MQTT outbox identity is invalid.');
        }

        return match ($eventType) {
            'mqtt.command.requested' => match ($schema) {
                'hydrobox.command-request.v1' => MqttEnvelope::commandTopic($siteKey, $deviceKey),
                ControlAuthority::COMMAND_SCHEMA => ControlAuthority::commandTopic($siteKey, $deviceKey),
                default => throw new MqttContractException('mqtt.payload_conflict', 'Outbox event type and schema conflict.'),
            },
            'mqtt.dosing.requested' => $schema === 'hydrobox.dosing-request.v1'
                ? MqttEnvelope::dosingTopic($siteKey, $deviceKey)
                : throw new MqttContractException('mqtt.payload_conflict', 'Outbox event type and schema conflict.'),
            default => throw new MqttContractException('mqtt.payload_conflict', 'Unsupported MQTT outbox event type.'),
        };
    }

    private function retry(array $event, string $errorCode, CarbonImmutable $clock): void
    {
        $initial = max(1, (int) config('hydrobox_mqtt_v1.retry_initial_ms', 250));
        $maximum = max($initial, (int) config('hydrobox_mqtt_v1.retry_max_ms', 30000));
        $exponential = min($maximum, $initial * (2 ** min(16, max(0, $event['attempt'] - 1))));
        $jitterMaximum = max(1, (int) floor($exponential / 4));
        $jitter = $this->jitter === null
            ? random_int(0, $jitterMaximum)
            : (int) ($this->jitter)($jitterMaximum);
        $delay = min($maximum, $exponential + max(0, min($jitter, $jitterMaximum)));
        $this->outbox->markRetry($event['event_uuid'], $errorCode, $clock->addMilliseconds($delay));
    }

    private function assertMetadata(array $event, array $envelope): void
    {
        $expectedAggregate = match ($event['event_type']) {
            'mqtt.command.requested' => 'actuator_command',
            'mqtt.dosing.requested' => 'dosing_request',
        };
        $occurredAt = CarbonImmutable::parse($event['occurred_at'], 'UTC')->utc();
        $envelopeAt = CarbonImmutable::parse($envelope['occurred_at'])->utc();
        if ($event['event_uuid'] !== $envelope['message_id']
            || $event['aggregate_key'] !== $envelope['message_id']
            || $event['aggregate_type'] !== $expectedAggregate
            || $event['source_key'] !== 'web'
            || $event['payload_version'] !== ($envelope['schema'] === ControlAuthority::COMMAND_SCHEMA ? 2 : 1)
            || ! $occurredAt->equalTo($envelopeAt)) {
            throw new MqttContractException('mqtt.payload_conflict', 'MQTT outbox metadata and envelope conflict.');
        }
    }

    private function workerConfiguration(): array
    {
        $limit = (int) config('hydrobox_mqtt_v1.batch_size', 100);
        $lease = (int) config('hydrobox_mqtt_v1.claim_lease_seconds', 30);
        if ($limit < 1 || $limit > 100 || $lease < 1 || $lease > 300) {
            throw new MqttContractException('mqtt.config_invalid', 'MQTT v1 worker configuration is invalid.');
        }

        return [$limit, $lease];
    }
}
