<?php

namespace App\Repositories\Core;

use App\Exceptions\ApiV1Exception;
use App\Support\ApiV1\CursorCodec;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AlertRepository
{
    private function connection(): ConnectionInterface
    {
        return DB::connection(config('hydrobox.core_connection'));
    }

    public function openCount(): int
    {
        return $this->connection()->table('alerts')->where('status_key', 'open')->count();
    }

    public function page(int $limit, ?string $cursor, ?string $status, ?string $severity): array
    {
        $decoded = CursorCodec::decode($cursor);
        if ($decoded !== null && (! isset($decoded['at'], $decoded['uuid']))) {
            throw $this->validation('cursor', 'The cursor is invalid or no longer usable.');
        }

        $query = $this->connection()->table('alerts');
        if ($status !== null) {
            $query->where('status_key', $status);
        }
        if ($severity !== null) {
            $query->where('severity_key', $severity);
        }
        if ($decoded !== null) {
            $query->where(function ($query) use ($decoded): void {
                $query->where('last_occurred_at', '<', $decoded['at'])
                    ->orWhere(function ($query) use ($decoded): void {
                        $query->where('last_occurred_at', '=', $decoded['at'])
                            ->where('alert_uuid', '<', $decoded['uuid']);
                    });
            });
        }

        $rows = $query->orderByDesc('last_occurred_at')
            ->orderByDesc('alert_uuid')
            ->limit($limit + 1)
            ->get();
        $hasMore = $rows->count() > $limit;
        $visible = $rows->take($limit);
        $last = $visible->last();

        return [
            'items' => $visible->map(fn (object $row): array => $this->map($row))->all(),
            'has_more' => $hasMore,
            'next_cursor' => $hasMore && $last !== null
                ? CursorCodec::encode([
                    'at' => (string) $last->last_occurred_at,
                    'uuid' => (string) $last->alert_uuid,
                ])
                : null,
        ];
    }

    public function acknowledge(string $alertUuid, string $actorUuid, string $idempotencyKey): array
    {
        return $this->connection()->transaction(function (ConnectionInterface $connection) use ($alertUuid, $actorUuid, $idempotencyKey): array {
            $replay = $connection->table('alert_acknowledgements as aa')
                ->join('alerts as a', 'a.alert_id', '=', 'aa.alert_id')
                ->where('aa.actor_type', 'api_user')
                ->where('aa.actor_key', $actorUuid)
                ->where('aa.idempotency_key', $idempotencyKey)
                ->select('a.alert_uuid')
                ->first();
            if ($replay !== null) {
                if ($replay->alert_uuid !== $alertUuid) {
                    throw new ApiV1Exception(
                        409,
                        'request.idempotency_conflict',
                        'Idempotency conflict',
                        'The Idempotency-Key already belongs to another alert acknowledgement.',
                    );
                }

                return ['alert' => $this->find($alertUuid), 'idempotent_replay' => true];
            }

            $alert = $connection->table('alerts')
                ->where('alert_uuid', $alertUuid)
                ->lockForUpdate()
                ->first();
            if ($alert === null) {
                throw new ApiV1Exception(404, 'resource.not_found', 'Resource not found', 'The requested alert was not found.');
            }
            if ($alert->status_key === 'resolved') {
                throw $this->lifecycleConflict('A resolved alert cannot be acknowledged.');
            }
            if ($alert->status_key === 'acknowledged') {
                throw $this->lifecycleConflict('The alert was already acknowledged with another identity.');
            }

            $this->recordAcknowledgement($connection, $alert, $actorUuid, $idempotencyKey, now('UTC')->format('Y-m-d H:i:s.u'));

            return ['alert' => $this->find($alertUuid), 'idempotent_replay' => false];
        }, 3);
    }

    public function acknowledgeOpen(string $actorUuid): int
    {
        return $this->connection()->transaction(function (ConnectionInterface $connection) use ($actorUuid): int {
            $open = $connection->table('alerts')->where('status_key', 'open')->orderBy('alert_id')->lockForUpdate()->get();
            $at = now('UTC')->format('Y-m-d H:i:s.u');
            foreach ($open as $alert) {
                $this->recordAcknowledgement($connection, $alert, $actorUuid, (string) Str::uuid(), $at);
            }

            return $open->count();
        });
    }

    private function recordAcknowledgement(ConnectionInterface $connection, object $alert, string $actorUuid, string $idempotencyKey, string $now): void
    {
        $connection->table('alert_acknowledgements')->insert([
            'acknowledgement_uuid' => (string) Str::uuid(),
            'alert_id' => $alert->alert_id,
            'idempotency_key' => $idempotencyKey,
            'actor_type' => 'api_user',
            'actor_key' => $actorUuid,
            'acknowledged_by_user_id' => null,
            'acknowledged_at' => $now,
        ]);
        $connection->table('alerts')->where('alert_id', $alert->alert_id)->update([
            'status_key' => 'acknowledged',
            'acknowledged_at' => $now,
        ]);
        $connection->table('alert_events')->insert([
            'event_uuid' => (string) Str::uuid(),
            'alert_id' => $alert->alert_id,
            'event_key' => 'acknowledged',
            'severity_key' => $alert->severity_key,
            'reason_code' => 'USER_ACKNOWLEDGED',
            'actor_type' => 'api_user',
            'actor_key' => $actorUuid,
            'actor_user_id' => null,
            'correlation_uuid' => $alert->correlation_uuid,
            'occurred_at' => $now,
        ]);
    }

    public function find(string $alertUuid): ?array
    {
        $row = $this->connection()->table('alerts')
            ->where('alert_uuid', $alertUuid)
            ->first();

        return $row === null ? null : $this->map($row);
    }

    private function map(object $row): array
    {
        return [
            'alert_uuid' => $row->alert_uuid,
            'alert_key' => $row->alert_key,
            'severity' => $row->severity_key,
            'subject_type' => $row->subject_type,
            'subject_key' => $row->subject_key,
            'status_key' => $row->status_key,
            'summary' => $row->summary,
            'detail' => $row->detail,
            'occurrence_count' => (int) $row->occurrence_count,
            'occurred_at' => CoreValue::utc($row->last_occurred_at),
            'first_occurred_at' => CoreValue::utc($row->first_occurred_at),
            'last_occurred_at' => CoreValue::utc($row->last_occurred_at),
            'acknowledged_at' => CoreValue::utc($row->acknowledged_at),
            'resolved_at' => CoreValue::utc($row->resolved_at),
            'correlation_uuid' => $row->correlation_uuid,
        ];
    }

    private function validation(string $field, string $message): ApiV1Exception
    {
        return new ApiV1Exception(422, 'request.validation_failed', 'Validation failed', $message, [$field => [$message]]);
    }

    private function lifecycleConflict(string $detail): ApiV1Exception
    {
        return new ApiV1Exception(409, 'alert.lifecycle_conflict', 'Alert lifecycle conflict', $detail);
    }
}
