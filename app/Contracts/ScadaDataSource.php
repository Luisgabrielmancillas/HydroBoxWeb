<?php

namespace App\Contracts;

interface ScadaDataSource
{
    /**
     * @return array{
     *     selected_crop: ?object,
     *     ranges: array<string, array<string, mixed>>,
     *     measurements: ?array<string, ?float>,
     *     latest: ?object,
     *     measurement_key: ?string,
     *     actuators: array<string, array<string, mixed>>
     * }
     */
    public function snapshot(): array;

    /** @return array<string, array<string, mixed>> */
    public function actuatorStates(): array;

    public function supportsLegacyControl(): bool;
}
