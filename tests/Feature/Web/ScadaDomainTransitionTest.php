<?php

use App\Contracts\ScadaDataSource;
use App\Models\User;
use App\Repositories\Core\CatalogRepository;
use App\Services\CropStatus\CoreCropStatusDataSource;
use App\Services\Scada\CoreScadaDataSource;
use App\Services\Scada\LegacyScadaDataSource;

function scadaSnapshot(array $overrides = []): array
{
    return array_replace([
        'selected_crop' => (object) [
            'crop_key' => 'lettuce',
            'cycle_uuid' => '11111111-1111-4111-8111-111111111111',
            'nombre' => 'Lechuga',
        ],
        'ranges' => [
            'ph' => ['min' => 5.5, 'max' => 6.5, 'unit' => '', 'label' => 'pH'],
        ],
        'measurements' => [
            'temp_ambiente' => null,
            'humedad' => null,
            'ph' => 0.0,
            'temp_agua' => null,
            'orp' => null,
            'ultrasonico' => null,
        ],
        'latest' => (object) ['event_uuid' => '22222222-2222-4222-8222-222222222222'],
        'measurement_key' => 'evento_22222222-2222-4222-8222-222222222222',
        'actuators' => [
            'fan' => [
                'actuator_key' => 'fan',
                'name' => 'Ventilador',
                'desired_state' => 1,
                'reported_state' => 0,
                'availability_key' => 'online',
                'desired_changed_at' => '2026-09-07T12:00:00.000000Z',
                'reported_at' => '2026-09-07T11:59:00.000000Z',
                'last_seen_at' => '2026-09-07T12:00:01.000000Z',
            ],
            'light' => [
                'actuator_key' => 'light',
                'name' => 'Lámpara',
                'desired_state' => 0,
                'reported_state' => null,
                'availability_key' => 'unknown',
                'desired_changed_at' => null,
                'reported_at' => null,
                'last_seen_at' => null,
            ],
        ],
    ], $overrides);
}

function bindScadaSnapshot(array $snapshot, bool $legacyControl = false): void
{
    app()->instance(
        ScadaDataSource::class,
        new class($snapshot, $legacyControl) implements ScadaDataSource
        {
            public function __construct(
                private readonly array $value,
                private readonly bool $legacyControl,
            ) {}

            public function snapshot(): array
            {
                return $this->value;
            }

            public function actuatorStates(): array
            {
                return $this->value['actuators'];
            }

            public function supportsLegacyControl(): bool
            {
                return $this->legacyControl;
            }
        },
    );
}

test('Core SCADA maps logical actuator states without merging desired and reported', function () {
    $cropStatus = Mockery::mock(CoreCropStatusDataSource::class);
    $cropStatus->shouldReceive('snapshot')->once()->andReturn(scadaSnapshot([
        'actuators' => [],
    ]));
    $catalogs = Mockery::mock(CatalogRepository::class);
    $catalogs->shouldReceive('actuators')->twice()->andReturn([
        [
            'actuator_key' => 'fan',
            'name' => 'Ventilador',
            'actuator_type' => 'fan',
            'safe_state' => 0,
            'is_active' => true,
            'state' => [
                'desired_state' => 1,
                'reported_state' => null,
                'availability_key' => 'unknown',
                'desired_changed_at' => '2026-09-07T12:00:00.000000Z',
                'reported_at' => null,
                'last_seen_at' => null,
            ],
        ],
        [
            'actuator_key' => 'retired',
            'name' => 'Retirado',
            'actuator_type' => 'pump',
            'safe_state' => 0,
            'is_active' => false,
            'state' => [
                'desired_state' => 0,
                'reported_state' => 0,
                'availability_key' => 'offline',
                'desired_changed_at' => null,
                'reported_at' => null,
                'last_seen_at' => null,
            ],
        ],
    ]);

    $source = new CoreScadaDataSource($cropStatus, $catalogs);
    $snapshot = $source->snapshot();

    expect($snapshot['actuators'])->toHaveKey('fan')
        ->and($snapshot['actuators'])->not->toHaveKey('retired')
        ->and($snapshot['actuators']['fan']['desired_state'])->toBe(1)
        ->and($snapshot['actuators']['fan']['reported_state'])->toBeNull()
        ->and($snapshot['actuators']['fan']['availability_key'])->toBe('unknown')
        ->and($source->supportsLegacyControl())->toBeFalse();

    expect($source->actuatorStates())->toHaveKey('fan');
});

test('SCADA page polling and sensor block consume the injected canonical snapshot', function () {
    bindScadaSnapshot(scadaSnapshot());
    $user = User::factory()->create(['role' => 'admin']);

    $this->actingAs($user)
        ->get('/scada')
        ->assertOk()
        ->assertSee('Lechuga')
        ->assertSee('data-actuator-summary="fan"', false)
        ->assertSee('Ventilador')
        ->assertSee('Deseado')
        ->assertSee('Reportado')
        ->assertSee('Disponibilidad')
        ->assertSee('Control Core pendiente de commands')
        ->assertSee('pH: 0.00');

    $this->actingAs($user)
        ->getJson('/scada/actuators/states')
        ->assertOk()
        ->assertJsonPath('fan.desired_state', 1)
        ->assertJsonPath('fan.reported_state', 0)
        ->assertJsonPath('light.reported_state', null)
        ->assertJsonPath('light.availability_key', 'unknown');

    $this->actingAs($user)
        ->get('/scada/block')
        ->assertOk()
        ->assertSee('pH: 0.00');
});

test('Core source fails closed before legacy MQTT mutations can run', function () {
    bindScadaSnapshot(scadaSnapshot());
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)
        ->postJson('/scada/actuators/toggle', ['id_actuador' => 6, 'on' => true])
        ->assertStatus(409)
        ->assertJsonPath('ok', false);
    $this->actingAs($admin)
        ->postJson('/scada/dose/manual/start', ['id_actuador' => 1, 'ml' => 2])
        ->assertStatus(409)
        ->assertJsonPath('ok', false);
    $this->actingAs($admin)
        ->postJson('/scada/dose/manual/stop', ['id_actuador' => 1])
        ->assertStatus(409)
        ->assertJsonPath('ok', false);
});

test('SCADA source selection is explicit and invalid values fail closed', function () {
    config()->set('hydrobox.web_domain_source', 'core');
    expect(app(ScadaDataSource::class))->toBeInstanceOf(CoreScadaDataSource::class);

    config()->set('hydrobox.web_domain_source', 'legacy');
    expect(app(ScadaDataSource::class))->toBeInstanceOf(LegacyScadaDataSource::class);

    config()->set('hydrobox.web_domain_source', 'unexpected');
    expect(fn () => app(ScadaDataSource::class))
        ->toThrow(InvalidArgumentException::class);
});
