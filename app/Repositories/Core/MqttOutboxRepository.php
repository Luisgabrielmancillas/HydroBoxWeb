<?php

namespace App\Repositories\Core;

use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

final class MqttOutboxRepository
{
    private const TERMINAL_AT = '9999-12-31 23:59:59.999999';

    private function connection(): ConnectionInterface
    {
        return DB::connection(config('hydrobox.core_connection'));
    }

    public function isLocalCommand(array $identities): bool
    {
        return $this->connection()->table('actuator_commands')
            ->whereIn('command_uuid', $identities)->where('origin_key', 'edge_local')->exists();
    }

    public function claim(CarbonImmutable $now, int $limit, int $leaseSeconds): array
    {
        return $this->connection()->transaction(function () use ($now, $limit, $leaseSeconds): array {
            $connection = $this->connection();
            $query = $connection->table('sync_outbox')
                ->whereIn('event_type', ['mqtt.command.requested', 'mqtt.dosing.requested'])
                ->whereIn('status_key', ['pending', 'error', 'processing'])
                ->where('next_attempt_at', '<=', $now->format('Y-m-d H:i:s.u'))
                ->where(function ($query): void {
                    $query->whereNull('last_error')
                        ->orWhereNotIn('last_error', ['mqtt.message_expired', 'mqtt.payload_invalid', 'mqtt.payload_conflict', 'mqtt.local_command_not_dispatchable']);
                })
                ->orderBy('next_attempt_at')
                ->orderBy('sync_outbox_id')
                ->limit($limit);
            if ($connection->getDriverName() !== 'sqlite') {
                $query->lockForUpdate();
            }
            $rows = $query->get();
            $leaseUntil = $now->addSeconds($leaseSeconds)->format('Y-m-d H:i:s.u');
            $claimed = [];
            foreach ($rows as $row) {
                $attempt = (int) $row->attempt_count + 1;
                $updated = $connection->table('sync_outbox')
                    ->where('sync_outbox_id', $row->sync_outbox_id)
                    ->whereIn('status_key', ['pending', 'error', 'processing'])
                    ->update([
                        'status_key' => 'processing',
                        'attempt_count' => $attempt,
                        'last_attempt_at' => $now->format('Y-m-d H:i:s.u'),
                        'next_attempt_at' => $leaseUntil,
                        'last_error' => null,
                    ]);
                if ($updated === 1) {
                    $claimed[] = [
                        'event_uuid' => $row->event_uuid,
                        'event_type' => $row->event_type,
                        'aggregate_type' => $row->aggregate_type,
                        'aggregate_key' => $row->aggregate_key,
                        'source_key' => $row->source_key,
                        'payload_version' => (int) $row->payload_version,
                        'payload' => $row->payload,
                        'occurred_at' => $row->occurred_at,
                        'attempt' => $attempt,
                    ];
                }
            }

            return $claimed;
        }, 3);
    }

    public function markTransportAccepted(string $eventUuid, CarbonImmutable $now): bool
    {
        return $this->connection()->transaction(function () use ($eventUuid, $now): bool {
            $connection = $this->connection();
            $row = $connection->table('sync_outbox')
                ->where('event_uuid', $eventUuid)
                ->where('status_key', 'processing')
                ->first(['event_type', 'aggregate_key']);
            if ($row === null) {
                return false;
            }

            $at = $now->format('Y-m-d H:i:s.u');
            $updated = $connection->table('sync_outbox')
                ->where('event_uuid', $eventUuid)
                ->where('status_key', 'processing')
                ->update([
                    'status_key' => 'synced',
                    'synced_at' => $at,
                    'last_error' => null,
                ]);
            if ($updated !== 1) {
                return false;
            }
            if ($row->event_type === 'mqtt.command.requested') {
                $connection->table('actuator_commands')
                    ->where('command_uuid', $row->aggregate_key)
                    ->where('origin_key', 'central')
                    ->where('status_key', 'pending')
                    ->update(['status_key' => 'sent', 'sent_at' => $at]);
            }

            return true;
        }, 3);
    }

    public function markRetry(string $eventUuid, string $errorCode, CarbonImmutable $nextAttempt): bool
    {
        return $this->connection()->table('sync_outbox')
            ->where('event_uuid', $eventUuid)
            ->where('status_key', 'processing')
            ->update([
                'status_key' => 'error',
                'next_attempt_at' => $nextAttempt->format('Y-m-d H:i:s.u'),
                'last_error' => $errorCode,
            ]) === 1;
    }

    public function markTerminal(string $eventUuid, string $errorCode, CarbonImmutable $now): bool
    {
        return $this->connection()->transaction(function () use ($eventUuid, $errorCode, $now): bool {
            $connection = $this->connection();
            $row = $connection->table('sync_outbox')
                ->where('event_uuid', $eventUuid)
                ->where('status_key', 'processing')
                ->first(['event_type', 'aggregate_key']);
            if ($row === null) {
                return false;
            }
            $updated = $connection->table('sync_outbox')
                ->where('event_uuid', $eventUuid)
                ->where('status_key', 'processing')
                ->update([
                    'status_key' => 'error',
                    'next_attempt_at' => self::TERMINAL_AT,
                    'last_error' => $errorCode,
                ]);
            if ($updated !== 1) {
                return false;
            }

            $status = $errorCode === 'mqtt.message_expired' ? 'expired' : 'failed';
            $at = $now->format('Y-m-d H:i:s.u');
            if ($row->event_type === 'mqtt.command.requested') {
                $changes = $status === 'expired'
                    ? ['status_key' => 'expired', 'error_message' => $errorCode]
                    : ['status_key' => 'failed', 'failed_at' => $at, 'error_message' => $errorCode];
                $connection->table('actuator_commands')
                    ->where('command_uuid', $row->aggregate_key)
                    ->where('origin_key', 'central')
                    ->where('status_key', 'pending')
                    ->update($changes);
            } elseif ($row->event_type === 'mqtt.dosing.requested') {
                $changes = $status === 'expired'
                    ? ['status_key' => 'expired', 'failed_at' => null, 'error_message' => null]
                    : ['status_key' => 'failed', 'failed_at' => $at, 'error_message' => $errorCode];
                $connection->table('dosing_requests')
                    ->where('request_uuid', $row->aggregate_key)
                    ->where('status_key', 'pending')
                    ->update($changes);
            }

            return true;
        }, 3);
    }
}
