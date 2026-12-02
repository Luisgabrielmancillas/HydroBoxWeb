<?php

namespace App\Support\SyncV1;

use DateTimeImmutable;
use DateTimeZone;
use JsonException;

final class SyncBatch
{
    public const MAX_EVENTS = 100;

    private const MAX_SEQUENCE = 9_223_372_036_854_775_807;

    private const BATCH_KEYS = ['batch_uuid', 'payload_version', 'device_key', 'events'];

    private const EVENT_KEYS = [
        'event_uuid', 'event_type', 'payload_version', 'source_key',
        'source_sequence', 'occurred_at', 'aggregate_type', 'aggregate_key',
        'correlation_uuid', 'causation_uuid', 'payload',
    ];

    private const EVENT_AGGREGATES = [
        'telemetry.measurement_captured' => 'measurement',
        'command.received' => 'command',
        'command.accepted' => 'command',
        'command.completed' => 'command',
        'command.failed' => 'command',
        'command.rejected' => 'command',
        'actuator.state_reported' => 'actuator',
        'dosing_request.received' => 'dosing_request',
        'nutrient.applied' => 'nutrient_application',
        'device.health_reported' => 'device',
    ];

    private const SENSOR_UNITS = [
        'air_humidity' => 'percent',
        'air_temperature' => 'degC',
        'orp' => 'mV',
        'ph' => 'pH',
        'water_level' => 'cm',
        'water_temperature' => 'degC',
    ];

    private const EVIDENCE_BASES = [
        'output_applied', 'feedback_verified', 'safe_state_applied',
    ];

    public static function validate(array $batch, ?string $expectedDeviceKey = null): void
    {
        self::validateEnvelope($batch, $expectedDeviceKey);
        $deviceKey = $batch['device_key'];
        $events = $batch['events'];

        $eventUuids = [];
        $sequences = [];
        $previousSequence = 0;
        foreach ($events as $event) {
            self::validateEvent($event, $deviceKey);
            $eventUuid = $event['event_uuid'];
            $sequence = $event['source_sequence'];
            if (isset($eventUuids[$eventUuid])) {
                self::invalid('Sync batch event_uuid values must be unique.');
            }
            if (isset($sequences[$sequence]) || $sequence <= $previousSequence) {
                throw new SyncContractException(
                    'sync.sequence_conflict',
                    'source_sequence must be unique and strictly increasing within a batch.',
                );
            }
            $eventUuids[$eventUuid] = true;
            $sequences[$sequence] = true;
            $previousSequence = $sequence;
        }
    }

    public static function validateEnvelope(
        array $batch,
        ?string $expectedDeviceKey = null,
    ): void {
        self::assertKeys($batch, self::BATCH_KEYS, 'sync batch');
        self::assertUuid($batch['batch_uuid'] ?? null, 'batch_uuid');
        if (($batch['payload_version'] ?? null) !== 1) {
            self::invalid('sync batch payload_version must be 1.');
        }
        $deviceKey = self::assertKey($batch['device_key'] ?? null, 'device_key');
        if ($expectedDeviceKey !== null && ! hash_equals($expectedDeviceKey, $deviceKey)) {
            throw new SyncContractException(
                'sync.identity_mismatch',
                'Sync batch device identity does not match.',
            );
        }

        $events = $batch['events'] ?? null;
        if (! is_array($events) || ! array_is_list($events)
            || count($events) < 1 || count($events) > self::MAX_EVENTS) {
            self::invalid('Sync batch events must contain between 1 and 100 items.');
        }

        $eventUuids = [];
        foreach ($events as $event) {
            if (! is_array($event) || array_is_list($event)) {
                self::invalid('Sync event must be an object.');
            }
            $eventUuid = self::assertUuid($event['event_uuid'] ?? null, 'event_uuid');
            if (isset($eventUuids[$eventUuid])) {
                self::invalid('Sync batch event_uuid values must be unique.');
            }
            $eventUuids[$eventUuid] = true;
        }

        if (! hash_equals(
            self::batchUuidFor($deviceKey, array_keys($eventUuids)),
            $batch['batch_uuid'],
        )) {
            self::invalid('batch_uuid does not match the ordered event identities.');
        }
    }

    public static function validateSingleEvent(array $event, string $deviceKey): void
    {
        self::validateEvent($event, $deviceKey);
    }

    public static function batchUuidFor(string $deviceKey, array $eventUuids): string
    {
        self::assertKey($deviceKey, 'device_key');
        if ($eventUuids === [] || ! array_is_list($eventUuids)) {
            self::invalid('Batch requires an ordered event UUID list.');
        }
        foreach ($eventUuids as $eventUuid) {
            self::assertUuid($eventUuid, 'event_uuid');
        }

        return self::uuid5(
            '6ba7b811-9dad-11d1-80b4-00c04fd430c8',
            "hydrobox-sync-batch-v1:{$deviceKey}:".implode(',', $eventUuids),
        );
    }

    public static function encode(array $batch): string
    {
        try {
            return json_encode(
                $batch,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION,
            );
        } catch (JsonException $exception) {
            throw new SyncContractException(
                'sync.payload_invalid',
                'Sync payload is not canonical JSON.',
                $exception,
            );
        }
    }

    public static function canonicalHash(array $value): string
    {
        return hash('sha256', self::canonicalJson($value));
    }

    public static function canonicalJson(array $value): string
    {
        try {
            return json_encode(
                self::canonicalize($value),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION,
            );
        } catch (JsonException $exception) {
            throw new SyncContractException(
                'sync.payload_invalid',
                'Sync payload is not canonical JSON.',
                $exception,
            );
        }
    }

    private static function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (array_is_list($value)) {
            return array_map(self::canonicalize(...), $value);
        }

        ksort($value, SORT_STRING);
        foreach ($value as $key => $item) {
            $value[$key] = self::canonicalize($item);
        }

        return $value;
    }

    private static function validateEvent(array $event, string $deviceKey): void
    {
        self::assertKeys($event, self::EVENT_KEYS, 'sync event');
        self::assertUuid($event['event_uuid'] ?? null, 'event_uuid');
        if (($event['payload_version'] ?? null) !== 1) {
            self::invalid('Sync event payload_version must be 1.');
        }
        if (($event['source_key'] ?? null) !== $deviceKey) {
            throw new SyncContractException(
                'sync.identity_mismatch',
                'Sync event source_key does not match device.',
            );
        }
        $sequence = $event['source_sequence'] ?? null;
        if (! is_int($sequence) || $sequence < 1 || $sequence > self::MAX_SEQUENCE) {
            self::invalid('source_sequence is outside the supported range.');
        }
        $occurredAt = self::timestamp($event['occurred_at'] ?? null);
        foreach (['correlation_uuid', 'causation_uuid'] as $field) {
            if (($event[$field] ?? null) !== null) {
                self::assertUuid($event[$field], $field);
            }
        }
        $aggregateKey = $event['aggregate_key'] ?? null;
        if (! is_string($aggregateKey) || strlen($aggregateKey) < 1
            || strlen($aggregateKey) > 100) {
            self::invalid('aggregate_key is invalid.');
        }
        $payload = $event['payload'] ?? null;
        if (! is_array($payload) || array_is_list($payload)) {
            self::invalid('Sync event payload must be an object.');
        }
        $eventType = $event['event_type'] ?? null;
        if (! is_string($eventType) || ! isset(self::EVENT_AGGREGATES[$eventType])) {
            throw new SyncContractException(
                'sync.unsupported_event',
                'Sync event_type is unsupported.',
            );
        }
        if (($event['aggregate_type'] ?? null) !== self::EVENT_AGGREGATES[$eventType]) {
            self::invalid('aggregate_type does not match event_type.');
        }
        if ($eventType === 'device.health_reported' && $aggregateKey !== $deviceKey) {
            throw new SyncContractException(
                'sync.identity_mismatch',
                'Device health aggregate_key does not match source device.',
            );
        }

        match ($eventType) {
            'telemetry.measurement_captured' => self::validateTelemetry($payload, $aggregateKey),
            'command.received' => self::validateCommandReceived($payload, $aggregateKey, $occurredAt),
            'command.accepted' => self::validateCommandStage($payload, $aggregateKey, false),
            'command.completed' => self::validateCommandStage($payload, $aggregateKey, true),
            'command.failed' => self::validateCommandFailed($payload, $aggregateKey),
            'command.rejected' => self::validateCommandRejected($event, $occurredAt),
            'actuator.state_reported' => self::validateReportedState($payload, $aggregateKey),
            'dosing_request.received' => self::validateDosingReceived($payload, $aggregateKey, $occurredAt),
            'nutrient.applied' => self::validateNutrientApplied($payload, $aggregateKey, $occurredAt),
            'device.health_reported' => self::validateHealth($payload, $occurredAt),
        };
    }

    private static function validateCommandRejected(array $event, string $occurredAt): void
    {
        $payload = $event['payload'];
        self::assertKeys($payload, [
            'command_uuid', 'actuator_key', 'authority_change_uuid', 'reason', 'rejected_at',
        ], 'command rejection');
        self::assertMatchingUuid($payload, $event['aggregate_key'], 'command_uuid');
        self::assertUuid($payload['authority_change_uuid'] ?? null, 'authority_change_uuid');
        if (! in_array($payload['actuator_key'] ?? null, ['water_pump', 'led_lamp', 'fan'], true)
            || ! in_array($payload['reason'] ?? null, ['authority_conflict', 'message_expired'], true)
            || $event['correlation_uuid'] !== $payload['command_uuid']
            || $event['causation_uuid'] !== null) {
            self::invalid('Command rejection identity or reason is invalid.');
        }
        self::assertSameTimestamp($payload['rejected_at'] ?? null, $occurredAt, 'rejected_at');
    }

    private static function validateTelemetry(array $payload, string $aggregateKey): void
    {
        self::assertKeys($payload, [
            'measurement_uuid', 'boot_id', 'edge_session', 'batch_seq',
            'batch_status', 'readings',
        ], 'telemetry payload');
        $measurementUuid = self::assertUuid(
            $payload['measurement_uuid'] ?? null,
            'measurement_uuid',
        );
        if ($aggregateKey !== $measurementUuid) {
            self::invalid('Measurement aggregate_key does not match measurement_uuid.');
        }
        self::assertBootId($payload['boot_id'] ?? null);
        self::assertUuid($payload['edge_session'] ?? null, 'edge_session');
        self::assertUint32($payload['batch_seq'] ?? null, 'batch_seq');
        if (! in_array($payload['batch_status'] ?? null, ['complete', 'partial'], true)) {
            self::invalid('Telemetry batch_status is invalid.');
        }
        $readings = $payload['readings'] ?? null;
        if (! is_array($readings) || ! array_is_list($readings)
            || count($readings) < 1 || count($readings) > count(self::SENSOR_UNITS)) {
            self::invalid('Telemetry readings count is invalid.');
        }
        $seen = [];
        foreach ($readings as $reading) {
            $sensorKey = self::validateReading($reading);
            if (isset($seen[$sensorKey])) {
                self::invalid('Telemetry sensor_key values must be unique.');
            }
            $seen[$sensorKey] = true;
        }
        if ($payload['batch_status'] === 'complete') {
            $actual = array_keys($seen);
            $expected = array_keys(self::SENSOR_UNITS);
            sort($actual);
            sort($expected);
            if ($actual !== $expected) {
                self::invalid('Complete telemetry requires all canonical sensors.');
            }
        }
    }

    private static function validateReading(mixed $reading): string
    {
        if (! is_array($reading) || array_is_list($reading)) {
            self::invalid('Telemetry reading must be an object.');
        }
        $status = $reading['status'] ?? null;
        $expected = $status === 'ok'
            ? ['sensor_key', 'unit', 'status', 'uptime_ms', 'value']
            : ['sensor_key', 'unit', 'status', 'uptime_ms', 'error_code'];
        self::assertKeys($reading, $expected, 'telemetry reading');
        $sensorKey = $reading['sensor_key'] ?? null;
        if (! is_string($sensorKey) || ! isset(self::SENSOR_UNITS[$sensorKey])
            || self::SENSOR_UNITS[$sensorKey] !== ($reading['unit'] ?? null)) {
            self::invalid('Telemetry sensor_key and unit do not match.');
        }
        self::assertUint32($reading['uptime_ms'] ?? null, 'uptime_ms');
        if ($status === 'ok') {
            $value = $reading['value'] ?? null;
            if ((! is_int($value) && ! is_float($value)) || ! is_finite((float) $value)) {
                self::invalid('OK telemetry requires a finite value.');
            }
        } elseif (! in_array($status, ['missing', 'error'], true)
            || ! is_string($reading['error_code'] ?? null)
            || $reading['error_code'] === '') {
            self::invalid('Missing/error telemetry requires error_code and no value.');
        }

        return $sensorKey;
    }

    private static function validateCommandReceived(
        array $payload,
        string $aggregateKey,
        string $occurredAt,
    ): void {
        self::assertKeys(
            $payload,
            ['command_uuid', 'transport', 'received_at'],
            'command receipt',
        );
        self::assertMatchingUuid($payload, $aggregateKey, 'command_uuid');
        self::assertTransport($payload['transport'] ?? null);
        self::assertSameTimestamp($payload['received_at'] ?? null, $occurredAt, 'received_at');
    }

    private static function validateCommandStage(
        array $payload,
        string $aggregateKey,
        bool $completed,
    ): void {
        $required = ['command_uuid', 'boot_id', 'edge_session', 'uptime_ms'];
        $actual = array_keys($payload);
        sort($actual);
        $withoutBasis = $required;
        sort($withoutBasis);
        $withBasis = [...$required, 'basis'];
        sort($withBasis);
        if ($actual !== $withoutBasis && $actual !== $withBasis) {
            self::invalid('Command evidence fields do not match schema v1.');
        }
        self::assertMatchingUuid($payload, $aggregateKey, 'command_uuid');
        self::assertBootId($payload['boot_id'] ?? null);
        self::assertUuid($payload['edge_session'] ?? null, 'edge_session');
        self::assertUint32($payload['uptime_ms'] ?? null, 'uptime_ms');
        $basis = $payload['basis'] ?? null;
        if (($completed && ! in_array($basis, self::EVIDENCE_BASES, true))
            || (! $completed && $basis !== null
                && ! in_array($basis, self::EVIDENCE_BASES, true))) {
            self::invalid('Command evidence basis is invalid.');
        }
    }

    private static function validateCommandFailed(array $payload, string $aggregateKey): void
    {
        self::assertKeys(
            $payload,
            ['command_uuid', 'outcome', 'code', 'uptime_ms'],
            'command failure',
        );
        self::assertMatchingUuid($payload, $aggregateKey, 'command_uuid');
        if (! in_array($payload['outcome'] ?? null, ['failed', 'expired'], true)) {
            self::invalid('Command failure outcome is invalid.');
        }
        if (! is_string($payload['code'] ?? null)
            || preg_match('/^[A-Z][A-Z0-9_]{1,63}$/D', $payload['code']) !== 1) {
            self::invalid('Command failure code is invalid.');
        }
        self::assertUint32($payload['uptime_ms'] ?? null, 'uptime_ms');
    }

    private static function validateReportedState(array $payload, string $aggregateKey): void
    {
        $required = ['actuator_key', 'state', 'basis', 'boot_id', 'edge_session', 'uptime_ms'];
        $actual = array_keys($payload);
        sort($actual);
        $withoutCommand = $required;
        sort($withoutCommand);
        $withCommand = [...$required, 'command_uuid'];
        sort($withCommand);
        if ($actual !== $withoutCommand && $actual !== $withCommand) {
            self::invalid('Reported state fields do not match schema v1.');
        }
        $actuatorKey = self::assertKey($payload['actuator_key'] ?? null, 'actuator_key');
        if ($aggregateKey !== $actuatorKey) {
            self::invalid('Actuator aggregate_key does not match actuator_key.');
        }
        if (! in_array($payload['state'] ?? null, [0, 1], true)
            || ! in_array($payload['basis'] ?? null, self::EVIDENCE_BASES, true)) {
            self::invalid('Reported state or basis is invalid.');
        }
        self::assertBootId($payload['boot_id'] ?? null);
        self::assertUuid($payload['edge_session'] ?? null, 'edge_session');
        self::assertUint32($payload['uptime_ms'] ?? null, 'uptime_ms');
        if (isset($payload['command_uuid'])) {
            self::assertUuid($payload['command_uuid'], 'command_uuid');
        }
    }

    private static function validateDosingReceived(
        array $payload,
        string $aggregateKey,
        string $occurredAt,
    ): void {
        self::assertKeys(
            $payload,
            ['request_uuid', 'transport', 'received_at'],
            'dosing receipt',
        );
        self::assertMatchingUuid($payload, $aggregateKey, 'request_uuid');
        self::assertTransport($payload['transport'] ?? null);
        self::assertSameTimestamp($payload['received_at'] ?? null, $occurredAt, 'received_at');
    }

    private static function validateNutrientApplied(
        array $payload,
        string $aggregateKey,
        string $occurredAt,
    ): void {
        self::assertKeys($payload, [
            'application_uuid', 'request_uuid', 'command_uuid', 'nutrient_key',
            'actuator_key', 'amount_ml', 'evidence_basis', 'applied_at',
        ], 'nutrient application');
        self::assertMatchingUuid($payload, $aggregateKey, 'application_uuid');
        self::assertUuid($payload['request_uuid'] ?? null, 'request_uuid');
        self::assertUuid($payload['command_uuid'] ?? null, 'command_uuid');
        self::assertKey($payload['nutrient_key'] ?? null, 'nutrient_key');
        self::assertKey($payload['actuator_key'] ?? null, 'actuator_key');
        if (! is_string($payload['amount_ml'] ?? null)
            || preg_match('/^(?:0\.(?!000)\d{3}|[1-9]\d{0,6}\.\d{3})$/D', $payload['amount_ml']) !== 1) {
            self::invalid('amount_ml must be a positive canonical decimal.');
        }
        if (! in_array(
            $payload['evidence_basis'] ?? null,
            ['output_applied', 'feedback_verified'],
            true,
        )) {
            self::invalid('Nutrient evidence_basis is invalid.');
        }
        self::assertSameTimestamp($payload['applied_at'] ?? null, $occurredAt, 'applied_at');
    }

    private static function validateHealth(array $payload, string $occurredAt): void
    {
        self::assertKeys($payload, ['status', 'observed_at', 'components'], 'health payload');
        if (! in_array($payload['status'] ?? null, [
            'starting', 'ready', 'degraded_remote', 'degraded_hardware',
            'degraded_storage', 'stopping',
        ], true)) {
            self::invalid('Runtime health status is invalid.');
        }
        self::assertSameTimestamp($payload['observed_at'] ?? null, $occurredAt, 'observed_at');
        $components = $payload['components'] ?? null;
        if (! is_array($components) || ! array_is_list($components)
            || count($components) < 1 || count($components) > 16) {
            self::invalid('Health components count is invalid.');
        }
        $seen = [];
        foreach ($components as $component) {
            if (! is_array($component) || array_is_list($component)) {
                self::invalid('Health component must be an object.');
            }
            self::assertKeys(
                $component,
                ['component_key', 'state', 'detail_code', 'updated_at'],
                'health component',
            );
            $key = self::assertKey($component['component_key'] ?? null, 'component_key');
            if (isset($seen[$key])) {
                self::invalid('Health component_key values must be unique.');
            }
            $seen[$key] = true;
            if (! in_array($component['state'] ?? null, [
                'starting', 'online', 'offline', 'degraded', 'failed', 'stopped',
            ], true)) {
                self::invalid('Health component state is invalid.');
            }
            if (! is_string($component['detail_code'] ?? null)
                || preg_match('/^[A-Z][A-Z0-9_.-]{1,95}$/D', $component['detail_code']) !== 1) {
                self::invalid('Health detail_code is invalid.');
            }
            self::timestamp($component['updated_at'] ?? null);
        }
    }

    private static function assertKeys(array $value, array $expected, string $label): void
    {
        $actual = array_keys($value);
        sort($actual);
        sort($expected);
        if ($actual !== $expected) {
            self::invalid("{$label} fields do not match schema v1.");
        }
    }

    private static function assertMatchingUuid(
        array $payload,
        string $aggregateKey,
        string $field,
    ): void {
        $value = self::assertUuid($payload[$field] ?? null, $field);
        if ($aggregateKey !== $value) {
            self::invalid("{$field} does not match aggregate_key.");
        }
    }

    private static function assertUuid(mixed $value, string $field): string
    {
        if (! is_string($value)
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value) !== 1) {
            self::invalid("{$field} is not a canonical UUID.");
        }

        return $value;
    }

    private static function assertKey(mixed $value, string $field): string
    {
        if (! is_string($value)
            || preg_match('/^[a-z][a-z0-9_-]{2,63}$/D', $value) !== 1) {
            self::invalid("{$field} is invalid.");
        }

        return $value;
    }

    private static function assertBootId(mixed $value): void
    {
        if (! is_string($value) || preg_match('/^[0-9a-f]{16}$/D', $value) !== 1) {
            self::invalid('boot_id is invalid.');
        }
    }

    private static function assertUint32(mixed $value, string $field): void
    {
        if (! is_int($value) || $value < 0 || $value > 4_294_967_295) {
            self::invalid("{$field} is invalid.");
        }
    }

    private static function assertTransport(mixed $value): void
    {
        if (! in_array($value, ['mqtt', 'https'], true)) {
            self::invalid('Receipt transport is invalid.');
        }
    }

    private static function assertSameTimestamp(
        mixed $value,
        string $expected,
        string $field,
    ): void {
        if (self::timestamp($value) !== $expected) {
            self::invalid("{$field} must equal occurred_at.");
        }
    }

    private static function timestamp(mixed $value): string
    {
        if (! is_string($value)
            || preg_match(
                '/^(\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2})(?:\.(\d{1,6}))?Z$/D',
                $value,
                $parts,
            ) !== 1) {
            self::invalid('Timestamp must be RFC 3339 UTC Z.');
        }
        $normalized = $parts[1].'.'.str_pad($parts[2] ?? '', 6, '0').'Z';
        $parsed = DateTimeImmutable::createFromFormat(
            '!Y-m-d\TH:i:s.u\Z',
            $normalized,
            new DateTimeZone('UTC'),
        );
        $errors = DateTimeImmutable::getLastErrors();
        if ($parsed === false || ($errors !== false
            && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            self::invalid('Timestamp is invalid.');
        }

        return $parsed->format('Y-m-d\TH:i:s.u\Z');
    }

    private static function uuid5(string $namespace, string $name): string
    {
        $namespaceBytes = hex2bin(str_replace('-', '', $namespace));
        if ($namespaceBytes === false) {
            self::invalid('UUID namespace is invalid.');
        }
        $bytes = substr(hash('sha1', $namespaceBytes.$name, true), 0, 16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x50);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);
        $hex = bin2hex($bytes);

        return substr($hex, 0, 8).'-'.substr($hex, 8, 4).'-'.substr($hex, 12, 4)
            .'-'.substr($hex, 16, 4).'-'.substr($hex, 20, 12);
    }

    private static function invalid(string $message): never
    {
        throw new SyncContractException('sync.payload_invalid', $message);
    }
}
