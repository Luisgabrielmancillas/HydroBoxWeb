<?php

namespace App\Contracts;

use Illuminate\Support\Collection;

interface CropManagementDataSource
{
    /** @return Collection<int, object> */
    public function crops(): Collection;

    public function selectedCrop(): ?object;

    public function select(string $crop): object;
}
