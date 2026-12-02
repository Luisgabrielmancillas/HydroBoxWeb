<?php

namespace App\Support\MqttV1;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use JsonException;

final class MqttEnvelope
{
    public const MAX_BYTES = 65_536;

    private const ENVELOPE_KEYS = [
        'schema', 'message_id', 'site_key', 'device_key', 'source_key',
        'occurred_at', 'correlation_id', 'causation_id', 'expires_at', 'payload',
    ];

    private const COMMAND_KEYS = [
        'command_uuid', 'actuator_key', 'command_key', 'target_state',
        'duration_ms', 'requested_at',
    ];

    private const DOSING_KEYS = [
        'request_uuid', 'nutrient_key', 'actuator_key', 'amount_ml', 'requested_at',
    ];

    private const ACTUATORS = [
        'flora_grow_pump', 'flora_micro_pump', 'flora_bloom_pump',
        'water_pump', 'led_lamp', 'fan',
    ];

    private const NUTRIENT_ACTUATORS = [
        'flora_grow' => 'flora_grow_pump',
        'flora_micro' => 'flora_micro_pump',
        'flora_bloom' => 'flora_bloom_pump',
    ];

    public static function commandTopic(string $siteKey, string $deviceKey): string
    {
        self::assertKey($siteKey, 'site_key');
        self::assertKey($deviceKey, 'device_key');

        return "hydrobox/v1/sites/{$siteKey}/devices/{$deviceKey}/commands";
    }

    public static function dosingTopic(string $siteKey, string $deviceKey): string
    {
        self::assertKey($siteKey, 'site_key');
        self::assertKey($deviceKey, 'device_key');

        return "hydrobox/v1/sites/{$siteKey}/devices/{$deviceKey}/dosing-requests";
    }

    public static function command(array $command, string $siteKey, string $deviceKey): array
    {
        $uuid = (string) ($command['command_uuid'] ?? '');
        $occurredAt = self::timestamp($command['requested_at'] ?? null);

        return [
            'schema' => 'hydrobox.command-request.v1',
            'message_id' => $uuid,
            'site_key' => $siteKey,
            'device_key' => $deviceKey,
            'source_key' => 'api',
            'occurred_at' => $occurredAt,
            'correlation_id' => $uuid,
            'causation_id' => null,
            'expires_at' => self::timestamp($command['expires_at'] ?? null),
            'payload' => [
                'command_uuid' => $uuid,
                'actuator_key' => $command['actuator_key'] ?? null,
                'command_key' => $command['command_key'] ?? null,
                'target_state' => $command['target_state'] ?? null,
                'duration_ms' => $command['duration_ms'] ?? null,
                'requested_at' => $occurredAt,
            ],
        ];
    }

    public static function dosing(array $request, string $siteKey, string $deviceKey): array
    {
        $uuid = (string) ($request['request_uuid'] ?? '');
        $occurredAt = self::timestamp($request['requested_at'] ?? null);

        return [
            'schema' => 'hydrobox.dosing-request.v1',
            'message_id' => $uuid,
            'site_key' => $siteKey,
            'device_key' => $deviceKey,
            'source_key' => 'api',
            'occurred_at' => $occurredAt,
            'correlation_id' => $uuid,
            'causation_id' => null,
            'expires_at' => self::timestamp($request['expires_at'] ?? null),
            'payload' => [
                'request_uuid' => $uuid,
                'nutrient_key' => $request['nutrient_key'] ?? null,
                'actuator_key' => $request['actuator_key'] ?? null,
                'amount_ml' => number_format((float) ($request['amount_ml'] ?? 0), 3, '.', ''),
                'requested_at' => $occurredAt,
            ],
        ];
    }

    public static function encode(array $envelope): string
    {
        try {
            $encoded = json_encode($envelope, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        } catch (JsonException $exception) {
            throw new MqttContractException('mqtt.payload_invalid', 'MQTT payload is not encodable.', $exception);
        }
        if (strlen($encoded) > self::MAX_BYTES) {
            throw new MqttContractException('mqtt.payload_invalid', 'MQTT payload exceeds 64 KiB.');
        }

        return $encoded;
    }

    public static function validate(string $topic, array $envelope, ?DateTimeInterface $now = null): void
    {
        self::assertKeys($envelope, self::ENVELOPE_KEYS);
        self::encode($envelope);
        self::assertUuid($envelope['message_id'] ?? null, 'message_id');
        self::assertUuid($envelope['correlation_id'] ?? null, 'correlation_id');
        if (($envelope['causation_id'] ?? null) !== null) {
            self::assertUuid($envelope['causation_id'], 'causation_id');
        }
        self::assertKey($envelope['site_key'] ?? null, 'site_key');
        self::assertKey($envelope['device_key'] ?? null, 'device_key');
        if (($envelope['source_key'] ?? null) !== 'api') {
            self::invalid('source_key must be api.');
        }

        $occurredAt = self::parseTimestamp($envelope['occurred_at'] ?? null);
        $expiresAt = self::parseTimestamp($envelope['expires_at'] ?? null);
        if ($expiresAt->lessThanOrEqualTo($occurredAt)) {
            self::invalid('expires_at must be after occurred_at.');
        }
        $clock = $now === null ? CarbonImmutable::now('UTC') : CarbonImmutable::instance($now)->utc();
        if ($expiresAt->lessThanOrEqualTo($clock)) {
            throw new MqttContractException('mqtt.message_expired', 'MQTT message is expired.');
        }

        $schema = $envelope['schema'] ?? null;
        if ($schema === 'hydrobox.command-request.v1') {
            $expectedTopic = self::commandTopic($envelope['site_key'], $envelope['device_key']);
            self::validateCommand($envelope, $occurredAt);
        } elseif ($schema === 'hydrobox.dosing-request.v1') {
            $expectedTopic = self::dosingTopic($envelope['site_key'], $envelope['device_key']);
            self::validateDosing($envelope, $occurredAt);
        } else {
            self::invalid('Unsupported MQTT schema.');
        }
        if (! hash_equals($expectedTopic, $topic)) {
            throw new MqttContractException('mqtt.topic_mismatch', 'MQTT topic does not match envelope identity.');
        }
    }

    private static function validateCommand(array $envelope, CarbonImmutable $occurredAt): void
    {
        $payload = $envelope['payload'] ?? null;
        if (! is_array($payload)) {
            self::invalid('Command payload must be an object.');
        }
        self::assertKeys($payload, self::COMMAND_KEYS);
        self::assertUuid($payload['command_uuid'] ?? null, 'command_uuid');
        self::assertIdentity($envelope, $payload['command_uuid']);
        self::assertActuator($payload['actuator_key'] ?? null);
        self::assertRequestedAt($payload['requested_at'] ?? null, $occurredAt);

        if (($payload['command_key'] ?? null) === 'set_state') {
            if (! in_array($payload['target_state'] ?? null, [0, 1], true) || ($payload['duration_ms'] ?? null) !== null) {
                self::invalid('Invalid set_state payload.');
            }
        } elseif (($payload['command_key'] ?? null) === 'run_for') {
            $duration = $payload['duration_ms'] ?? null;
            if (! is_int($duration) || $duration < 1 || $duration > 86_400_000 || ($payload['target_state'] ?? null) !== null) {
                self::invalid('Invalid run_for payload.');
            }
        } else {
            self::invalid('Unsupported command_key.');
        }
    }

    private static function validateDosing(array $envelope, CarbonImmutable $occurredAt): void
    {
        $payload = $envelope['payload'] ?? null;
        if (! is_array($payload)) {
            self::invalid('Dosing payload must be an object.');
        }
        self::assertKeys($payload, self::DOSING_KEYS);
        self::assertUuid($payload['request_uuid'] ?? null, 'request_uuid');
        self::assertIdentity($envelope, $payload['request_uuid']);
        self::assertRequestedAt($payload['requested_at'] ?? null, $occurredAt);
        $nutrient = $payload['nutrient_key'] ?? null;
        if (! is_string($nutrient) || ! isset(self::NUTRIENT_ACTUATORS[$nutrient])) {
            self::invalid('Invalid nutrient_key.');
        }
        if (($payload['actuator_key'] ?? null) !== self::NUTRIENT_ACTUATORS[$nutrient]) {
            self::invalid('Nutrient and actuator keys do not match.');
        }
        $amount = $payload['amount_ml'] ?? null;
        if (! is_string($amount) || preg_match('/^(?:0\.(?!000)\d{3}|[1-9]\d{0,6}\.\d{3})$/D', $amount) !== 1) {
            self::invalid('amount_ml must be a positive canonical decimal.');
        }
    }

    private static function assertIdentity(array $envelope, string $domainUuid): void
    {
        if (($envelope['message_id'] ?? null) !== $domainUuid || ($envelope['correlation_id'] ?? null) !== $domainUuid) {
            throw new MqttContractException('mqtt.identity_mismatch', 'MQTT message identities do not match.');
        }
    }

    private static function assertRequestedAt(mixed $value, CarbonImmutable $occurredAt): void
    {
        if (! self::parseTimestamp($value)->equalTo($occurredAt)) {
            self::invalid('requested_at must equal occurred_at.');
        }
    }

    private static function assertKeys(array $value, array $expected): void
    {
        $actual = array_keys($value);
        sort($actual);
        sort($expected);
        if ($actual !== $expected) {
            self::invalid('MQTT object fields do not match schema v1.');
        }
    }

    private static function assertUuid(mixed $value, string $field): void
    {
        if (! is_string($value) || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value) !== 1) {
            self::invalid("{$field} is not a canonical UUID.");
        }
    }

    private static function assertKey(mixed $value, string $field): void
    {
        if (! is_string($value) || preg_match('/^[a-z][a-z0-9_-]{2,63}$/D', $value) !== 1) {
            self::invalid("{$field} is invalid.");
        }
    }

    private static function assertActuator(mixed $value): void
    {
        if (! is_string($value) || ! in_array($value, self::ACTUATORS, true)) {
            self::invalid('Invalid actuator_key.');
        }
    }

    private static function parseTimestamp(mixed $value): CarbonImmutable
    {
        if (! is_string($value) || ! str_ends_with($value, 'Z')) {
            self::invalid('Timestamp must be RFC 3339 UTC Z.');
        }
        try {
            return CarbonImmutable::parse($value)->utc();
        } catch (\Throwable $exception) {
            throw new MqttContractException('mqtt.payload_invalid', 'Timestamp is invalid.', $exception);
        }
    }

    private static function timestamp(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::instance($value)->utc()->format('Y-m-d\TH:i:s.u\Z');
        }

        return self::parseTimestamp($value)->format('Y-m-d\TH:i:s.u\Z');
    }

    private static function invalid(string $message): never
    {
        throw new MqttContractException('mqtt.payload_invalid', $message);
    }
}
