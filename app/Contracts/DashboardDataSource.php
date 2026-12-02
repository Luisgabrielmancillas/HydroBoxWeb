<?php

namespace App\Contracts;

interface DashboardDataSource
{
    public function selectedCrop(): ?object;

    public function latestData(): ?array;

    public function chartData(int $limit = 20): array;
}
