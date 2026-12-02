<?php

use App\Exceptions\ApiV1Exception;
use App\Models\User;
use App\Repositories\Core\ControlRepository;
use App\Services\MqttV1\MqttIntentOutbox;
use App\Support\MqttV1\MqttContractException;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-09-06T12:00:00Z');
    config()->set('hydrobox.core_connection', 'sqlite');
    config()->set('hydrobox.core_site_key', 'university-lab');
    config()->set('hydrobox_mqtt_v1.enabled', true);
    config()->set('hydrobox_mqtt_v1.device_key', 'edge-main');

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
        $table->string('origin_key')->default('central');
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
        $table->uuid('command_uuid')->nullable();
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
    Schema::create('sync_outbox', function (Blueprint $table) {
        $table->increments('sync_outbox_id');
        $table->uuid('event_uuid')->unique();
        $table->string('event_type');
        $table->string('aggregate_type');
        $table->string('aggregate_key');
        $table->string('source_key');
        $table->unsignedSmallInteger('payload_version')->default(1);
        $table->text('payload');
        $table->dateTime('occurred_at');
        $table->string('status_key')->default('pending');
        $table->unsignedInteger('attempt_count')->default(0);
        $table->dateTime('next_attempt_at');
        $table->dateTime('last_attempt_at')->nullable();
        $table->dateTime('synced_at')->nullable();
        $table->string('last_error', 1000)->nullable();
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

it('does not adopt a local uuid as a central request or append it to mqtt', function () {
    $payload = [
        'command_uuid' => 'f0000000-0000-4000-8000-000000000001',
        'actuator_key' => 'fan', 'command_key' => 'set_state',
        'target_state' => 1, 'expires_at' => '2026-09-06T12:01:00.000000Z',
    ];
    DB::table('actuator_commands')->insert([
        'command_uuid' => $payload['command_uuid'], 'actuator_id' => DB::table('actuators')->where('actuator_key', 'fan')->value('actuator_id'),
        'origin_key' => 'edge_local', 'command_key' => 'set_state', 'target_state' => 1,
        'status_key' => 'pending', 'requested_at' => '2026-09-06 12:00:00.000000',
        'expires_at' => '2026-09-06 12:01:00.000000',
    ]);
    $before = DB::table('actuator_states')->get()->toArray();
    try {
        app(ControlRepository::class)->createCommand($payload);
        $this->fail('A central request must not adopt local history.');
    } catch (ApiV1Exception $exception) {
        expect($exception->status)->toBe(409);
    }
    expect(fn () => app(MqttIntentOutbox::class)->appendCommand(
        DB::connection(), $payload, CarbonImmutable::now('UTC'),
    ))->toThrow(MqttContractException::class);
    expect(DB::table('sync_outbox')->count())->toBe(0)
        ->and(DB::table('actuator_states')->get()->toArray())->toEqual($before)
        ->and(DB::table('actuator_commands')->value('status_key'))->toBe('pending')
        ->and(app(ControlRepository::class)->findCommand($payload['command_uuid'])['status_key'])->toBe('pending')
        ->and(app(ControlRepository::class)->commandPage(10, null)['items'])->toHaveCount(1);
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
        ->and(DB::table('sync_outbox')->count())->toBe(1)
        ->and(DB::table('sync_outbox')->value('event_type'))->toBe('mqtt.command.requested')
        ->and((int) DB::table('actuator_states')->where('actuator_id', 1)->value('desired_state'))->toBe(1);

    $envelope = json_decode(DB::table('sync_outbox')->value('payload'), true, 512, JSON_THROW_ON_ERROR);
    expect($envelope['message_id'])->toBe($payload['command_uuid'])
        ->and($envelope['device_key'])->toBe('edge-main')
        ->and($envelope['payload']['actuator_key'])->toBe('fan');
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
        ->and(DB::table('nutrient_applications')->count())->toBe(0)
        ->and(DB::table('sync_outbox')->count())->toBe(1)
        ->and(DB::table('sync_outbox')->value('event_type'))->toBe('mqtt.dosing.requested');

    $envelope = json_decode(DB::table('sync_outbox')->value('payload'), true, 512, JSON_THROW_ON_ERROR);
    expect($envelope['message_id'])->toBe($payload['request_uuid'])
        ->and($envelope['payload']['actuator_key'])->toBe('flora_grow_pump')
        ->and($envelope['payload']['amount_ml'])->toBe('12.500');
});

it('rolls back command and dosing intents when their required outbox insert fails', function () {
    Schema::drop('sync_outbox');
    $repository = app(ControlRepository::class);

    expect(fn () => $repository->createCommand([
        'command_uuid' => '99999999-1111-4111-8111-111111111111',
        'actuator_key' => 'fan',
        'command_key' => 'set_state',
        'target_state' => 1,
        'expires_at' => '2026-09-06T12:05:00Z',
    ]))->toThrow(QueryException::class)
        ->and(DB::table('actuator_commands')->count())->toBe(0)
        ->and((int) DB::table('actuator_states')->where('actuator_id', 1)->value('desired_state'))->toBe(0);

    expect(fn () => $repository->createDosingRequest([
        'request_uuid' => '99999999-2222-4222-8222-222222222222',
        'nutrient_key' => 'flora_grow',
        'amount_ml' => 1.25,
        'expires_at' => '2026-09-06T12:05:00Z',
    ]))->toThrow(QueryException::class)
        ->and(DB::table('dosing_requests')->count())->toBe(0);
});

it('keeps transport opt in and fails closed when an enabled target is incomplete', function () {
    $repository = app(ControlRepository::class);
    $payload = [
        'command_uuid' => '99999999-3333-4333-8333-333333333333',
        'actuator_key' => 'fan',
        'command_key' => 'set_state',
        'target_state' => 1,
        'expires_at' => '2026-09-06T12:05:00Z',
    ];

    config()->set('hydrobox_mqtt_v1.enabled', false);
    $repository->createCommand($payload);
    expect(DB::table('actuator_commands')->count())->toBe(1)
        ->and(DB::table('sync_outbox')->count())->toBe(0);

    DB::table('actuator_commands')->delete();
    DB::table('actuator_states')->where('actuator_id', 1)->update([
        'desired_state' => false,
        'desired_changed_at' => null,
    ]);
    config()->set('hydrobox_mqtt_v1.enabled', true);
    config()->set('hydrobox_mqtt_v1.device_key', null);

    try {
        $repository->createCommand($payload);
        test()->fail('Incomplete enabled MQTT v1 configuration was accepted.');
    } catch (MqttContractException $exception) {
        expect($exception->errorCode)->toBe('mqtt.config_invalid');
    }
    expect(DB::table('actuator_commands')->count())->toBe(0)
        ->and(DB::table('sync_outbox')->count())->toBe(0)
        ->and((int) DB::table('actuator_states')->where('actuator_id', 1)->value('desired_state'))->toBe(0);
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
