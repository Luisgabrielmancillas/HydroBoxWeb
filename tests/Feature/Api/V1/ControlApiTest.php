<?php

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-09-06T12:00:00Z');
    config()->set('hydrobox.core_connection', 'sqlite');

    Schema::create('actuators', function (Blueprint $table) {
        $table->increments('actuator_id');
        $table->string('actuator_key')->unique();
        $table->string('actuator_type');
        $table->boolean('is_active')->default(true);
    });
    Schema::create('actuator_states', function (Blueprint $table) {
        $table->unsignedInteger('actuator_id')->primary();
        $table->boolean('desired_state')->default(false);
        $table->boolean('reported_state')->nullable();
        $table->dateTime('desired_changed_at')->nullable();
    });
    Schema::create('actuator_commands', function (Blueprint $table) {
        $table->increments('actuator_command_id');
        $table->uuid('command_uuid')->unique();
        $table->unsignedInteger('actuator_id');
        $table->unsignedInteger('requested_by_user_id')->nullable();
        $table->string('command_key');
        $table->boolean('target_state')->nullable();
        $table->unsignedBigInteger('duration_ms')->nullable();
        $table->string('status_key');
        $table->dateTime('requested_at');
        $table->dateTime('sent_at')->nullable();
        $table->dateTime('acknowledged_at')->nullable();
        $table->dateTime('failed_at')->nullable();
        $table->dateTime('expires_at');
        $table->string('error_message', 500)->nullable();
    });
    Schema::create('nutrients', function (Blueprint $table) {
        $table->increments('nutrient_id');
        $table->string('nutrient_key')->unique();
        $table->unsignedInteger('dosing_actuator_id');
        $table->boolean('is_active')->default(true);
    });
    Schema::create('nutrient_applications', function (Blueprint $table) {
        $table->increments('nutrient_application_id');
        $table->uuid('application_uuid')->unique();
        $table->unsignedInteger('nutrient_id');
        $table->unsignedInteger('actuator_id');
        $table->decimal('amount_ml', 10, 3);
        $table->string('evidence_basis')->nullable();
        $table->dateTime('applied_at');
    });
    Schema::create('dosing_requests', function (Blueprint $table) {
        $table->increments('dosing_request_id');
        $table->uuid('request_uuid')->unique();
        $table->unsignedInteger('nutrient_id');
        $table->unsignedInteger('actuator_id');
        $table->unsignedInteger('requested_by_user_id')->nullable();
        $table->decimal('amount_ml', 10, 3);
        $table->string('status_key');
        $table->unsignedInteger('actuator_command_id')->nullable();
        $table->unsignedInteger('nutrient_application_id')->nullable();
        $table->dateTime('requested_at');
        $table->dateTime('expires_at');
        $table->dateTime('correlated_at')->nullable();
        $table->dateTime('completed_at')->nullable();
        $table->dateTime('failed_at')->nullable();
        $table->string('error_message', 500)->nullable();
        $table->dateTime('created_at');
        $table->dateTime('updated_at')->nullable();
    });

    DB::table('actuators')->insert([
        ['actuator_id' => 1, 'actuator_key' => 'fan', 'actuator_type' => 'fan', 'is_active' => true],
        ['actuator_id' => 2, 'actuator_key' => 'flora_grow_pump', 'actuator_type' => 'dosing_pump', 'is_active' => true],
    ]);
    DB::table('actuator_states')->insert([
        ['actuator_id' => 1, 'desired_state' => false, 'reported_state' => null],
        ['actuator_id' => 2, 'desired_state' => false, 'reported_state' => null],
    ]);
    DB::table('nutrients')->insert([
        'nutrient_id' => 1,
        'nutrient_key' => 'flora_grow',
        'dosing_actuator_id' => 2,
        'is_active' => true,
    ]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function authorizeControlApi(array $abilities, string $role = 'admin'): User
{
    $user = User::factory()->create(['role' => $role]);
    DB::table('api_site_memberships')->insert(['user_id' => $user->id, 'site_key' => 'university-lab', 'is_active' => true]);
    Sanctum::actingAs($user, $abilities);

    return $user;
}

it('records a command as pending without fabricating physical evidence', function () {
    authorizeControlApi(['command:write', 'command:read']);
    $payload = [
        'command_uuid' => '11111111-1111-4111-8111-111111111111',
        'actuator_key' => 'fan',
        'command_key' => 'set_state',
        'target_state' => 1,
        'expires_at' => '2026-09-06T12:05:00Z',
    ];
    $headers = ['Idempotency-Key' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'];

    $first = $this->postJson('/api/v1/sites/university-lab/commands', $payload, $headers)
        ->assertStatus(202)
        ->assertJsonPath('data.status_key', 'pending')
        ->assertJsonPath('data.physical_evidence.accepted_at', null)
        ->assertJsonPath('data.physical_evidence.completed_at', null)
        ->assertJsonPath('data.physical_evidence.reported_state', null);
    $second = $this->postJson('/api/v1/sites/university-lab/commands', $payload, $headers)->assertStatus(202);

    expect($second->json())->toBe($first->json())
        ->and(DB::table('actuator_commands')->count())->toBe(1)
        ->and((int) DB::table('actuator_states')->where('actuator_id', 1)->value('desired_state'))->toBe(1);
});

it('persists a dosing intent without duration command or nutrient application', function () {
    authorizeControlApi(['dosing:write', 'dosing:read']);
    $payload = [
        'request_uuid' => '22222222-2222-4222-8222-222222222222',
        'nutrient_key' => 'flora_grow',
        'amount_ml' => 12.5,
        'expires_at' => '2026-09-06T12:05:00Z',
    ];

    $this->postJson('/api/v1/sites/university-lab/dosing-requests', $payload, [
        'Idempotency-Key' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
    ])->assertStatus(202)
        ->assertJsonPath('data.request_uuid', $payload['request_uuid'])
        ->assertJsonPath('data.status_key', 'pending')
        ->assertJsonPath('data.command_uuid', null)
        ->assertJsonPath('data.application_uuid', null);

    $this->getJson('/api/v1/sites/university-lab/dosing-requests/'.$payload['request_uuid'])
        ->assertOk()->assertJsonPath('data.amount_ml', 12.5);
    expect(DB::table('dosing_requests')->count())->toBe(1)
        ->and(DB::table('actuator_commands')->count())->toBe(0)
        ->and(DB::table('nutrient_applications')->count())->toBe(0);
});

it('rejects expired intents unknown keys and conflicting domain uuids', function () {
    authorizeControlApi(['command:write', 'dosing:write']);
    $headers = ['Idempotency-Key' => 'cccccccc-cccc-4ccc-8ccc-cccccccccccc'];
    $base = [
        'command_uuid' => '33333333-3333-4333-8333-333333333333',
        'actuator_key' => 'fan', 'command_key' => 'run_for', 'duration_ms' => 500,
        'expires_at' => '2026-09-06T12:05:00Z',
    ];
    $this->postJson('/api/v1/sites/university-lab/commands', $base, $headers)->assertStatus(202);
    $this->postJson('/api/v1/sites/university-lab/commands', [...$base, 'duration_ms' => 600], [
        'Idempotency-Key' => 'dddddddd-dddd-4ddd-8ddd-dddddddddddd',
    ])->assertConflict()->assertJsonPath('code', 'request.idempotency_conflict');
    $this->postJson('/api/v1/sites/university-lab/dosing-requests', [
        'request_uuid' => '44444444-4444-4444-8444-444444444444',
        'nutrient_key' => 'unknown', 'amount_ml' => 1,
        'expires_at' => '2026-09-06T11:00:00Z',
    ], ['Idempotency-Key' => 'eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee'])
        ->assertUnprocessable();
});

it('lists only confirmed nutrient applications and preserves evidence quality', function () {
    authorizeControlApi(['dosing:read'], 'usuario');
    DB::table('nutrient_applications')->insert([
        'application_uuid' => '55555555-5555-4555-8555-555555555555',
        'nutrient_id' => 1, 'actuator_id' => 2, 'amount_ml' => 3.25,
        'evidence_basis' => 'feedback_verified', 'applied_at' => '2026-09-06 11:00:00.000000',
    ]);

    $this->getJson('/api/v1/sites/university-lab/nutrient-applications')
        ->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.evidence_basis', 'feedback_verified');
});

it('requires administrator role and write scope for physical intents', function (string $role, array $abilities, string $path, array $payload) {
    authorizeControlApi($abilities, $role);

    $this->postJson($path, $payload, [
        'Idempotency-Key' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
    ])->assertForbidden()->assertJsonPath('code', 'authorization.scope_denied');
})->with([
    'operator command' => ['usuario', ['command:write'], '/api/v1/sites/university-lab/commands', [
        'command_uuid' => 'aaaaaaaa-1111-4111-8111-111111111111',
        'actuator_key' => 'fan', 'command_key' => 'set_state', 'target_state' => 1,
        'expires_at' => '2026-09-06T12:05:00Z',
    ]],
    'admin without dosing scope' => ['admin', ['dosing:read'], '/api/v1/sites/university-lab/dosing-requests', [
        'request_uuid' => 'bbbbbbbb-2222-4222-8222-222222222222',
        'nutrient_key' => 'flora_grow', 'amount_ml' => 1,
        'expires_at' => '2026-09-06T12:05:00Z',
    ]],
]);
