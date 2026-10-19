<?php

use App\Models\User;
use App\Repositories\Core\CycleRepository;
use Illuminate\Database\QueryException;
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
        $table->unsignedSmallInteger('default_cycle_days')->nullable();
        $table->boolean('is_active')->default(true);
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
        ['crop_id' => 1, 'crop_key' => 'lettuce', 'name' => 'Lechuga', 'default_cycle_days' => 45],
        ['crop_id' => 2, 'crop_key' => 'basil', 'name' => 'Albahaca', 'default_cycle_days' => 60],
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

it('selects the first crop through one administrative API operation', function () {
    authorizeCycles();
    $response = $this->postJson('/api/v1/sites/university-lab/crop-selection', ['crop_key' => 'lettuce'], [
        'Idempotency-Key' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
    ])->assertOk()
        ->assertJsonPath('data.crop_key', 'lettuce')
        ->assertJsonPath('data.is_active', true)
        ->assertJsonPath('data.source', 'api_v1')
        ->assertJsonPath('data.planned_duration_days', 45);

    expect($response->json('data'))->not->toHaveKeys(['crop_id', 'crop_cycle_id'])
        ->and(DB::table('crop_cycles')->count())->toBe(1)
        ->and(DB::table('api_idempotency_records')->count())->toBe(1);
});

it('keeps selecting the current crop a no-op even under a new HTTP key', function () {
    authorizeCycles();
    $first = $this->postJson('/api/v1/sites/university-lab/crop-selection', ['crop_key' => 'lettuce'], [
        'Idempotency-Key' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
    ])->assertOk();
    $before = (array) DB::table('crop_cycles')->first();
    $this->postJson('/api/v1/sites/university-lab/crop-selection', ['crop_key' => 'lettuce'], [
        'Idempotency-Key' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
    ])->assertOk()->assertJsonPath('data.cycle_uuid', $first->json('data.cycle_uuid'));

    expect(DB::table('crop_cycles')->count())->toBe(1)
        ->and((array) DB::table('crop_cycles')->first())->toBe($before);
});

it('closes the previous cycle and opens the selected crop at the same instant', function () {
    authorizeCycles();
    app(CycleRepository::class)->create(
        cyclePayload('11111111-1111-4111-8111-111111111111', active: true),
    );
    $response = $this->postJson('/api/v1/sites/university-lab/crop-selection', ['crop_key' => 'basil'], [
        'Idempotency-Key' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
    ])->assertOk()->assertJsonPath('data.crop_key', 'basil')->assertJsonPath('data.planned_duration_days', 60);

    $previous = DB::table('crop_cycles')->where('cycle_uuid', '11111111-1111-4111-8111-111111111111')->first();
    $selected = DB::table('crop_cycles')->where('cycle_uuid', $response->json('data.cycle_uuid'))->first();
    expect((bool) $previous->is_active)->toBeFalse()
        ->and($previous->ended_at)->not->toBeNull()
        ->and($previous->ended_at)->toBe($selected->started_at)
        ->and(DB::table('crop_cycles')->where('is_active', true)->count())->toBe(1)
        ->and(DB::table('crop_cycles')->count())->toBe(2);
});

it('replays the original selection without reverting a newer selection', function () {
    authorizeCycles();
    $headers = ['Idempotency-Key' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'];
    $first = $this->postJson('/api/v1/sites/university-lab/crop-selection', ['crop_key' => 'lettuce'], $headers)
        ->assertOk();
    $this->postJson('/api/v1/sites/university-lab/crop-selection', ['crop_key' => 'basil'], [
        'Idempotency-Key' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
    ])->assertOk();
    $replayed = $this->postJson('/api/v1/sites/university-lab/crop-selection', ['crop_key' => 'lettuce'], $headers)
        ->assertOk();

    expect($replayed->json())->toBe($first->json())
        ->and(DB::table('crop_cycles')->count())->toBe(2)
        ->and(DB::table('api_idempotency_records')->count())->toBe(2);
    $this->getJson('/api/v1/sites/university-lab/cycles?active=true')
        ->assertOk()->assertJsonPath('data.0.crop_key', 'basil');
});

it('rejects reusing a selection HTTP key for another crop', function () {
    authorizeCycles();
    $headers = ['Idempotency-Key' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'];
    $this->postJson('/api/v1/sites/university-lab/crop-selection', ['crop_key' => 'lettuce'], $headers)->assertOk();
    $this->postJson('/api/v1/sites/university-lab/crop-selection', ['crop_key' => 'basil'], $headers)
        ->assertConflict()->assertJsonPath('code', 'request.idempotency_conflict');
    expect(DB::table('crop_cycles')->count())->toBe(1)
        ->and(DB::table('crop_cycles')->value('crop_id'))->toBe(1);
});

it('scopes a selection HTTP key to the API principal', function () {
    authorizeCycles();
    $headers = ['Idempotency-Key' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'];
    $this->postJson('/api/v1/sites/university-lab/crop-selection', ['crop_key' => 'lettuce'], $headers)->assertOk();
    authorizeCycles();
    $this->postJson('/api/v1/sites/university-lab/crop-selection', ['crop_key' => 'basil'], $headers)
        ->assertOk()->assertJsonPath('data.crop_key', 'basil');
    expect(DB::table('api_idempotency_records')->count())->toBe(2);
});

it('requires administrator role and cycle write scope for crop selection', function (string $role, array $abilities) {
    authorizeCycles($role, $abilities);
    $this->postJson('/api/v1/sites/university-lab/crop-selection', ['crop_key' => 'lettuce'], [
        'Idempotency-Key' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
    ])->assertForbidden()->assertJsonPath('code', 'authorization.scope_denied');
    expect(DB::table('crop_cycles')->count())->toBe(0)
        ->and(DB::table('api_idempotency_records')->count())->toBe(0);
})->with([
    ['usuario', ['cycle:write']],
    ['admin', ['cycle:read']],
]);

it('rejects anonymous and revoked site membership before selecting a crop', function () {
    $headers = ['Idempotency-Key' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'];
    $this->postJson('/api/v1/sites/university-lab/crop-selection', ['crop_key' => 'lettuce'], $headers)
        ->assertUnauthorized();
    $user = authorizeCycles();
    DB::table('api_site_memberships')->where('user_id', $user->id)->update(['is_active' => false]);
    $this->postJson('/api/v1/sites/university-lab/crop-selection', ['crop_key' => 'lettuce'], $headers)
        ->assertNotFound();
    $this->postJson('/api/v1/sites/other-site/crop-selection', ['crop_key' => 'lettuce'], $headers)
        ->assertNotFound();
    expect(DB::table('crop_cycles')->count())->toBe(0);
});

it('validates selection fields without accepting local IDs source or client timestamps', function (array $payload) {
    authorizeCycles();
    $this->postJson('/api/v1/sites/university-lab/crop-selection', $payload, [
        'Idempotency-Key' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
    ])->assertUnprocessable()->assertJsonPath('code', 'request.validation_failed');
    expect(DB::table('crop_cycles')->count())->toBe(0)
        ->and(DB::table('api_idempotency_records')->count())->toBe(0);
})->with([
    [[]],
    [['crop_key' => 1]],
    [['crop_key' => '../other']],
    [['crop_key' => 'lettuce', 'crop_id' => 1]],
    [['crop_key' => 'lettuce', 'source' => 'desktop']],
    [['crop_key' => 'lettuce', 'started_at' => '2026-09-06T00:00:00Z']],
]);

it('rejects an unknown or disabled crop without closing the active one', function (string $cropKey) {
    authorizeCycles();
    app(CycleRepository::class)->create(
        cyclePayload('11111111-1111-4111-8111-111111111111', active: true),
    );
    DB::table('crops')->where('crop_key', 'basil')->update(['is_active' => false]);
    $this->postJson('/api/v1/sites/university-lab/crop-selection', ['crop_key' => $cropKey], [
        'Idempotency-Key' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
    ])->assertUnprocessable()->assertJsonPath('errors.crop_key.0', 'The selected crop_key is unavailable.');
    expect(DB::table('crop_cycles')->where('is_active', true)->value('crop_id'))->toBe(1)
        ->and(DB::table('crop_cycles')->count())->toBe(1)
        ->and(DB::table('api_idempotency_records')->count())->toBe(0);
})->with(['unknown_crop', 'basil']);

it('requires a UUID idempotency header before changing crop', function (?string $key) {
    authorizeCycles();
    $headers = $key === null ? [] : ['Idempotency-Key' => $key];
    $this->postJson('/api/v1/sites/university-lab/crop-selection', ['crop_key' => 'lettuce'], $headers)
        ->assertUnprocessable()->assertJsonPath('errors.Idempotency-Key.0', 'Idempotency-Key must be a UUID.');
    expect(DB::table('crop_cycles')->count())->toBe(0);
})->with([null, 'not-a-uuid']);

it('rolls back the whole selection if the cycle or idempotency insert fails', function (string $table, string $condition) {
    authorizeCycles();
    app(CycleRepository::class)->create(
        cyclePayload('11111111-1111-4111-8111-111111111111', active: true),
    );
    $before = (array) DB::table('crop_cycles')->first();
    // SQLite test database only: fail after the old cycle was closed, or after
    // the nested selection committed but before the outer response record.
    DB::unprepared("CREATE TRIGGER reject_selection BEFORE INSERT ON {$table} WHEN {$condition} BEGIN SELECT RAISE(ABORT, 'synthetic selection failure'); END");
    $this->withoutExceptionHandling();
    $failed = false;
    try {
        $this->postJson('/api/v1/sites/university-lab/crop-selection', ['crop_key' => 'basil'], [
            'Idempotency-Key' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        ]);
    } catch (QueryException) {
        $failed = true;
    } finally {
        DB::unprepared('DROP TRIGGER reject_selection');
    }

    expect($failed)->toBeTrue()
        ->and(DB::table('crop_cycles')->count())->toBe(1)
        ->and((array) DB::table('crop_cycles')->first())->toBe($before)
        ->and(DB::table('api_idempotency_records')->count())->toBe(0);
})->with([
    ['crop_cycles', 'NEW.crop_id = 2'],
    ['api_idempotency_records', "NEW.operation_key = 'crops.select'"],
]);
