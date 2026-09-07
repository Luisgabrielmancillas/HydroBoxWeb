<?php

namespace App\Contracts;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface HistoryDataSource
{
    public function selectedCrop(): ?object;

    /** @return array<int, object> */
    public function crops(): array;

    /** @return Collection<int, object> */
    public function records(string $range, ?string $crop): Collection;

    /** @return LengthAwarePaginator<object> */
    public function page(string $range, string $crop, int $page, int $perPage): LengthAwarePaginator;
}
