<?php

namespace App\Services\Scada;

use App\Contracts\ScadaControlGateway;
use App\Repositories\Core\ControlRepository;

class CoreScadaControlGateway implements ScadaControlGateway
{
    public function __construct(
        private readonly ControlRepository $control,
    ) {}

    public function mode(): string
    {
        return 'core';
    }

    public function setState(array $payload): array
    {
        $command = $this->control->createCommand([
            'command_uuid' => $payload['command_uuid'],
            'actuator_key' => $payload['actuator_key'],
            'command_key' => 'set_state',
            'target_state' => $payload['on'] ? 1 : 0,
            'expires_at' => now('UTC')->addMinutes(5)->format('Y-m-d\TH:i:s.u\Z'),
        ]);

        return [
            'ok' => true,
            'mode' => 'core',
            'accepted' => true,
            'message' => 'Comando registrado como pendiente; aún no implica envío ni ACK.',
            'command' => $command,
        ];
    }

    public function requestDose(array $payload): array
    {
        $request = $this->control->createDosingRequest([
            'request_uuid' => $payload['request_uuid'],
            'nutrient_key' => $payload['nutrient_key'],
            'amount_ml' => $payload['ml'],
            'expires_at' => now('UTC')->addMinutes(5)->format('Y-m-d\TH:i:s.u\Z'),
        ]);

        return [
            'ok' => true,
            'mode' => 'core',
            'accepted' => true,
            'message' => 'Solicitud de dosis registrada como pendiente; Edge aplicará la calibración.',
            'dosing_request' => $request,
        ];
    }

    public function stopDose(array $payload): array
    {
        return [
            'ok' => false,
            'mode' => 'core',
            'message' => 'Una intención Core no se detiene mediante el endpoint MQTT legacy.',
        ];
    }
}
