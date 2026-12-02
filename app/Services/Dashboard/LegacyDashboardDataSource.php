<?php

namespace App\Services\Dashboard;

use App\Contracts\DashboardDataSource;
use App\Models\ConfigSensores;
use App\Models\RegistroMediciones;
use App\Models\SeleccionHortalizas;
use Carbon\CarbonImmutable;

class LegacyDashboardDataSource implements DashboardDataSource
{
    private const SENSOR_MAP = [
        2 => 'tempAire',
        4 => 'humAire',
        3 => 'tempAgua',
        1 => 'ph',
        5 => 'orp',
        6 => 'nivelAgua',
    ];

    public function selectedCrop(): ?object
    {
        return SeleccionHortalizas::where('seleccion', 1)
            ->orderByDesc('fecha')
            ->first();
    }

    public function latestData(): ?array
    {
        $latest = RegistroMediciones::orderByDesc('fecha')->first();
        if ($latest === null) {
            return null;
        }

        $crop = $this->selectedCrop();

        return [
            'tempAire' => $latest->tam_value,
            'humAire' => $latest->hum_value,
            'tempAgua' => $latest->tagua_value,
            'ph' => $latest->ph_value,
            'orp' => $latest->ce_value,
            'nivelAgua' => $latest->us_value,
            'timestamp' => CarbonImmutable::parse($latest->fecha)->format('d/m H:i:s'),
            'ranges' => $crop === null ? [] : $this->ranges((int) $crop->id_hortaliza),
        ];
    }

    public function chartData(int $limit = 20): array
    {
        $crop = $this->selectedCrop();
        if ($crop === null) {
            return ['empty' => true];
        }

        $records = RegistroMediciones::where('id_hortaliza', $crop->id_hortaliza)
            ->orderByDesc('fecha')
            ->limit($limit)
            ->get()
            ->reverse()
            ->values();
        if ($records->isEmpty()) {
            return ['empty' => true];
        }

        $columns = [
            'ph' => 'ph_value',
            'orp' => 'ce_value',
            'tempAgua' => 'tagua_value',
            'tempAire' => 'tam_value',
            'humAire' => 'hum_value',
            'nivelAgua' => 'us_value',
        ];
        $datasets = [];
        $averages = [];
        foreach ($columns as $presentationKey => $column) {
            $values = $records->pluck($column);
            $datasets[$presentationKey] = $values;
            $averages[$presentationKey] = $values->filter(
                fn (mixed $value): bool => $value !== null,
            )->isEmpty() ? null : round((float) $values->avg(), 2);
        }

        return [
            'empty' => false,
            'labels' => $records->pluck('fecha')->map(
                fn (mixed $value): string => CarbonImmutable::parse($value)->format('H:i'),
            ),
            'datasets' => $datasets,
            'averages' => $averages,
            'ranges' => $this->ranges((int) $crop->id_hortaliza),
        ];
    }

    private function ranges(int $cropId): array
    {
        $ranges = [];
        foreach (ConfigSensores::where('id_hortaliza', $cropId)->get() as $config) {
            $key = self::SENSOR_MAP[$config->id_sensor] ?? null;
            if ($key !== null) {
                $ranges[$key] = [
                    'min' => (float) $config->valor_min_acept,
                    'max' => (float) $config->valor_max_acept,
                ];
            }
        }

        return $ranges;
    }
}
