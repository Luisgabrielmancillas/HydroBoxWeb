<?php

use Database\Seeders\PresentationDemoSeeder;
use Illuminate\Support\Facades\DB;

test('presentation seeding refuses non local environments before writing anything', function () {
    config(['hydrobox.core_connection' => 'sqlite']);
    expect(fn () => app(PresentationDemoSeeder::class)->run())->toThrow(LogicException::class)
        ->and(DB::table('users')->count())->toBe(0);
});

test('presentation seeding refuses local sqlite and enabled MQTT', function () {
    app()->detectEnvironment(fn () => 'local');
    config(['hydrobox.core_connection' => 'sqlite', 'hydrobox_mqtt_v1.enabled' => false]);
    expect(fn () => app(PresentationDemoSeeder::class)->run())->toThrow(LogicException::class);
    config(['hydrobox_mqtt_v1.enabled' => true]);
    expect(fn () => app(PresentationDemoSeeder::class)->run())->toThrow(LogicException::class)
        ->and(DB::table('users')->count())->toBe(0);
});
