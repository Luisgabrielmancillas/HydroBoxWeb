<?php

namespace App\Contracts;

interface ScadaControlGateway
{
    public function mode(): string;

    public function setState(array $payload): array;

    public function requestDose(array $payload): array;

    public function stopDose(array $payload): array;
}
