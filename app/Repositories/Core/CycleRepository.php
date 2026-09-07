<?php

namespace App\Repositories\Core;

use App\Exceptions\ApiV1Exception;
use App\Support\ApiV1\CursorCodec;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class CycleRepository
{
    private function connection(): ConnectionInterface
    {
        return DB::connection(config('hydrobox.core_connection'));
    }

    public function page(int $limit, ?string $cursor, ?bool $active): array
    {
        $decoded = CursorCodec::decode($cursor);
        $query = $this->baseQuery()
            ->orderByDesc('cc.created_at')
            ->orderByDesc('cc.cycle_uuid');

        if ($active !== null) {
            $query->where('cc.is_active', $active);
        }

        if ($decoded !== null) {
            if (! isset($decoded['created_at'], $decoded['cycle_uuid'])) {
                throw $this->invalidCursor();
            }

            $query->where(function ($query) use ($decoded): void {
                $query->where('cc.created_at', '<', $decoded['created_at'])
                    ->orWhere(function ($query) use ($decoded): void {
                        $query->where('cc.created_at', '=', $decoded['created_at'])
                            ->where('cc.cycle_uuid', '<', $decoded['cycle_uuid']);
                    });
            });
        }

        $rows = $query->limit($limit + 1)->get();
        $hasMore = $rows->count() > $limit;
        $items = $rows->take($limit)->map(fn (object $row): array => $this->map($row))->all();
        $last = $rows->take($limit)->last();

        return [
            'items' => $items,
            'has_more' => $hasMore,
            'next_cursor' => $hasMore && $last !== null
                ? CursorCodec::encode([
                    'created_at' => (string) $last->created_at,
                    'cycle_uuid' => $last->cycle_uuid,
                ])
                : null,
        ];
    }

    public function find(string $cycleUuid): ?array
    {
        $row = $this->baseQuery()->where('cc.cycle_uuid', $cycleUuid)->first();

        return $row === null ? null : $this->map($row);
    }

    public function create(array $payload): array
    {
        $connection = $this->connection();
        $existing = $this->find($payload['cycle_uuid']);
        if ($existing !== null) {
            return $this->resolveExistingIntent($existing, $payload);
        }

        $cropId = $connection->table('crops')
            ->where('crop_key', $payload['crop_key'])
            ->value('crop_id');

        if ($cropId === null) {
            throw new ApiV1Exception(422, 'request.validation_failed', 'Validation failed', 'The crop_key is unknown.', [
                'crop_key' => ['The selected crop_key is invalid.'],
            ]);
        }

        if ((bool) $payload['is_active'] && $connection->table('crop_cycles')->where('is_active', true)->exists()) {
            throw $this->activeConflict();
        }

        $now = now('UTC')->format('Y-m-d H:i:s.u');
        try {
            $connection->table('crop_cycles')->insert([
                'cycle_uuid' => $payload['cycle_uuid'],
                'crop_id' => $cropId,
                'started_at' => $this->databaseTime($payload['started_at'] ?? null),
                'ended_at' => null,
                'planned_duration_days' => $payload['planned_duration_days'] ?? null,
                'is_active' => (bool) $payload['is_active'],
                'source' => 'api_v1',
                'notes' => $payload['notes'] ?? null,
                'created_at' => $now,
                'updated_at' => null,
            ]);
        } catch (QueryException $exception) {
            $existing = $this->find($payload['cycle_uuid']);
            if ($existing !== null) {
                return $this->resolveExistingIntent($existing, $payload);
            }
            if ((bool) $payload['is_active']
                && $connection->table('crop_cycles')->where('is_active', true)->exists()) {
                throw $this->activeConflict();
            }

            throw $exception;
        }

        return $this->find($payload['cycle_uuid']);
    }

    public function update(string $cycleUuid, array $payload): ?array
    {
        $connection = $this->connection();
        $existing = $connection->table('crop_cycles')->where('cycle_uuid', $cycleUuid)->first();
        if ($existing === null) {
            return null;
        }

        if (($payload['is_active'] ?? false)
            && ! (bool) $existing->is_active
            && $connection->table('crop_cycles')->where('is_active', true)->where('cycle_uuid', '!=', $cycleUuid)->exists()) {
            throw $this->activeConflict();
        }

        $updates = [];
        foreach (['planned_duration_days', 'is_active', 'notes'] as $field) {
            if (array_key_exists($field, $payload)) {
                $updates[$field] = $payload[$field];
            }
        }
        if (array_key_exists('ended_at', $payload)) {
            $updates['ended_at'] = $this->databaseTime($payload['ended_at']);
        }

        $endedAt = $updates['ended_at'] ?? $existing->ended_at;
        if ($endedAt !== null && $existing->started_at !== null && $endedAt < $existing->started_at) {
            throw new ApiV1Exception(422, 'request.validation_failed', 'Validation failed', 'ended_at cannot be before started_at.', [
                'ended_at' => ['ended_at cannot be before started_at.'],
            ]);
        }

        $updates['updated_at'] = now('UTC')->format('Y-m-d H:i:s.u');
        $connection->table('crop_cycles')->where('cycle_uuid', $cycleUuid)->update($updates);

        return $this->find($cycleUuid);
    }

    private function baseQuery()
    {
        return $this->connection()->table('crop_cycles as cc')
            ->join('crops as c', 'c.crop_id', '=', 'cc.crop_id')
            ->select([
                'cc.cycle_uuid', 'c.crop_key', 'cc.started_at', 'cc.ended_at',
                'cc.planned_duration_days', 'cc.is_active', 'cc.source',
                'cc.notes', 'cc.created_at', 'cc.updated_at',
            ]);
    }

    private function map(object $row): array
    {
        return [
            'cycle_uuid' => $row->cycle_uuid,
            'crop_key' => $row->crop_key,
            'started_at' => CoreValue::utc($row->started_at),
            'ended_at' => CoreValue::utc($row->ended_at),
            'planned_duration_days' => $row->planned_duration_days === null ? null : (int) $row->planned_duration_days,
            'is_active' => (bool) $row->is_active,
            'source' => $row->source,
            'notes' => $row->notes,
            'created_at' => CoreValue::utc($row->created_at),
            'updated_at' => CoreValue::utc($row->updated_at),
        ];
    }

    private function databaseTime(?string $value): ?string
    {
        return $value === null
            ? null
            : CarbonImmutable::parse($value)->utc()->format('Y-m-d H:i:s.u');
    }

    private function resolveExistingIntent(array $existing, array $payload): array
    {
        $storedIntent = [
            'cycle_uuid' => $existing['cycle_uuid'],
            'crop_key' => $existing['crop_key'],
            'started_at' => $existing['started_at'],
            'planned_duration_days' => $existing['planned_duration_days'],
            'is_active' => $existing['is_active'],
            'notes' => $existing['notes'],
        ];
        $requestedIntent = [
            'cycle_uuid' => $payload['cycle_uuid'],
            'crop_key' => $payload['crop_key'],
            'started_at' => CoreValue::utc($payload['started_at'] ?? null),
            'planned_duration_days' => $payload['planned_duration_days'] ?? null,
            'is_active' => (bool) $payload['is_active'],
            'notes' => $payload['notes'] ?? null,
        ];

        if ($storedIntent !== $requestedIntent) {
            throw new ApiV1Exception(
                409,
                'request.idempotency_conflict',
                'Idempotency conflict',
                'The cycle_uuid already exists with a different intent.',
            );
        }

        return $existing;
    }

    private function activeConflict(): ApiV1Exception
    {
        return new ApiV1Exception(
            409,
            'cycle.active_conflict',
            'Active cycle conflict',
            'HydroBox allows only one globally active crop cycle.',
        );
    }

    private function invalidCursor(): ApiV1Exception
    {
        return new ApiV1Exception(
            422,
            'request.validation_failed',
            'Validation failed',
            'The cursor is invalid or no longer usable.',
            ['cursor' => ['The cursor is invalid or no longer usable.']],
        );
    }
}
