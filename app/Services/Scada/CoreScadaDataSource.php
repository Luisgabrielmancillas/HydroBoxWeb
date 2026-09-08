<?php

namespace App\Services\Scada;

use App\Contracts\ScadaDataSource;
use App\Repositories\Core\CatalogRepository;
use App\Services\CropStatus\CoreCropStatusDataSource;

class CoreScadaDataSource implements ScadaDataSource
{
    public function __construct(
        private readonly CoreCropStatusDataSource $cropStatus,
        private readonly CatalogRepository $catalogs,
    ) {}

    public function snapshot(): array
    {
        return array_merge($this->cropStatus->snapshot(), [
            'actuators' => $this->actuatorStates(),
        ]);
    }

    public function actuatorStates(): array
    {
        $states = [];
        foreach ($this->catalogs->actuators() as $actuator) {
            if (! $actuator['is_active']) {
                continue;
            }

            $states[$actuator['actuator_key']] = [
                'actuator_key' => $actuator['actuator_key'],
                'name' => $actuator['name'],
                'desired_state' => $actuator['state']['desired_state'],
                'reported_state' => $actuator['state']['reported_state'],
                'availability_key' => $actuator['state']['availability_key'],
                'desired_changed_at' => $actuator['state']['desired_changed_at'],
                'reported_at' => $actuator['state']['reported_at'],
                'last_seen_at' => $actuator['state']['last_seen_at'],
            ];
        }

        return $states;
    }

    public function supportsLegacyControl(): bool
    {
        return false;
    }
}
