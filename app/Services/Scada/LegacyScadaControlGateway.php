<?php

namespace App\Services\Scada;

use App\Contracts\ScadaControlGateway;
use App\Models\RegistroActuador;
use App\Services\MqttActuatorsClient;

class LegacyScadaControlGateway implements ScadaControlGateway
{
    private const DEVICE_MAP = [
        1 => 'doser_b',
        2 => 'doser_a',
        3 => 'doser_c',
        4 => 'pump',
        5 => 'light',
        6 => 'fan',
    ];

    public function mode(): string
    {
        return 'legacy';
    }

    public function setState(array $payload): array
    {
        $actuatorId = (int) $payload['id_actuador'];
        $isOn = (bool) $payload['on'];
        $deviceId = self::DEVICE_MAP[$actuatorId] ?? null;
        if ($deviceId !== null) {
            MqttActuatorsClient::sendSwitch($deviceId, $isOn);
        }
        $this->recordState($actuatorId, $isOn ? 1 : 0);

        return [
            'ok' => true,
            'mode' => 'legacy',
            'id_actuador' => $actuatorId,
            'device_id' => $deviceId,
            'estado_actual' => $isOn ? 1 : 0,
        ];
    }

    public function requestDose(array $payload): array
    {
        $actuatorId = (int) $payload['id_actuador'];
        $ml = (int) $payload['ml'];
        $deviceId = self::DEVICE_MAP[$actuatorId] ?? null;
        if ($deviceId === null) {
            return ['ok' => false, 'mode' => 'legacy', 'message' => 'Actuador no encontrado'];
        }

        $duration = max(1, (int) ceil(
            $ml * (float) config('hydrobox_mqtt.dose_seconds_per_ml', 1.0),
        ));
        $this->recordState($actuatorId, 1);
        MqttActuatorsClient::sendDose($deviceId, $ml);

        return ['ok' => true, 'mode' => 'legacy', 'duration' => $duration];
    }

    public function stopDose(array $payload): array
    {
        $actuatorId = (int) $payload['id_actuador'];
        $this->recordState($actuatorId, 0, 1);
        $deviceId = self::DEVICE_MAP[$actuatorId] ?? null;
        if ($deviceId !== null) {
            MqttActuatorsClient::sendSwitch($deviceId, false);
        }

        return ['ok' => true, 'mode' => 'legacy'];
    }

    private function recordState(int $actuatorId, int $state, int $initialPrevious = 0): void
    {
        $record = RegistroActuador::where('id_actuador', $actuatorId)->first();
        if ($record !== null) {
            $record->estado_anterior = $record->estado_actual;
            $record->estado_actual = $state;
            $record->fecha_cambio = now();
            $record->save();

            return;
        }

        RegistroActuador::create([
            'id_actuador' => $actuatorId,
            'estado_anterior' => $initialPrevious,
            'estado_actual' => $state,
            'fecha_cambio' => now(),
        ]);
    }
}
