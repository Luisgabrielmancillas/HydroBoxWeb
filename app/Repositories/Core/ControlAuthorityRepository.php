<?php

namespace App\Repositories\Core;

use App\Exceptions\ApiV1Exception;
use App\Support\MqttV1\MqttContractException;
use App\Support\SyncV1\ControlAuthority;
use App\Support\SyncV1\SyncBatch;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Transactional metadata storage: no timers, MQTT, desired state or dispatch. */
final class ControlAuthorityRepository
{
    public function register(array $change): array
    {
        $hash = ControlAuthority::changeHash($change);
        $body = SyncBatch::canonicalJson($change);
        $db = $this->connection();
        try {
            return $db->transaction(function () use ($db, $change, $hash, $body): array {
                // A stable catalog row exists even before the first head. Locking
                // only a missing head would allow two concurrent initializations.
                $actuator = $db->table('actuators')->where('actuator_key', $change['actuator_key'])
                    ->lockForUpdate()->first();
                if ($actuator === null) {
                    $this->conflict();
                }
                $existing = $db->table('control_authority_changes')->where('change_uuid', $change['change_uuid'])
                    ->lockForUpdate()->first();
                if ($existing !== null) {
                    return $this->duplicate($existing, $body, $hash);
                }
                $head = $this->head($db, $change['site_key'], $change['device_key'], $actuator->actuator_id);
                ControlAuthority::validateTransition($change, $head === null ? null : json_decode($head->change_payload, true, flags: JSON_THROW_ON_ERROR));
                $commandId = null;
                if ($change['reason'] === 'local_command') {
                    $fact = $db->table('local_command_registrations as r')
                        ->join('actuator_commands as ac', 'ac.actuator_command_id', '=', 'r.actuator_command_id')
                        ->where('ac.command_uuid', $change['command_uuid'])
                        ->where('ac.actuator_id', $actuator->actuator_id)->where('ac.origin_key', 'edge_local')
                        ->where('r.site_key', $change['site_key'])->where('r.device_key', $change['device_key'])
                        ->first(['r.actuator_command_id', 'r.intent_payload']);
                    if ($fact === null) {
                        $this->conflict();
                    }
                    $intent = json_decode($fact->intent_payload, true, flags: JSON_THROW_ON_ERROR);
                    if (($intent['actor']['kind'] ?? null) !== 'local_recovery'
                        || ($intent['actuator_key'] ?? null) !== $change['actuator_key']) {
                        $this->conflict();
                    }
                    $commandId = $fact->actuator_command_id;
                    if ($db->table('control_authority_changes')->where('local_command_id', $commandId)->exists()) {
                        $this->conflict();
                    }
                }
                $now = CarbonImmutable::now('UTC');
                $db->table('control_authority_changes')->insert([
                    'change_uuid' => $change['change_uuid'], 'site_key' => $change['site_key'],
                    'device_key' => $change['device_key'], 'actuator_id' => $actuator->actuator_id,
                    'previous_change_uuid' => $change['previous_change_uuid'], 'mode_key' => $change['mode'],
                    'local_command_id' => $commandId, 'change_hash' => $hash, 'change_payload' => $body,
                    'registered_at' => $now->format('Y-m-d H:i:s.v'),
                ]);
                $scope = ['site_key' => $change['site_key'], 'device_key' => $change['device_key'],
                    'actuator_id' => $actuator->actuator_id];
                if ($head === null) {
                    $db->table('control_authority_heads')->insert([...$scope, 'change_uuid' => $change['change_uuid']]);
                } else {
                    $updated = $db->table('control_authority_heads')->where($scope)
                        ->where('change_uuid', $change['previous_change_uuid'])->update(['change_uuid' => $change['change_uuid']]);
                    if ($updated !== 1) {
                        $this->conflict();
                    }
                }

                return ['change_uuid' => $change['change_uuid'], 'status' => 'registered', 'change_hash' => $hash,
                    'registered_at' => $now->format('Y-m-d\TH:i:s.v\Z')];
            }, 3);
        } catch (UniqueConstraintViolationException $error) {
            // A UUID may race across catalog locks. Resolve only after rollback;
            // a duplicate old receipt never restores an old head.
            $winner = $db->table('control_authority_changes')->where('change_uuid', $change['change_uuid'])->first();
            if ($winner !== null) {
                return $this->duplicate($winner, $body, $hash);
            }
            $this->conflict();
        }
    }

    /** V2 creation calls this INSIDE its original transaction.
     * Not wired to HTTP/SCADA yet; never attach today's head to an old v1 row.
     */
    public function captureCommandPrecondition(int $commandId, string $siteKey, string $deviceKey): string
    {
        $db = $this->connection();
        if ($db->transactionLevel() === 0) {
            throw new LogicException('A command creation transaction is required.');
        }
        // Repeating this helper preserves the ORIGINAL snapshot, not the head now.
        $existing = $db->table('command_authority_preconditions')->where('actuator_command_id', $commandId)->first();
        if ($existing !== null) {
            if ($existing->site_key !== $siteKey || $existing->device_key !== $deviceKey) {
                $this->conflict();
            }

            return $existing->change_uuid;
        }
        $command = $db->table('actuator_commands')->where('actuator_command_id', $commandId)->first();
        if ($command === null || $command->origin_key !== 'central' || $command->command_key !== 'set_state') {
            $this->conflict();
        }
        $actuator = $db->table('actuators')->where('actuator_id', $command->actuator_id)->lockForUpdate()->first();
        if ($actuator === null || ! in_array($actuator->actuator_key, ['water_pump', 'led_lamp', 'fan'], true)) {
            $this->conflict();
        }
        $head = $this->head($db, $siteKey, $deviceKey, $actuator->actuator_id);
        if ($head === null || $head->mode_key !== 'automatic') {
            $this->conflict();
        }
        $db->table('command_authority_preconditions')->insert([
            'actuator_command_id' => $commandId, 'actuator_id' => $actuator->actuator_id,
            'site_key' => $siteKey, 'device_key' => $deviceKey, 'change_uuid' => $head->change_uuid,
        ]);

        return $head->change_uuid;
    }

    /** Compatibility guard for v1 transports on pre-v9 installations.
     * A DB error propagates; only an absent, not-yet-installed v9 table is optional.
     */
    public function hasCommandPrecondition(array $commandUuids): bool
    {
        $db = $this->connection();
        if (! $db->getSchemaBuilder()->hasTable('command_authority_preconditions')) {
            return false;
        }

        return $db->table('command_authority_preconditions as p')
            ->join('actuator_commands as ac', 'ac.actuator_command_id', '=', 'p.actuator_command_id')
            ->whereIn('ac.command_uuid', $commandUuids)->exists();
    }

    /** Read the immutable original intent/snapshot, never the current authority head. */
    public function commandEnvelope(string $commandUuid, CarbonImmutable $now): array
    {
        if (! $this->hasCommandPrecondition([$commandUuid])) {
            throw new MqttContractException('mqtt.payload_conflict', 'An original command precondition is required.');
        }
        $row = $this->connection()->table('command_authority_preconditions as p')
            ->join('actuator_commands as ac', 'ac.actuator_command_id', '=', 'p.actuator_command_id')
            ->join('actuators as a', 'a.actuator_id', '=', 'ac.actuator_id')
            ->where('ac.command_uuid', $commandUuid)->where('ac.origin_key', 'central')
            ->first(['ac.command_uuid', 'ac.command_key', 'ac.target_state', 'ac.duration_ms',
                'ac.requested_at', 'ac.expires_at', 'a.actuator_key', 'p.change_uuid', 'p.site_key', 'p.device_key']);
        if ($row === null) {
            throw new MqttContractException('mqtt.payload_conflict', 'An original central intent is required.');
        }
        $envelope = ControlAuthority::command([
            'command_uuid' => $row->command_uuid, 'actuator_key' => $row->actuator_key,
            'command_key' => $row->command_key,
            'target_state' => $row->target_state === null ? null : (int) $row->target_state,
            'duration_ms' => $row->duration_ms === null ? null : (int) $row->duration_ms,
            'requested_at' => CoreValue::utc($row->requested_at), 'expires_at' => CoreValue::utc($row->expires_at),
        ], $row->site_key, $row->device_key, $row->change_uuid);
        ControlAuthority::validateCommand(ControlAuthority::commandTopic($row->site_key, $row->device_key), $envelope, $now);

        return $envelope;
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection(config('hydrobox.core_connection'));
    }

    private function head(ConnectionInterface $db, string $site, string $device, int $actuator): ?object
    {
        return $db->table('control_authority_heads as h')
            ->join('control_authority_changes as c', 'c.change_uuid', '=', 'h.change_uuid')
            ->where('h.site_key', $site)->where('h.device_key', $device)->where('h.actuator_id', $actuator)
            ->lockForUpdate()->first(['c.change_uuid', 'c.mode_key', 'c.change_payload']);
    }

    private function duplicate(object $row, string $body, string $hash): array
    {
        if ($row->change_hash !== $hash || $row->change_payload !== $body) {
            $this->conflict();
        }

        return ['change_uuid' => $row->change_uuid, 'status' => 'duplicate', 'change_hash' => $hash,
            'registered_at' => CarbonImmutable::parse($row->registered_at, 'UTC')->format('Y-m-d\TH:i:s.v\Z')];
    }

    private function conflict(): never
    {
        throw new ApiV1Exception(409, 'sync.authority_conflict', 'Authority conflict',
            'The original fact or control authority precondition does not match.');
    }
}
