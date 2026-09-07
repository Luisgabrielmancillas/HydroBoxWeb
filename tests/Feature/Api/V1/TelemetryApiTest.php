<?php

use App\Models\EdgePrincipal;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config()->set('hydrobox.core_connection', 'sqlite');

    Schema::create('crops', function (Blueprint $table) {
        $table->increments('crop_id');
        $table->string('crop_key')->unique();
    });
    Schema::create('crop_cycles', function (Blueprint $table) {
        $table->increments('crop_cycle_id');
        $table->uuid('cycle_uuid')->unique();
        $table->unsignedInteger('crop_id');
    });
    Schema::create('sensors', function (Blueprint $table) {
        $table->increments('sensor_id');
        $table->string('sensor_key')->unique();
        $table->unsignedSmallInteger('display_order');
    });
    Schema::create('measurement_batches', function (Blueprint $table) {
        $table->increments('measurement_batch_id');
        $table->uuid('event_uuid')->unique();
        $table->unsignedInteger('crop_id')->nullable();
        $table->unsignedInteger('crop_cycle_id')->nullable();
        $table->string('source_key');
        $table->string('source_record_key')->nullable();
        $table->dateTime('captured_at');
        $table->dateTime('ingested_at');
        $table->unique(['source_key', 'source_record_key']);
    });
    Schema::create('measurement_values', function (Blueprint $table) {
        $table->unsignedInteger('measurement_batch_id');
        $table->unsignedInteger('sensor_id');
        $table->decimal('value', 12, 4);
        $table->primary(['measurement_batch_id', 'sensor_id']);
    });

    DB::table('crops')->insert(['crop_id' => 1, 'crop_key' => 'lettuce']);
    DB::table('crop_cycles')->insert([
        'crop_cycle_id' => 1,
        'cycle_uuid' => '11111111-1111-4111-8111-111111111111',
        'crop_id' => 1,
    ]);
    DB::table('sensors')->insert([
        ['sensor_id' => 1, 'sensor_key' => 'ph', 'display_order' => 1],
        ['sensor_id' => 2, 'sensor_key' => 'water_level', 'display_order' => 2],
    ]);
});

function authorizeTelemetryReader(): User
{
    $user = User::factory()->create(['role' => 'usuario']);
    DB::table('api_site_memberships')->insert([
        'user_id' => $user->id,
        'site_key' => 'university-lab',
        'is_active' => true,
    ]);
    Sanctum::actingAs($user, ['telemetry:read']);

    return $user;
}

function authorizeTelemetryEdge(
    string $siteKey = 'university-lab',
    string $deviceKey = 'edge_primary',
    array $abilities = ['telemetry:write'],
): EdgePrincipal {
    $principal = EdgePrincipal::create([
        'principal_uuid' => (string) Str::uuid(),
        'site_key' => $siteKey,
        'device_key' => $deviceKey,
        'name' => 'Edge test',
        'is_active' => true,
    ]);
    Sanctum::actingAs($principal, $abilities);

    return $principal;
}

function telemetryBatch(
    string $eventUuid = '22222222-2222-4222-8222-222222222222',
    array $readings = ['ph' => 0, 'water_level' => 42.5],
    string $deviceKey = 'edge_primary',
): array {
    return [
        'batch_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        'payload_version' => 1,
        'measurements' => [[
            'event_uuid' => $eventUuid,
            'device_key' => $deviceKey,
            'source_record_key' => 'local-0001',
            'captured_at' => '2026-09-06T12:00:00Z',
            'crop_key' => 'lettuce',
            'cycle_uuid' => '11111111-1111-4111-8111-111111111111',
            'readings' => $readings,
        ]],
    ];
}

it('ingests telemetry with a separate site and device scoped Edge principal', function () {
    authorizeTelemetryEdge();

    $this->postJson(
        '/api/v1/sites/university-lab/telemetry/batches',
        telemetryBatch(),
        ['Idempotency-Key' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'],
    )->assertStatus(202)
        ->assertJsonPath('data.0.status', 'accepted')
        ->assertJsonPath('data.0.event_uuid', '22222222-2222-4222-8222-222222222222')
        ->assertJsonPath('data.0.error', null);

    expect(DB::table('measurement_batches')->count())->toBe(1)
        ->and(DB::table('measurement_values')->count())->toBe(2)
        ->and((float) DB::table('measurement_values')->where('sensor_id', 1)->value('value'))->toBe(0.0);
});

it('reports an identical event as duplicate when retried under a new HTTP key', function () {
    authorizeTelemetryEdge();
    $url = '/api/v1/sites/university-lab/telemetry/batches';

    $this->postJson($url, telemetryBatch(), [
        'Idempotency-Key' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
    ])->assertStatus(202)->assertJsonPath('data.0.status', 'accepted');

    $this->postJson($url, telemetryBatch(), [
        'Idempotency-Key' => 'cccccccc-cccc-4ccc-8ccc-cccccccccccc',
    ])->assertStatus(202)->assertJsonPath('data.0.status', 'duplicate');

    expect(DB::table('measurement_batches')->count())->toBe(1)
        ->and(DB::table('measurement_values')->count())->toBe(2);
});

it('rejects a conflicting event uuid and rolls the operation back', function () {
    authorizeTelemetryEdge();
    $url = '/api/v1/sites/university-lab/telemetry/batches';

    $this->postJson($url, telemetryBatch(), [
        'Idempotency-Key' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
    ])->assertStatus(202);

    $this->postJson($url, telemetryBatch(readings: ['ph' => 7.1]), [
        'Idempotency-Key' => 'cccccccc-cccc-4ccc-8ccc-cccccccccccc',
    ])->assertConflict()->assertJsonPath('code', 'telemetry.event_conflict');

    expect(DB::table('measurement_values')->count())->toBe(2)
        ->and(DB::table('api_idempotency_records')->count())->toBe(1);
});

it('denies the wrong Edge scope, site and device', function (string $site, string $device, array $abilities, int $status) {
    authorizeTelemetryEdge($site, $device, $abilities);

    $this->postJson(
        '/api/v1/sites/university-lab/telemetry/batches',
        telemetryBatch(),
        ['Idempotency-Key' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'],
    )->assertStatus($status);
})->with([
    ['university-lab', 'edge_primary', ['sync:write'], 403],
    ['other-site', 'edge_primary', ['telemetry:write'], 404],
    ['university-lab', 'other_edge', ['telemetry:write'], 403],
]);

it('rejects null, unknown sensors, duplicate events and additional fields', function (string $invalidCase) {
    authorizeTelemetryEdge();
    $payload = telemetryBatch();

    if ($invalidCase === 'null-reading') {
        $payload['measurements'][0]['readings']['ph'] = null;
    } elseif ($invalidCase === 'unknown-sensor') {
        $payload['measurements'][0]['readings']['legacy_ce'] = 1.2;
    } elseif ($invalidCase === 'duplicate-event') {
        $payload['measurements'][] = $payload['measurements'][0];
    } elseif ($invalidCase === 'additional-field') {
        $payload['measurements'][0]['legacy_id'] = 1;
    }

    $this->postJson(
        '/api/v1/sites/university-lab/telemetry/batches',
        $payload,
        ['Idempotency-Key' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'],
    )->assertUnprocessable()->assertJsonPath('code', 'request.validation_failed');

    expect(DB::table('measurement_batches')->count())->toBe(0);
})->with(['null-reading', 'unknown-sensor', 'duplicate-event', 'additional-field']);

it('rejects an inverted or empty telemetry time window', function (string $from, string $before) {
    authorizeTelemetryReader();

    $this->getJson("/api/v1/sites/university-lab/telemetry/measurements?captured_from={$from}&captured_before={$before}")
        ->assertUnprocessable()
        ->assertJsonPath('code', 'request.validation_failed')
        ->assertJsonPath('errors.captured_from.0', 'captured_from must be earlier than captured_before.');
})->with([
    ['2026-09-07T00:00:00Z', '2026-09-06T00:00:00Z'],
    ['2026-09-06T00:00:00Z', '2026-09-06T00:00:00Z'],
]);

it('lists telemetry with zero preserved and missing readings omitted', function () {
    authorizeTelemetryReader();
    DB::table('measurement_batches')->insert([
        'measurement_batch_id' => 1,
        'event_uuid' => '22222222-2222-4222-8222-222222222222',
        'crop_id' => 1,
        'crop_cycle_id' => 1,
        'source_key' => 'edge_primary',
        'source_record_key' => null,
        'captured_at' => '2026-09-06 12:00:00.000000',
        'ingested_at' => '2026-09-06 12:00:01.000000',
    ]);
    DB::table('measurement_values')->insert([
        'measurement_batch_id' => 1,
        'sensor_id' => 1,
        'value' => 0,
    ]);

    $response = $this->getJson('/api/v1/sites/university-lab/telemetry/measurements?captured_from=2026-09-06T00:00:00Z&captured_before=2026-09-07T00:00:00Z')
        ->assertOk()
        ->assertJsonPath('data.0.readings.ph', 0)
        ->assertJsonMissingPath('data.0.readings.water_level')
        ->assertJsonPath('data.0.device_key', 'edge_primary')
        ->assertJsonPath('data.0.cycle_uuid', '11111111-1111-4111-8111-111111111111')
        ->assertJsonPath('meta.has_more', false);

    expect($response->json('data.0'))->not->toHaveKeys(['measurement_batch_id', 'crop_id', 'crop_cycle_id']);
});

it('paginates telemetry with an opaque signed cursor', function () {
    authorizeTelemetryReader();
    DB::table('measurement_batches')->insert([
        [
            'measurement_batch_id' => 1,
            'event_uuid' => '22222222-2222-4222-8222-222222222222',
            'source_key' => 'edge_primary',
            'captured_at' => '2026-09-06 12:00:00.000000',
            'ingested_at' => '2026-09-06 12:00:01.000000',
        ],
        [
            'measurement_batch_id' => 2,
            'event_uuid' => '33333333-3333-4333-8333-333333333333',
            'source_key' => 'edge_primary',
            'captured_at' => '2026-09-06 13:00:00.000000',
            'ingested_at' => '2026-09-06 13:00:01.000000',
        ],
    ]);

    $first = $this->getJson('/api/v1/sites/university-lab/telemetry/measurements?limit=1')
        ->assertOk()
        ->assertJsonPath('data.0.event_uuid', '33333333-3333-4333-8333-333333333333')
        ->assertJsonPath('meta.has_more', true);

    $cursor = urlencode($first->json('meta.next_cursor'));
    $this->getJson("/api/v1/sites/university-lab/telemetry/measurements?limit=1&cursor={$cursor}")
        ->assertOk()
        ->assertJsonPath('data.0.event_uuid', '22222222-2222-4222-8222-222222222222')
        ->assertJsonPath('meta.has_more', false);

    $this->getJson('/api/v1/sites/university-lab/telemetry/measurements?cursor=tampered')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'request.validation_failed');
});
