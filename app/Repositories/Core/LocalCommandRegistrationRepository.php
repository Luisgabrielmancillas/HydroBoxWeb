<?php

namespace App\Repositories\Core;

use App\Exceptions\ApiV1Exception;
use App\Support\SyncV1\AutomationRegistration;
use App\Support\SyncV1\ControlAuthority;
use App\Support\SyncV1\LocalCommandRegistration;
use App\Support\SyncV1\SyncBatch;
use App\Support\SyncV1\SyncContractException;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Imports an admitted fact. Never use ControlRepository or the MQTT outbox here. */
final class LocalCommandRegistrationRepository
{
    public function register(string $siteKey, string $deviceKey, array $intent): array
    {
        $timed = ($intent['schema'] ?? null) === AutomationRegistration::TIMED_SCHEMA;
        $calendar = $timed || ($intent['schema'] ?? null) === AutomationRegistration::SCHEMA;
        if ($timed) {
            AutomationRegistration::validateTimed($intent, $deviceKey);
        } elseif ($calendar) {
            AutomationRegistration::validate($intent, $deviceKey);
        } else {
            LocalCommandRegistration::validate($intent, $deviceKey);
        }
        $body = SyncBatch::canonicalJson($intent);
        $hash = hash('sha256', $body);
        $connection = DB::connection(config('hydrobox.core_connection'));
        $existing = $this->find($connection, $intent['command_uuid']);
        if ($existing !== null) {
            return $this->duplicate($existing, $siteKey, $deviceKey, $body, $hash, $calendar ? $intent : null);
        }

        $now = CarbonImmutable::now('UTC');
        $admitted = CarbonImmutable::parse($intent['admitted_at'])->utc();
        if ($admitted->lessThan($now->subDays(30))) {
            throw new ApiV1Exception(422, 'sync.window_exceeded', 'Sync window exceeded',
                'The intent is outside the automatic 30-day sync window.');
        }
        $expires = $admitted->addMilliseconds($intent['ttl_ms']);
        if ($expires->year > 9999) {
            throw new ApiV1Exception(422, 'sync.local_command_invalid', 'Validation failed',
                'The intent expiration is outside the supported timestamp range.');
        }
        // An inactive catalog row may still own historical evidence. Do not
        // reinterpret a past admission as a request to control the actuator now.
        $actuatorId = $connection->table('actuators')
            ->where('actuator_key', $intent['actuator_key'])->value('actuator_id');
        if ($actuatorId === null) {
            throw new ApiV1Exception(422, 'sync.local_command_invalid', 'Validation failed',
                'The historical actuator is not present in Core.');
        }

        try {
            return $connection->transaction(function () use ($connection, $intent, $siteKey, $deviceKey, $body, $hash, $now, $admitted, $expires, $actuatorId, $calendar, $timed): array {
                $ruleId = $calendar ? $this->calendarHistory($connection, $intent, $siteKey, $deviceKey, $actuatorId) : null;
                $id = $connection->table('actuator_commands')->insertGetId([
                    'command_uuid' => $intent['command_uuid'],
                    'actuator_id' => $actuatorId,
                    'requested_by_user_id' => null,
                    'origin_key' => 'edge_local',
                    'command_key' => $intent['command_key'],
                    'target_state' => $timed ? null : $intent['target_state'],
                    'duration_ms' => $timed ? $intent['duration_ms'] : null,
                    'status_key' => 'pending',
                    'requested_at' => $admitted->format('Y-m-d H:i:s.u'),
                    'expires_at' => $expires->format('Y-m-d H:i:s.u'),
                ]);
                $connection->table('local_command_registrations')->insert([
                    'actuator_command_id' => $id, 'site_key' => $siteKey,
                    'device_key' => $deviceKey, 'intent_hash' => $hash,
                    'intent_payload' => $body, 'registered_at' => $now->format('Y-m-d H:i:s.v'),
                ]);
                if ($calendar) {
                    // DEC-028: logical admission/handoff, never physical ACK.
                    // Both the occurrence and the pending intent import together.
                    $connection->table('automation_executions')->insert([
                        'execution_uuid' => $intent['actor']['execution_uuid'],
                        'automation_rule_id' => $ruleId,
                        'scheduled_for' => CarbonImmutable::parse($intent['actor']['scheduled_for'])->utc()->format('Y-m-d H:i:s.u'),
                        'actuator_id' => $actuatorId, 'nutrient_id' => null,
                        'action_key' => $intent['command_key'], 'target_state' => $timed ? null : $intent['target_state'],
                        'duration_seconds' => $timed ? intdiv($intent['duration_ms'], 1000) : null, 'amount_ml' => null,
                        'status_key' => 'dispatched', 'actuator_command_id' => $id,
                        'error_message' => null, 'started_at' => $admitted->format('Y-m-d H:i:s.u'),
                        'finished_at' => $admitted->format('Y-m-d H:i:s.u'),
                        'created_at' => $now->format('Y-m-d H:i:s.u'),
                    ]);
                }

                return [
                    'command_uuid' => $intent['command_uuid'], 'status' => 'registered',
                    'intent_hash' => $hash, 'registered_at' => $now->format('Y-m-d\TH:i:s.v\Z'),
                ];
            });
        } catch (UniqueConstraintViolationException $exception) {
            // A concurrent central/local insert may win the unique UUID. Read
            // only AFTER rollback, not from a stale transaction snapshot.
            $winner = $this->find($connection, $intent['command_uuid']);
            if ($winner !== null) {
                return $this->duplicate($winner, $siteKey, $deviceKey, $body, $hash, $calendar ? $intent : null);
            }
            if ($calendar) {
                $this->occurrenceConflict();
            }
            throw $exception;
        }
    }

    private function find(ConnectionInterface $connection, string $uuid): ?object
    {
        return $connection->table('actuator_commands as ac')
            ->leftJoin('local_command_registrations as r', 'r.actuator_command_id', '=', 'ac.actuator_command_id')
            ->where('ac.command_uuid', $uuid)
            ->first(['ac.actuator_command_id', 'ac.actuator_id', 'ac.command_uuid', 'ac.origin_key',
                'ac.command_key', 'ac.target_state', 'ac.duration_ms', 'r.site_key', 'r.device_key',
                'r.intent_hash', 'r.intent_payload', 'r.registered_at']);
    }

    private function duplicate(object $row, string $siteKey, string $deviceKey, string $body, string $hash, ?array $calendar = null): array
    {
        if ($row->origin_key !== 'edge_local' || $row->site_key !== $siteKey
            || $row->device_key !== $deviceKey || $row->intent_hash !== $hash
            || $row->intent_payload !== $body || $row->registered_at === null) {
            throw new ApiV1Exception(409, 'request.idempotency_conflict', 'Idempotency conflict',
                'The command UUID already belongs to another intent or origin.');
        }
        if ($calendar !== null) {
            $this->validateStoredOccurrence($row, $calendar);
        }

        return [
            'command_uuid' => $row->command_uuid, 'status' => 'duplicate',
            'intent_hash' => $row->intent_hash,
            'registered_at' => CarbonImmutable::parse($row->registered_at, 'UTC')->format('Y-m-d\TH:i:s.v\Z'),
        ];
    }

    private function calendarHistory(ConnectionInterface $db, array $intent, string $site, string $device, int $actuatorId): int
    {
        // Match the catalog-first lock order of the existing authority writer.
        $db->table('actuators')->where('actuator_id', $actuatorId)->lockForUpdate()->first();
        $rule = $db->table('automation_rules')->where('rule_uuid', $intent['actor']['rule_uuid'])->lockForUpdate()->first();
        if ($rule === null || (int) $rule->version < $intent['actor']['rule_version']) {
            $this->occurrenceConflict();
        }
        // A paused/edited/deleted definition can still own historical evidence.
        // Never use its current action, version hash or enabled flag as snapshot.
        $row = $db->table('control_authority_changes')->where('change_uuid', $intent['authority_change_uuid'])->first();
        if ($row === null || $row->site_key !== $site || $row->device_key !== $device
            || (int) $row->actuator_id !== $actuatorId || $row->mode_key !== 'automatic') {
            $this->authorityConflict();
        }
        try {
            $change = json_decode($row->change_payload, true, flags: JSON_THROW_ON_ERROR);
            if (ControlAuthority::changeHash($change) !== $row->change_hash
                || SyncBatch::canonicalJson($change) !== $row->change_payload
                || $change['change_uuid'] !== $intent['authority_change_uuid']
                || $change['site_key'] !== $site || $change['device_key'] !== $device
                || $change['actuator_key'] !== $intent['actuator_key'] || $change['mode'] !== 'automatic'
                || CarbonImmutable::parse($change['occurred_at'])->gt(CarbonImmutable::parse($intent['admitted_at']))) {
                $this->authorityConflict();
            }
        } catch (\JsonException|SyncContractException) {
            $this->authorityConflict();
        }

        return (int) $rule->automation_rule_id;
    }

    private function validateStoredOccurrence(object $command, array $intent): void
    {
        $timed = $intent['schema'] === AutomationRegistration::TIMED_SCHEMA;
        if ($timed && ($command->command_key !== 'run_for' || $command->target_state !== null
            || $command->duration_ms === null || (int) $command->duration_ms !== $intent['duration_ms'])) {
            $this->occurrenceConflict();
        }
        $db = DB::connection(config('hydrobox.core_connection'));
        $row = $db->table('automation_executions as e')
            ->join('automation_rules as r', 'r.automation_rule_id', '=', 'e.automation_rule_id')
            ->where('e.execution_uuid', $intent['actor']['execution_uuid'])
            ->first(['e.*', 'r.rule_uuid']);
        if ($row === null || $row->rule_uuid !== $intent['actor']['rule_uuid']
            || (int) $row->actuator_command_id !== (int) $command->actuator_command_id
            || (int) $row->actuator_id !== (int) $command->actuator_id
            || $row->action_key !== $intent['command_key']
            || ($timed ? ($row->target_state !== null || $row->duration_seconds === null
                || (int) $row->duration_seconds !== intdiv($intent['duration_ms'], 1000))
                : ($row->target_state === null || (int) $row->target_state !== $intent['target_state'] || $row->duration_seconds !== null))
            || $row->nutrient_id !== null || $row->amount_ml !== null
            || CoreValue::utc($row->scheduled_for) !== $intent['actor']['scheduled_for']) {
            $this->occurrenceConflict();
        }
    }

    private function authorityConflict(): never
    {
        throw new ApiV1Exception(409, 'sync.authority_conflict', 'Authority conflict',
            'The original historical authority does not match this calendar fact.');
    }

    private function occurrenceConflict(): never
    {
        throw new ApiV1Exception(409, 'request.idempotency_conflict', 'Occurrence conflict',
            'The calendar occurrence already belongs to different evidence or is not known in Core.');
    }
}
