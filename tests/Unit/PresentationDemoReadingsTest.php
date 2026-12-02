<?php

use Database\Seeders\PresentationDemoSeeder;

test('presentation readings are deterministic varied and finite for all six sensors', function () {
    $start = 1792992000;
    $first = PresentationDemoSeeder::readingsAt($start, 4);
    expect(array_keys($first))->toBe(['ph', 'water_temperature', 'orp', 'water_level', 'air_temperature', 'air_humidity'])
        ->and(PresentationDemoSeeder::readingsAt($start, 4))->toBe($first);
    $limits = ['ph' => [5, 7], 'water_temperature' => [15, 30], 'orp' => [300, 400],
        'water_level' => [12, 22], 'air_temperature' => [15, 30], 'air_humidity' => [40, 80]];
    $varied = array_fill_keys(array_keys($first), []);
    for ($i = 0; $i < 31 * 12; $i++) {
        foreach (PresentationDemoSeeder::readingsAt($start + $i * 7200, 4) as $key => $value) {
            $varied[$key][] = $value;
        }
    }
    foreach ($varied as $key => $values) {
        expect(count(array_filter($values, fn ($value) => is_finite($value))))->toBe(count($values))
            ->and(min($values))->toBeGreaterThanOrEqual($limits[$key][0])
            ->and(max($values))->toBeLessThanOrEqual($limits[$key][1])
            ->and(count(array_unique($values)))->toBeGreaterThan(5);
    }
});
