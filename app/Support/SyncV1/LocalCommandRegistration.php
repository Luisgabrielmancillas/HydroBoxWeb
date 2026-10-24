<?php

namespace App\Support\SyncV1;

use DateTimeImmutable;
use DateTimeZone;

/** Pure contract only: this class does not persist, project or dispatch anything. */
final class LocalCommandRegistration
{
    public const SCHEMA = 'hydrobox.local-command-registration.v1';

    public static function validate(mixed $value, ?string $expectedDeviceKey = null): void
    {
        self::fields($value, ['schema', 'device_key', 'command_uuid', 'actuator_key',
            'command_key', 'target_state', 'admitted_at', 'ttl_ms', 'physical_session', 'actor']);
        if ($value['schema'] !== self::SCHEMA) {
            self::invalid();
        }
        self::pattern($value['device_key'], '/^[a-z][a-z0-9_-]{2,63}$/D');
        if ($expectedDeviceKey !== null && $value['device_key'] !== $expectedDeviceKey) {
            throw new SyncContractException('sync.identity_mismatch', 'Local device identity mismatch.');
        }
        self::uuid($value['command_uuid']);
        if (! in_array($value['actuator_key'], ['water_pump', 'led_lamp', 'fan'], true)
            || $value['command_key'] !== 'set_state') {
            self::invalid();
        }
        self::integer($value['target_state'], 0, 1);
        self::integer($value['ttl_ms'], 100, 60_000);
        self::utc($value['admitted_at']);
        $session = $value['physical_session'];
        self::fields($session, ['boot_id', 'edge_session', 'uptime_ms']);
        self::pattern($session['boot_id'], '/^[0-9a-f]{16}$/D');
        self::uuid($session['edge_session']);
        self::integer($session['uptime_ms'], 0, 4_294_967_295);
        $actor = $value['actor'];
        if (! is_array($actor)) {
            self::invalid();
        }
        if (($actor['kind'] ?? null) === 'local_recovery') {
            self::fields($actor, ['kind', 'principal_uuid', 'generation']);
            self::uuid($actor['principal_uuid']);
            self::uuid($actor['generation']);
        } elseif (($actor['kind'] ?? null) === 'smart_rule') {
            self::fields($actor, ['kind', 'rule_uuid', 'rule_version', 'evidence_key']);
            self::uuid($actor['rule_uuid']);
            self::integer($actor['rule_version'], 1, 4_294_967_295);
            self::pattern($actor['evidence_key'], '/^[A-Za-z0-9_.:-]{1,160}$/D');
        } else {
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
        self::utc($receipt['registered_at']);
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
        self::pattern($value, '/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}\.[0-9]{3}Z$/D');
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s.v\Z', $value, new DateTimeZone('UTC'));
        if ($date === false || str_starts_with($value, '0000-')
            || $date->format('Y-m-d\TH:i:s.v\Z') !== $value) {
            self::invalid();
        }
    }

    private static function invalid(): never
    {
        throw new SyncContractException('sync.local_command_invalid', 'Invalid local command contract.');
    }
}
