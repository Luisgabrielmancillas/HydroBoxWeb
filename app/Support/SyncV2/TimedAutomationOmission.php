<?php

namespace App\Support\SyncV2;

use App\Support\SyncV1\AutomationRegistration;
use App\Support\SyncV1\SyncBatch;
use App\Support\SyncV1\SyncContractException;
use DateTimeImmutable;
use DateTimeZone;
use Ramsey\Uuid\Uuid;

/** Pure payload-v2 preparation. No receiver, Sync activation or physical dispatch. */
final class TimedAutomationOmission
{
    public const PAYLOAD_VERSION = 2;

    private const COMMON = ['execution_uuid', 'rule_uuid', 'rule_version', 'definition_hash', 'scheduled_for',
        'actuator_key', 'duration_seconds', 'snapshot_revision', 'reason', 'decided_at'];

    private const WINNER = ['winner_execution_uuid', 'winner_command_uuid', 'authority_change_uuid'];

    private const WITNESS = ['execution_uuid', 'rule_uuid', 'rule_version', 'definition_hash', 'snapshot_revision', 'duration_seconds'];

    public static function idempotencyKey(string $executionUuid): string
    {
        return AutomationOmission::idempotencyKey($executionUuid);
    }

    public static function validate(mixed $value): void
    {
        if (! is_array($value) || ! is_string($value['reason'] ?? null)) {
            self::invalid();
        }
        $conflict = $value['reason'] === 'duration_conflict';
        if (! $conflict && ! in_array($value['reason'], ['simultaneous_off', 'redundant_duration'], true)) {
            self::invalid();
        }
        self::fields($value, [...self::COMMON, ...($conflict ? ['witness'] : self::WINNER)]);
        self::utc($value['scheduled_for']);
        self::utc($value['decided_at']);
        if ($value['decided_at'] < $value['scheduled_for']
            || ! in_array($value['actuator_key'], ['fan', 'led_lamp', 'water_pump'], true)) {
            self::invalid();
        }
        self::snapshot($value, $value['scheduled_for']);
        if ($conflict) {
            self::fields($value['witness'], self::WITNESS);
            self::snapshot($value['witness'], $value['scheduled_for']);
            if ($value['witness']['execution_uuid'] === $value['execution_uuid']
                || $value['witness']['duration_seconds'] === $value['duration_seconds']
                || $value['witness']['snapshot_revision'] !== $value['snapshot_revision']) {
                self::invalid();
            }
        } else {
            foreach (self::WINNER as $field) {
                self::uuid($value[$field]);
            }
            if ($value['winner_execution_uuid'][14] !== '5'
                || $value['winner_execution_uuid'] === $value['execution_uuid']
                || $value['winner_command_uuid'] !== AutomationRegistration::commandId($value['winner_execution_uuid'])) {
                self::invalid();
            }
        }
    }

    public static function omissionHash(mixed $value): string
    {
        self::validate($value);

        return SyncBatch::canonicalHash($value);
    }

    private static function fields(mixed $value, array $expected): void
    {
        if (! is_array($value) || array_is_list($value)) {
            self::invalid();
        }
        $actual = array_keys($value);
        sort($actual);
        sort($expected);
        if ($actual !== $expected) {
            self::invalid();
        }
    }

    private static function snapshot(array $value, string $scheduledFor): void
    {
        self::uuid($value['rule_uuid']);
        self::uuid($value['execution_uuid']);
        foreach (['rule_version', 'duration_seconds'] as $field) {
            if (! is_int($value[$field]) || $value[$field] < 1 || $value[$field] > 4294967295) {
                self::invalid();
            }
        }
        foreach (['definition_hash', 'snapshot_revision'] as $field) {
            if (! is_string($value[$field]) || preg_match('/^[0-9a-f]{64}$/D', $value[$field]) !== 1) {
                self::invalid();
            }
        }
        if ($value['execution_uuid'] !== Uuid::uuid5(Uuid::NAMESPACE_URL,
            'hydrobox:automation-occurrence:v1:'.$value['rule_uuid'].':'.$scheduledFor)->toString()) {
            self::invalid();
        }
    }

    private static function uuid(mixed $value): void
    {
        if (! is_string($value) || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value) !== 1) {
            self::invalid();
        }
    }

    private static function utc(mixed $value): void
    {
        if (! is_string($value) || preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}\.[0-9]{6}Z$/D', $value) !== 1) {
            self::invalid();
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s.u\Z', $value, new DateTimeZone('UTC'));
        $errors = DateTimeImmutable::getLastErrors();
        if (! $date || ($errors !== false && ($errors['warning_count'] || $errors['error_count']))
            || $date->format('Y-m-d\TH:i:s.u\Z') !== $value || $date->format('Y') === '0000') {
            self::invalid();
        }
    }

    private static function invalid(): never
    {
        throw new SyncContractException('sync.automation_omission_invalid', 'Invalid timed calendar omission.');
    }
}
