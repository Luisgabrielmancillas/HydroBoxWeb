<?php

namespace App\Services\Scada;

use App\Contracts\ScadaDataSource;
use App\Models\Actuadores;
use App\Models\RegistroActuador;
use App\Services\CropStatus\LegacyCropStatusDataSource;

class LegacyScadaDataSource implements ScadaDataSource
{
    private const ACTUATOR_KEYS = [
        1 => 'flora_grow_pump',
        2 => 'flora_micro_pump',
        3 => 'flora_bloom_pump',
        4 => 'water_pump',
        5 => 'light',
        6 => 'fan',
    ];

    public function __construct(
        private readonly LegacyCropStatusDataSource $cropStatus,
    ) {}

    public function snapshot(): array
    {
        return array_merge($this->cropStatus->snapshot(), [
            'actuators' => $this->actuatorStates(),
        ]);
    }

    public function actuatorStates(): array
    {
        $actuators = Actuadores::orderBy('id_actuador')->get();
        $latest = RegistroActuador::query()
            ->whereIn('id_actuador', $actuators->pluck('id_actuador'))
            ->orderByDesc('fecha_cambio')
            ->get()
            ->unique('id_actuador')
            ->keyBy('id_actuador');

        $states = [];
        foreach ($actuators as $actuator) {
            $key = self::ACTUATOR_KEYS[(int) $actuator->id_actuador] ?? null;
            if ($key === null) {
                continue;
            }

            $row = $latest->get($actuator->id_actuador);
            $state = $row === null ? 0 : (int) $row->estado_actual;
            $changedAt = $row?->fecha_cambio;
            $states[$key] = [
                'actuator_key' => $key,
                'name' => $actuator->nombre,
                'desired_state' => $state,
                'reported_state' => $state,
                'availability_key' => 'legacy',
                'desired_changed_at' => $changedAt,
                'reported_at' => $changedAt,
                'last_seen_at' => null,
            ];
        }

        return $states;
    }

    public function supportsLegacyControl(): bool
    {
        return true;
    }
}
