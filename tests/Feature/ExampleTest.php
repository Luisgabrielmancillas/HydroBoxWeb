<?php

use App\Contracts\CropManagementDataSource;
use Illuminate\Support\Collection;

it('returns a successful response', function () {
    app()->instance(CropManagementDataSource::class, new class implements CropManagementDataSource
    {
        public function crops(): Collection
        {
            return collect();
        }

        public function selectedCrop(): ?object
        {
            return null;
        }

        public function select(string $crop): object
        {
            throw new LogicException('The empty landing source cannot select a crop.');
        }
    });

    $response = $this->get('/');

    $response->assertStatus(200);
});
