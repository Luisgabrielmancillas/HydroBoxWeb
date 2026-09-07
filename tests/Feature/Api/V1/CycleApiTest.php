<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config()->set('hydrobox.core_connection', 'sqlite');

    Schema::create('crops', function (Blueprint $table) {
        $table->increments('crop_id');
        $table->string('crop_key')->unique();
        $table->string('name');
    });
    Schema::create('crop_cycles', function (Blueprint $table) {
        $table->increments('crop_cycle_id');
        $table->uuid('cycle_uuid')->unique();
        $table->unsignedInteger('crop_id');
        $table->dateTime('started_at')->nullable();
        $table->dateTime('ended_at')->nullable();
        $table->unsignedSmallInteger('planned_duration_days')->nullable();
        $table->boolean('is_active')->default(false);
        $table->string('source')->default('native');
        $table->string('notes', 500)->nullable();
        $table->dateTime('created_at');
        $table->dateTime('updated_at')->nullable();
    });

    DB::table('crops')->insert([
        ['crop_id' => 1, 'crop_key' => 'lettuce', 'name' => 'Lechuga'],
        ['crop_id' => 2, 'crop_key' => 'basil', 'name' => 'Albahaca'],
    ]);
});

function authorizeCycles(string $role = 'admin', array $abilities = ['cycle:read', 'cycle:write']): User
{
    $user = User::factory()->create(['role' => $role]);
    DB::table('api_site_memberships')->insert([
        'user_id' => $user->id,
        'site_key' => 'university-lab',
        'is_active' => true,
    ]);
    Sanctum::actingAs($user, $abilities);

    return $user;
}

function cyclePayload(string $uuid, string $cropKey = 'lettuce', bool $active = false): array
{
    return [
        'cycle_uuid' => $uuid,
        'crop_key' => $cropKey,
        'started_at' => '2026-09-06T12:00:00Z',
        'planned_duration_days' => 45,
        'is_active' => $active,
        'notes' => 'API v1 test',
    ];
}

it('paginates cycles with an opaque signed cursor', function () {
    authorizeCycles('usuario', ['cycle:read']);
    DB::table('crop_cycles')->insert([
        [
            'cycle_uuid' => '11111111-1111-4111-8111-111111111111',
            'crop_id' => 1,
            'is_active' => false,
            'source' => 'native',
            'created_at' => '2026-09-06 12:00:00.000000',
        ],
        [
            'cycle_uuid' => '22222222-2222-4222-8222-222222222222',
            'crop_id' => 2,
            'is_active' => true,
            'source' => 'native',
            'created_at' => '2026-09-06 13:00:00.000000',
        ],
    ]);

    $first = $this->getJson('/api/v1/sites/university-lab/cycles?limit=1')
        ->assertOk()
        ->assertJsonPath('data.0.cycle_uuid', '22222222-2222-4222-8222-222222222222')
        ->assertJsonPath('meta.has_more', true);

    $cursor = urlencode($first->json('meta.next_cursor'));
    $this->getJson("/api/v1/sites/university-lab/cycles?limit=1&cursor={$cursor}")
        ->assertOk()
        ->assertJsonPath('data.0.cycle_uuid', '11111111-1111-4111-8111-111111111111')
        ->assertJsonPath('meta.has_more', false)
        ->assertJsonPath('meta.next_cursor', null);

    $this->getJson('/api/v1/sites/university-lab/cycles?cursor=tampered')
        ->assertUnprocessable()
        ->assertJsonPath('code', 'request.validation_failed');
});

it('filters the single globally active cycle', function () {
    authorizeCycles('usuario', ['cycle:read']);
    DB::table('crop_cycles')->insert([
        'cycle_uuid' => '22222222-2222-4222-8222-222222222222',
        'crop_id' => 2,
        'is_active' => true,
        'source' => 'native',
        'created_at' => '2026-09-06 13:00:00.000000',
    ]);

    $this->getJson('/api/v1/sites/university-lab/cycles?active=true')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.is_active', true);
});

it('creates a cycle idempotently and replays the original response', function () {
    authorizeCycles();
    $headers = ['Idempotency-Key' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'];
    $payload = cyclePayload('33333333-3333-4333-8333-333333333333', active: true);

    $first = $this->postJson('/api/v1/sites/university-lab/cycles', $payload, $headers)
        ->assertCreated()
        ->assertJsonPath('data.cycle_uuid', $payload['cycle_uuid'])
        ->assertJsonPath('data.crop_key', 'lettuce')
        ->assertJsonPath('data.is_active', true);
    $second = $this->postJson('/api/v1/sites/university-lab/cycles', $payload, $headers)
        ->assertCreated();

    expect($second->json())->toBe($first->json());
    expect(DB::table('crop_cycles')->count())->toBe(1)
        ->and(DB::table('api_idempotency_records')->count())->toBe(1);
});

it('rejects reuse of an idempotency key with another intent', function () {
    authorizeCycles();
    $headers = ['Idempotency-Key' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'];

    $this->postJson(
        '/api/v1/sites/university-lab/cycles',
        cyclePayload('33333333-3333-4333-8333-333333333333'),
        $headers,
    )->assertCreated();

    $this->postJson(
        '/api/v1/sites/university-lab/cycles',
        cyclePayload('44444444-4444-4444-8444-444444444444', 'basil'),
        $headers,
    )->assertConflict()->assertJsonPath('code', 'request.idempotency_conflict');
});

it('deduplicates an identical domain uuid and rejects a conflicting intent', function () {
    authorizeCycles();
    $payload = cyclePayload('33333333-3333-4333-8333-333333333333');

    $this->postJson('/api/v1/sites/university-lab/cycles', $payload, [
        'Idempotency-Key' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
    ])->assertCreated();
    $this->postJson('/api/v1/sites/university-lab/cycles', array_reverse($payload, true), [
        'Idempotency-Key' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
    ])->assertCreated()->assertJsonPath('data.cycle_uuid', $payload['cycle_uuid']);

    $this->postJson('/api/v1/sites/university-lab/cycles', [
        ...$payload,
        'notes' => 'Different intent',
    ], [
        'Idempotency-Key' => 'cccccccc-cccc-4ccc-8ccc-cccccccccccc',
    ])->assertConflict()->assertJsonPath('code', 'request.idempotency_conflict');

    expect(DB::table('crop_cycles')->count())->toBe(1);
});

it('hashes idempotent request objects independently of property order', function () {
    authorizeCycles();
    $payload = cyclePayload('33333333-3333-4333-8333-333333333333');
    $headers = ['Idempotency-Key' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'];

    $first = $this->postJson('/api/v1/sites/university-lab/cycles', $payload, $headers)
        ->assertCreated();
    $replayed = $this->postJson('/api/v1/sites/university-lab/cycles', array_reverse($payload, true), $headers)
        ->assertCreated();

    expect($replayed->json())->toBe($first->json());
});

it('requires both administrator role and cycle write scope', function (string $role, array $abilities) {
    authorizeCycles($role, $abilities);

    $this->postJson(
        '/api/v1/sites/university-lab/cycles',
        cyclePayload('33333333-3333-4333-8333-333333333333'),
        ['Idempotency-Key' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'],
    )->assertForbidden()->assertJsonPath('code', 'authorization.scope_denied');
})->with([
    ['usuario', ['cycle:write']],
    ['admin', ['cycle:read']],
]);

it('enforces one active cycle and validates unknown crops', function () {
    authorizeCycles();
    DB::table('crop_cycles')->insert([
        'cycle_uuid' => '22222222-2222-4222-8222-222222222222',
        'crop_id' => 2,
        'is_active' => true,
        'source' => 'native',
        'created_at' => '2026-09-06 13:00:00.000000',
    ]);

    $this->postJson(
        '/api/v1/sites/university-lab/cycles',
        cyclePayload('33333333-3333-4333-8333-333333333333', active: true),
        ['Idempotency-Key' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'],
    )->assertConflict()->assertJsonPath('code', 'cycle.active_conflict');

    DB::table('crop_cycles')->delete();
    $this->postJson(
        '/api/v1/sites/university-lab/cycles',
        cyclePayload('33333333-3333-4333-8333-333333333333', 'unknown'),
        ['Idempotency-Key' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'],
    )->assertUnprocessable()->assertJsonPath('errors.crop_key.0', 'The selected crop_key is invalid.');
});

it('gets and patches a cycle without exposing numeric ids', function () {
    authorizeCycles();
    DB::table('crop_cycles')->insert([
        'cycle_uuid' => '22222222-2222-4222-8222-222222222222',
        'crop_id' => 2,
        'started_at' => '2026-09-06 12:00:00.000000',
        'is_active' => true,
        'source' => 'native',
        'created_at' => '2026-09-06 13:00:00.000000',
    ]);

    $response = $this->patchJson(
        '/api/v1/sites/university-lab/cycles/22222222-2222-4222-8222-222222222222',
        ['ended_at' => '2026-09-07T12:00:00Z', 'is_active' => false],
    )->assertOk()
        ->assertJsonPath('data.ended_at', '2026-09-07T12:00:00.000000Z')
        ->assertJsonPath('data.is_active', false);

    expect($response->json('data'))->not->toHaveKeys(['crop_cycle_id', 'crop_id']);
    $this->getJson('/api/v1/sites/university-lab/cycles/22222222-2222-4222-8222-222222222222')
        ->assertOk()->assertJsonPath('data.crop_key', 'basil');
});

it('rejects invalid, empty and additional patch fields', function (array $payload) {
    authorizeCycles();
    DB::table('crop_cycles')->insert([
        'cycle_uuid' => '22222222-2222-4222-8222-222222222222',
        'crop_id' => 2,
        'started_at' => '2026-09-06 12:00:00.000000',
        'is_active' => false,
        'source' => 'native',
        'created_at' => '2026-09-06 13:00:00.000000',
    ]);

    $this->patchJson(
        '/api/v1/sites/university-lab/cycles/22222222-2222-4222-8222-222222222222',
        $payload,
    )->assertUnprocessable()->assertJsonPath('code', 'request.validation_failed');
})->with([
    [[]],
    [['ended_at' => '2026-09-05T12:00:00Z']],
    [['legacy_id' => 3]],
]);
