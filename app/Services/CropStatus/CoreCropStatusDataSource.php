<?php

namespace App\Services\CropStatus;

use App\Contracts\CropStatusDataSource;
use App\Repositories\Core\CatalogRepository;
use App\Repositories\Core\CycleRepository;
use App\Repositories\Core\TelemetryRepository;
use Carbon\CarbonImmutable;

class CoreCropStatusDataSource implements CropStatusDataSource
{
    private const SENSOR_PRESENTATION = [
        'air_temperature' => ['key' => 'temp_ambiente', 'label' => 'Temperatura ambiente', 'unit' => ' °C', 'icon' => 'ri-temp-hot-line'],
        'air_humidity' => ['key' => 'humedad', 'label' => 'Humedad ambiente', 'unit' => ' %', 'icon' => 'ri-water-percent-line'],
        'ph' => ['key' => 'ph', 'label' => 'pH del agua', 'unit' => '', 'icon' => 'ri-test-tube-line'],
        'water_temperature' => ['key' => 'temp_agua', 'label' => 'Temperatura del agua', 'unit' => ' °C', 'icon' => 'ri-temp-cold-line'],
        'orp' => ['key' => 'orp', 'label' => 'ORP (RedOx)', 'unit' => ' mV', 'icon' => 'ri-bubble-chart-line'],
        'water_level' => ['key' => 'ultrasonico', 'label' => 'Nivel de agua', 'unit' => ' cm', 'icon' => 'ri-radar-line'],
    ];

    public function __construct(
        private readonly CycleRepository $cycles,
        private readonly CatalogRepository $catalogs,
        private readonly TelemetryRepository $telemetry,
    ) {}

    public function snapshot(): array
    {
        $cycle = $this->cycles->page(1, null, true)['items'][0] ?? null;
        if ($cycle === null) {
            return $this->emptySnapshot();
        }

        $crop = collect($this->catalogs->crops())
            ->firstWhere('crop_key', $cycle['crop_key']);
        $latest = $this->telemetry->recentForCrop($cycle['crop_key'], 1)[0] ?? null;

        return [
            'selected_crop' => (object) [
                'crop_key' => $cycle['crop_key'],
                'cycle_uuid' => $cycle['cycle_uuid'],
                'nombre' => $crop['name'] ?? $cycle['crop_key'],
            ],
            'ranges' => $this->ranges($cycle['crop_key']),
            'measurements' => $latest === null
                ? null
                : $this->measurements($latest['readings']),
            'latest' => $latest === null ? null : (object) [
                'event_uuid' => $latest['event_uuid'],
                'fecha' => CarbonImmutable::parse($latest['captured_at'])
                    ->timezone(config('app.timezone')),
            ],
            'measurement_key' => $latest === null
                ? null
                : 'evento_'.$latest['event_uuid'],
        ];
    }

    private function ranges(string $cropKey): array
    {
        $result = [];
        foreach ($this->catalogs->sensorRanges($cropKey) ?? [] as $range) {
            $meta = self::SENSOR_PRESENTATION[$range['sensor_key']] ?? null;
            if ($meta === null) {
                continue;
            }
            $result[$meta['key']] = [
                'min' => (float) $range['min_value'],
                'max' => (float) $range['max_value'],
                'unit' => $meta['unit'],
                'label' => $meta['label'],
                'icon' => $meta['icon'],
            ];
        }

        return $result;
    }

    private function measurements(array $readings): array
    {
        $result = [];
        foreach (self::SENSOR_PRESENTATION as $sensorKey => $meta) {
            $result[$meta['key']] = array_key_exists($sensorKey, $readings)
                ? (float) $readings[$sensorKey]
                : null;
        }

        return $result;
    }

    private function emptySnapshot(): array
    {
        return [
            'selected_crop' => null,
            'ranges' => [],
            'measurements' => null,
            'latest' => null,
            'measurement_key' => null,
        ];
    }
}
