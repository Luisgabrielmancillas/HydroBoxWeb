<?php

namespace App\Support\SyncV2;

use App\Support\SyncV1\SyncBatch;
use App\Support\SyncV1\SyncContractException;
use DateTimeImmutable;
use DateTimeZone;
use Ramsey\Uuid\Uuid;

/** Closed logical history; it never creates a command or grants physical access. */
final class PolicyAutomationOmission
{
    public const REASONS = ['misfire', 'local_priority', 'external_hold', 'authority_changed'];

    private const ACTUATORS = ['fan', 'water_pump', 'led_lamp', 'flora_grow_pump', 'flora_bloom_pump', 'flora_micro_pump'];

    private const NUTRIENTS = ['flora_grow' => 'flora_grow_pump', 'flora_bloom' => 'flora_bloom_pump', 'flora_micro' => 'flora_micro_pump'];

    public static function supports(mixed $reason): bool
    {
        return is_string($reason) && in_array($reason, self::REASONS, true);
    }

    public static function validate(mixed $value): void
    {
        self::fields($value, ['execution_uuid', 'rule_uuid', 'rule_version', 'definition_hash',
            'snapshot_revision', 'scheduled_for', 'action', 'reason', 'decided_at', 'proof']);
        if (! self::supports($value['reason'])) {
            self::invalid();
        }
        $due = self::utc($value['scheduled_for']);
        $decided = self::utc($value['decided_at']);
        self::uuid($value['rule_uuid']);
        $identity = Uuid::uuid5(Uuid::NAMESPACE_URL,
            'hydrobox:automation-occurrence:v1:'.$value['rule_uuid'].':'.$value['scheduled_for'])->toString();
        if ($identity !== $value['execution_uuid'] || $decided < $due) {
            self::invalid();
        }
        self::integer($value['rule_version'], 1, 4294967295);
        foreach (['definition_hash', 'snapshot_revision'] as $key) {
            if (! is_string($value[$key]) || preg_match('/^[0-9a-f]{64}$/D', $value[$key]) !== 1) {
                self::invalid();
            }
        }
        $action = $value['action'];
        if (! is_array($action) || ! is_string($action['actuator_key'] ?? null)
            || ! in_array($action['actuator_key'], self::ACTUATORS, true)) {
            self::invalid();
        }
        if (($action['action_key'] ?? null) === 'set_state') {
            self::fields($action, ['action_key', 'actuator_key', 'target_state']);
            self::integer($action['target_state'], 0, 1);
        } elseif (($action['action_key'] ?? null) === 'run_for') {
            self::fields($action, ['action_key', 'actuator_key', 'duration_seconds']);
            self::integer($action['duration_seconds'], 1, 4294967295);
        } elseif (($action['action_key'] ?? null) === 'nutrient_dose') {
            self::fields($action, ['action_key', 'actuator_key', 'nutrient_key', 'amount_ml']);
            if (! is_string($action['nutrient_key']) || (self::NUTRIENTS[$action['nutrient_key']] ?? null) !== $action['actuator_key']
                || ! is_string($action['amount_ml']) || preg_match('/^(?:0|[1-9][0-9]{0,6})\.[0-9]{3}$/D', $action['amount_ml']) !== 1
                || $action['amount_ml'] === '0.000') {
                self::invalid();
            }
        } else {
            self::invalid();
        }
        $proof = $value['proof'];
        if (! is_array($proof) || ($proof['kind'] ?? null) !== $value['reason']) {
            self::invalid();
        }
        if ($value['reason'] === 'misfire') {
            self::fields($proof, ['kind', 'grace_seconds']);
            self::integer($proof['grace_seconds'], 1, 3600);
            if ($decided <= $due->modify('+'.$proof['grace_seconds'].' seconds')) {
                self::invalid();
            }
        } elseif ($value['reason'] === 'external_hold') {
            self::fields($proof, ['kind', 'hold']);
            $hold = $proof['hold'];
            self::fields($hold, ['actuator_key', 'command_uuid', 'updated_at', 'hold_until']);
            self::uuid($hold['command_uuid']);
            if (! in_array($hold['actuator_key'], [$action['actuator_key'], '*'], true)
                || self::utc($hold['updated_at'], true) > $decided || self::utc($hold['hold_until'], true) <= $decided) {
                self::invalid();
            }
        } else {
            if (! in_array($action['actuator_key'], ['fan', 'water_pump', 'led_lamp'], true)) {
                self::invalid();
            }
            if ($value['reason'] === 'local_priority') {
                self::fields($proof, ['kind', 'change_uuid']);
                self::uuid($proof['change_uuid']);
            } else {
                self::fields($proof, ['kind', 'requested_change_uuid', 'observed_change_uuid']);
                self::uuid($proof['requested_change_uuid']);
                self::uuid($proof['observed_change_uuid']);
                if ($proof['requested_change_uuid'] === $proof['observed_change_uuid']) {
                    self::invalid();
                }
            }
        }
    }

    public static function omissionHash(array $value): string
    {
        self::validate($value);

        return SyncBatch::canonicalHash($value);
    }

    private static function fields(mixed $value, array $expected): void
    {
        if (! is_array($value)) {
            self::invalid();
        }
        $keys = array_keys($value);
        sort($keys);
        sort($expected);
        if ($keys !== $expected) {
            self::invalid();
        }
    }

    private static function integer(mixed $value, int $min, int $max): void
    {
        if (! is_int($value) || $value < $min || $value > $max) {
            self::invalid();
        }
    }

    private static function uuid(mixed $value): void
    {
        if (! is_string($value) || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value) !== 1) {
            self::invalid();
        }
    }

    private static function utc(mixed $value, bool $hold = false): DateTimeImmutable
    {
        $precision = $hold ? '(?:[0-9]{3}|[0-9]{6})' : '[0-9]{6}';
        if (! is_string($value) || preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}\.'.$precision.'Z$/D', $value) !== 1) {
            self::invalid();
        }
        $normalized = strlen($value) === 24 ? substr($value, 0, -1).'000Z' : $value;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s.u\Z', $normalized, new DateTimeZone('UTC'));
        $errors = DateTimeImmutable::getLastErrors();
        if (! $date || ($errors !== false && ($errors['warning_count'] || $errors['error_count']))
            || $date->format('Y-m-d\TH:i:s.u\Z') !== $normalized || $date->format('Y') === '0000') {
            self::invalid();
        }

        return $date;
    }

    private static function invalid(): never
    {
        throw new SyncContractException('sync.automation_omission_invalid', 'Invalid policy calendar omission.');
    }
}
