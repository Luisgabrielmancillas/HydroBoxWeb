<?php

namespace App\Services\MqttV1;

use App\Repositories\Core\ControlAuthorityRepository;
use App\Support\MqttV1\MqttContractException;
use App\Support\MqttV1\MqttEnvelope;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

final class MqttIntentOutbox
{
    public function enabled(): bool
    {
        return (bool) config('hydrobox_mqtt_v1.enabled', false);
    }

    public function appendCommand(
        ConnectionInterface $connection,
        array $command,
        CarbonImmutable $occurredAt,
    ): void {
        if (! $this->enabled()) {
            return;
        }

        if (app(ControlAuthorityRepository::class)->hasCommandPrecondition([$command['command_uuid']])) {
            throw new MqttContractException('mqtt.payload_conflict', 'A versioned command cannot be dispatched as v1.');
        }

        if ($connection->table('actuator_commands')
            ->where('command_uuid', $command['command_uuid'])
            ->where('origin_key', 'edge_local')->exists()) {
            throw new MqttContractException('mqtt.local_command_not_dispatchable', 'Local history cannot be dispatched.');
        }

        [$siteKey, $deviceKey] = $this->target();
        $envelope = MqttEnvelope::command([
            ...$command,
            'requested_at' => $occurredAt,
        ], $siteKey, $deviceKey);
        $topic = MqttEnvelope::commandTopic($siteKey, $deviceKey);
        MqttEnvelope::validate($topic, $envelope, $occurredAt);

        $this->insert(
            $connection,
            $command['command_uuid'],
            'mqtt.command.requested',
            'actuator_command',
            $envelope,
            $occurredAt,
        );
    }

    public function appendDosing(
        ConnectionInterface $connection,
        array $request,
        string $actuatorKey,
        CarbonImmutable $occurredAt,
    ): void {
        if (! $this->enabled()) {
            return;
        }

        [$siteKey, $deviceKey] = $this->target();
        $envelope = MqttEnvelope::dosing([
            ...$request,
            'actuator_key' => $actuatorKey,
            'requested_at' => $occurredAt,
        ], $siteKey, $deviceKey);
        $topic = MqttEnvelope::dosingTopic($siteKey, $deviceKey);
        MqttEnvelope::validate($topic, $envelope, $occurredAt);

        $this->insert(
            $connection,
            $request['request_uuid'],
            'mqtt.dosing.requested',
            'dosing_request',
            $envelope,
            $occurredAt,
        );
    }

    private function target(): array
    {
        $siteKey = config('hydrobox.core_site_key');
        $deviceKey = config('hydrobox_mqtt_v1.device_key');
        try {
            MqttEnvelope::commandTopic((string) $siteKey, (string) $deviceKey);
        } catch (MqttContractException $exception) {
            throw new MqttContractException(
                'mqtt.config_invalid',
                'MQTT v1 requires valid HYDROBOX_CORE_SITE_KEY and HYDROBOX_MQTT_V1_DEVICE_KEY.',
                $exception,
            );
        }

        return [(string) $siteKey, (string) $deviceKey];
    }

    private function insert(
        ConnectionInterface $connection,
        string $eventUuid,
        string $eventType,
        string $aggregateType,
        array $envelope,
        CarbonImmutable $occurredAt,
    ): void {
        $at = $occurredAt->format('Y-m-d H:i:s.u');
        $connection->table('sync_outbox')->insert([
            'event_uuid' => $eventUuid,
            'event_type' => $eventType,
            'aggregate_type' => $aggregateType,
            'aggregate_key' => $eventUuid,
            'source_key' => 'web',
            'payload_version' => 1,
            'payload' => MqttEnvelope::encode($envelope),
            'occurred_at' => $at,
            'status_key' => 'pending',
            'attempt_count' => 0,
            'next_attempt_at' => $at,
            'created_at' => $at,
        ]);
    }
}
