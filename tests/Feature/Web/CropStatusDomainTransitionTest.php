<?php

use App\Contracts\CropStatusDataSource;
use App\Models\User;
use App\Repositories\Core\CatalogRepository;
use App\Repositories\Core\CycleRepository;
use App\Repositories\Core\TelemetryRepository;
use App\Services\CropStatus\CoreCropStatusDataSource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

function cropStatusSnapshot(array $overrides = []): array
{
    return array_replace([
        'selected_crop' => (object) [
            'crop_key' => 'lettuce',
            'cycle_uuid' => '11111111-1111-4111-8111-111111111111',
            'nombre' => 'Lechuga',
        ],
        'ranges' => [
            'ph' => [
                'min' => 5.5,
                'max' => 6.5,
                'unit' => '',
                'label' => 'pH del agua',
                'icon' => 'ri-test-tube-line',
            ],
        ],
        'measurements' => ['ph' => 0.0],
        'latest' => (object) [
            'event_uuid' => '22222222-2222-4222-8222-222222222222',
            'fecha' => CarbonImmutable::parse('2026-09-07T12:00:00Z'),
        ],
        'measurement_key' => 'evento_22222222-2222-4222-8222-222222222222',
    ], $overrides);
}

function bindCropStatusSnapshot(array $snapshot): void
{
    app()->instance(
        CropStatusDataSource::class,
        new class($snapshot) implements CropStatusDataSource
        {
            public function __construct(private readonly array $value) {}

            public function snapshot(): array
            {
                return $this->value;
            }
        },
    );
}

test('Core crop status maps canonical keys and units without numeric identities', function () {
    $cycles = Mockery::mock(CycleRepository::class);
    $cycles->shouldReceive('page')->once()->with(1, null, true)->andReturn([
        'items' => [[
            'crop_key' => 'lettuce',
            'cycle_uuid' => '11111111-1111-4111-8111-111111111111',
        ]],
    ]);
    $catalogs = Mockery::mock(CatalogRepository::class);
    $catalogs->shouldReceive('crops')->once()->andReturn([
        ['crop_key' => 'lettuce', 'name' => 'Lechuga'],
    ]);
    $catalogs->shouldReceive('sensorRanges')->once()->with('lettuce')->andReturn([
        ['sensor_key' => 'ph', 'unit_symbol' => 'pH', 'min_value' => 5.5, 'max_value' => 6.5],
        ['sensor_key' => 'water_level', 'unit_symbol' => 'cm', 'min_value' => 10, 'max_value' => 80],
    ]);
    $telemetry = Mockery::mock(TelemetryRepository::class);
    $telemetry->shouldReceive('recentForCrop')->once()->with('lettuce', 1)->andReturn([[
        'event_uuid' => '22222222-2222-4222-8222-222222222222',
        'captured_at' => '2026-09-07T12:00:00.000000Z',
        'readings' => ['ph' => 0, 'water_level' => 42],
    ]]);

    $snapshot = (new CoreCropStatusDataSource(
        $cycles,
        $catalogs,
        $telemetry,
    ))->snapshot();

    expect($snapshot['selected_crop']->nombre)->toBe('Lechuga')
        ->and($snapshot['selected_crop'])->not->toHaveProperty('id_hortaliza')
        ->and($snapshot['measurements']['ph'])->toBe(0.0)
        ->and($snapshot['measurements']['humedad'])->toBeNull()
        ->and($snapshot['ranges']['ultrasonico']['unit'])->toBe(' cm')
        ->and($snapshot['measurement_key'])
        ->toBe('evento_22222222-2222-4222-8222-222222222222');
});

test('comparison page and refresh block consume the injected snapshot', function () {
    bindCropStatusSnapshot(cropStatusSnapshot());
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/comparacion')
        ->assertOk()
        ->assertSee('Lechuga')
        ->assertSee('pH del agua');

    $this->actingAs($user)
        ->get('/comparacion/block')
        ->assertOk()
        ->assertSee('Valor actual');
});

test('notification read evaluates zero and skips missing values', function () {
    $user = User::factory()->create();
    bindCropStatusSnapshot(cropStatusSnapshot([
        'ranges' => [
            'ph' => [
                'min' => 5.5,
                'max' => 6.5,
                'unit' => '',
                'label' => 'pH del agua',
                'icon' => 'ri-test-tube-line',
            ],
            'humedad' => [
                'min' => 40,
                'max' => 80,
                'unit' => ' %',
                'label' => 'Humedad ambiente',
                'icon' => 'ri-water-percent-line',
            ],
        ],
        'measurements' => ['ph' => 0.0, 'humedad' => null],
    ]));

    $this->actingAs($user)->getJson('/notificaciones')
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('notificaciones.0.tipo', 'bajo')
        ->assertJsonPath('id_medicion', 'evento_22222222-2222-4222-8222-222222222222')
        ->assertJsonMissing(['Humedad ambiente']);
});

test('notification read keeps no crop and no data as normal empty states', function () {
    $user = User::factory()->create();
    bindCropStatusSnapshot(cropStatusSnapshot([
        'selected_crop' => null,
        'ranges' => [],
        'measurements' => null,
        'latest' => null,
        'measurement_key' => null,
    ]));
    $this->actingAs($user)->getJson('/notificaciones')
        ->assertOk()
        ->assertJsonPath('total', 0)
        ->assertJsonPath('notificaciones', []);

    bindCropStatusSnapshot(cropStatusSnapshot([
        'measurements' => null,
        'latest' => null,
        'measurement_key' => null,
    ]));
    $this->getJson('/notificaciones')
        ->assertOk()
        ->assertJsonPath('total', 0)
        ->assertJsonPath('notificaciones', []);
});

test('notification errors do not expose underlying exception messages', function () {
    $user = User::factory()->create();
    Log::spy();
    $this->app->instance(
        CropStatusDataSource::class,
        new class implements CropStatusDataSource
        {
            public function snapshot(): array
            {
                throw new RuntimeException('sensitive database detail');
            }
        },
    );

    $response = $this->actingAs($user)->getJson('/notificaciones')
        ->assertStatus(500)
        ->assertJsonPath('status', 'error')
        ->assertJsonMissing(['sensitive database detail']);

    expect($response->getContent())->not->toContain('sensitive database detail');
    Log::shouldHaveReceived('error')->once()->with(
        'Error en NotificacionController',
        ['exception' => RuntimeException::class],
    );
});
