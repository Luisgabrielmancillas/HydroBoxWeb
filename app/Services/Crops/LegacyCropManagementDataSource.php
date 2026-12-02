<?php

namespace App\Services\Crops;

use App\Contracts\CropManagementDataSource;
use App\Models\SeleccionHortalizas;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class LegacyCropManagementDataSource implements CropManagementDataSource
{
    private const SENSORS = [
        1 => ['sensor_key' => 'ph', 'unit_symbol' => 'pH'],
        2 => ['sensor_key' => 'air_temperature', 'unit_symbol' => '°C'],
        3 => ['sensor_key' => 'water_temperature', 'unit_symbol' => '°C'],
        4 => ['sensor_key' => 'air_humidity', 'unit_symbol' => '%'],
        5 => ['sensor_key' => 'orp', 'unit_symbol' => 'mV'],
        6 => ['sensor_key' => 'water_level', 'unit_symbol' => 'cm'],
    ];

    public function crops(): Collection
    {
        return SeleccionHortalizas::with(['config_sensores.sensore'])
            ->orderBy('nombre')
            ->get()
            ->each(fn (SeleccionHortalizas $crop) => $this->decorate($crop));
    }

    public function selectedCrop(): ?object
    {
        $crop = SeleccionHortalizas::where('seleccion', 1)->orderByDesc('fecha')->first();

        return $crop === null ? null : $this->decorate($crop);
    }

    public function select(string $crop): object
    {
        if (! ctype_digit($crop)) {
            throw new InvalidArgumentException('La hortaliza legacy no es válida.');
        }

        $model = new SeleccionHortalizas;

        return $model->getConnection()->transaction(function () use ($crop): object {
            $crops = SeleccionHortalizas::query()->lockForUpdate()->get();
            $selected = $crops->firstWhere('id_hortaliza', (int) $crop);
            if ($selected === null) {
                throw new InvalidArgumentException('La hortaliza legacy no existe.');
            }
            if ((bool) $selected->seleccion) {
                return $this->decorate($selected);
            }

            SeleccionHortalizas::query()->update(['seleccion' => 0]);
            $selected->seleccion = 1;
            $selected->fecha = CarbonImmutable::now(config('app.timezone'));
            $selected->save();

            return $this->decorate($selected);
        });
    }

    private function decorate(SeleccionHortalizas $crop): SeleccionHortalizas
    {
        $crop->setAttribute('value', (string) $crop->id_hortaliza);
        if ($crop->relationLoaded('config_sensores')) {
            $crop->config_sensores->each(function (object $range): void {
                $sensor = self::SENSORS[(int) $range->id_sensor] ?? null;
                $range->setAttribute('sensor_key', $sensor['sensor_key'] ?? 'legacy_unknown');
                $range->setAttribute('unit_symbol', $sensor['unit_symbol'] ?? '');
            });
        }

        return $crop;
    }
}
