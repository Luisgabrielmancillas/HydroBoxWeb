<?php

namespace App\Services\Dashboard;

use App\Contracts\DashboardDataSource;
use App\Repositories\Core\CatalogRepository;
use App\Repositories\Core\CycleRepository;
use App\Repositories\Core\TelemetryRepository;
use Carbon\CarbonImmutable;

class CoreDashboardDataSource implements DashboardDataSource
{
    private const SENSOR_MAP = [
        'air_temperature' => 'tempAire',
        'air_humidity' => 'humAire',
        'water_temperature' => 'tempAgua',
        'ph' => 'ph',
        'orp' => 'orp',
        'water_level' => 'nivelAgua',
    ];

    public function __construct(
        private readonly CycleRepository $cycles,
        private readonly CatalogRepository $catalogs,
        private readonly TelemetryRepository $telemetry,
    ) {}

    public function selectedCrop(): ?object
    {
        $cycle = $this->activeCycle();
        if ($cycle === null) {
            return null;
        }

        $crop = collect($this->catalogs->crops())
            ->firstWhere('crop_key', $cycle['crop_key']);

        return (object) [
            'crop_key' => $cycle['crop_key'],
            'cycle_uuid' => $cycle['cycle_uuid'],
            'nombre' => $crop['name'] ?? $cycle['crop_key'],
        ];
    }

    public function latestData(): ?array
    {
        $cycle = $this->activeCycle();
        if ($cycle === null) {
            return null;
        }

        $latest = $this->telemetry->recentForCrop($cycle['crop_key'], 1)[0] ?? null;
        if ($latest === null) {
            return null;
        }

        return array_merge(
            $this->presentationReadings($latest['readings']),
            [
                'timestamp' => CarbonImmutable::parse($latest['captured_at'])
                    ->timezone(config('app.timezone'))
                    ->format('d/m H:i:s'),
                'ranges' => $this->ranges($cycle['crop_key']),
            ],
        );
    }

    public function chartData(int $limit = 20): array
    {
        $cycle = $this->activeCycle();
        if ($cycle === null) {
            return ['empty' => true];
        }

        $records = array_reverse(
            $this->telemetry->recentForCrop($cycle['crop_key'], $limit),
        );
        if ($records === []) {
            return ['empty' => true];
        }

        $datasets = array_fill_keys(array_values(self::SENSOR_MAP), []);
        foreach ($records as $record) {
            $readings = $this->presentationReadings($record['readings']);
            foreach ($datasets as $key => $_values) {
                $datasets[$key][] = $readings[$key];
            }
        }

        $averages = [];
        foreach ($datasets as $key => $values) {
            $available = array_values(array_filter(
                $values,
                fn (mixed $value): bool => $value !== null,
            ));
            $averages[$key] = $available === []
                ? null
                : round(array_sum($available) / count($available), 2);
        }

        return [
            'empty' => false,
            'labels' => array_map(
                fn (array $record): string => CarbonImmutable::parse($record['captured_at'])
                    ->timezone(config('app.timezone'))
                    ->format('H:i'),
                $records,
            ),
            'datasets' => $datasets,
            'averages' => $averages,
            'ranges' => $this->ranges($cycle['crop_key']),
        ];
    }

    private function activeCycle(): ?array
    {
        return $this->cycles->page(1, null, true)['items'][0] ?? null;
    }

    private function presentationReadings(array $readings): array
    {
        $result = array_fill_keys(array_values(self::SENSOR_MAP), null);
        foreach (self::SENSOR_MAP as $sensorKey => $presentationKey) {
            if (array_key_exists($sensorKey, $readings)) {
                $result[$presentationKey] = (float) $readings[$sensorKey];
            }
        }

        return $result;
    }

    private function ranges(string $cropKey): array
    {
        $result = [];
        foreach ($this->catalogs->sensorRanges($cropKey) ?? [] as $range) {
            $key = self::SENSOR_MAP[$range['sensor_key']] ?? null;
            if ($key !== null) {
                $result[$key] = [
                    'min' => (float) $range['min_value'],
                    'max' => (float) $range['max_value'],
                ];
            }
        }

        return $result;
    }
}
