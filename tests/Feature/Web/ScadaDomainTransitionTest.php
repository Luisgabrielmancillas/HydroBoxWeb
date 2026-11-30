<?php

use App\Contracts\ScadaControlGateway;
use App\Contracts\ScadaDataSource;
use App\Models\User;
use App\Repositories\Core\CatalogRepository;
use App\Repositories\Core\ControlRepository;
use App\Services\CropStatus\CoreCropStatusDataSource;
use App\Services\Scada\CoreScadaControlGateway;
use App\Services\Scada\CoreScadaDataSource;
use App\Services\Scada\LegacyScadaControlGateway;
use App\Services\Scada\LegacyScadaDataSource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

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

function bindScadaSnapshot(array $snapshot): void
{
    app()->instance(
        ScadaDataSource::class,
        new class($snapshot) implements ScadaDataSource
        {
            public function __construct(
                private readonly array $value,
            ) {}

            public function snapshot(): array
            {
                return $this->value;
            }

            public function actuatorStates(): array
            {
                return $this->value['actuators'];
            }
        },
    );
}

function bindScadaControl(string $mode = 'core'): ScadaControlGateway
{
    $gateway = new class($mode) implements ScadaControlGateway
    {
        public array $statePayloads = [];

        public array $dosePayloads = [];

        public array $stopPayloads = [];

        public function __construct(private readonly string $value) {}

        public function mode(): string
        {
            return $this->value;
        }

        public function setState(array $payload): array
        {
            $this->statePayloads[] = $payload;

            return [
                'ok' => true,
                'mode' => $this->value,
                'accepted' => $this->value === 'core',
                'message' => 'Comando de prueba registrado.',
                'command' => ['status_key' => 'pending'],
            ];
        }

        public function requestDose(array $payload): array
        {
            $this->dosePayloads[] = $payload;

            return [
                'ok' => true,
                'mode' => $this->value,
                'accepted' => $this->value === 'core',
                'message' => 'Dosis de prueba registrada.',
                'dosing_request' => ['status_key' => 'pending'],
            ];
        }

        public function stopDose(array $payload): array
        {
            $this->stopPayloads[] = $payload;

            return [
                'ok' => $this->value === 'legacy',
                'mode' => $this->value,
                'message' => 'Una intención Core no usa el stop legacy.',
            ];
        }
    };

    app()->instance(ScadaControlGateway::class, $gateway);

    return $gateway;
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
        ->and($snapshot['actuators']['fan']['availability_key'])->toBe('unknown');

    expect($source->actuatorStates())->toHaveKey('fan');
});

test('SCADA page polling and sensor block consume the injected canonical snapshot', function () {
    bindScadaSnapshot(scadaSnapshot());
    bindScadaControl();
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
        ->assertSee('Solicitudes de control registradas en el servidor')
        ->assertSee('data-nutrient-key="flora_micro"', false)
        ->assertSee('pH: 0.00')
        ->assertSee('Cámara no disponible')
        ->assertDontSee('stream.mjpg', false)
        ->assertDontSee('10.42.62.18', false);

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

test('modern SCADA uses real snapshot values and never advertises mock hardware connectivity', function () {
    bindScadaSnapshot(scadaSnapshot());
    bindScadaControl();
    $this->actingAs(User::factory()->create(['role' => 'admin']))
        ->get('/scada')->assertOk()
        ->assertSee('Variables en vivo')
        ->assertSee('images/scada-modern/nft-rack.svg', false)
        ->assertSee('data-reading-text="pH: 0.00"', false)
        ->assertSee('data-alert-text="1 fuera de rango" data-alert-level="warning"', false)
        ->assertSee('data-scada-sensor="orp"', false)
        ->assertSee('data-scada-target="bd1Toggle"', false)
        ->assertDontSee('Arduino conectado')
        ->assertDontSee('Lectura serial activa')
        ->assertDontSee('Próxima dosis programada para lunes');

    bindScadaSnapshot(scadaSnapshot(['ranges' => []]));
    $this->get('/scada/block')->assertOk()
        ->assertSee('data-alert-text="Sin rangos configurados" data-alert-level="unknown"', false);
});

test('modern SCADA keeps viewer controls disabled and uses the canonical lamp key when present', function () {
    config()->set(['hydrobox.web_domain_source' => 'core', 'hydrobox.core_site_key' => 'university-lab']);
    $snapshot = scadaSnapshot();
    $snapshot['actuators']['led_lamp'] = array_replace($snapshot['actuators']['light'], ['actuator_key' => 'led_lamp']);
    unset($snapshot['actuators']['light']);
    bindScadaSnapshot($snapshot);
    bindScadaControl();
    $user = User::factory()->create(['role' => 'usuario']);
    $this->actingAs($user)->get('/scada')->assertOk()->assertDontSee(route('scada.smart-rules'));
    DB::table('api_site_memberships')->insert(['user_id' => $user->id, 'site_key' => 'university-lab', 'is_active' => true]);
    $html = $this->get('/scada')->assertOk()->assertSee(route('scada.smart-rules'))->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
    $xpath = new DOMXPath($dom);
    expect($dom->getElementById('lampControlGroup')->getAttribute('data-actuator-key'))->toBe('led_lamp');
    expect($xpath->query('//*[@id="scadaWorkspace"]//a[contains(@href,"automatizaciones") or contains(@href,"reglas-inteligentes")]')->length)->toBe(0)
        ->and($xpath->query('//*[@id="scadaWorkspace"]//a[@href="#scada-sensors"]')->item(0)->textContent)->toContain('Ver sensores');
    foreach (['lampToggle', 'fanToggle', 'baToggle', 'bd1Toggle', 'bd2Toggle', 'bd3Toggle'] as $id) {
        expect($dom->getElementById($id)->hasAttribute('disabled'))->toBeTrue();
    }
    expect($xpath->query('//*[@data-diagram-actuator="led_lamp"]')->length)->toBe(1);
});

test('SCADA places the camera in the central panel and exposes controls through component details', function () {
    bindScadaSnapshot(scadaSnapshot());
    bindScadaControl();
    $html = $this->actingAs(User::factory()->create(['role' => 'admin']))->get('/scada')->assertOk()->getContent();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
    $xpath = new DOMXPath($dom);
    expect($xpath->query('//aside[contains(@class,"scada-control-panel")]')->length)->toBe(0)
        ->and($xpath->query('//section[contains(@class,"scada-diagram-panel")]//*[@id="cameraToggle"]')->length)->toBe(1)
        ->and($xpath->query('//section[contains(@class,"scada-diagram-panel")]//h2[text()="SCADA"]')->length)->toBe(1)
        ->and($xpath->query('//dialog[@id="scadaComponentDialog"]//*[@data-actuator-summary="fan"]')->length)->toBe(1)
        ->and($xpath->query('//*[@data-actuator-visual="fan"]')->length)->toBe(1)
        ->and($xpath->query('//*[@data-actuator-visual="water_pump"]')->length)->toBe(2);
});

test('Core SCADA mutations accept logical idempotent intents without legacy ids', function () {
    bindScadaSnapshot(scadaSnapshot());
    $gateway = bindScadaControl();
    config()->set('hydrobox.core_connection', 'sqlite');
    config()->set('hydrobox.web_domain_source', 'core');
    $admin = User::factory()->create(['role' => 'admin']);
    $dose = ['request_uuid' => '44444444-4444-4444-8444-444444444444',
        'nutrient_key' => 'flora_grow', 'ml' => 2.5];
    $this->actingAs($admin)->postJson('/scada/dose/manual/start', $dose)->assertForbidden();
    DB::table('api_site_memberships')->insert(['user_id' => $admin->id, 'site_key' => 'university-lab', 'is_active' => true]);

    $this->actingAs($admin)
        ->postJson('/scada/actuators/toggle', [
            'command_uuid' => '33333333-3333-4333-8333-333333333333',
            'actuator_key' => 'fan',
            'on' => true,
        ])
        ->assertStatus(202)
        ->assertJsonPath('ok', true)
        ->assertJsonPath('command.status_key', 'pending');
    $this->actingAs($admin)
        ->postJson('/scada/dose/manual/start', $dose)
        ->assertStatus(202)
        ->assertJsonPath('ok', true)
        ->assertJsonPath('dosing_request.status_key', 'pending');
    $this->postJson('/scada/dose/manual/start', $dose)->assertStatus(202);
    $this->postJson('/scada/dose/manual/start', array_replace($dose, ['ml' => 2.5123]))->assertUnprocessable();
    $repository = Mockery::mock(ControlRepository::class);
    $repository->shouldReceive('findDosingRequest')->once()->with($dose['request_uuid'])
        ->andReturn(['request_uuid' => $dose['request_uuid'], 'status_key' => 'command_created', 'application_uuid' => null]);
    app()->instance(ControlRepository::class, $repository);
    $this->getJson(route('scada.dose.show', $dose['request_uuid']))->assertOk()
        ->assertJsonPath('dosing_request.status_key', 'command_created')
        ->assertJsonPath('dosing_request.application_uuid', null);
    $this->actingAs($admin)
        ->postJson('/scada/dose/manual/stop', ['id_actuador' => 1])
        ->assertStatus(409)
        ->assertJsonPath('ok', false);

    expect($gateway->statePayloads)->toBe([[
        'command_uuid' => '33333333-3333-4333-8333-333333333333',
        'actuator_key' => 'fan',
        'on' => true,
    ]])->and($gateway->dosePayloads)->toBe([[
        'request_uuid' => '44444444-4444-4444-8444-444444444444',
        'nutrient_key' => 'flora_grow',
        'ml' => 2.5,
    ]])->and($gateway->stopPayloads)->toBe([[]]);

    $this->actingAs($admin)
        ->postJson('/scada/actuators/toggle', ['id_actuador' => 6, 'on' => true])
        ->assertUnprocessable();
});

test('Core SCADA gateway persists pending commands and durable millilitre intents', function () {
    $repository = Mockery::mock(ControlRepository::class);
    $commandPayload = null;
    $dosePayload = null;
    $repository->shouldReceive('createCommand')
        ->once()
        ->withArgs(function (array $payload) use (&$commandPayload): bool {
            $commandPayload = $payload;

            return true;
        })
        ->andReturn(['status_key' => 'pending']);
    $repository->shouldReceive('createDosingRequest')
        ->once()
        ->withArgs(function (array $payload) use (&$dosePayload): bool {
            $dosePayload = $payload;

            return true;
        })
        ->andReturn(['status_key' => 'pending', 'command_uuid' => null, 'application_uuid' => null]);

    $gateway = new CoreScadaControlGateway($repository);
    $command = $gateway->setState([
        'command_uuid' => '55555555-5555-4555-8555-555555555555',
        'actuator_key' => 'fan',
        'on' => true,
    ]);
    $dose = $gateway->requestDose([
        'request_uuid' => '66666666-6666-4666-8666-666666666666',
        'nutrient_key' => 'flora_micro',
        'ml' => 3.25,
    ]);

    expect($command)->toMatchArray([
        'ok' => true,
        'accepted' => true,
        'command' => ['status_key' => 'pending'],
    ])->and($commandPayload)->toMatchArray([
        'command_uuid' => '55555555-5555-4555-8555-555555555555',
        'actuator_key' => 'fan',
        'command_key' => 'set_state',
        'target_state' => 1,
    ])->and(CarbonImmutable::parse($commandPayload['expires_at'])->isFuture())->toBeTrue()
        ->and($dose)->toMatchArray([
            'ok' => true,
            'accepted' => true,
            'dosing_request' => [
                'status_key' => 'pending',
                'command_uuid' => null,
                'application_uuid' => null,
            ],
        ])->and($dosePayload)->toMatchArray([
            'request_uuid' => '66666666-6666-4666-8666-666666666666',
            'nutrient_key' => 'flora_micro',
            'amount_ml' => 3.25,
        ])->and($dosePayload)->not->toHaveKeys(['duration_ms', 'command_uuid'])
        ->and(CarbonImmutable::parse($dosePayload['expires_at'])->isFuture())->toBeTrue();
});

test('Legacy SCADA rollback keeps its numeric controller contract isolated', function () {
    bindScadaSnapshot(scadaSnapshot());
    $gateway = bindScadaControl('legacy');
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)
        ->postJson('/scada/actuators/toggle', ['id_actuador' => 6, 'on' => true])
        ->assertOk()
        ->assertJsonPath('mode', 'legacy');
    $this->actingAs($admin)
        ->postJson('/scada/dose/manual/start', ['id_actuador' => 1, 'ml' => 2])
        ->assertOk()
        ->assertJsonPath('mode', 'legacy');
    $this->actingAs($admin)
        ->postJson('/scada/dose/manual/stop', ['id_actuador' => 1])
        ->assertOk()
        ->assertJsonPath('ok', true);

    expect($gateway->statePayloads)->toBe([['id_actuador' => 6, 'on' => true]])
        ->and($gateway->dosePayloads)->toBe([['id_actuador' => 1, 'ml' => 2]])
        ->and($gateway->stopPayloads)->toBe([['id_actuador' => 1]]);
});

test('SCADA source selection is explicit and invalid values fail closed', function () {
    config()->set('hydrobox.web_domain_source', 'core');
    expect(app(ScadaDataSource::class))->toBeInstanceOf(CoreScadaDataSource::class);
    expect(app(ScadaControlGateway::class))->toBeInstanceOf(CoreScadaControlGateway::class);

    config()->set('hydrobox.web_domain_source', 'legacy');
    expect(app(ScadaDataSource::class))->toBeInstanceOf(LegacyScadaDataSource::class);
    expect(app(ScadaControlGateway::class))->toBeInstanceOf(LegacyScadaControlGateway::class);

    config()->set('hydrobox.web_domain_source', 'unexpected');
    expect(fn () => app(ScadaDataSource::class))
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => app(ScadaControlGateway::class))
        ->toThrow(InvalidArgumentException::class);
});
