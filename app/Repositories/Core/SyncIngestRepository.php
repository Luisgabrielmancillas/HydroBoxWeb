<?php

namespace App\Repositories\Core;

use App\Exceptions\ApiV1Exception;
use App\Support\SyncV1\AutomationRegistration;
use App\Support\SyncV1\ControlAuthority;
use App\Support\SyncV1\SyncBatch;
use App\Support\SyncV1\SyncContractException;
use App\Support\SyncV2\AutomationOmission;
use App\Support\SyncV2\PolicyAutomationOmission;
use App\Support\SyncV2\SyncBatch as VersionedSyncBatch;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

final class SyncIngestRepository
{
    private const TERMINAL_COMMAND_STATES = ['acknowledged', 'failed', 'expired'];

    private function connection(): ConnectionInterface
    {
        return DB::connection(config('hydrobox.core_connection'));
    }

    public function ingest(string $siteKey, string $deviceKey, array $batch): array
    {
        $connection = $this->connection();
        $requestHash = SyncBatch::canonicalHash($batch);
        $receivedAt = now('UTC')->format('Y-m-d H:i:s.u');

        return $connection->transaction(function () use (
            $connection,
            $siteKey,
            $deviceKey,
            $batch,
            $requestHash,
            $receivedAt,
        ): array {
            $existingBatch = $connection->table('sync_ingest_batches')
                ->where('batch_uuid', $batch['batch_uuid'])
                ->lockForUpdate()
                ->first();

            if ($existingBatch !== null) {
                $same = $existingBatch->site_key === $siteKey
                    && $existingBatch->device_key === $deviceKey
                    && (int) $existingBatch->payload_version === (int) $batch['payload_version']
                    && (int) $existingBatch->event_count === count($batch['events'])
                    && hash_equals($existingBatch->request_hash, $requestHash);
                if (! $same) {
                    throw new ApiV1Exception(
                        409,
                        'request.idempotency_conflict',
                        'Idempotency conflict',
                        'The batch UUID was already used with a different sync request.',
                    );
                }

                return array_map(
                    fn (array $event): array => $this->duplicateReceipt(
                        $connection,
                        $siteKey,
                        $deviceKey,
                        $event,
                    ),
                    $batch['events'],
                );
            }

            $batchId = $connection->table('sync_ingest_batches')->insertGetId([
                'batch_uuid' => $batch['batch_uuid'],
                'site_key' => $siteKey,
                'device_key' => $deviceKey,
                'payload_version' => $batch['payload_version'],
                'event_count' => count($batch['events']),
                'request_hash' => $requestHash,
                'received_at' => $receivedAt,
            ]);

            $receipts = [];
            $previousSequence = 0;
            $seenSequences = [];
            $versioned = $batch['payload_version'] === 2;
            foreach ($batch['events'] as $event) {
                $eventHash = SyncBatch::canonicalHash($event);
                $existingReceipt = $this->findReceipt($connection, $event['event_uuid'], $versioned);
                if ($existingReceipt !== null) {
                    $receipts[] = $this->resolveExistingReceipt(
                        $existingReceipt,
                        $siteKey,
                        $deviceKey,
                        $eventHash,
                    );

                    continue;
                }

                try {
                    if ($versioned) {
                        VersionedSyncBatch::validateSingleEvent($event, $deviceKey);
                    } else {
                        SyncBatch::validateSingleEvent($event, $deviceKey);
                    }
                    if (CarbonImmutable::parse($event['occurred_at'])->utc()
                        ->lessThan(now('UTC')->subDays(30))) {
                        throw new SyncContractException(
                            'sync.window_exceeded',
                            'The event is outside the automatic 30-day sync window.',
                        );
                    }
                    $sequence = $event['source_sequence'];
                    if (isset($seenSequences[$sequence]) || $sequence <= $previousSequence
                        || $connection->table('sync_ingest_events')
                            ->where('site_key', $siteKey)
                            ->where('device_key', $deviceKey)
                            ->where('source_sequence', $sequence)
                            ->exists()) {
                        throw new SyncContractException(
                            'sync.sequence_conflict',
                            'source_sequence conflicts with an accepted event.',
                        );
                    }

                    $receipt = $connection->transaction(function () use (
                        $connection,
                        $batchId,
                        $siteKey,
                        $deviceKey,
                        $event,
                        $eventHash,
                        $receivedAt,
                    ): array {
                        // Serialize command evidence before insertion, including concurrent batches.
                        if ($event['aggregate_type'] === 'command') {
                            $this->command($connection, $event['payload']['command_uuid']);
                        }
                        $eventId = $connection->table('sync_ingest_events')->insertGetId([
                            'sync_ingest_batch_id' => $batchId,
                            'event_uuid' => $event['event_uuid'],
                            'site_key' => $siteKey,
                            'device_key' => $deviceKey,
                            'source_sequence' => $event['source_sequence'],
                            'event_type' => $event['event_type'],
                            'payload_version' => $event['payload_version'],
                            'occurred_at' => $this->databaseTime($event['occurred_at']),
                            'aggregate_type' => $event['aggregate_type'],
                            'aggregate_key' => $event['aggregate_key'],
                            'correlation_uuid' => $event['correlation_uuid'],
                            'causation_uuid' => $event['causation_uuid'],
                            'event_payload' => SyncBatch::encode($event['payload']),
                            'event_hash' => $eventHash,
                            'received_at' => $receivedAt,
                        ]);

                        $this->project($connection, $siteKey, $deviceKey, $event, $receivedAt);
                        $connection->table('sync_event_receipts')->insert([
                            'sync_ingest_batch_id' => $batchId,
                            'sync_ingest_event_id' => $eventId,
                            'event_uuid' => $event['event_uuid'],
                            'site_key' => $siteKey,
                            'device_key' => $deviceKey,
                            'event_hash' => $eventHash,
                            'status_key' => 'accepted',
                            'error_code' => null,
                            'received_at' => $receivedAt,
                        ]);

                        return $this->receipt($event['event_uuid'], 'accepted', $receivedAt);
                    });

                    $seenSequences[$sequence] = true;
                    $previousSequence = $sequence;
                    $receipts[] = $receipt;
                } catch (SyncContractException $exception) {
                    $connection->table('sync_event_receipts')->insert([
                        'sync_ingest_batch_id' => $batchId,
                        'sync_ingest_event_id' => null,
                        'event_uuid' => $event['event_uuid'],
                        'site_key' => $siteKey,
                        'device_key' => $deviceKey,
                        'event_hash' => $eventHash,
                        'status_key' => 'rejected',
                        'error_code' => $exception->errorCode,
                        'received_at' => $receivedAt,
                    ]);
                    $receipts[] = $this->receipt(
                        $event['event_uuid'],
                        'rejected',
                        $receivedAt,
                        $exception->errorCode,
                        $exception->getMessage(),
                    );
                }
            }

            return $receipts;
        }, 3);
    }

    private function duplicateReceipt(
        ConnectionInterface $connection,
        string $siteKey,
        string $deviceKey,
        array $event,
    ): array {
        $receipt = $this->findReceipt($connection, $event['event_uuid']);
        if ($receipt === null) {
            throw new ApiV1Exception(
                503,
                'sync.ingest_incomplete',
                'Sync temporarily unavailable',
                'The stored batch does not have a terminal receipt for every event.',
            );
        }

        return $this->resolveExistingReceipt(
            $receipt,
            $siteKey,
            $deviceKey,
            SyncBatch::canonicalHash($event),
        );
    }

    private function resolveExistingReceipt(
        object $receipt,
        string $siteKey,
        string $deviceKey,
        string $eventHash,
    ): array {
        if ($receipt->site_key !== $siteKey
            || $receipt->device_key !== $deviceKey
            || ! hash_equals($receipt->event_hash, $eventHash)) {
            return $this->receipt(
                $receipt->event_uuid,
                'rejected',
                $this->databaseTimestampToUtc($receipt->received_at),
                'sync.event_payload_conflict',
                'The event UUID was already used with different identity or content.',
            );
        }

        return $this->receipt(
            $receipt->event_uuid,
            // Retrying a permanently rejected event must remain a rejection.
            // Edge only accepts duplicate receipts without an error (successful ingest).
            $receipt->error_code === null ? 'duplicate' : 'rejected',
            $this->databaseTimestampToUtc($receipt->received_at),
            $receipt->error_code,
            $receipt->error_code === null
                ? null
                : 'The original event was rejected permanently.',
        );
    }

    private function findReceipt(ConnectionInterface $connection, string $eventUuid, bool $current = false): ?object
    {
        $query = $connection->table('sync_event_receipts')->where('event_uuid', $eventUuid);
        if ($current) {
            // Read the committed winner after a concurrent v2 batch, not an old snapshot.
            $query->lockForUpdate();
        }

        return $query->first();
    }

    private function project(
        ConnectionInterface $connection,
        string $siteKey,
        string $deviceKey,
        array $event,
        string $receivedAt,
    ): void {
        match ($event['event_type']) {
            AutomationOmission::EVENT_TYPE => $event['payload_version'] === 2
                ? (PolicyAutomationOmission::supports($event['payload']['reason'] ?? null)
                    ? $this->projectPolicyAutomationOmission($connection, $siteKey, $deviceKey, $event, $receivedAt)
                    : $this->projectTimedAutomationOmission($connection, $siteKey, $deviceKey, $event, $receivedAt))
                : $this->projectAutomationOmission($connection, $siteKey, $deviceKey, $event, $receivedAt),
            'telemetry.measurement_captured' => $this->projectTelemetry(
                $connection, $deviceKey, $event, $receivedAt,
            ),
            'command.received', 'command.accepted' => $this->projectCommandSent(
                $connection, $event,
            ),
            'command.completed' => $this->projectCommandCompleted($connection, $event),
            'command.failed' => $this->projectCommandFailed($connection, $event),
            'command.rejected' => $this->projectCommandRejected($connection, $siteKey, $deviceKey, $event),
            'actuator.state_reported' => $this->projectActuatorState($connection, $event),
            'dosing_request.received' => $this->requireDosingRequest($connection, $event),
            'nutrient.applied' => $this->projectNutrientApplication(
                $connection, $event, $receivedAt,
            ),
            'device.health_reported' => null,
        };
    }

    private function projectPolicyAutomationOmission(
        ConnectionInterface $db, string $site, string $device, array $event, string $receivedAt,
    ): void {
        $body = $event['payload'];
        $identity = Uuid::uuid5(Uuid::NAMESPACE_URL,
            'hydrobox-sync-v1:'.$site.':'.$device.':'.AutomationOmission::idempotencyKey($body['execution_uuid']))->toString();
        if ($event['event_uuid'] !== $identity) {
            throw $this->projectionConflict('The policy omission does not identify its original occurrence.');
        }
        $action = $body['action'];
        // Same catalog-first serialization as local registration/other omissions.
        $actuator = $db->table('actuators')->where('actuator_key', $action['actuator_key'])->lockForUpdate()->first();
        if ($actuator === null) {
            throw $this->projectionConflict('The original policy actuator is unknown.');
        }
        $rule = $db->table('automation_rules')->where('rule_uuid', $body['rule_uuid'])->lockForUpdate()->first();
        if ($rule === null || (int) $rule->version < $body['rule_version']) {
            throw $this->projectionConflict('The original policy calendar version is unknown.');
        }
        $proof = $body['proof'];
        if ($body['reason'] === 'local_priority') {
            $change = $this->policyAuthority($db, $site, $device, $actuator, $proof['change_uuid'], $body['decided_at']);
            if ($change['mode'] !== 'local') {
                throw $this->projectionConflict('The original policy authority was not local.');
            }
        } elseif ($body['reason'] === 'authority_changed') {
            $requested = $this->policyAuthority($db, $site, $device, $actuator, $proof['requested_change_uuid'], $body['decided_at']);
            $cursor = $this->policyAuthority($db, $site, $device, $actuator, $proof['observed_change_uuid'], $body['decided_at']);
            if ($requested['mode'] !== 'automatic') {
                throw $this->projectionConflict('The requested policy authority was not automatic.');
            }
            $seen = [];
            for ($depth = 0; $depth < 1000; $depth++) {
                if ($cursor['previous_change_uuid'] === $requested['change_uuid']) {
                    break;
                }
                $previous = $cursor['previous_change_uuid'];
                if ($previous === null || isset($seen[$previous])) {
                    throw $this->projectionConflict('The policy generations are not causally related.');
                }
                $seen[$previous] = true;
                $cursor = $this->policyAuthority($db, $site, $device, $actuator, $previous, $body['decided_at']);
            }
            if ($depth === 1000) {
                throw $this->projectionConflict('The policy ancestry exceeds its verification bound.');
            }
        } elseif ($body['reason'] === 'external_hold') {
            // Holds can be observed locally without a central command. Preserve
            // that Edge fact; never invent a registration to justify its UUID.
            $known = $db->table('actuator_commands as c')
                ->leftJoin('local_command_registrations as r', 'r.actuator_command_id', '=', 'c.actuator_command_id')
                ->where('c.command_uuid', $proof['hold']['command_uuid'])
                ->first(['c.actuator_id', 'r.site_key', 'r.device_key', 'r.intent_payload']);
            if ($known !== null && (($proof['hold']['actuator_key'] !== '*'
                    && (int) $known->actuator_id !== (int) $actuator->actuator_id)
                    || ($known->intent_payload !== null && ($known->site_key !== $site || $known->device_key !== $device))
                    || ($known->intent_payload !== null
                        && (json_decode($known->intent_payload, true, flags: JSON_THROW_ON_ERROR)['actor']['kind'] ?? null) === 'automation'))) {
                throw $this->projectionConflict('A calendar admission cannot prove an external intervention.');
            }
        }
        $nutrientId = null;
        if ($action['action_key'] === 'nutrient_dose') {
            $nutrientId = $db->table('nutrients')->where('nutrient_key', $action['nutrient_key'])
                ->where('dosing_actuator_id', $actuator->actuator_id)->value('nutrient_id');
            if ($nutrientId === null) {
                throw $this->projectionConflict('The original logical nutrient is unknown.');
            }
        }
        if ($db->table('actuator_commands')->where('command_uuid', AutomationRegistration::commandId($body['execution_uuid']))->exists()
            || $db->table('automation_executions')->where(function ($query) use ($body, $rule) {
                $query->where('execution_uuid', $body['execution_uuid'])->orWhere(function ($query) use ($body, $rule) {
                    $query->where('automation_rule_id', $rule->automation_rule_id)
                        ->where('scheduled_for', $this->databaseTime($body['scheduled_for']));
                });
            })->lockForUpdate()->exists()) {
            throw $this->projectionConflict('The policy occurrence already belongs to other history.');
        }
        $db->table('automation_executions')->insert([
            'execution_uuid' => $body['execution_uuid'], 'automation_rule_id' => $rule->automation_rule_id,
            'scheduled_for' => $this->databaseTime($body['scheduled_for']), 'actuator_id' => $actuator->actuator_id,
            'nutrient_id' => $nutrientId, 'action_key' => $action['action_key'],
            'target_state' => $action['target_state'] ?? null, 'duration_seconds' => $action['duration_seconds'] ?? null,
            'amount_ml' => $action['amount_ml'] ?? null, 'status_key' => 'skipped',
            'actuator_command_id' => null, 'started_at' => null, 'finished_at' => $this->databaseTime($body['decided_at']),
            'error_message' => match ($body['reason']) {
                'misfire' => 'Omitida por horario vencido.',
                'local_priority' => 'Omitida por prioridad manual local.',
                'external_hold' => 'Omitida por intervención externa.',
                'authority_changed' => 'Omitida por cambio de autoridad.',
            }, 'created_at' => $receivedAt,
        ]);
    }

    private function policyAuthority(ConnectionInterface $db, string $site, string $device, object $actuator, string $uuid, string $decided): array
    {
        $row = $db->table('control_authority_changes')->where('change_uuid', $uuid)->first();
        if ($row === null || $row->site_key !== $site || $row->device_key !== $device
            || (int) $row->actuator_id !== (int) $actuator->actuator_id) {
            throw $this->projectionConflict('The original policy authority scope is unknown.');
        }
        try {
            $change = json_decode($row->change_payload, true, flags: JSON_THROW_ON_ERROR);
            if (ControlAuthority::changeHash($change) !== $row->change_hash
                || SyncBatch::canonicalJson($change) !== $row->change_payload
                || $change['change_uuid'] !== $uuid || $change['site_key'] !== $site || $change['device_key'] !== $device
                || $change['actuator_key'] !== $actuator->actuator_key || $change['mode'] !== $row->mode_key
                || $change['previous_change_uuid'] !== $row->previous_change_uuid
                || CarbonImmutable::parse($change['occurred_at'])->gt(CarbonImmutable::parse($decided))) {
                throw $this->projectionConflict('The original policy authority is inconsistent.');
            }
        } catch (\JsonException|SyncContractException $error) {
            throw $this->projectionConflict('The original policy authority is invalid.');
        }

        return $change;
    }

    private function projectAutomationOmission(
        ConnectionInterface $db,
        string $site,
        string $device,
        array $event,
        string $receivedAt,
    ): void {
        $body = $event['payload'];
        $identity = Uuid::uuid5(Uuid::NAMESPACE_URL,
            'hydrobox-sync-v1:'.$site.':'.$device.':'.AutomationOmission::idempotencyKey($body['execution_uuid']))->toString();
        if ($event['event_uuid'] !== $identity) {
            throw $this->projectionConflict('The omission event does not identify its original occurrence.');
        }
        // Use the same catalog-first order as authority/calendar registration.
        $actuator = $db->table('actuators')->where('actuator_key', $body['actuator_key'])->lockForUpdate()->first();
        if ($actuator === null) {
            throw $this->projectionConflict('The historical actuator is not known.');
        }
        // No command lock after catalog lock: physical evidence takes command locks first.
        $command = $db->table('actuator_commands as c')
            ->join('local_command_registrations as r', 'r.actuator_command_id', '=', 'c.actuator_command_id')
            ->where('c.command_uuid', $body['winner_command_uuid'])
            ->first(['c.*', 'r.site_key', 'r.device_key', 'r.intent_hash', 'r.intent_payload', 'r.registered_at']);
        if ($command === null || $command->origin_key !== 'edge_local' || $command->site_key !== $site
            || $command->device_key !== $device || (int) $command->actuator_id !== (int) $actuator->actuator_id
            || $command->registered_at === null) {
            throw $this->projectionConflict('The original winning calendar registration is not known.');
        }
        try {
            $winner = json_decode($command->intent_payload, true, flags: JSON_THROW_ON_ERROR);
            AutomationRegistration::validate($winner, $device);
            if (SyncBatch::canonicalJson($winner) !== $command->intent_payload
                || SyncBatch::canonicalHash($winner) !== $command->intent_hash
                || $winner['command_uuid'] !== $body['winner_command_uuid']
                || $winner['actor']['execution_uuid'] !== $body['winner_execution_uuid']
                || $winner['authority_change_uuid'] !== $body['authority_change_uuid']
                || $winner['actuator_key'] !== $body['actuator_key']
                || $winner['actor']['scheduled_for'] !== $body['scheduled_for']
                || $winner['admitted_at'] > $body['decided_at']
                || $command->command_key !== 'set_state' || $command->target_state === null
                || (int) $command->target_state !== $winner['target_state'] || $command->duration_ms !== null) {
                throw $this->projectionConflict('The winning fact differs from its original registration.');
            }
        } catch (\JsonException|SyncContractException $error) {
            throw $this->projectionConflict('The winning fact is invalid or inconsistent.');
        }
        $rules = $db->table('automation_rules')->whereIn('rule_uuid', [$body['rule_uuid'], $winner['actor']['rule_uuid']])
            ->orderBy('automation_rule_id')->lockForUpdate()->get()->keyBy('rule_uuid');
        $loserRule = $rules->get($body['rule_uuid']);
        $winnerRule = $rules->get($winner['actor']['rule_uuid']);
        if ($loserRule === null || $winnerRule === null || (int) $loserRule->version < $body['rule_version']
            || (int) $winnerRule->version < $winner['actor']['rule_version']
            || ($body['reason'] === 'simultaneous_off' && $winner['target_state'] !== 0)
            || ($body['reason'] === 'redundant_state' && ($winner['target_state'] !== $body['target_state']
                || strcmp($winner['actor']['rule_uuid'], $body['rule_uuid']) >= 0))) {
            throw $this->projectionConflict('The original calendars do not justify this omission.');
        }
        $execution = $db->table('automation_executions')->where('execution_uuid', $body['winner_execution_uuid'])->first();
        if ($execution === null || (int) $execution->automation_rule_id !== (int) $winnerRule->automation_rule_id
            || (int) $execution->actuator_command_id !== (int) $command->actuator_command_id
            || (int) $execution->actuator_id !== (int) $actuator->actuator_id
            || $execution->action_key !== 'set_state' || $execution->target_state === null
            || (int) $execution->target_state !== $winner['target_state'] || $execution->nutrient_id !== null
            || $execution->duration_seconds !== null || $execution->amount_ml !== null
            || CoreValue::utc($execution->scheduled_for) !== $body['scheduled_for']) {
            throw $this->projectionConflict('The winning occurrence does not match its original fact.');
        }
        $authority = $db->table('control_authority_changes')->where('change_uuid', $body['authority_change_uuid'])->first();
        if ($authority === null || $authority->site_key !== $site || $authority->device_key !== $device
            || (int) $authority->actuator_id !== (int) $actuator->actuator_id || $authority->mode_key !== 'automatic') {
            throw $this->projectionConflict('The original automatic authority is not known.');
        }
        try {
            $change = json_decode($authority->change_payload, true, flags: JSON_THROW_ON_ERROR);
            if (ControlAuthority::changeHash($change) !== $authority->change_hash
                || SyncBatch::canonicalJson($change) !== $authority->change_payload
                || $change['change_uuid'] !== $body['authority_change_uuid'] || $change['site_key'] !== $site
                || $change['device_key'] !== $device || $change['actuator_key'] !== $body['actuator_key']
                || $change['mode'] !== 'automatic'
                || CarbonImmutable::parse($change['occurred_at'])->gt(CarbonImmutable::parse($winner['admitted_at']))) {
                throw $this->projectionConflict('The original automatic authority is inconsistent.');
            }
        } catch (\JsonException|SyncContractException $error) {
            throw $this->projectionConflict('The original automatic authority is invalid or inconsistent.');
        }
        if ($db->table('automation_executions')->where(function ($query) use ($body, $loserRule) {
            $query->where('execution_uuid', $body['execution_uuid'])
                ->orWhere(function ($query) use ($body, $loserRule) {
                    $query->where('automation_rule_id', $loserRule->automation_rule_id)
                        ->where('scheduled_for', $this->databaseTime($body['scheduled_for']));
                });
        })->lockForUpdate()->exists()) {
            throw $this->projectionConflict('The omitted occurrence already belongs to other history.');
        }
        $db->table('automation_executions')->insert([
            'execution_uuid' => $body['execution_uuid'], 'automation_rule_id' => $loserRule->automation_rule_id,
            'scheduled_for' => $this->databaseTime($body['scheduled_for']), 'actuator_id' => $actuator->actuator_id,
            'nutrient_id' => null, 'action_key' => 'set_state', 'target_state' => $body['target_state'],
            'duration_seconds' => null, 'amount_ml' => null, 'status_key' => 'skipped',
            'actuator_command_id' => null, 'started_at' => null, 'finished_at' => $this->databaseTime($body['decided_at']),
            'error_message' => $body['reason'] === 'simultaneous_off' ? 'Omitida por apagado simultáneo.' : 'Omitida por estado simultáneo redundante.',
            'created_at' => $receivedAt,
        ]);
    }

    private function projectTimedAutomationOmission(
        ConnectionInterface $db, string $site, string $device, array $event, string $receivedAt,
    ): void {
        $body = $event['payload'];
        $identity = Uuid::uuid5(Uuid::NAMESPACE_URL,
            'hydrobox-sync-v1:'.$site.':'.$device.':'.AutomationOmission::idempotencyKey($body['execution_uuid']))->toString();
        if ($event['event_uuid'] !== $identity) {
            throw $this->projectionConflict('The timed omission does not identify its original occurrence.');
        }
        $actuator = $db->table('actuators')->where('actuator_key', $body['actuator_key'])->lockForUpdate()->first();
        if ($actuator === null) {
            throw $this->projectionConflict('The historical actuator is not known.');
        }
        $conflict = in_array($body['reason'], ['duration_conflict', 'activation_conflict'], true);
        $timed = array_key_exists('duration_seconds', $body);
        $winner = $conflict ? null : $this->timedOmissionWinner($db, $site, $device, $actuator, $body);
        $other = $conflict ? $body['witness'] : $winner['actor'];
        // Core retains current rule identities/version ceilings, not all old definitions.
        // Original actions/hashes are Edge facts; never reinterpret using current action.
        $rules = $db->table('automation_rules')->whereIn('rule_uuid', [$body['rule_uuid'], $other['rule_uuid']])
            ->orderBy('automation_rule_id')->lockForUpdate()->get()->keyBy('rule_uuid');
        $rule = $rules->get($body['rule_uuid']);
        $otherRule = $rules->get($other['rule_uuid']);
        if ($rule === null || $otherRule === null || (int) $rule->version < $body['rule_version']
            || (int) $otherRule->version < $other['rule_version']
            || ($body['reason'] === 'redundant_duration' && strcmp($other['rule_uuid'], $body['rule_uuid']) >= 0)) {
            throw $this->projectionConflict('The timed omission refers to unknown calendar versions.');
        }
        if ($db->table('actuator_commands')->where('command_uuid', AutomationRegistration::commandId($body['execution_uuid']))->exists()) {
            throw $this->projectionConflict('The omitted occurrence already has an original command.');
        }
        if ($db->table('automation_executions')->where(function ($query) use ($body, $rule) {
            $query->where('execution_uuid', $body['execution_uuid'])
                ->orWhere(function ($query) use ($body, $rule) {
                    $query->where('automation_rule_id', $rule->automation_rule_id)
                        ->where('scheduled_for', $this->databaseTime($body['scheduled_for']));
                });
        })->lockForUpdate()->exists()) {
            throw $this->projectionConflict('The omitted occurrence already belongs to other history.');
        }
        $db->table('automation_executions')->insert([
            'execution_uuid' => $body['execution_uuid'], 'automation_rule_id' => $rule->automation_rule_id,
            'scheduled_for' => $this->databaseTime($body['scheduled_for']), 'actuator_id' => $actuator->actuator_id,
            'nutrient_id' => null, 'action_key' => $timed ? 'run_for' : 'set_state', 'target_state' => $timed ? null : 1,
            'duration_seconds' => $timed ? $body['duration_seconds'] : null, 'amount_ml' => null, 'status_key' => 'skipped',
            'actuator_command_id' => null, 'started_at' => null, 'finished_at' => $this->databaseTime($body['decided_at']),
            'error_message' => match ($body['reason']) {
                'duration_conflict' => 'Omitida por conflicto de duraciones simultáneas.',
                'activation_conflict' => 'Omitida por conflicto entre encendido indefinido y temporizado.',
                'simultaneous_off' => 'Omitida por apagado simultáneo.',
                'redundant_duration' => 'Omitida por duración simultánea redundante.',
            },
            'created_at' => $receivedAt,
        ]);
    }

    private function timedOmissionWinner(ConnectionInterface $db, string $site, string $device, object $actuator, array $body): array
    {
        // Same catalog-first ordering as v1. No command lock after catalog lock.
        $command = $db->table('actuator_commands as c')
            ->join('local_command_registrations as r', 'r.actuator_command_id', '=', 'c.actuator_command_id')
            ->where('c.command_uuid', $body['winner_command_uuid'])
            ->first(['c.*', 'r.site_key', 'r.device_key', 'r.intent_hash', 'r.intent_payload', 'r.registered_at']);
        if ($command === null || $command->origin_key !== 'edge_local' || $command->site_key !== $site
            || $command->device_key !== $device || (int) $command->actuator_id !== (int) $actuator->actuator_id
            || $command->registered_at === null) {
            throw $this->projectionConflict('The original winning calendar registration is not known.');
        }
        $timed = $body['reason'] === 'redundant_duration';
        try {
            $winner = json_decode($command->intent_payload, true, flags: JSON_THROW_ON_ERROR);
            if ($timed) {
                AutomationRegistration::validateTimed($winner, $device);
            } else {
                AutomationRegistration::validate($winner, $device);
            }
            if (SyncBatch::canonicalJson($winner) !== $command->intent_payload
                || SyncBatch::canonicalHash($winner) !== $command->intent_hash
                || $winner['command_uuid'] !== $body['winner_command_uuid']
                || $winner['actor']['execution_uuid'] !== $body['winner_execution_uuid']
                || $winner['authority_change_uuid'] !== $body['authority_change_uuid']
                || $winner['actuator_key'] !== $body['actuator_key']
                || $winner['actor']['scheduled_for'] !== $body['scheduled_for']
                || $winner['admitted_at'] > $body['decided_at']
                || ($timed ? ($command->command_key !== 'run_for' || $command->target_state !== null
                        || (int) $command->duration_ms !== $winner['duration_ms'] || $winner['duration_ms'] !== $body['duration_seconds'] * 1000)
                    : ($command->command_key !== 'set_state' || $command->target_state === null
                        || (int) $command->target_state !== 0 || $winner['target_state'] !== 0 || $command->duration_ms !== null))) {
                throw $this->projectionConflict('The winning fact differs from its original registration.');
            }
        } catch (\JsonException|SyncContractException $error) {
            throw $this->projectionConflict('The original winning calendar fact is invalid.');
        }
        $execution = $db->table('automation_executions as e')->join('automation_rules as r', 'r.automation_rule_id', '=', 'e.automation_rule_id')
            ->where('e.execution_uuid', $body['winner_execution_uuid'])->first(['e.*', 'r.rule_uuid']);
        if ($execution === null || $execution->rule_uuid !== $winner['actor']['rule_uuid']
            || (int) $execution->actuator_command_id !== (int) $command->actuator_command_id
            || (int) $execution->actuator_id !== (int) $actuator->actuator_id
            || $execution->nutrient_id !== null || $execution->amount_ml !== null
            || CoreValue::utc($execution->scheduled_for) !== $body['scheduled_for']
            || ($timed ? ($execution->action_key !== 'run_for' || $execution->target_state !== null
                    || (int) $execution->duration_seconds !== $body['duration_seconds'])
                : ($execution->action_key !== 'set_state' || $execution->target_state === null
                    || (int) $execution->target_state !== 0 || $execution->duration_seconds !== null))) {
            throw $this->projectionConflict('The winning occurrence differs from its original fact.');
        }
        $authority = $db->table('control_authority_changes')->where('change_uuid', $body['authority_change_uuid'])->first();
        if ($authority === null || $authority->site_key !== $site || $authority->device_key !== $device
            || (int) $authority->actuator_id !== (int) $actuator->actuator_id || $authority->mode_key !== 'automatic') {
            throw $this->projectionConflict('The original automatic authority is not known.');
        }
        try {
            $change = json_decode($authority->change_payload, true, flags: JSON_THROW_ON_ERROR);
            if (ControlAuthority::changeHash($change) !== $authority->change_hash
                || SyncBatch::canonicalJson($change) !== $authority->change_payload
                || $change['change_uuid'] !== $body['authority_change_uuid'] || $change['site_key'] !== $site
                || $change['device_key'] !== $device || $change['actuator_key'] !== $body['actuator_key']
                || $change['mode'] !== 'automatic'
                || CarbonImmutable::parse($change['occurred_at'])->gt(CarbonImmutable::parse($winner['admitted_at']))) {
                throw $this->projectionConflict('The original automatic authority is inconsistent.');
            }
        } catch (\JsonException|SyncContractException $error) {
            throw $this->projectionConflict('The original automatic authority is invalid.');
        }

        return $winner;
    }

    private function projectTelemetry(
        ConnectionInterface $connection,
        string $deviceKey,
        array $event,
        string $receivedAt,
    ): void {
        $payload = $event['payload'];
        if ($connection->table('measurement_batches')
            ->where('event_uuid', $payload['measurement_uuid'])
            ->exists()) {
            throw $this->projectionConflict('The measurement UUID already exists.');
        }

        [$cropId, $cycleId] = $this->cycleAt($connection, $event['occurred_at']);
        $batchId = $connection->table('measurement_batches')->insertGetId([
            'event_uuid' => $payload['measurement_uuid'],
            'crop_id' => $cropId,
            'crop_cycle_id' => $cycleId,
            'source_key' => $deviceKey,
            'source_record_key' => 'sync:'.$event['event_uuid'],
            'captured_at' => $this->databaseTime($event['occurred_at']),
            'ingested_at' => $receivedAt,
        ]);

        $readings = array_values(array_filter(
            $payload['readings'],
            fn (array $reading): bool => $reading['status'] === 'ok',
        ));
        if ($readings === []) {
            return;
        }
        $sensorIds = $connection->table('sensors')
            ->whereIn('sensor_key', array_column($readings, 'sensor_key'))
            ->pluck('sensor_id', 'sensor_key');
        if ($sensorIds->count() !== count($readings)) {
            throw $this->projectionConflict('A telemetry sensor is not present in Core.');
        }
        $connection->table('measurement_values')->insert(array_map(
            fn (array $reading): array => [
                'measurement_batch_id' => $batchId,
                'sensor_id' => $sensorIds[$reading['sensor_key']],
                'value' => $reading['value'],
            ],
            $readings,
        ));
    }

    private function projectCommandSent(ConnectionInterface $connection, array $event): void
    {
        $command = $this->command($connection, $event['payload']['command_uuid']);
        if (in_array($command->status_key, self::TERMINAL_COMMAND_STATES, true)) {
            return;
        }
        if (! in_array($command->status_key, ['pending', 'sent'], true)) {
            throw $this->projectionConflict('The command lifecycle is incompatible.');
        }
        $occurredAt = $this->databaseTime($event['occurred_at']);
        if ($occurredAt < $command->requested_at) {
            throw $this->projectionConflict('Command evidence predates its request.');
        }
        $connection->table('actuator_commands')
            ->where('actuator_command_id', $command->actuator_command_id)
            ->update([
                'status_key' => 'sent',
                'sent_at' => $command->sent_at ?? $occurredAt,
            ]);
    }

    private function projectCommandCompleted(ConnectionInterface $connection, array $event): void
    {
        $command = $this->command($connection, $event['payload']['command_uuid']);
        if (in_array($command->status_key, self::TERMINAL_COMMAND_STATES, true)) {
            return;
        }
        $occurredAt = $this->databaseTime($event['occurred_at']);
        if ($occurredAt < $command->requested_at) {
            throw $this->projectionConflict('Command evidence predates its request.');
        }
        $connection->table('actuator_commands')
            ->where('actuator_command_id', $command->actuator_command_id)
            ->update([
                'status_key' => 'acknowledged',
                'sent_at' => $command->sent_at ?? $occurredAt,
                'acknowledged_at' => $occurredAt,
                'failed_at' => null,
                'error_message' => null,
            ]);
    }

    private function projectCommandFailed(ConnectionInterface $connection, array $event): void
    {
        $command = $this->command($connection, $event['payload']['command_uuid']);
        if (in_array($command->status_key, self::TERMINAL_COMMAND_STATES, true)) {
            return;
        }
        $occurredAt = $this->databaseTime($event['occurred_at']);
        if ($occurredAt < $command->requested_at) {
            throw $this->projectionConflict('Command evidence predates its request.');
        }
        $failed = $event['payload']['outcome'] === 'failed';
        $connection->table('actuator_commands')
            ->where('actuator_command_id', $command->actuator_command_id)
            ->update([
                'status_key' => $event['payload']['outcome'],
                'failed_at' => $failed ? $occurredAt : null,
                'error_message' => $event['payload']['code'],
            ]);
    }

    private function projectCommandRejected(
        ConnectionInterface $connection,
        string $siteKey,
        string $deviceKey,
        array $event,
    ): void {
        $payload = $event['payload'];
        // Lock the same command row as physical evidence before inspecting its history.
        $command = $this->command($connection, $payload['command_uuid']);
        $snapshot = $connection->table('command_authority_preconditions')
            ->where('actuator_command_id', $command->actuator_command_id)->first();
        $actuator = $connection->table('actuators')
            ->where('actuator_id', $command->actuator_id)->value('actuator_key');
        if ($snapshot === null || $command->origin_key !== 'central'
            || $command->command_key !== 'set_state'
            || ! in_array((int) $command->target_state, [0, 1], true)
            || $command->target_state === null || $command->duration_ms !== null
            || (int) $snapshot->actuator_id !== (int) $command->actuator_id
            || $snapshot->site_key !== $siteKey || $snapshot->device_key !== $deviceKey
            || $snapshot->change_uuid !== $payload['authority_change_uuid']
            || $actuator !== $payload['actuator_key']) {
            throw $this->projectionConflict('Rejection does not match the original fenced command.');
        }
        $at = $this->databaseTime($payload['rejected_at']);
        if ($at < $this->databaseTime($command->requested_at)
            || ($payload['reason'] === 'message_expired'
                && ($command->expires_at === null || $at < $this->databaseTime($command->expires_at)))) {
            throw $this->projectionConflict('Rejection predates the original request or expiration.');
        }
        $physicalEvidence = $connection->table('sync_ingest_events')
            ->where('aggregate_type', 'command')->where('aggregate_key', $payload['command_uuid'])
            ->whereIn('event_type', ['command.accepted', 'command.completed'])->lockForUpdate()->first();
        if ($command->status_key === 'acknowledged' || $command->acknowledged_at !== null || $physicalEvidence) {
            throw $this->projectionConflict('Physical acceptance contradicts a pre-dispatch rejection.');
        }
        if (in_array($command->status_key, self::TERMINAL_COMMAND_STATES, true)) {
            return;
        }
        if (! in_array($command->status_key, ['pending', 'sent'], true)) {
            throw $this->projectionConflict('The command lifecycle is incompatible.');
        }
        $conflict = $payload['reason'] === 'authority_conflict';
        $connection->table('actuator_commands')
            ->where('actuator_command_id', $command->actuator_command_id)->update([
                'status_key' => $conflict ? 'failed' : 'expired',
                'failed_at' => $conflict ? $at : null,
                'error_message' => $conflict ? 'CONTROL_AUTHORITY_CONFLICT' : 'COMMAND_EXPIRED_BEFORE_DISPATCH',
            ]);
    }

    private function projectActuatorState(ConnectionInterface $connection, array $event): void
    {
        $actuator = $connection->table('actuators')
            ->where('actuator_key', $event['payload']['actuator_key'])
            ->first();
        if ($actuator === null) {
            throw $this->projectionConflict('The actuator key is not present in Core.');
        }
        $state = $connection->table('actuator_states')
            ->where('actuator_id', $actuator->actuator_id)
            ->first();
        if ($state === null) {
            throw $this->projectionConflict('The actuator state row is missing.');
        }
        $occurredAt = $this->databaseTime($event['occurred_at']);
        if ($state->reported_at !== null && $occurredAt < $state->reported_at) {
            return;
        }
        $connection->table('actuator_states')
            ->where('actuator_id', $actuator->actuator_id)
            ->update([
                'reported_state' => $event['payload']['state'],
                'availability_key' => 'online',
                'reported_at' => $occurredAt,
                'last_seen_at' => $occurredAt,
            ]);
    }

    private function requireDosingRequest(ConnectionInterface $connection, array $event): void
    {
        if (! $connection->table('dosing_requests')
            ->where('request_uuid', $event['payload']['request_uuid'])
            ->exists()) {
            throw $this->projectionConflict('The dosing request is not present in Core.');
        }
    }

    private function projectNutrientApplication(
        ConnectionInterface $connection,
        array $event,
        string $receivedAt,
    ): void {
        $payload = $event['payload'];
        $request = $connection->table('dosing_requests as dr')
            ->join('nutrients as n', 'n.nutrient_id', '=', 'dr.nutrient_id')
            ->join('actuators as a', 'a.actuator_id', '=', 'dr.actuator_id')
            ->where('dr.request_uuid', $payload['request_uuid'])
            ->first([
                'dr.*', 'n.nutrient_key', 'a.actuator_key',
            ]);
        if ($request === null
            || $request->nutrient_key !== $payload['nutrient_key']
            || $request->actuator_key !== $payload['actuator_key']
            || abs((float) $request->amount_ml - (float) $payload['amount_ml']) >= 0.0005) {
            throw $this->projectionConflict('Nutrient evidence does not match its dosing intent.');
        }

        $existingApplication = $connection->table('nutrient_applications')
            ->where('application_uuid', $payload['application_uuid'])
            ->first();
        if ($request->status_key === 'completed') {
            if ($existingApplication !== null
                && $request->command_uuid === $payload['command_uuid']
                && (int) $request->nutrient_application_id
                    === (int) $existingApplication->nutrient_application_id) {
                return;
            }
            throw $this->projectionConflict('The dosing request is already completed differently.');
        }
        if (! in_array($request->status_key, ['pending', 'command_created'], true)
            || $existingApplication !== null
            || $connection->table('dosing_requests')
                ->where('command_uuid', $payload['command_uuid'])
                ->where('dosing_request_id', '<>', $request->dosing_request_id)
                ->exists()) {
            throw $this->projectionConflict('The dosing lifecycle or physical command conflicts.');
        }

        [, $cycleId] = $this->cycleAt($connection, $payload['applied_at']);
        $applicationId = $connection->table('nutrient_applications')->insertGetId([
            'application_uuid' => $payload['application_uuid'],
            'nutrient_id' => $request->nutrient_id,
            'actuator_id' => $request->actuator_id,
            'crop_cycle_id' => $cycleId,
            'requested_by_user_id' => $request->requested_by_user_id,
            'amount_ml' => $payload['amount_ml'],
            'evidence_basis' => $payload['evidence_basis'],
            'applied_at' => $this->databaseTime($payload['applied_at']),
            'recorded_at' => $receivedAt,
            'notes' => null,
        ]);
        $appliedAt = $this->databaseTime($payload['applied_at']);
        if ($appliedAt < $request->requested_at) {
            throw $this->projectionConflict('Nutrient evidence predates its request.');
        }
        $connection->table('dosing_requests')
            ->where('dosing_request_id', $request->dosing_request_id)
            ->update([
                'status_key' => 'completed',
                'command_uuid' => $payload['command_uuid'],
                'nutrient_application_id' => $applicationId,
                'correlated_at' => $appliedAt,
                'completed_at' => $appliedAt,
                'failed_at' => null,
                'error_message' => null,
                'updated_at' => $receivedAt,
            ]);
    }

    private function command(ConnectionInterface $connection, string $commandUuid): object
    {
        $command = $connection->table('actuator_commands')
            ->where('command_uuid', $commandUuid)
            ->lockForUpdate()
            ->first();
        if ($command === null) {
            throw $this->projectionConflict('The command is not present in Core.');
        }

        return $command;
    }

    private function cycleAt(ConnectionInterface $connection, string $timestamp): array
    {
        $at = $this->databaseTime($timestamp);
        $cycle = $connection->table('crop_cycles')
            ->where(function ($query) use ($at): void {
                $query->whereNull('started_at')->orWhere('started_at', '<=', $at);
            })
            ->where(function ($query) use ($at): void {
                $query->whereNull('ended_at')->orWhere('ended_at', '>=', $at);
            })
            ->orderByDesc('started_at')
            ->first(['crop_cycle_id', 'crop_id']);

        return $cycle === null
            ? [null, null]
            : [(int) $cycle->crop_id, (int) $cycle->crop_cycle_id];
    }

    private function receipt(
        string $eventUuid,
        string $status,
        string $receivedAt,
        ?string $errorCode = null,
        ?string $errorDetail = null,
    ): array {
        return [
            'event_uuid' => $eventUuid,
            'status' => $status,
            'received_at' => str_contains($receivedAt, 'T')
                ? $receivedAt
                : $this->databaseTimestampToUtc($receivedAt),
            'error_code' => $errorCode,
            'error_detail' => $errorDetail,
        ];
    }

    private function projectionConflict(string $detail): SyncContractException
    {
        return new SyncContractException('sync.event_payload_conflict', $detail);
    }

    private function databaseTime(string $timestamp): string
    {
        return CarbonImmutable::parse($timestamp)->utc()->format('Y-m-d H:i:s.u');
    }

    private function databaseTimestampToUtc(string $timestamp): string
    {
        return CoreValue::utc($timestamp) ?? throw new \LogicException('Receipt time is required.');
    }
}
