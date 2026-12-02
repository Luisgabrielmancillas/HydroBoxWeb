<?php

namespace App\Support\SyncV1;

use App\Support\MqttV1\MqttContractException;
use App\Support\MqttV1\MqttEnvelope;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use JsonException;
use stdClass;

/** Pure fence contract: no identity grant, database mutation or dispatch. */
final class ControlAuthority
{
    public const SCHEMA = 'hydrobox.control-authority-change.v1';

    public const COMMAND_SCHEMA = 'hydrobox.command-request.v2';

    public const LOCAL_HOLD_MS = 300_000;

    private const ACTUATORS = ['water_pump', 'led_lamp', 'fan'];

    /** Decode this closed, flat DTO without silently accepting duplicate keys. */
    public static function decodeChange(string $json): array
    {
        try {
            $object = json_decode($json, false, 32, JSON_THROW_ON_ERROR);
            if (! $object instanceof stdClass) {
                self::invalid();
            }
            // Native JSON decoding has already checked UTF-8, escapes, grammar
            // and depth. Walk strings only to detect duplicate top-level names,
            // including equivalent escaped names; do not implement a JSON parser.
            $seen = [];
            $depth = 0;
            $length = strlen($json);
            for ($i = 0; $i < $length; $i++) {
                if ($json[$i] === '"') {
                    $start = $i++;
                    while ($json[$i] !== '"') {
                        $i += $json[$i] === '\\' ? 2 : 1;
                    }
                    $after = $i + 1;
                    while ($after < $length && str_contains(" \t\r\n", $json[$after])) {
                        $after++;
                    }
                    if ($depth === 1 && $after < $length && $json[$after] === ':') {
                        $name = json_decode(substr($json, $start, $i - $start + 1), flags: JSON_THROW_ON_ERROR);
                        if (array_key_exists($name, $seen)) {
                            self::invalid();
                        }
                        $seen[$name] = true;
                    }
                } elseif ($json[$i] === '{' || $json[$i] === '[') {
                    $depth++;
                } elseif ($json[$i] === '}' || $json[$i] === ']') {
                    $depth--;
                }
            }
            $change = get_object_vars($object);
            self::validateChange($change);

            return $change;
        } catch (JsonException) {
            self::invalid();
        }
    }

    public static function validateChange(mixed $value): void
    {
        self::fields($value, ['schema', 'site_key', 'device_key', 'actuator_key', 'change_uuid',
            'previous_change_uuid', 'mode', 'reason', 'command_uuid', 'occurred_at', 'hold_ms']);
        if ($value['schema'] !== self::SCHEMA || ! in_array($value['actuator_key'], self::ACTUATORS, true)) {
            self::invalid();
        }
        foreach (['site_key', 'device_key'] as $key) {
            self::pattern($value[$key], '/^[a-z][a-z0-9_-]{2,63}$/D');
        }
        self::uuid($value['change_uuid']);
        $previous = $value['previous_change_uuid'];
        if ($previous !== null) {
            self::uuid($previous);
            if ($previous === $value['change_uuid']) {
                self::invalid();
            }
        }
        self::utc($value['occurred_at']);
        if (! is_int($value['hold_ms'])) {
            self::invalid();
        }
        if ($value['reason'] === 'initialized') {
            if ($previous !== null || $value['mode'] !== 'automatic' || $value['hold_ms'] !== 0 || $value['command_uuid'] !== null) {
                self::invalid();
            }
        } elseif ($value['reason'] === 'local_command') {
            if ($previous === null || $value['mode'] !== 'local' || $value['hold_ms'] !== self::LOCAL_HOLD_MS) {
                self::invalid();
            }
            self::uuid($value['command_uuid']);
        } elseif ($value['reason'] === 'local_period_elapsed') {
            if ($previous === null || $value['mode'] !== 'automatic' || $value['hold_ms'] !== 0 || $value['command_uuid'] !== null) {
                self::invalid();
            }
        } else {
            self::invalid();
        }
    }

    public static function changeHash(mixed $change): string
    {
        self::validateChange($change);

        return SyncBatch::canonicalHash($change);
    }

    /** Storage must resolve old duplicate receipts before comparing the current head. */
    public static function validateTransition(mixed $change, mixed $current): string
    {
        $digest = self::changeHash($change);
        if ($current === null) {
            if ($change['reason'] !== 'initialized') {
                self::conflict();
            }

            return 'registered';
        }
        self::validateChange($current);
        foreach (['site_key', 'device_key', 'actuator_key'] as $key) {
            if ($change[$key] !== $current[$key]) {
                self::conflict();
            }
        }
        if ($change['change_uuid'] === $current['change_uuid']) {
            if ($digest !== self::changeHash($current)) {
                self::conflict();
            }

            return 'duplicate';
        }
        if ($change['previous_change_uuid'] !== $current['change_uuid']
            || ($change['reason'] === 'local_period_elapsed' && $current['mode'] !== 'local')
            || ($change['reason'] === 'local_command' && $change['command_uuid'] === $current['command_uuid'])) {
            self::conflict();
        }

        return 'registered';
    }

    public static function validateReceipt(mixed $receipt, mixed $change): void
    {
        $digest = self::changeHash($change);
        self::fields($receipt, ['change_uuid', 'status', 'change_hash', 'registered_at']);
        if ($receipt['change_uuid'] !== $change['change_uuid']
            || ! in_array($receipt['status'], ['registered', 'duplicate'], true)
            || $receipt['change_hash'] !== $digest) {
            self::invalid();
        }
        self::utc($receipt['registered_at']);
    }

    public static function commandTopic(string $siteKey, string $deviceKey): string
    {
        return str_replace('hydrobox/v1/', 'hydrobox/v2/', MqttEnvelope::commandTopic($siteKey, $deviceKey));
    }

    /** Construct from an original persisted intent, never from a received v1 envelope. */
    public static function command(array $command, string $siteKey, string $deviceKey, string $changeUuid): array
    {
        return [...MqttEnvelope::command($command, $siteKey, $deviceKey),
            'schema' => self::COMMAND_SCHEMA, 'authority_change_uuid' => $changeUuid];
    }

    public static function validateCommand(string $topic, mixed $value, DateTimeInterface $now): void
    {
        self::fields($value, ['schema', 'message_id', 'site_key', 'device_key', 'source_key',
            'occurred_at', 'correlation_id', 'causation_id', 'expires_at', 'payload', 'authority_change_uuid']);
        if ($value['schema'] !== self::COMMAND_SCHEMA || ! is_array($value['payload'])
            || ! in_array($value['payload']['actuator_key'] ?? null, self::ACTUATORS, true)
            || ($value['payload']['command_key'] ?? null) !== 'set_state') {
            self::invalid();
        }
        self::uuid($value['authority_change_uuid']);
        foreach ([$value['occurred_at'], $value['expires_at'], $value['payload']['requested_at'] ?? null] as $timestamp) {
            self::commandUtc($timestamp);
        }
        $legacy = $value;
        unset($legacy['authority_change_uuid']);
        $legacy['schema'] = 'hydrobox.command-request.v1';
        try {
            // Identity, expiry and the existing closed payload stay canonical.
            self::pattern($value['site_key'], '/^[a-z][a-z0-9_-]{2,63}$/D');
            self::pattern($value['device_key'], '/^[a-z][a-z0-9_-]{2,63}$/D');
            MqttEnvelope::validate(MqttEnvelope::commandTopic($value['site_key'], $value['device_key']), $legacy, $now);
            if ($topic !== self::commandTopic($value['site_key'], $value['device_key'])) {
                self::invalid();
            }
        } catch (MqttContractException $error) {
            $code = $error->errorCode === 'mqtt.message_expired' ? 'mqtt.message_expired' : 'sync.control_authority_invalid';
            throw new SyncContractException($code, 'Invalid fenced command.');
        }
    }

    public static function authorizeCommand(string $topic, mixed $value, mixed $current, DateTimeInterface $now): void
    {
        self::validateCommand($topic, $value, $now);
        if ($current === null) {
            self::conflict();
        }
        self::validateChange($current);
        if ($current['mode'] !== 'automatic' || $value['authority_change_uuid'] !== $current['change_uuid']
            || $value['site_key'] !== $current['site_key'] || $value['device_key'] !== $current['device_key']
            || $value['payload']['actuator_key'] !== $current['actuator_key']) {
            self::conflict();
        }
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
        if ($date === false || str_starts_with($value, '0000-') || $date->format('Y-m-d\TH:i:s.v\Z') !== $value) {
            self::invalid();
        }
    }

    private static function invalid(): never
    {
        throw new SyncContractException('sync.control_authority_invalid', 'Invalid control authority contract.');
    }

    private static function commandUtc(mixed $value): void
    {
        self::pattern($value, '/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.(?:[0-9]{3}|[0-9]{6}))?Z$/D');
        $fractional = str_contains($value, '.');
        $format = $fractional ? 'Y-m-d\TH:i:s.u\Z' : 'Y-m-d\TH:i:s\Z';
        $expected = $value;
        if ($fractional) {
            [$seconds, $fraction] = explode('.', substr($value, 0, -1));
            $expected = $seconds.'.'.str_pad($fraction, 6, '0').'Z';
        }
        $date = DateTimeImmutable::createFromFormat('!'.$format, $value, new DateTimeZone('UTC'));
        if ($date === false || str_starts_with($value, '0000-') || $date->format($format) !== $expected) {
            self::invalid();
        }
    }

    private static function conflict(): never
    {
        throw new SyncContractException('sync.authority_conflict', 'Control authority precondition does not match.');
    }
}
