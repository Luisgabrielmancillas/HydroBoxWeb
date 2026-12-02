<?php

namespace App\Services\CropStatus;

use App\Contracts\CropStatusDataSource;
use App\Models\ConfigSensores;
use App\Models\RegistroMediciones;
use App\Models\SeleccionHortalizas;

class LegacyCropStatusDataSource implements CropStatusDataSource
{
    private const SENSOR_PRESENTATION = [
        2 => ['key' => 'temp_ambiente', 'label' => 'Temperatura ambiente', 'unit' => ' °C', 'icon' => 'ri-temp-hot-line', 'column' => 'tam_value'],
        4 => ['key' => 'humedad', 'label' => 'Humedad ambiente', 'unit' => ' %', 'icon' => 'ri-water-percent-line', 'column' => 'hum_value'],
        1 => ['key' => 'ph', 'label' => 'pH del agua', 'unit' => '', 'icon' => 'ri-test-tube-line', 'column' => 'ph_value'],
        3 => ['key' => 'temp_agua', 'label' => 'Temperatura del agua', 'unit' => ' °C', 'icon' => 'ri-temp-cold-line', 'column' => 'tagua_value'],
        5 => ['key' => 'orp', 'label' => 'ORP (RedOx)', 'unit' => ' mV', 'icon' => 'ri-bubble-chart-line', 'column' => 'ce_value'],
        6 => ['key' => 'ultrasonico', 'label' => 'Nivel ultrasónico', 'unit' => ' cm', 'icon' => 'ri-radar-line', 'column' => 'us_value'],
    ];

    public function snapshot(): array
    {
        $crop = SeleccionHortalizas::where('seleccion', 1)
            ->orderByDesc('fecha')
            ->first();
        if ($crop === null) {
            return $this->emptySnapshot();
        }

        $latest = RegistroMediciones::orderByDesc('fecha')->first()
            ?? RegistroMediciones::orderByDesc('created_at')->first();
        $ranges = [];
        foreach (ConfigSensores::where('id_hortaliza', $crop->id_hortaliza)->get() as $range) {
            $meta = self::SENSOR_PRESENTATION[$range->id_sensor] ?? null;
            if ($meta === null) {
                continue;
            }
            $ranges[$meta['key']] = [
                'min' => (float) $range->valor_min_acept,
                'max' => (float) $range->valor_max_acept,
                'unit' => $meta['unit'],
                'label' => $meta['label'],
                'icon' => $meta['icon'],
            ];
        }

        $measurements = null;
        if ($latest !== null) {
            $measurements = [];
            foreach (self::SENSOR_PRESENTATION as $meta) {
                $value = $latest->{$meta['column']};
                $measurements[$meta['key']] = $value === null ? null : (float) $value;
            }
        }

        return [
            'selected_crop' => $crop,
            'ranges' => $ranges,
            'measurements' => $measurements,
            'latest' => $latest,
            'measurement_key' => $latest === null
                ? null
                : 'medicion_'.($latest->getKey() ?? md5((string) $latest->fecha)),
        ];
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
