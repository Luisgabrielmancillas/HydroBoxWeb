<?php

namespace App\Support\SyncV2;

use App\Support\SyncV1\AutomationRegistration;
use App\Support\SyncV1\SyncBatch;
use App\Support\SyncV1\SyncContractException;
use DateTimeImmutable;
use DateTimeZone;
use Ramsey\Uuid\Uuid;

/** Logical omission facts only: no receiver, storage, grants or physical ACK. */
final class AutomationOmission
{
    public const EVENT_TYPE = 'automation.occurrence_omitted';

    private const FIELDS = ['execution_uuid', 'rule_uuid', 'rule_version', 'definition_hash', 'scheduled_for',
        'actuator_key', 'target_state', 'snapshot_revision', 'winner_execution_uuid', 'winner_command_uuid',
        'authority_change_uuid', 'reason', 'decided_at'];

    public static function idempotencyKey(string $executionUuid): string
    {
        self::uuid($executionUuid);
        if ($executionUuid[14] !== '5') {
            self::invalid();
        }

        return 'automation-omission:'.$executionUuid;
    }

    public static function validate(mixed $value): void
    {
        if (! is_array($value) || array_is_list($value)) {
            self::invalid();
        }
        $actual = array_keys($value);
        $expected = self::FIELDS;
        sort($actual);
        sort($expected);
        if ($actual !== $expected) {
            self::invalid();
        }
        foreach (['execution_uuid', 'rule_uuid', 'winner_execution_uuid', 'winner_command_uuid', 'authority_change_uuid'] as $field) {
            self::uuid($value[$field]);
        }
        if (! is_int($value['rule_version']) || $value['rule_version'] < 1 || $value['rule_version'] > 4294967295
            || ! is_int($value['target_state']) || ! in_array($value['target_state'], [0, 1], true)
            || ! in_array($value['actuator_key'], ['fan', 'led_lamp', 'water_pump'], true)
            || ! in_array($value['reason'], ['simultaneous_off', 'redundant_state'], true)) {
            self::invalid();
        }
        foreach (['definition_hash', 'snapshot_revision'] as $field) {
            if (! is_string($value[$field]) || preg_match('/^[0-9a-f]{64}$/D', $value[$field]) !== 1) {
                self::invalid();
            }
        }
        self::utc($value['scheduled_for']);
        self::utc($value['decided_at']);
        $execution = Uuid::uuid5(Uuid::NAMESPACE_URL, 'hydrobox:automation-occurrence:v1:'.$value['rule_uuid'].':'.$value['scheduled_for'])->toString();
        if ($value['decided_at'] < $value['scheduled_for'] || $value['execution_uuid'] !== $execution
            || $value['winner_execution_uuid'][14] !== '5'
            || $value['winner_command_uuid'] !== AutomationRegistration::commandId($value['winner_execution_uuid'])
            || in_array($value['execution_uuid'], [$value['winner_execution_uuid'], $value['winner_command_uuid']], true)
            || ($value['reason'] === 'simultaneous_off' && $value['target_state'] !== 1)) {
            self::invalid();
        }
    }

    public static function omissionHash(mixed $value): string
    {
        self::validate($value);

        return SyncBatch::canonicalHash($value);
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
        throw new SyncContractException('sync.automation_omission_invalid', 'Invalid logical calendar omission.');
    }
}
