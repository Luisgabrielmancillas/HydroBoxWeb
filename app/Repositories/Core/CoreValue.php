<?php

namespace App\Repositories\Core;

use Carbon\CarbonImmutable;

final class CoreValue
{
    public static function utc(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return CarbonImmutable::parse($value, 'UTC')
            ->utc()
            ->format('Y-m-d\TH:i:s.u\Z');
    }
}
