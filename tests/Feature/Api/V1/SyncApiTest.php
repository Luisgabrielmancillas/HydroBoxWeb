<?php

use App\Models\EdgePrincipal;
use App\Support\SyncV1\SyncBatch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config()->set('hydrobox.core_connection', 'sqlite');
    config()->set('hydrobox.core_device_key', 'edge_main');
    CarbonImmutable::setTestNow('2026-09-09T09:00:00Z');

    Schema::create('crops', function (Blueprint $table) {
        $table->increments('crop_id');
        $table->string('crop_key')->unique();
    });
    Schema::create('crop_cycles', function (Blueprint $table) {
        $table->increments('crop_cycle_id');
        $table->uuid('cycle_uuid')->unique();
        $table->unsignedInteger('crop_id');
        $table->dateTime('started_at')->nullable();
        $table->dateTime('ended_at')->nullable();
    });
    Schema::create('sensors', function (Blueprint $table) {
        $table->increments('sensor_id');
        $table->string('sensor_key')->unique();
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
    });
    Schema::create('measurement_values', function (Blueprint $table) {
        $table->unsignedInteger('measurement_batch_id');
        $table->unsignedInteger('sensor_id');
        $table->decimal('value', 12, 4);
        $table->primary(['measurement_batch_id', 'sensor_id']);
    });
    Schema::create('actuators', function (Blueprint $table) {
        $table->increments('actuator_id');
        $table->string('actuator_key')->unique();
    });
    Schema::create('smart_rules', function (Blueprint $table) {
        $table->increments('smart_rule_id');
        $table->uuid('rule_uuid')->unique();
        $table->unsignedInteger('version');
        $table->unsignedInteger('sensor_id');
        $table->string('direction_key');
        $table->decimal('threshold_value', 12, 4);
        $table->decimal('hysteresis', 12, 4);
        $table->unsignedSmallInteger('debounce_seconds');
        $table->unsignedInteger('cooldown_seconds');
        $table->unsignedSmallInteger('freshness_seconds');
        $table->unsignedTinyInteger('priority');
        $table->unsignedInteger('actuator_id');
        $table->string('actuator_type');
        $table->unsignedTinyInteger('active_state');
        $table->unsignedTinyInteger('inactive_state');
        $table->boolean('is_enabled');
        $table->dateTime('deleted_at')->nullable();
    });
    Schema::create('actuator_states', function (Blueprint $table) {
        $table->unsignedInteger('actuator_id')->primary();
        $table->unsignedTinyInteger('desired_state')->default(0);
        $table->unsignedTinyInteger('reported_state')->nullable();
        $table->string('availability_key')->default('unknown');
        $table->dateTime('desired_changed_at')->nullable();
        $table->dateTime('reported_at')->nullable();
        $table->dateTime('last_seen_at')->nullable();
    });
    Schema::create('actuator_commands', function (Blueprint $table) {
        $table->string('origin_key')->default('central');
        $table->increments('actuator_command_id');
        $table->uuid('command_uuid')->unique();
        $table->unsignedInteger('actuator_id');
        $table->string('command_key');
        $table->unsignedTinyInteger('target_state')->nullable();
        $table->unsignedInteger('duration_ms')->nullable();
        $table->string('status_key')->default('pending');
        $table->dateTime('requested_at');
        $table->dateTime('sent_at')->nullable();
        $table->dateTime('acknowledged_at')->nullable();
        $table->dateTime('failed_at')->nullable();
        $table->dateTime('expires_at')->nullable();
        $table->string('error_message')->nullable();
    });
    Schema::create('nutrients', function (Blueprint $table) {
        $table->increments('nutrient_id');
        $table->string('nutrient_key')->unique();
        $table->unsignedInteger('dosing_actuator_id');
    });
    Schema::create('nutrient_applications', function (Blueprint $table) {
        $table->increments('nutrient_application_id');
        $table->uuid('application_uuid')->unique();
        $table->unsignedInteger('nutrient_id');
        $table->unsignedInteger('actuator_id');
        $table->unsignedInteger('crop_cycle_id')->nullable();
        $table->unsignedInteger('requested_by_user_id')->nullable();
        $table->decimal('amount_ml', 10, 3);
        $table->string('evidence_basis')->nullable();
        $table->dateTime('applied_at');
        $table->dateTime('recorded_at');
        $table->string('notes')->nullable();
    });
    Schema::create('dosing_requests', function (Blueprint $table) {
        $table->increments('dosing_request_id');
        $table->uuid('request_uuid')->unique();
        $table->unsignedInteger('nutrient_id');
        $table->unsignedInteger('actuator_id');
        $table->unsignedInteger('requested_by_user_id')->nullable();
        $table->decimal('amount_ml', 10, 3);
        $table->string('status_key')->default('pending');
        $table->uuid('command_uuid')->nullable()->unique();
        $table->unsignedInteger('actuator_command_id')->nullable();
        $table->unsignedInteger('nutrient_application_id')->nullable()->unique();
        $table->dateTime('requested_at');
        $table->dateTime('expires_at');
        $table->dateTime('correlated_at')->nullable();
        $table->dateTime('completed_at')->nullable();
        $table->dateTime('failed_at')->nullable();
        $table->string('error_message')->nullable();
        $table->dateTime('updated_at')->nullable();
    });
    Schema::create('sync_ingest_batches', function (Blueprint $table) {
        $table->increments('sync_ingest_batch_id');
        $table->uuid('batch_uuid')->unique();
        $table->string('site_key');
        $table->string('device_key');
        $table->unsignedSmallInteger('payload_version');
        $table->unsignedSmallInteger('event_count');
        $table->string('request_hash', 64);
        $table->dateTime('received_at');
    });
    Schema::create('sync_ingest_events', function (Blueprint $table) {
        $table->increments('sync_ingest_event_id');
        $table->unsignedInteger('sync_ingest_batch_id');
        $table->uuid('event_uuid')->unique();
        $table->string('site_key');
        $table->string('device_key');
        $table->unsignedBigInteger('source_sequence');
        $table->string('event_type');
        $table->unsignedSmallInteger('payload_version');
        $table->dateTime('occurred_at');
        $table->string('aggregate_type');
        $table->string('aggregate_key');
        $table->uuid('correlation_uuid')->nullable();
        $table->uuid('causation_uuid')->nullable();
        $table->text('event_payload');
        $table->string('event_hash', 64);
        $table->dateTime('received_at');
        $table->unique(['site_key', 'device_key', 'source_sequence']);
    });
    Schema::create('sync_event_receipts', function (Blueprint $table) {
        $table->increments('sync_event_receipt_id');
        $table->unsignedInteger('sync_ingest_batch_id');
        $table->unsignedInteger('sync_ingest_event_id')->nullable()->unique();
        $table->uuid('event_uuid')->unique();
        $table->string('site_key');
        $table->string('device_key');
        $table->string('event_hash', 64);
        $table->string('status_key');
        $table->string('error_code')->nullable();
        $table->dateTime('received_at');
    });

    DB::table('crops')->insert(['crop_id' => 1, 'crop_key' => 'lettuce']);
    DB::table('crop_cycles')->insert([
        'crop_cycle_id' => 1,
        'cycle_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        'crop_id' => 1,
        'started_at' => '2026-09-01 00:00:00.000000',
        'ended_at' => null,
    ]);
    DB::table('sensors')->insert([
        ['sensor_id' => 1, 'sensor_key' => 'water_level'],
        ['sensor_id' => 2, 'sensor_key' => 'ph'],
        ['sensor_id' => 3, 'sensor_key' => 'air_temperature'],
    ]);
    DB::table('actuators')->insert([
        ['actuator_id' => 1, 'actuator_key' => 'water_pump'],
        ['actuator_id' => 2, 'actuator_key' => 'flora_grow_pump'],
        ['actuator_id' => 3, 'actuator_key' => 'fan'],
    ]);
    DB::table('actuator_states')->insert([
        ['actuator_id' => 1, 'desired_state' => 0],
        ['actuator_id' => 2, 'desired_state' => 0],
    ]);
    DB::table('nutrients')->insert([
        'nutrient_id' => 1,
        'nutrient_key' => 'flora_grow',
        'dosing_actuator_id' => 2,
    ]);
    DB::table('actuator_commands')->insert([
        [
            'actuator_command_id' => 1,
            'command_uuid' => '33333333-3333-4333-8333-333333333333',
            'actuator_id' => 1,
            'command_key' => 'set_state',
            'target_state' => 1,
            'status_key' => 'pending',
            'requested_at' => '2026-09-09 07:59:00.000000',
            'expires_at' => '2026-09-09 09:30:00.000000',
        ],
        [
            'actuator_command_id' => 2,
            'command_uuid' => '66666666-6666-4666-8666-666666666666',
            'actuator_id' => 1,
            'command_key' => 'set_state',
            'target_state' => 0,
            'status_key' => 'pending',
            'requested_at' => '2026-09-09 07:59:00.000000',
            'expires_at' => '2026-09-09 08:00:03.000000',
        ],
    ]);
    DB::table('dosing_requests')->insert([
        'dosing_request_id' => 1,
        'request_uuid' => '44444444-4444-4444-8444-444444444444',
        'nutrient_id' => 1,
        'actuator_id' => 2,
        'amount_ml' => 12.500,
        'status_key' => 'pending',
        'requested_at' => '2026-09-09 07:59:00.000000',
        'expires_at' => '2026-09-09 09:30:00.000000',
    ]);
    DB::table('smart_rules')->insert([
        [
            'smart_rule_id' => 1,
            'rule_uuid' => '11111111-1111-4111-8111-111111111111',
            'version' => 2,
            'sensor_id' => 3,
            'direction_key' => 'above',
            'threshold_value' => 30.0000,
            'hysteresis' => 2.0000,
            'debounce_seconds' => 5,
            'cooldown_seconds' => 60,
            'freshness_seconds' => 30,
            'priority' => 80,
            'actuator_id' => 3,
            'actuator_type' => 'fan',
            'active_state' => 1,
            'inactive_state' => 0,
            'is_enabled' => true,
            'deleted_at' => null,
        ],
        [
            'smart_rule_id' => 2,
            'rule_uuid' => '22222222-2222-4222-8222-222222222222',
            'version' => 1,
            'sensor_id' => 3,
            'direction_key' => 'below',
            'threshold_value' => 18.0000,
            'hysteresis' => 1.0000,
            'debounce_seconds' => 10,
            'cooldown_seconds' => 120,
            'freshness_seconds' => 60,
            'priority' => 70,
            'actuator_id' => 3,
            'actuator_type' => 'fan',
            'active_state' => 0,
            'inactive_state' => 1,
            'is_enabled' => true,
            'deleted_at' => null,
        ],
        [
            'smart_rule_id' => 3,
            'rule_uuid' => '55555555-5555-4555-8555-555555555555',
            'version' => 1,
            'sensor_id' => 3,
            'direction_key' => 'above',
            'threshold_value' => 40.0000,
            'hysteresis' => 1.0000,
            'debounce_seconds' => 0,
            'cooldown_seconds' => 0,
            'freshness_seconds' => 30,
            'priority' => 1,
            'actuator_id' => 3,
            'actuator_type' => 'fan',
            'active_state' => 1,
            'inactive_state' => 0,
            'is_enabled' => false,
            'deleted_at' => null,
        ],
    ]);
});

afterEach(function () {
    CarbonImmutable::setTestNow();
});

function authorizeSyncEdge(
    string $siteKey = 'university-lab',
    string $deviceKey = 'edge_main',
    array $abilities = ['sync:write'],
): EdgePrincipal {
    $principal = EdgePrincipal::create([
        'principal_uuid' => (string) Str::uuid(),
        'site_key' => $siteKey,
        'device_key' => $deviceKey,
        'name' => 'Sync Edge test',
        'is_active' => true,
    ]);
    Sanctum::actingAs($principal, $abilities);

    return $principal;
}

function syncGoldenBatch(): array
{
    $fixtures = json_decode(
        file_get_contents(base_path('docs/sync/v1/golden_batches.json')),
        true,
        flags: JSON_THROW_ON_ERROR,
    );
    $batch = $fixtures['valid'][0]['batch'];
    $batch['events'][7]['payload']['command_uuid'] = '77777777-7777-4777-8777-777777777777';

    return syncReidentifyBatch($batch);
}

function syncReidentifyBatch(array $batch): array
{
    $batch['batch_uuid'] = SyncBatch::batchUuidFor(
        $batch['device_key'],
        array_column($batch['events'], 'event_uuid'),
    );

    return $batch;
}

function postSyncBatch($test, array $batch)
{
    return $test->postJson(
        '/api/v1/sites/university-lab/sync/events',
        $batch,
        ['Idempotency-Key' => $batch['batch_uuid']],
    );
}

it('atomically ingests all sync event types and preserves physical evidence', function () {
    authorizeSyncEdge();
    $batch = syncGoldenBatch();

    postSyncBatch($this, $batch)
        ->assertStatus(202)
        ->assertJsonCount(9, 'data')
        ->assertJsonPath('data.0.status', 'accepted')
        ->assertJsonPath('data.8.status', 'accepted');

    expect(DB::table('sync_ingest_batches')->count())->toBe(1)
        ->and(DB::table('sync_ingest_events')->count())->toBe(9)
        ->and(DB::table('sync_event_receipts')->where('status_key', 'accepted')->count())->toBe(9)
        ->and(DB::table('measurement_values')->count())->toBe(1)
        ->and((float) DB::table('measurement_values')->value('value'))->toBe(0.0)
        ->and(DB::table('actuator_commands')->where('actuator_command_id', 1)->value('status_key'))->toBe('acknowledged')
        ->and(DB::table('actuator_commands')->where('actuator_command_id', 2)->value('status_key'))->toBe('expired')
        ->and((int) DB::table('actuator_states')->where('actuator_id', 1)->value('desired_state'))->toBe(0)
        ->and((int) DB::table('actuator_states')->where('actuator_id', 1)->value('reported_state'))->toBe(1)
        ->and(DB::table('nutrient_applications')->count())->toBe(1)
        ->and(DB::table('dosing_requests')->value('status_key'))->toBe('completed')
        ->and(DB::table('dosing_requests')->value('command_uuid'))->toBe('77777777-7777-4777-8777-777777777777')
        ->and(DB::table('actuator_commands')->count())->toBe(2);
});

it('returns duplicate receipts without reprojecting an identical batch', function () {
    authorizeSyncEdge();
    $batch = syncGoldenBatch();

    postSyncBatch($this, $batch)->assertStatus(202);
    postSyncBatch($this, $batch)
        ->assertStatus(202)
        ->assertJsonPath('data.0.status', 'duplicate')
        ->assertJsonPath('data.8.status', 'duplicate');

    expect(DB::table('sync_ingest_batches')->count())->toBe(1)
        ->and(DB::table('sync_ingest_events')->count())->toBe(9)
        ->and(DB::table('measurement_batches')->count())->toBe(1)
        ->and(DB::table('nutrient_applications')->count())->toBe(1);
});

it('returns durable partial receipts for sequence and payload failures', function () {
    authorizeSyncEdge();
    $golden = syncGoldenBatch();
    $batch = [
        'batch_uuid' => '',
        'payload_version' => 1,
        'device_key' => 'edge_main',
        'events' => [$golden['events'][0], $golden['events'][1], $golden['events'][8]],
    ];
    $batch['events'][1]['source_sequence'] = 1;
    $batch['events'][2]['event_type'] = 'device.unknown';
    $batch = syncReidentifyBatch($batch);

    postSyncBatch($this, $batch)
        ->assertStatus(202)
        ->assertJsonPath('data.0.status', 'accepted')
        ->assertJsonPath('data.1.status', 'rejected')
        ->assertJsonPath('data.1.error.code', 'sync.sequence_conflict')
        ->assertJsonPath('data.2.status', 'rejected')
        ->assertJsonPath('data.2.error.code', 'sync.unsupported_event');

    expect(DB::table('sync_ingest_events')->count())->toBe(1)
        ->and(DB::table('sync_event_receipts')->count())->toBe(3)
        ->and(DB::table('sync_event_receipts')->where('status_key', 'rejected')->count())->toBe(2);
});

it('persists a window-exceeded receipt without projecting stale evidence', function () {
    authorizeSyncEdge();
    $event = syncGoldenBatch()['events'][0];
    $event['occurred_at'] = '2026-07-01T08:00:00.000Z';
    $batch = syncReidentifyBatch([
        'batch_uuid' => '',
        'payload_version' => 1,
        'device_key' => 'edge_main',
        'events' => [$event],
    ]);

    postSyncBatch($this, $batch)
        ->assertStatus(202)
        ->assertJsonPath('data.0.status', 'rejected')
        ->assertJsonPath('data.0.error.code', 'sync.window_exceeded');

    expect(DB::table('sync_ingest_events')->count())->toBe(0)
        ->and(DB::table('measurement_batches')->count())->toBe(0)
        ->and(DB::table('sync_event_receipts')->value('status_key'))->toBe('rejected');
});

it('derives event payload conflicts without replacing the immutable receipt', function () {
    authorizeSyncEdge();
    $golden = syncGoldenBatch();
    $first = syncReidentifyBatch([
        'batch_uuid' => '',
        'payload_version' => 1,
        'device_key' => 'edge_main',
        'events' => [$golden['events'][8]],
    ]);
    postSyncBatch($this, $first)->assertStatus(202)->assertJsonPath('data.0.status', 'accepted');

    $conflict = $golden['events'][8];
    $conflict['payload']['status'] = 'degraded_remote';
    $secondEvent = $golden['events'][0];
    $secondEvent['source_sequence'] = 10;
    $second = syncReidentifyBatch([
        'batch_uuid' => '',
        'payload_version' => 1,
        'device_key' => 'edge_main',
        'events' => [$conflict, $secondEvent],
    ]);

    postSyncBatch($this, $second)
        ->assertStatus(202)
        ->assertJsonPath('data.0.status', 'rejected')
        ->assertJsonPath('data.0.error.code', 'sync.event_payload_conflict')
        ->assertJsonPath('data.1.status', 'accepted');

    expect(DB::table('sync_event_receipts')->where('event_uuid', $conflict['event_uuid'])->value('status_key'))->toBe('accepted')
        ->and(DB::table('sync_ingest_events')->count())->toBe(2);
});

it('does not regress terminal commands or overwrite newer reported state', function () {
    authorizeSyncEdge();
    $golden = syncGoldenBatch();
    $completed = $golden['events'][3];
    $newState = $golden['events'][5];
    $batch = syncReidentifyBatch([
        'batch_uuid' => '',
        'payload_version' => 1,
        'device_key' => 'edge_main',
        'events' => [$completed, $newState],
    ]);
    postSyncBatch($this, $batch)->assertStatus(202);

    $failed = $golden['events'][4];
    $failed['event_uuid'] = '88888888-8888-4888-8888-888888888888';
    $failed['aggregate_key'] = '33333333-3333-4333-8333-333333333333';
    $failed['correlation_uuid'] = '33333333-3333-4333-8333-333333333333';
    $failed['payload']['command_uuid'] = '33333333-3333-4333-8333-333333333333';
    $failed['source_sequence'] = 7;
    $oldState = $newState;
    $oldState['event_uuid'] = '99999999-9999-4999-8999-999999999999';
    $oldState['source_sequence'] = 8;
    $oldState['occurred_at'] = '2026-09-09T08:00:04.000Z';
    $batch = syncReidentifyBatch([
        'batch_uuid' => '',
        'payload_version' => 1,
        'device_key' => 'edge_main',
        'events' => [$failed, $oldState],
    ]);
    postSyncBatch($this, $batch)->assertStatus(202)->assertJsonPath('data.1.status', 'accepted');

    expect(DB::table('actuator_commands')->where('actuator_command_id', 1)->value('status_key'))->toBe('acknowledged')
        ->and((int) DB::table('actuator_states')->where('actuator_id', 1)->value('reported_state'))->toBe(1)
        ->and(DB::table('actuator_states')->where('actuator_id', 1)->value('reported_at'))->toBe('2026-09-09 08:00:05.000000');
});

it('keeps an unknown-command rejection terminal after the command appears and the batch is retried', function () {
    authorizeSyncEdge();
    $commandUuid = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
    $event = syncGoldenBatch()['events'][3];
    $event['aggregate_key'] = $commandUuid;
    $event['correlation_uuid'] = $commandUuid;
    $event['payload']['command_uuid'] = $commandUuid;
    $batch = syncReidentifyBatch([
        'batch_uuid' => '',
        'payload_version' => 1,
        'device_key' => 'edge_main',
        'events' => [$event],
    ]);

    postSyncBatch($this, $batch)
        ->assertStatus(202)
        ->assertJsonPath('data.0.status', 'rejected')
        ->assertJsonPath('data.0.error.code', 'sync.event_payload_conflict');
    expect(DB::table('actuator_commands')->where('command_uuid', $commandUuid)->exists())->toBeFalse();

    // A late registration cannot repair an immutable rejection or replay the result.
    DB::table('actuator_commands')->insert([
        'command_uuid' => $commandUuid,
        'actuator_id' => 1,
        'command_key' => 'set_state',
        'target_state' => 1,
        'status_key' => 'pending',
        'requested_at' => '2026-09-09 07:59:00.000000',
        'expires_at' => '2026-09-09 09:30:00.000000',
    ]);
    postSyncBatch($this, $batch)
        ->assertStatus(202)
        ->assertJsonPath('data.0.status', 'rejected')
        ->assertJsonPath('data.0.error.code', 'sync.event_payload_conflict');

    expect(DB::table('sync_ingest_events')->count())->toBe(0)
        ->and(DB::table('sync_event_receipts')->count())->toBe(1)
        ->and(DB::table('sync_event_receipts')->value('status_key'))->toBe('rejected')
        ->and(DB::table('actuator_commands')->where('command_uuid', $commandUuid)->value('status_key'))->toBe('pending');
});

it('enforces sync scope, device identity and batch idempotency identity', function () {
    $batch = syncGoldenBatch();
    authorizeSyncEdge(abilities: ['telemetry:write']);
    postSyncBatch($this, $batch)->assertForbidden();

    DB::table('api_edge_principals')->delete();
    authorizeSyncEdge(deviceKey: 'edge_other');
    postSyncBatch($this, $batch)
        ->assertForbidden()
        ->assertJsonPath('code', 'sync.identity_mismatch');

    DB::table('api_edge_principals')->delete();
    authorizeSyncEdge();
    $this->postJson(
        '/api/v1/sites/university-lab/sync/events',
        $batch,
        ['Idempotency-Key' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'],
    )->assertConflict()->assertJsonPath('code', 'request.idempotency_conflict');
});

it('serves command and dosing catch-up in one stable cursor feed without mutating state', function () {
    authorizeSyncEdge(abilities: ['sync:read']);

    $first = $this->getJson('/api/v1/sites/university-lab/sync/commands?limit=1')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.schema', 'hydrobox.command-request.v1')
        ->assertJsonPath('data.0.device_key', 'edge_main')
        ->assertJsonPath('data.0.payload.command_uuid', '33333333-3333-4333-8333-333333333333')
        ->assertJsonPath('meta.has_more', true);

    $cursor = $first->json('meta.next_cursor');
    expect($cursor)->toBeString()->not->toBeEmpty();

    $second = $this->getJson('/api/v1/sites/university-lab/sync/commands?limit=1&cursor='.urlencode($cursor))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.schema', 'hydrobox.dosing-request.v1')
        ->assertJsonPath('data.0.payload.request_uuid', '44444444-4444-4444-8444-444444444444')
        ->assertJsonPath('data.0.payload.amount_ml', '12.500')
        ->assertJsonPath('meta.has_more', false);

    $terminalCursor = $second->json('meta.next_cursor');
    expect($terminalCursor)->toBeString()->not->toBe($cursor);
    $this->getJson('/api/v1/sites/university-lab/sync/commands?cursor='.urlencode($terminalCursor))
        ->assertOk()
        ->assertJsonCount(0, 'data')
        ->assertJsonPath('meta.next_cursor', $terminalCursor);

    expect(DB::table('actuator_commands')->where('actuator_command_id', 1)->value('status_key'))->toBe('pending')
        ->and(DB::table('actuator_commands')->where('actuator_command_id', 1)->value('sent_at'))->toBeNull()
        ->and(DB::table('dosing_requests')->value('status_key'))->toBe('pending');
});

it('never dispatches local history even while pending or sent and unexpired', function (string $status) {
    authorizeSyncEdge(abilities: ['sync:read']);
    DB::table('actuator_commands')->where('actuator_command_id', 1)->update([
        'origin_key' => 'edge_local', 'status_key' => $status,
    ]);
    $before = DB::table('actuator_commands')->get()->toArray();
    $this->getJson('/api/v1/sites/university-lab/sync/commands?limit=1')
        ->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.schema', 'hydrobox.dosing-request.v1')
        ->assertJsonPath('meta.has_more', false);
    expect(DB::table('actuator_commands')->get()->toArray())->toEqual($before);
})->with(['pending', 'sent']);

it('excludes expired and terminal intents from catch-up', function () {
    authorizeSyncEdge(abilities: ['sync:read']);
    DB::table('actuator_commands')->where('actuator_command_id', 1)->update(['status_key' => 'acknowledged']);
    DB::table('dosing_requests')->update(['status_key' => 'completed']);

    $this->getJson('/api/v1/sites/university-lab/sync/commands')
        ->assertOk()
        ->assertJsonCount(0, 'data')
        ->assertJsonPath('meta.has_more', false)
        ->assertJsonPath('meta.next_cursor', null);
});

it('binds catch-up cursors and access to the configured Edge device', function () {
    authorizeSyncEdge(abilities: ['sync:read']);
    $cursor = $this->getJson('/api/v1/sites/university-lab/sync/commands?limit=1')
        ->assertOk()
        ->json('meta.next_cursor');

    DB::table('api_edge_principals')->delete();
    config()->set('hydrobox.core_device_key', 'edge_other');
    authorizeSyncEdge(deviceKey: 'edge_other', abilities: ['sync:read']);
    $this->getJson('/api/v1/sites/university-lab/sync/commands?cursor='.urlencode($cursor))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'request.validation_failed');

    config()->set('hydrobox.core_device_key', null);
    $this->getJson('/api/v1/sites/university-lab/sync/commands')
        ->assertStatus(503)
        ->assertJsonPath('code', 'service.unavailable');

    config()->set('hydrobox.core_device_key', 'INVALID DEVICE');
    $this->getJson('/api/v1/sites/university-lab/sync/commands')
        ->assertStatus(503)
        ->assertJsonPath('code', 'service.unavailable');
});

it('requires the sync read scope for catch-up', function () {
    authorizeSyncEdge(abilities: ['sync:write']);

    $this->getJson('/api/v1/sites/university-lab/sync/commands')->assertForbidden();
});

it('serves a bounded immutable Smart Rule snapshot with revision and ETag', function () {
    authorizeSyncEdge(abilities: ['sync:read']);

    $first = $this->getJson('/api/v1/sites/university-lab/sync/smart-rules?limit=1')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.rule_uuid', '11111111-1111-4111-8111-111111111111')
        ->assertJsonPath('data.0.version', 2)
        ->assertJsonPath('data.0.sensor_key', 'air_temperature')
        ->assertJsonPath('data.0.direction', 'above')
        ->assertJsonPath('data.0.actuator_key', 'fan')
        ->assertJsonPath('data.0.actuator_type', 'fan')
        ->assertJsonPath('data.0.is_enabled', true)
        ->assertJsonPath('meta.has_more', true);
    $revision = $first->json('meta.revision');
    $etag = $first->headers->get('ETag');
    expect($revision)->toMatch('/^[0-9a-f]{64}$/')
        ->and($etag)->toBe('"'.$revision.'"');

    $cursor = $first->json('meta.next_cursor');
    $this->getJson('/api/v1/sites/university-lab/sync/smart-rules?limit=1&cursor='.urlencode($cursor))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.rule_uuid', '22222222-2222-4222-8222-222222222222')
        ->assertJsonPath('meta.has_more', false)
        ->assertJsonPath('meta.next_cursor', null)
        ->assertJsonPath('meta.revision', $revision);

    $this->withHeader('If-None-Match', $etag)
        ->get('/api/v1/sites/university-lab/sync/smart-rules')
        ->assertStatus(304)
        ->assertHeader('ETag', $etag);

    expect(DB::table('smart_rules')->count())->toBe(3);
});

it('rejects a Smart Rule cursor after the authoritative snapshot changes', function () {
    authorizeSyncEdge(abilities: ['sync:read']);
    $cursor = $this->getJson('/api/v1/sites/university-lab/sync/smart-rules?limit=1')
        ->assertOk()
        ->json('meta.next_cursor');
    DB::table('smart_rules')->where('smart_rule_id', 2)->update(['version' => 2]);

    $this->getJson('/api/v1/sites/university-lab/sync/smart-rules?cursor='.urlencode($cursor))
        ->assertConflict()
        ->assertJsonPath('code', 'sync.snapshot_changed');
});

it('protects the Smart Rule feed with Edge scope and configured device binding', function () {
    authorizeSyncEdge(abilities: ['sync:write']);
    $this->getJson('/api/v1/sites/university-lab/sync/smart-rules')->assertForbidden();

    DB::table('api_edge_principals')->delete();
    config()->set('hydrobox.core_device_key', 'edge_other');
    authorizeSyncEdge(deviceKey: 'edge_other', abilities: ['sync:read']);
    $this->getJson('/api/v1/sites/university-lab/sync/smart-rules')->assertOk();

    config()->set('hydrobox.core_device_key', null);
    $this->getJson('/api/v1/sites/university-lab/sync/smart-rules')
        ->assertStatus(503)
        ->assertJsonPath('code', 'service.unavailable');
});
