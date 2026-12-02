<?php

namespace App\Contracts;

interface CropStatusDataSource
{
    /**
     * @return array{
     *     selected_crop: ?object,
     *     ranges: array<string, array<string, mixed>>,
     *     measurements: ?array<string, ?float>,
     *     latest: ?object,
     *     measurement_key: ?string
     * }
     */
    public function snapshot(): array;
}
