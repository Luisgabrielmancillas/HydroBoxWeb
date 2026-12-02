<?php

namespace App\Support\SyncV1;

use DateTimeImmutable;
use DateTimeZone;
use Ramsey\Uuid\Uuid;

/** Calendar intent facts only. No storage, grants, HTTP or physical execution. */
final class AutomationRegistration
{
    public const SCHEMA = 'hydrobox.local-command-registration.v2';

    public const TIMED_SCHEMA = 'hydrobox.local-command-registration.v3';

    public static function commandId(string $executionUuid): string
    {
        self::uuid($executionUuid);

        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'hydrobox:automation-command:v1:'.$executionUuid)->toString();
    }

    public static function validate(mixed $value, ?string $expectedDeviceKey = null): void
    {
        self::validateFact($value, $expectedDeviceKey, false);
    }

    public static function validateTimed(mixed $value, ?string $expectedDeviceKey = null): void
    {
        self::validateFact($value, $expectedDeviceKey, true);
    }

    private static function validateFact(mixed $value, ?string $expectedDeviceKey, bool $timed): void
    {
        self::fields($value, ['schema', 'device_key', 'command_uuid', 'actuator_key',
            'command_key', $timed ? 'duration_ms' : 'target_state', 'admitted_at', 'ttl_ms', 'physical_session', 'actor',
            'authority_change_uuid']);
        if ($value['schema'] !== ($timed ? self::TIMED_SCHEMA : self::SCHEMA)) {
            self::invalid();
        }
        self::pattern($value['device_key'], '/^[a-z][a-z0-9_-]{2,63}$/D');
        if ($expectedDeviceKey !== null && $value['device_key'] !== $expectedDeviceKey) {
            throw new SyncContractException('sync.identity_mismatch', 'Local device identity mismatch.');
        }
        self::uuid($value['command_uuid']);
        self::uuid($value['authority_change_uuid']);
        if (! in_array($value['actuator_key'], ['water_pump', 'led_lamp', 'fan'], true)
            || $value['command_key'] !== ($timed ? 'run_for' : 'set_state')) {
            self::invalid();
        }
        if ($timed) {
            self::integer($value['duration_ms'], 1000, 86400000);
            if ($value['duration_ms'] % 1000 !== 0) {
                self::invalid();
            }
        } else {
            self::integer($value['target_state'], 0, 1);
        }
        self::integer($value['ttl_ms'], 100, 60000);
        self::utc($value['admitted_at']);
        $admitted = new DateTimeImmutable($value['admitted_at']);
        if ($admitted->modify('+'.$value['ttl_ms'].' milliseconds')->format('Y') > 9999) {
            self::invalid();
        }
        $session = $value['physical_session'];
        self::fields($session, ['boot_id', 'edge_session', 'uptime_ms']);
        self::pattern($session['boot_id'], '/^[0-9a-f]{16}$/D');
        self::uuid($session['edge_session']);
        self::integer($session['uptime_ms'], 0, 4294967295);
        $actor = $value['actor'];
        self::fields($actor, ['kind', 'rule_uuid', 'rule_version', 'execution_uuid', 'scheduled_for', 'definition_hash']);
        if ($actor['kind'] !== 'automation') {
            self::invalid();
        }
        self::uuid($actor['rule_uuid']);
        self::integer($actor['rule_version'], 1, 4294967295);
        self::pattern($actor['definition_hash'], '/^[0-9a-f]{64}$/D');
        self::utc($actor['scheduled_for']);
        $expected = Uuid::uuid5(Uuid::NAMESPACE_URL,
            'hydrobox:automation-occurrence:v1:'.$actor['rule_uuid'].':'.$actor['scheduled_for'])->toString();
        if ($actor['execution_uuid'] !== $expected || $value['command_uuid'] !== self::commandId($expected)
            || new DateTimeImmutable($actor['scheduled_for']) > $admitted) {
            self::invalid();
        }
    }

    public static function intentHash(mixed $registration): string
    {
        self::validate($registration);

        return SyncBatch::canonicalHash($registration);
    }

    public static function validateReceipt(mixed $receipt, array $registration): void
    {
        $hash = self::intentHash($registration);
        self::fields($receipt, ['command_uuid', 'status', 'intent_hash', 'registered_at']);
        if ($receipt['command_uuid'] !== $registration['command_uuid']
            || ! in_array($receipt['status'], ['registered', 'duplicate'], true)
            || $receipt['intent_hash'] !== $hash) {
            self::invalid();
        }
        // Receipts keep the existing millisecond precision, not the fact clock.
        self::pattern($receipt['registered_at'], '/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}\.[0-9]{3}Z$/D');
        self::utc(substr($receipt['registered_at'], 0, -1).'000Z');
    }

    public static function timedIntentHash(mixed $registration): string
    {
        self::validateTimed($registration);

        return SyncBatch::canonicalHash($registration);
    }

    public static function validateTimedReceipt(mixed $receipt, array $registration): void
    {
        $hash = self::timedIntentHash($registration);
        self::fields($receipt, ['command_uuid', 'status', 'intent_hash', 'registered_at']);
        if ($receipt['command_uuid'] !== $registration['command_uuid']
            || ! in_array($receipt['status'], ['registered', 'duplicate'], true)
            || $receipt['intent_hash'] !== $hash) {
            self::invalid();
        }
        self::pattern($receipt['registered_at'], '/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}\.[0-9]{3}Z$/D');
        self::utc(substr($receipt['registered_at'], 0, -1).'000Z');
    }

    private static function fields(mixed $value, array $fields): void
    {
        if (! is_array($value) || array_is_list($value)) {
            self::invalid();
        }
        $actual = array_keys($value);
        sort($actual);
        sort($fields);
        if ($actual !== $fields) {
            self::invalid();
        }
    }

    private static function integer(mixed $value, int $minimum, int $maximum): void
    {
        if (! is_int($value) || $value < $minimum || $value > $maximum) {
            self::invalid();
        }
    }

    private static function uuid(mixed $value): void
    {
        self::pattern($value, '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D');
    }

    private static function pattern(mixed $value, string $pattern): void
    {
        if (! is_string($value) || preg_match($pattern, $value) !== 1) {
            self::invalid();
        }
    }

    private static function utc(mixed $value): void
    {
        self::pattern($value, '/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}\.[0-9]{6}Z$/D');
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s.u\Z', $value, new DateTimeZone('UTC'));
        if ($date === false || str_starts_with($value, '0000-')
            || $date->format('Y-m-d\TH:i:s.u\Z') !== $value) {
            self::invalid();
        }
    }

    private static function invalid(): never
    {
        throw new SyncContractException('sync.local_command_invalid', 'Invalid calendar intent fact.');
    }
}
