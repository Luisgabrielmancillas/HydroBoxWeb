<?php

namespace App\Repositories\Core;

use App\Exceptions\ApiV1Exception;
use App\Support\ApiV1\CursorCodec;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

class TelemetryRepository
{
    private const SUMMARY_SENSORS = [
        'ph', 'water_temperature', 'orp', 'water_level', 'air_temperature', 'air_humidity',
    ];

    private function connection(): ConnectionInterface
    {
        return DB::connection(config('hydrobox.core_connection'));
    }

    /** Site-wide Desktop projection: do not approximate it from one feed page. */
    public function summary(): array
    {
        $latest = [];
        foreach (self::SUMMARY_SENSORS as $sensorKey) {
            $row = $this->baseQuery()
                ->join('measurement_values as mv', 'mv.measurement_batch_id', '=', 'mb.measurement_batch_id')
                ->join('sensors as s', 's.sensor_id', '=', 'mv.sensor_id')
                ->where('s.sensor_key', $sensorKey)
                ->whereNotNull('mv.value')
                ->addSelect('mv.value')
                ->orderByDesc('mb.captured_at')->orderByDesc('mb.event_uuid')
                ->first();
            if ($row !== null) {
                $latest[] = [
                    'sensor_key' => $sensorKey,
                    'event_uuid' => $row->event_uuid,
                    'captured_at' => CoreValue::utc($row->captured_at),
                    'value' => (float) $row->value,
                ];
            }
        }

        // Aggregate in SQL over the complete site history, not a client-side page.
        $aggregates = $this->connection()->table('measurement_values as mv')
            ->join('measurement_batches as mb', 'mb.measurement_batch_id', '=', 'mv.measurement_batch_id')
            ->join('sensors as s', 's.sensor_id', '=', 'mv.sensor_id')
            ->whereIn('s.sensor_key', self::SUMMARY_SENSORS)
            ->groupBy('s.sensor_key')
            ->selectRaw('s.sensor_key, AVG(mv.value) as average_value, COUNT(mv.value) as sample_count')
            ->get()->keyBy('sensor_key');
        $averages = [];
        foreach (self::SUMMARY_SENSORS as $sensorKey) {
            $row = $aggregates->get($sensorKey);
            $averages[] = [
                'sensor_key' => $sensorKey,
                'value' => $row?->average_value === null ? null : (float) $row->average_value,
                'sample_count' => (int) ($row?->sample_count ?? 0),
            ];
        }

        $recent = $this->page(10, null, null, null)['items'];
        foreach ($recent as &$measurement) {
            // Core can contain all-missing snapshots. This new read contract
            // represents them as {}, never [] or a set of invented zeroes.
            $measurement['readings'] = (object) $measurement['readings'];
        }
        unset($measurement);

        return ['latest' => $latest, 'averages' => $averages, 'recent' => $recent];
    }

    public function page(int $limit, ?string $cursor, ?string $from, ?string $before): array
    {
        $connection = $this->connection();
        $decoded = CursorCodec::decode($cursor);
        $query = $this->baseQuery()
            ->orderByDesc('mb.captured_at')
            ->orderByDesc('mb.event_uuid');

        if ($from !== null) {
            $query->where('mb.captured_at', '>=', $this->databaseTime($from));
        }
        if ($before !== null) {
            $query->where('mb.captured_at', '<', $this->databaseTime($before));
        }
        if ($decoded !== null) {
            if (! isset($decoded['captured_at'], $decoded['event_uuid'])) {
                throw $this->invalidCursor();
            }
            $query->where(function ($query) use ($decoded): void {
                $query->where('mb.captured_at', '<', $decoded['captured_at'])
                    ->orWhere(function ($query) use ($decoded): void {
                        $query->where('mb.captured_at', '=', $decoded['captured_at'])
                            ->where('mb.event_uuid', '<', $decoded['event_uuid']);
                    });
            });
        }

        $rows = $query->limit($limit + 1)->get();
        $hasMore = $rows->count() > $limit;
        $pageRows = $rows->take($limit);
        $readings = $this->readingsFor($pageRows->pluck('measurement_batch_id')->all());
        $items = $pageRows->map(fn (object $row): array => $this->map($row, $readings[$row->measurement_batch_id] ?? []))->all();
        $last = $pageRows->last();

        return [
            'items' => $items,
            'has_more' => $hasMore,
            'next_cursor' => $hasMore && $last !== null
                ? CursorCodec::encode([
                    'captured_at' => (string) $last->captured_at,
                    'event_uuid' => $last->event_uuid,
                ])
                : null,
        ];
    }

    public function recentForCrop(string $cropKey, int $limit): array
    {
        $limit = max(1, min($limit, 100));
        $rows = $this->baseQuery()
            ->where('c.crop_key', $cropKey)
            ->orderByDesc('mb.captured_at')
            ->orderByDesc('mb.event_uuid')
            ->limit($limit)
            ->get();
        $readings = $this->readingsFor(
            $rows->pluck('measurement_batch_id')->all(),
        );

        return $rows->map(
            fn (object $row): array => $this->map(
                $row,
                $readings[$row->measurement_batch_id] ?? [],
            ),
        )->all();
    }

    public function historyForCrop(
        ?string $cropKey,
        ?string $from,
        ?string $to,
        ?int $limit = null,
        int $offset = 0,
    ): array {
        $query = $this->historyQuery($cropKey, $from, $to)
            ->orderByDesc('mb.captured_at')
            ->orderByDesc('mb.event_uuid');
        if ($limit !== null) {
            $query->limit($limit)->offset(max(0, $offset));
        }

        $rows = $query->get();
        $readings = $this->readingsFor($rows->pluck('measurement_batch_id')->all());

        return $rows->map(
            fn (object $row): array => $this->map(
                $row,
                $readings[$row->measurement_batch_id] ?? [],
            ),
        )->all();
    }

    public function historyCountForCrop(?string $cropKey, ?string $from, ?string $to): int
    {
        return $this->historyQuery($cropKey, $from, $to)->count('mb.measurement_batch_id');
    }

    public function ingest(array $measurements): array
    {
        $receipts = [];

        foreach ($measurements as $measurement) {
            $existing = $this->baseQuery()->where('mb.event_uuid', $measurement['event_uuid'])->first();
            if ($existing !== null) {
                $existingReadings = $this->readingsFor([$existing->measurement_batch_id]);
                $stored = $this->canonical($this->map(
                    $existing,
                    $existingReadings[$existing->measurement_batch_id] ?? [],
                ));

                if ($stored !== $this->canonical($measurement)) {
                    throw new ApiV1Exception(
                        409,
                        'telemetry.event_conflict',
                        'Telemetry conflict',
                        'An event_uuid already exists with a different payload.',
                    );
                }

                $receipts[] = $this->receipt(
                    $measurement['event_uuid'],
                    'duplicate',
                    CoreValue::utc($existing->ingested_at),
                );

                continue;
            }

            [$cropId, $cycleId] = $this->resolveCropCycle($measurement);
            $sourceRecordKey = $measurement['source_record_key'] ?? null;
            if ($sourceRecordKey !== null) {
                $sourceConflict = $this->connection()->table('measurement_batches')
                    ->where('source_key', $measurement['device_key'])
                    ->where('source_record_key', $sourceRecordKey)
                    ->exists();
                if ($sourceConflict) {
                    throw new ApiV1Exception(
                        409,
                        'telemetry.source_record_conflict',
                        'Telemetry conflict',
                        'The source record key already belongs to another event.',
                    );
                }
            }

            $ingestedAt = now('UTC')->format('Y-m-d H:i:s.u');
            $batchId = $this->connection()->table('measurement_batches')->insertGetId([
                'event_uuid' => $measurement['event_uuid'],
                'crop_id' => $cropId,
                'crop_cycle_id' => $cycleId,
                'source_key' => $measurement['device_key'],
                'source_record_key' => $sourceRecordKey,
                'captured_at' => $this->databaseTime($measurement['captured_at']),
                'ingested_at' => $ingestedAt,
            ]);

            $sensorIds = $this->connection()->table('sensors')
                ->whereIn('sensor_key', array_keys($measurement['readings']))
                ->pluck('sensor_id', 'sensor_key');
            if ($sensorIds->count() !== count($measurement['readings'])) {
                throw new ApiV1Exception(422, 'request.validation_failed', 'Validation failed', 'One or more sensor keys are unknown.');
            }

            $values = [];
            foreach ($measurement['readings'] as $sensorKey => $value) {
                $values[] = [
                    'measurement_batch_id' => $batchId,
                    'sensor_id' => $sensorIds[$sensorKey],
                    'value' => $value,
                ];
            }
            $this->connection()->table('measurement_values')->insert($values);

            $receipts[] = $this->receipt(
                $measurement['event_uuid'],
                'accepted',
                CoreValue::utc($ingestedAt),
            );
        }

        return $receipts;
    }

    private function baseQuery()
    {
        return $this->connection()->table('measurement_batches as mb')
            ->leftJoin('crops as c', 'c.crop_id', '=', 'mb.crop_id')
            ->leftJoin('crop_cycles as cc', 'cc.crop_cycle_id', '=', 'mb.crop_cycle_id')
            ->select([
                'mb.measurement_batch_id', 'mb.event_uuid', 'mb.source_key',
                'mb.source_record_key', 'mb.captured_at', 'mb.ingested_at',
                'c.crop_key', 'cc.cycle_uuid',
            ]);
    }

    private function historyQuery(?string $cropKey, ?string $from, ?string $to)
    {
        $query = $this->baseQuery();
        if ($cropKey !== null) {
            $query->where('c.crop_key', $cropKey);
        }
        if ($from !== null) {
            $query->where('mb.captured_at', '>=', $this->databaseTime($from));
        }
        if ($to !== null) {
            $query->where('mb.captured_at', '<=', $this->databaseTime($to));
        }

        return $query;
    }

    private function readingsFor(array $batchIds): array
    {
        if ($batchIds === []) {
            return [];
        }

        $result = [];
        $rows = $this->connection()->table('measurement_values as mv')
            ->join('sensors as s', 's.sensor_id', '=', 'mv.sensor_id')
            ->whereIn('mv.measurement_batch_id', $batchIds)
            ->orderBy('s.display_order')
            ->get(['mv.measurement_batch_id', 's.sensor_key', 'mv.value']);
        foreach ($rows as $row) {
            $result[$row->measurement_batch_id][$row->sensor_key] = (float) $row->value;
        }

        return $result;
    }

    private function map(object $row, array $readings): array
    {
        return [
            'event_uuid' => $row->event_uuid,
            'device_key' => $row->source_key,
            'source_record_key' => $row->source_record_key,
            'captured_at' => CoreValue::utc($row->captured_at),
            'ingested_at' => CoreValue::utc($row->ingested_at),
            'crop_key' => $row->crop_key,
            'cycle_uuid' => $row->cycle_uuid,
            'readings' => $readings,
        ];
    }

    private function canonical(array $measurement): array
    {
        $readings = [];
        foreach ($measurement['readings'] as $key => $value) {
            $readings[$key] = (float) $value;
        }
        ksort($readings);

        return [
            'event_uuid' => $measurement['event_uuid'],
            'device_key' => $measurement['device_key'],
            'source_record_key' => $measurement['source_record_key'] ?? null,
            'captured_at' => CoreValue::utc($measurement['captured_at']),
            'crop_key' => $measurement['crop_key'] ?? null,
            'cycle_uuid' => $measurement['cycle_uuid'] ?? null,
            'readings' => $readings,
        ];
    }

    private function resolveCropCycle(array $measurement): array
    {
        $cropKey = $measurement['crop_key'] ?? null;
        $cycleUuid = $measurement['cycle_uuid'] ?? null;
        if ($cycleUuid !== null && $cropKey === null) {
            throw new ApiV1Exception(422, 'request.validation_failed', 'Validation failed', 'cycle_uuid requires crop_key.');
        }

        $cropId = $cropKey === null
            ? null
            : $this->connection()->table('crops')->where('crop_key', $cropKey)->value('crop_id');
        if ($cropKey !== null && $cropId === null) {
            throw new ApiV1Exception(422, 'request.validation_failed', 'Validation failed', 'The crop_key is unknown.');
        }

        if ($cycleUuid === null) {
            return [$cropId, null];
        }

        $cycleId = $this->connection()->table('crop_cycles')
            ->where('cycle_uuid', $cycleUuid)
            ->where('crop_id', $cropId)
            ->value('crop_cycle_id');
        if ($cycleId === null) {
            throw new ApiV1Exception(422, 'request.validation_failed', 'Validation failed', 'The cycle_uuid does not belong to crop_key.');
        }

        return [$cropId, $cycleId];
    }

    private function receipt(string $eventUuid, string $status, string $receivedAt): array
    {
        return [
            'event_uuid' => $eventUuid,
            'status' => $status,
            'received_at' => $receivedAt,
            'error' => null,
        ];
    }

    private function databaseTime(string $value): string
    {
        return CarbonImmutable::parse($value)->utc()->format('Y-m-d H:i:s.u');
    }

    private function invalidCursor(): ApiV1Exception
    {
        return new ApiV1Exception(422, 'request.validation_failed', 'Validation failed', 'The cursor is invalid or no longer usable.');
    }
}
