<?php

namespace App\Repositories\Core;

use App\Exceptions\ApiV1Exception;
use App\Support\SyncV1\LocalCommandRegistration;
use App\Support\SyncV1\SyncBatch;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Imports an admitted fact. Never use ControlRepository or the MQTT outbox here. */
final class LocalCommandRegistrationRepository
{
    public function register(string $siteKey, string $deviceKey, array $intent): array
    {
        LocalCommandRegistration::validate($intent, $deviceKey);
        $body = SyncBatch::canonicalJson($intent);
        $hash = hash('sha256', $body);
        $connection = DB::connection(config('hydrobox.core_connection'));
        $existing = $this->find($connection, $intent['command_uuid']);
        if ($existing !== null) {
            return $this->duplicate($existing, $siteKey, $deviceKey, $body, $hash);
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
            return $connection->transaction(function () use ($connection, $intent, $siteKey, $deviceKey, $body, $hash, $now, $admitted, $expires, $actuatorId): array {
                $id = $connection->table('actuator_commands')->insertGetId([
                    'command_uuid' => $intent['command_uuid'],
                    'actuator_id' => $actuatorId,
                    'requested_by_user_id' => null,
                    'origin_key' => 'edge_local',
                    'command_key' => $intent['command_key'],
                    'target_state' => $intent['target_state'],
                    'duration_ms' => null,
                    'status_key' => 'pending',
                    'requested_at' => $admitted->format('Y-m-d H:i:s.u'),
                    'expires_at' => $expires->format('Y-m-d H:i:s.u'),
                ]);
                $connection->table('local_command_registrations')->insert([
                    'actuator_command_id' => $id, 'site_key' => $siteKey,
                    'device_key' => $deviceKey, 'intent_hash' => $hash,
                    'intent_payload' => $body, 'registered_at' => $now->format('Y-m-d H:i:s.v'),
                ]);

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
                return $this->duplicate($winner, $siteKey, $deviceKey, $body, $hash);
            }
            throw $exception;
        }
    }

    private function find(ConnectionInterface $connection, string $uuid): ?object
    {
        return $connection->table('actuator_commands as ac')
            ->leftJoin('local_command_registrations as r', 'r.actuator_command_id', '=', 'ac.actuator_command_id')
            ->where('ac.command_uuid', $uuid)
            ->first(['ac.command_uuid', 'ac.origin_key', 'r.site_key', 'r.device_key',
                'r.intent_hash', 'r.intent_payload', 'r.registered_at']);
    }

    private function duplicate(object $row, string $siteKey, string $deviceKey, string $body, string $hash): array
    {
        if ($row->origin_key !== 'edge_local' || $row->site_key !== $siteKey
            || $row->device_key !== $deviceKey || $row->intent_hash !== $hash
            || $row->intent_payload !== $body || $row->registered_at === null) {
            throw new ApiV1Exception(409, 'request.idempotency_conflict', 'Idempotency conflict',
                'The command UUID already belongs to another intent or origin.');
        }

        return [
            'command_uuid' => $row->command_uuid, 'status' => 'duplicate',
            'intent_hash' => $row->intent_hash,
            'registered_at' => CarbonImmutable::parse($row->registered_at, 'UTC')->format('Y-m-d\TH:i:s.v\Z'),
        ];
    }
}
