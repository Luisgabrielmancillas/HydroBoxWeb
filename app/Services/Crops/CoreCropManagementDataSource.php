<?php

namespace App\Services\Crops;

use App\Contracts\CropManagementDataSource;
use App\Repositories\Core\CatalogRepository;
use App\Repositories\Core\CycleRepository;
use Illuminate\Support\Collection;

class CoreCropManagementDataSource implements CropManagementDataSource
{
    public function __construct(
        private readonly CatalogRepository $catalogs,
        private readonly CycleRepository $cycles,
    ) {}

    public function crops(): Collection
    {
        $active = $this->activeCycle();
        $sensors = collect($this->catalogs->sensors())->keyBy('sensor_key');

        return collect($this->catalogs->crops())
            ->filter(fn (array $crop): bool => $crop['is_active'])
            ->map(function (array $crop) use ($active, $sensors): object {
                $ranges = collect($this->catalogs->sensorRanges($crop['crop_key']) ?? [])
                    ->map(function (array $range) use ($sensors): object {
                        $sensor = $sensors->get($range['sensor_key']);

                        return (object) [
                            'sensor_key' => $range['sensor_key'],
                            'unit_symbol' => $range['unit_symbol'],
                            'valor_min_acept' => $range['min_value'],
                            'valor_max_acept' => $range['max_value'],
                            'sensore' => (object) [
                                'nombre' => $sensor['name'] ?? $range['sensor_key'],
                            ],
                        ];
                    });

                return (object) [
                    'value' => $crop['crop_key'],
                    'crop_key' => $crop['crop_key'],
                    'nombre' => $crop['name'],
                    'default_cycle_days' => $crop['default_cycle_days'],
                    'seleccion' => ($active['crop_key'] ?? null) === $crop['crop_key'],
                    'config_sensores' => $ranges,
                ];
            })
            ->values();
    }

    public function selectedCrop(): ?object
    {
        $active = $this->activeCycle();
        if ($active === null) {
            return null;
        }

        $crop = collect($this->catalogs->crops())->firstWhere('crop_key', $active['crop_key']);

        return (object) [
            'value' => $active['crop_key'],
            'crop_key' => $active['crop_key'],
            'cycle_uuid' => $active['cycle_uuid'],
            'nombre' => $crop['name'] ?? $active['crop_key'],
        ];
    }

    public function select(string $crop): object
    {
        return $this->presentCycle($this->cycles->selectCrop($crop, 'web'));
    }

    private function activeCycle(): ?array
    {
        return $this->cycles->page(1, null, true)['items'][0] ?? null;
    }

    private function presentCycle(array $cycle): object
    {
        $crop = collect($this->catalogs->crops())->firstWhere('crop_key', $cycle['crop_key']);

        return (object) [
            'value' => $cycle['crop_key'],
            'crop_key' => $cycle['crop_key'],
            'cycle_uuid' => $cycle['cycle_uuid'],
            'nombre' => $crop['name'] ?? $cycle['crop_key'],
        ];
    }
}
