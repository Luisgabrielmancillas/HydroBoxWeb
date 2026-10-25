<?php

namespace App\Repositories\Core;

use App\Exceptions\ApiV1Exception;
use App\Services\MqttV1\MqttIntentOutbox;
use App\Support\ApiV1\CursorCodec;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class ControlRepository
{
    public function __construct(private readonly MqttIntentOutbox $mqttOutbox) {}

    private function connection(): ConnectionInterface
    {
        return DB::connection(config('hydrobox.core_connection'));
    }

    public function commandPage(int $limit, ?string $cursor): array
    {
        return $this->page(
            $this->commandQuery(), $limit, $cursor, 'ac.requested_at',
            'ac.command_uuid', fn (object $row): array => $this->mapCommand($row),
        );
    }

    public function findCommand(string $uuid): ?array
    {
        $row = $this->commandQuery()->where('ac.command_uuid', $uuid)->first();

        return $row === null ? null : $this->mapCommand($row);
    }

    public function createCommand(array $payload): array
    {
        return $this->createCommandIntent($payload, null);
    }

    /** Prepared v2 creation seam, NOT called by HTTP/SCADA yet.
     * Edge v2 ingress and legacy isolation must be ready before activation.
     */
    public function createAuthorityCommand(array $payload): array
    {
        $site = config('hydrobox.core_site_key');
        $device = config('hydrobox.core_device_key');
        if (! is_string($site) || ! is_string($device)
            || preg_match('/^[a-z][a-z0-9_-]{2,63}$/D', $site) !== 1
            || preg_match('/^[a-z][a-z0-9_-]{2,63}$/D', $device) !== 1) {
            throw new ApiV1Exception(503, 'sync.config_invalid', 'Configuration unavailable',
                'Control authority requires a configured site and device.');
        }
        if (($payload['command_key'] ?? null) !== 'set_state'
            || ! in_array($payload['actuator_key'] ?? null, ['water_pump', 'led_lamp', 'fan'], true)
            || ! in_array($payload['target_state'] ?? null, [0, 1], true)
            || isset($payload['duration_ms']) || array_key_exists('authority_change_uuid', $payload)) {
            throw $this->validation('command_key', 'Only reversible set_state intents without a caller-supplied authority are supported.');
        }
        if (! is_string($payload['command_uuid'] ?? null)
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $payload['command_uuid']) !== 1) {
            throw $this->validation('command_uuid', 'A canonical command UUID is required.');
        }

        return $this->createCommandIntent($payload, [$site, $device]);
    }

    private function createCommandIntent(array $payload, ?array $authorityScope): array
    {
        $existing = $this->findCommand($payload['command_uuid']);
        if ($existing !== null) {
            return $this->resolveExistingCommandIntent($existing, $payload, $authorityScope);
        }

        $connection = $this->connection();
        $actuator = $connection->table('actuators')
            ->where('actuator_key', $payload['actuator_key'])
            ->where('is_active', true)
            ->first();
        if ($actuator === null) {
            throw $this->validation('actuator_key', 'The selected actuator_key is invalid.');
        }

        $now = now('UTC');
        $expires = CarbonImmutable::parse($payload['expires_at'])->utc();
        if ($expires->lessThanOrEqualTo($now)) {
            throw $this->validation('expires_at', 'expires_at must be in the future.');
        }

        try {
            $connection->transaction(function () use ($connection, $payload, $actuator, $now, $expires, $authorityScope): void {
                if ($authorityScope !== null) {
                    // Match authority registration's lock order, before inserting
                    // an intent or touching desired state. The lock lasts to commit.
                    $locked = $connection->table('actuators')->where('actuator_id', $actuator->actuator_id)
                        ->lockForUpdate()->first();
                    if ($locked === null || ! $locked->is_active) {
                        throw $this->validation('actuator_key', 'The selected actuator_key is invalid.');
                    }
                }
                $commandId = $connection->table('actuator_commands')->insertGetId([
                    'command_uuid' => $payload['command_uuid'],
                    'actuator_id' => $actuator->actuator_id,
                    'requested_by_user_id' => null,
                    'command_key' => $payload['command_key'],
                    'target_state' => $payload['target_state'] ?? null,
                    'duration_ms' => $payload['duration_ms'] ?? null,
                    'status_key' => 'pending',
                    'requested_at' => $now->format('Y-m-d H:i:s.u'),
                    'expires_at' => $expires->format('Y-m-d H:i:s.u'),
                ]);

                if ($authorityScope !== null) {
                    app(ControlAuthorityRepository::class)->captureCommandPrecondition(
                        $commandId, $authorityScope[0], $authorityScope[1],
                    );
                }

                if ($payload['command_key'] === 'set_state') {
                    $connection->table('actuator_states')
                        ->where('actuator_id', $actuator->actuator_id)
                        ->update([
                            'desired_state' => (int) $payload['target_state'],
                            'desired_changed_at' => $now->format('Y-m-d H:i:s.u'),
                        ]);
                }

                if ($authorityScope === null) {
                    $this->mqttOutbox->appendCommand(
                        $connection,
                        [...$payload, 'expires_at' => $expires],
                        CarbonImmutable::instance($now),
                    );
                } else {
                    $this->mqttOutbox->appendAuthorityCommand($connection, $payload['command_uuid'], CarbonImmutable::instance($now));
                }
            }, 3);
        } catch (QueryException $exception) {
            $existing = $this->findCommand($payload['command_uuid']);
            if ($existing !== null) {
                return $this->resolveExistingCommandIntent($existing, $payload, $authorityScope);
            }
            throw $exception;
        }

        return $this->findCommand($payload['command_uuid']);
    }

    public function createDosingRequest(array $payload): array
    {
        $existing = $this->findDosingRequest($payload['request_uuid']);
        if ($existing !== null) {
            return $this->resolveExistingDosing($existing, $payload);
        }

        $connection = $this->connection();
        $nutrient = $connection->table('nutrients as n')
            ->join('actuators as a', 'a.actuator_id', '=', 'n.dosing_actuator_id')
            ->where('n.nutrient_key', $payload['nutrient_key'])
            ->where('n.is_active', true)
            ->where('a.is_active', true)
            ->first(['n.nutrient_id', 'n.dosing_actuator_id', 'a.actuator_key']);
        if ($nutrient === null) {
            throw $this->validation('nutrient_key', 'The selected nutrient_key is invalid.');
        }

        $now = now('UTC');
        $expires = CarbonImmutable::parse($payload['expires_at'])->utc();
        if ($expires->lessThanOrEqualTo($now)) {
            throw $this->validation('expires_at', 'expires_at must be in the future.');
        }

        try {
            $connection->transaction(function () use ($connection, $payload, $nutrient, $now, $expires): void {
                $connection->table('dosing_requests')->insert([
                    'request_uuid' => $payload['request_uuid'],
                    'nutrient_id' => $nutrient->nutrient_id,
                    'actuator_id' => $nutrient->dosing_actuator_id,
                    'requested_by_user_id' => null,
                    'amount_ml' => $payload['amount_ml'],
                    'status_key' => 'pending',
                    'requested_at' => $now->format('Y-m-d H:i:s.u'),
                    'expires_at' => $expires->format('Y-m-d H:i:s.u'),
                    'created_at' => $now->format('Y-m-d H:i:s.u'),
                    'updated_at' => null,
                ]);

                $this->mqttOutbox->appendDosing(
                    $connection,
                    [...$payload, 'expires_at' => $expires],
                    $nutrient->actuator_key,
                    CarbonImmutable::instance($now),
                );
            }, 3);
        } catch (QueryException $exception) {
            $existing = $this->findDosingRequest($payload['request_uuid']);
            if ($existing !== null) {
                return $this->resolveExistingDosing($existing, $payload);
            }
            throw $exception;
        }

        return $this->findDosingRequest($payload['request_uuid']);
    }

    public function findDosingRequest(string $uuid): ?array
    {
        $row = $this->dosingQuery()->where('dr.request_uuid', $uuid)->first();

        return $row === null ? null : $this->mapDosing($row);
    }

    public function nutrientApplicationPage(int $limit, ?string $cursor): array
    {
        $query = $this->connection()->table('nutrient_applications as na')
            ->join('nutrients as n', 'n.nutrient_id', '=', 'na.nutrient_id')
            ->join('actuators as a', 'a.actuator_id', '=', 'na.actuator_id')
            ->select([
                'na.application_uuid', 'n.nutrient_key', 'a.actuator_key',
                'na.amount_ml', 'na.evidence_basis', 'na.applied_at',
            ]);

        return $this->page(
            $query, $limit, $cursor, 'na.applied_at', 'na.application_uuid',
            fn (object $row): array => [
                'application_uuid' => $row->application_uuid,
                'nutrient_key' => $row->nutrient_key,
                'actuator_key' => $row->actuator_key,
                'amount_ml' => (float) $row->amount_ml,
                'applied_at' => CoreValue::utc($row->applied_at),
                'evidence_basis' => $row->evidence_basis,
            ],
        );
    }

    private function commandQuery()
    {
        return $this->connection()->table('actuator_commands as ac')
            ->join('actuators as a', 'a.actuator_id', '=', 'ac.actuator_id')
            ->leftJoin('actuator_states as s', 's.actuator_id', '=', 'ac.actuator_id')
            ->select([
                'ac.command_uuid', 'a.actuator_key', 'ac.command_key',
                'ac.target_state', 'ac.duration_ms', 'ac.status_key',
                'ac.requested_at', 'ac.sent_at', 'ac.acknowledged_at',
                'ac.failed_at', 'ac.expires_at', 'ac.error_message',
                's.reported_state',
            ]);
    }

    private function dosingQuery()
    {
        return $this->connection()->table('dosing_requests as dr')
            ->join('nutrients as n', 'n.nutrient_id', '=', 'dr.nutrient_id')
            ->join('actuators as a', 'a.actuator_id', '=', 'dr.actuator_id')
            ->leftJoin('actuator_commands as ac', 'ac.actuator_command_id', '=', 'dr.actuator_command_id')
            ->leftJoin('nutrient_applications as na', 'na.nutrient_application_id', '=', 'dr.nutrient_application_id')
            ->select([
                'dr.request_uuid', 'n.nutrient_key', 'a.actuator_key',
                'dr.amount_ml', 'dr.status_key', 'dr.command_uuid',
                'na.application_uuid', 'dr.requested_at', 'dr.expires_at',
                'dr.correlated_at', 'dr.completed_at', 'dr.failed_at',
                'dr.error_message', 'dr.updated_at',
            ]);
    }

    private function mapCommand(object $row): array
    {
        return [
            'command_uuid' => $row->command_uuid,
            'actuator_key' => $row->actuator_key,
            'command_key' => $row->command_key,
            'target_state' => $row->target_state === null ? null : (int) $row->target_state,
            'duration_ms' => $row->duration_ms === null ? null : (int) $row->duration_ms,
            'status_key' => $row->status_key,
            'requested_at' => CoreValue::utc($row->requested_at),
            'sent_at' => CoreValue::utc($row->sent_at),
            'acknowledged_at' => CoreValue::utc($row->acknowledged_at),
            'failed_at' => CoreValue::utc($row->failed_at),
            'expires_at' => CoreValue::utc($row->expires_at),
            'error_code' => null,
            'error_message' => $row->error_message,
            'physical_evidence' => [
                'accepted_at' => null,
                'completed_at' => CoreValue::utc($row->acknowledged_at),
                'completion_basis' => null,
                'reported_state' => $row->reported_state === null ? null : (int) $row->reported_state,
            ],
        ];
    }

    private function mapDosing(object $row): array
    {
        return [
            'request_uuid' => $row->request_uuid,
            'nutrient_key' => $row->nutrient_key,
            'actuator_key' => $row->actuator_key,
            'amount_ml' => (float) $row->amount_ml,
            'status_key' => $row->status_key,
            'command_uuid' => $row->command_uuid,
            'application_uuid' => $row->application_uuid,
            'requested_at' => CoreValue::utc($row->requested_at),
            'expires_at' => CoreValue::utc($row->expires_at),
            'correlated_at' => CoreValue::utc($row->correlated_at),
            'completed_at' => CoreValue::utc($row->completed_at),
            'failed_at' => CoreValue::utc($row->failed_at),
            'error_message' => $row->error_message,
            'updated_at' => CoreValue::utc($row->updated_at ?? $row->requested_at),
        ];
    }

    private function page($query, int $limit, ?string $cursor, string $timeColumn, string $uuidColumn, callable $mapper): array
    {
        $decoded = CursorCodec::decode($cursor);
        if ($decoded !== null && (! isset($decoded['at'], $decoded['uuid']))) {
            throw $this->validation('cursor', 'The cursor is invalid or no longer usable.');
        }
        if ($decoded !== null) {
            $query->where(function ($query) use ($decoded, $timeColumn, $uuidColumn): void {
                $query->where($timeColumn, '<', $decoded['at'])
                    ->orWhere(function ($query) use ($decoded, $timeColumn, $uuidColumn): void {
                        $query->where($timeColumn, '=', $decoded['at'])
                            ->where($uuidColumn, '<', $decoded['uuid']);
                    });
            });
        }
        $rows = $query->orderByDesc($timeColumn)->orderByDesc($uuidColumn)->limit($limit + 1)->get();
        $hasMore = $rows->count() > $limit;
        $visible = $rows->take($limit);
        $last = $visible->last();

        return [
            'items' => $visible->map($mapper)->all(),
            'has_more' => $hasMore,
            'next_cursor' => $hasMore && $last !== null
                ? CursorCodec::encode(['at' => (string) data_get($last, str($timeColumn)->after('.')->toString()), 'uuid' => (string) data_get($last, str($uuidColumn)->after('.')->toString())])
                : null,
        ];
    }

    private function resolveExistingCommand(array $existing, array $payload): array
    {
        // Matching physical fields must not adopt a historical local UUID.
        if ($this->connection()->table('actuator_commands')
            ->where('command_uuid', $payload['command_uuid'])
            ->where('origin_key', 'edge_local')->exists()) {
            throw $this->idempotencyConflict('command_uuid');
        }

        $same = $existing['actuator_key'] === $payload['actuator_key']
            && $existing['command_key'] === $payload['command_key']
            && $existing['target_state'] === ($payload['target_state'] ?? null)
            && $existing['duration_ms'] === ($payload['duration_ms'] ?? null)
            && $existing['expires_at'] === CoreValue::utc($payload['expires_at']);
        if (! $same) {
            throw $this->idempotencyConflict('command_uuid');
        }

        return $existing;
    }

    private function resolveExistingCommandIntent(array $existing, array $payload, ?array $authorityScope): array
    {
        $resolved = $this->resolveExistingCommand($existing, $payload);
        if ($authorityScope !== null) {
            $snapshot = $this->connection()->table('command_authority_preconditions as p')
                ->join('actuator_commands as ac', 'ac.actuator_command_id', '=', 'p.actuator_command_id')
                ->where('ac.command_uuid', $payload['command_uuid'])->first(['p.site_key', 'p.device_key']);
            if ($snapshot === null || $snapshot->site_key !== $authorityScope[0] || $snapshot->device_key !== $authorityScope[1]) {
                throw $this->idempotencyConflict('command_uuid');
            }
            // No capture here: retries must not acquire today's head or upgrade v1.
        }

        return $resolved;
    }

    private function resolveExistingDosing(array $existing, array $payload): array
    {
        $same = $existing['nutrient_key'] === $payload['nutrient_key']
            && abs($existing['amount_ml'] - (float) $payload['amount_ml']) < 0.0005
            && $existing['expires_at'] === CoreValue::utc($payload['expires_at']);
        if (! $same) {
            throw $this->idempotencyConflict('request_uuid');
        }

        return $existing;
    }

    private function validation(string $field, string $message): ApiV1Exception
    {
        return new ApiV1Exception(422, 'request.validation_failed', 'Validation failed', $message, [$field => [$message]]);
    }

    private function idempotencyConflict(string $field): ApiV1Exception
    {
        return new ApiV1Exception(409, 'request.idempotency_conflict', 'Idempotency conflict', "The {$field} already exists with a different intent.");
    }
}
