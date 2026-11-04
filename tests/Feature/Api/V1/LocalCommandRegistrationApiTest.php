<?php

use App\Models\EdgePrincipal;
use App\Models\User;
use App\Support\SyncV1\LocalCommandRegistration;
use App\Support\SyncV1\SyncBatch;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Support\LocalCommandRegistrationTestDatabase;

const LOCAL_REGISTRATION_URL = '/api/v1/sites/university-lab/sync/local-commands';

beforeEach(function () {
    config(['hydrobox.core_connection' => 'sqlite', 'hydrobox.core_device_key' => 'edge_main',
        'hydrobox.core_site_key' => 'university-lab', 'hydrobox_mqtt_v1.enabled' => true]);
    CarbonImmutable::setTestNow('2026-10-24T12:00:01.123Z');
    LocalCommandRegistrationTestDatabase::install();
});

afterEach(fn () => CarbonImmutable::setTestNow());

function localRegistrationIntent(): array
{
    return json_decode(file_get_contents(__DIR__.'/../../../../docs/sync/local-command/v1/golden_registrations.json'),
        true, flags: JSON_THROW_ON_ERROR)['valid'][0]['registration'];
}

function localRegistrationEdge(array $abilities = ['sync:write'], string $site = 'university-lab', string $device = 'edge_main'): EdgePrincipal
{
    $principal = EdgePrincipal::create([
        'principal_uuid' => (string) Str::uuid(), 'site_key' => $site, 'device_key' => $device,
        'name' => 'Synthetic local registration test', 'is_active' => true,
    ]);
    Sanctum::actingAs($principal, $abilities);

    return $principal;
}

function postLocalRegistration($test, ?array $intent = null)
{
    $intent ??= localRegistrationIntent();

    return $test->postJson(LOCAL_REGISTRATION_URL, $intent, ['Idempotency-Key' => $intent['command_uuid']]);
}

it('rejects unknown registration schemas without modifying operational records', function () {
    localRegistrationEdge();
    $intent = json_decode(file_get_contents(__DIR__.'/../../../../docs/sync/local-command/v2/golden_registrations.json'),
        true, flags: JSON_THROW_ON_ERROR)['valid'][0]['registration'];
    $intent['schema'] = 'hydrobox.local-command-registration.v3';
    $before = [];
    foreach (['actuator_states', 'actuator_commands', 'local_command_registrations', 'sync_outbox'] as $table) {
        $before[$table] = DB::table($table)->get()->toArray();
    }
    postLocalRegistration($this, $intent)->assertUnprocessable()->assertJsonPath('code', 'sync.local_command_invalid');
    foreach ($before as $table => $rows) {
        expect(DB::table($table)->get()->toArray())->toEqual($rows);
    }
});

it('binds only the registration route to the existing Edge authorization and device boundary', function () {
    $route = collect(Route::getRoutes()->getRoutes())->first(fn ($route) => $route->uri() === 'api/v1/sites/{site_key}/sync/local-commands');
    expect($route->methods())->toBe(['POST'])
        ->and($route->gatherMiddleware())->toContain('auth:sanctum', 'api.v1.core-site',
            'throttle:api-edge', 'api.v1.edge:sync:write', 'api.v1.core-device');
});

it('atomically stores the original intent and receipt without control side effects', function () {
    localRegistrationEdge();
    $intent = localRegistrationIntent();
    $before = DB::table('actuator_states')->get()->toArray();
    $receipt = postLocalRegistration($this, $intent)->assertCreated()->json('data');
    LocalCommandRegistration::validateReceipt($receipt, $intent);
    expect($receipt['status'])->toBe('registered')
        ->and($receipt['registered_at'])->toBe('2026-10-24T12:00:01.123Z');
    $command = DB::table('actuator_commands')->where('command_uuid', $intent['command_uuid'])->first();
    expect($command->origin_key)->toBe('edge_local')->and($command->status_key)->toBe('pending')
        ->and($command->requested_by_user_id)->toBeNull()->and($command->sent_at)->toBeNull()
        ->and($command->acknowledged_at)->toBeNull()->and($command->duration_ms)->toBeNull()
        ->and($command->requested_at)->toBe('2026-10-24 12:00:00.000000')
        ->and($command->expires_at)->toBe('2026-10-24 12:00:05.000000')
        ->and(DB::table('local_command_registrations')->value('intent_payload'))->toBe(SyncBatch::canonicalJson($intent))
        ->and(DB::table('actuator_states')->get()->toArray())->toEqual($before)
        ->and(DB::table('sync_outbox')->count())->toBe(0);
    Sanctum::actingAs(EdgePrincipal::first(), ['sync:read']);
    $this->getJson('/api/v1/sites/university-lab/sync/commands')->assertOk()->assertJsonCount(0, 'data');
});

it('returns the original receipt after response loss even beyond thirty days or changed physical status', function () {
    localRegistrationEdge();
    $intent = localRegistrationIntent();
    $first = postLocalRegistration($this, $intent)->assertCreated()->json('data');
    DB::table('actuator_commands')->where('command_uuid', $intent['command_uuid'])->update(['status_key' => 'acknowledged']);
    $before = DB::table('actuator_commands')->get()->toArray();
    CarbonImmutable::setTestNow('2026-12-01T12:00:00Z');
    $second = postLocalRegistration($this, array_reverse($intent, true))->assertOk()->json('data');
    expect($second)->toBe([...$first, 'status' => 'duplicate'])
        ->and(DB::table('local_command_registrations')->count())->toBe(1)
        ->and(DB::table('actuator_commands')->get()->toArray())->toEqual($before)
        ->and(DB::table('sync_outbox')->count())->toBe(0);
});

it('does not widen the first-registration window or retime stale evidence', function (int $milliseconds, int $status) {
    localRegistrationEdge();
    $intent = localRegistrationIntent();
    $intent['admitted_at'] = CarbonImmutable::now('UTC')->subDays(30)->addMilliseconds($milliseconds)->format('Y-m-d\TH:i:s.v\Z');
    postLocalRegistration($this, $intent)->assertStatus($status);
    expect(DB::table('local_command_registrations')->count())->toBe($status === 201 ? 1 : 0);
})->with(['outside' => [-1, 422], 'boundary' => [0, 201], 'inside' => [1, 201]]);

it('rejects a different original actor or physical intent without overwriting history', function (string $field) {
    localRegistrationEdge();
    $intent = localRegistrationIntent();
    postLocalRegistration($this, $intent)->assertCreated();
    $before = DB::table('local_command_registrations')->first();
    if ($field === 'actor') {
        $intent['actor']['generation'] = '55555555-5555-4555-8555-555555555555';
    } else {
        $intent['target_state'] = 0;
    }
    postLocalRegistration($this, $intent)->assertConflict()->assertJsonPath('code', 'request.idempotency_conflict');
    expect(DB::table('local_command_registrations')->first())->toEqual($before);
})->with(['actor', 'target']);

it('rejects central and unreceipted local uuid collisions even with matching physical fields', function (string $origin) {
    localRegistrationEdge();
    $intent = localRegistrationIntent();
    DB::table('actuator_commands')->insert([
        'command_uuid' => $intent['command_uuid'], 'actuator_id' => 3, 'origin_key' => $origin,
        'command_key' => 'set_state', 'target_state' => 1, 'status_key' => 'pending',
        'requested_at' => '2026-10-24 12:00:00.000000', 'expires_at' => '2026-10-24 12:00:05.000000',
    ]);
    $before = DB::table('actuator_commands')->get()->toArray();
    postLocalRegistration($this, $intent)->assertConflict();
    expect(DB::table('actuator_commands')->get()->toArray())->toEqual($before)
        ->and(DB::table('local_command_registrations')->count())->toBe(0);
})->with(['central', 'edge_local']);

it('rolls back the historical command if its receipt cannot commit and sanitizes the failure', function () {
    localRegistrationEdge();
    DB::unprepared("CREATE TRIGGER synthetic_receipt_failure BEFORE INSERT ON local_command_registrations BEGIN SELECT RAISE(ABORT, 'synthetic-private-db-failure'); END");
    $response = postLocalRegistration($this)->assertStatus(503)->assertJsonPath('code', 'service.unavailable');
    expect($response->getContent())->not->toContain('synthetic-private-db-failure', 'SQL', 'principal_uuid')
        ->and(DB::table('actuator_commands')->where('command_uuid', localRegistrationIntent()['command_uuid'])->exists())->toBeFalse()
        ->and(DB::table('local_command_registrations')->count())->toBe(0)
        ->and(DB::table('sync_outbox')->count())->toBe(0);
});

it('never uses a human token as Edge authority even with sync scope', function () {
    Sanctum::actingAs(User::factory()->create(['role' => 'admin']), ['sync:write']);
    postLocalRegistration($this)->assertForbidden();
    expect(DB::table('local_command_registrations')->count())->toBe(0);
});

it('requires authentication and the Edge sync write scope', function () {
    postLocalRegistration($this)->assertUnauthorized();
    localRegistrationEdge(['sync:read']);
    postLocalRegistration($this)->assertForbidden();
});

it('enforces configured site device and current principal status before duplicate lookup', function (string $failure, int $status) {
    $principal = localRegistrationEdge();
    postLocalRegistration($this)->assertCreated();
    match ($failure) {
        'inactive' => $principal->is_active = false,
        'site' => $principal->site_key = 'other-site',
        'device' => $principal->device_key = 'other_edge',
        'unconfigured' => config(['hydrobox.core_device_key' => null]),
    };
    Sanctum::actingAs($principal, ['sync:write']);
    postLocalRegistration($this)->assertStatus($status);
    expect(DB::table('local_command_registrations')->count())->toBe(1);
})->with(['inactive' => ['inactive', 404], 'site' => ['site', 404],
    'device' => ['device', 404], 'missing config' => ['unconfigured', 503]]);

it('binds duplicate identity to the original site and device independently of the body hash', function (string $field) {
    localRegistrationEdge();
    postLocalRegistration($this)->assertCreated();
    // Simulate a different correctly authorized Core binding, not a grant from
    // the original device. Receipt ownership still cannot be taken over.
    if ($field === 'site') {
        config(['hydrobox.core_site_key' => 'other-site']);
        localRegistrationEdge(site: 'other-site');
        $intent = localRegistrationIntent();
        $this->postJson('/api/v1/sites/other-site/sync/local-commands', $intent,
            ['Idempotency-Key' => $intent['command_uuid']])->assertConflict();
    } else {
        config(['hydrobox.core_device_key' => 'other_edge']);
        localRegistrationEdge(device: 'other_edge');
        $intent = localRegistrationIntent();
        $intent['device_key'] = 'other_edge';
        postLocalRegistration($this, $intent)->assertConflict();
    }
    expect(DB::table('local_command_registrations')->count())->toBe(1);
})->with(['site', 'device']);

it('rejects malformed mismatched and noncanonical idempotency keys', function (?string $key, int $status) {
    localRegistrationEdge();
    $this->postJson(LOCAL_REGISTRATION_URL, localRegistrationIntent(), $key === null ? [] : ['Idempotency-Key' => $key])
        ->assertStatus($status);
    expect(DB::table('local_command_registrations')->count())->toBe(0);
})->with(['missing' => [null, 422], 'invalid' => ['bad', 422],
    'uppercase' => ['AAAAAAAA-AAAA-4AAA-8AAA-AAAAAAAAAAAA', 422],
    'different' => ['bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb', 409]]);

it('runs every negative shared mutation through the real route without writing a command', function () {
    localRegistrationEdge();
    $fixtures = json_decode(file_get_contents(__DIR__.'/../../../../docs/sync/local-command/v1/golden_registrations.json'), true, flags: JSON_THROW_ON_ERROR);
    foreach ($fixtures['invalid'] as $case) {
        $intent = $fixtures['valid'][$case['source']]['registration'];
        if ($case['delete'] ?? false) {
            Arr::forget($intent, $case['path']);
        } else {
            data_set($intent, $case['path'], $case['value']);
        }
        $expected = $case['name'] === 'device_mismatch' ? 403 : 422;
        // postJson's encoder would turn the required negative 1.0 wire token
        // into 1. Preserve it so this tests the actual input contract.
        $response = $this->call('POST', LOCAL_REGISTRATION_URL, [], [], [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
                'HTTP_IDEMPOTENCY_KEY' => $fixtures['valid'][0]['registration']['command_uuid']],
            json_encode($intent, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
        $this->assertSame($expected, $response->status(), $case['name']);
    }
    expect(DB::table('local_command_registrations')->count())->toBe(0)
        ->and(DB::table('actuator_commands')->count())->toBe(2);
});

it('bounds raw input and rejects malformed json without reflection or persistence', function (string $body, int $status) {
    localRegistrationEdge();
    $this->call('POST', LOCAL_REGISTRATION_URL, [], [], [],
        ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_IDEMPOTENCY_KEY' => localRegistrationIntent()['command_uuid']], $body)->assertStatus($status);
    expect(DB::table('local_command_registrations')->count())->toBe(0);
})->with(['oversize' => [str_repeat(' ', 4097), 413], 'invalid' => ['{', 422],
    'scalar' => ['1', 422], 'list' => ['[]', 422], 'null' => ['null', 422]]);

it('does not invent actuator catalog rows and rejects expiration overflow without db leakage', function () {
    localRegistrationEdge();
    $intent = localRegistrationIntent();
    $intent['actuator_key'] = 'led_lamp';
    postLocalRegistration($this, $intent)->assertUnprocessable();
    $intent = localRegistrationIntent();
    $intent['admitted_at'] = '9999-12-31T23:59:59.999Z';
    postLocalRegistration($this, $intent)->assertUnprocessable();
    expect(DB::table('local_command_registrations')->count())->toBe(0);
});

it('records a rule actor without recreating or enabling a central rule', function () {
    localRegistrationEdge();
    $fixtures = json_decode(file_get_contents(__DIR__.'/../../../../docs/sync/local-command/v1/golden_registrations.json'), true, flags: JSON_THROW_ON_ERROR);
    $intent = $fixtures['valid'][1]['registration'];
    $intent['admitted_at'] = '2026-10-24T12:00:00.000Z';
    $receipt = postLocalRegistration($this, $intent)->assertCreated()->json('data');
    LocalCommandRegistration::validateReceipt($receipt, $intent);
    $stored = json_decode(DB::table('local_command_registrations')->value('intent_payload'), true, flags: JSON_THROW_ON_ERROR);
    expect($stored['actor'])->toEqual($intent['actor'])
        ->and(DB::table('sync_outbox')->count())->toBe(0);
});

it('reauthenticates a real Edge bearer before returning an existing receipt', function () {
    $principal = EdgePrincipal::create([
        'principal_uuid' => (string) Str::uuid(), 'site_key' => 'university-lab',
        'device_key' => 'edge_main', 'name' => 'Synthetic bearer', 'is_active' => true,
    ]);
    $token = $principal->createToken('synthetic-test-only', ['sync:write'])->plainTextToken;
    $this->withHeader('Authorization', 'Bearer '.$token);
    $this->app['auth']->forgetGuards();
    postLocalRegistration($this)->assertCreated();
    $principal->tokens()->delete();
    $this->app['auth']->forgetGuards();
    postLocalRegistration($this)->assertUnauthorized();
    expect(DB::table('local_command_registrations')->count())->toBe(1);
});

it('fails closed on an unmigrated Core without exposing SQL or manufacturing a receipt', function () {
    localRegistrationEdge();
    Schema::drop('local_command_registrations');
    $response = postLocalRegistration($this)->assertStatus(503);
    expect($response->getContent())->not->toContain('SQLSTATE', 'select ', 'intent_payload')
        ->and(DB::table('actuator_commands')->count())->toBe(2);
});

it('sanitizes database connection failures without treating them as registration success', function () {
    localRegistrationEdge();
    $manager = DB::getFacadeRoot();
    try {
        DB::shouldReceive('connection')->with('sqlite')->once()
            ->andThrow(new PDOException('synthetic private connection diagnostic'));
        $response = postLocalRegistration($this)->assertStatus(503)->assertJsonPath('code', 'service.unavailable');
        expect($response->getContent())->not->toContain('synthetic private', 'PDOException');
    } finally {
        DB::swap($manager);
    }
    expect(DB::table('local_command_registrations')->count())->toBe(0);
});

it('accepts separate physical evidence only after registration and never dispatches the historical command', function () {
    localRegistrationEdge();
    $intent = localRegistrationIntent();
    $receipt = postLocalRegistration($this, $intent)->assertCreated()->json('data');
    $event = [
        'event_uuid' => '99999999-9999-4999-8999-999999999991', 'event_type' => 'command.completed',
        'payload_version' => 1, 'source_key' => 'edge_main', 'source_sequence' => 1,
        'occurred_at' => '2026-10-24T12:00:00.500Z', 'aggregate_type' => 'command',
        'aggregate_key' => $intent['command_uuid'], 'correlation_uuid' => $intent['command_uuid'],
        'causation_uuid' => null, 'payload' => [
            'command_uuid' => $intent['command_uuid'], ...$intent['physical_session'],
            'uptime_ms' => 500, 'basis' => 'output_applied',
        ],
    ];
    $batch = ['batch_uuid' => SyncBatch::batchUuidFor('edge_main', [$event['event_uuid']]),
        'payload_version' => 1, 'device_key' => 'edge_main', 'events' => [$event]];
    $this->postJson('/api/v1/sites/university-lab/sync/events', $batch,
        ['Idempotency-Key' => $batch['batch_uuid']])->assertAccepted()->assertJsonPath('data.0.status', 'accepted');
    expect(DB::table('actuator_commands')->where('command_uuid', $intent['command_uuid'])->value('status_key'))->toBe('acknowledged')
        ->and(DB::table('actuator_states')->where('actuator_id', 3)->value('reported_state'))->toBeNull()
        ->and(DB::table('actuator_states')->where('actuator_id', 3)->value('desired_state'))->toBe(0)
        ->and(DB::table('sync_outbox')->count())->toBe(0);
    expect(postLocalRegistration($this, $intent)->assertOk()->json('data'))->toBe([...$receipt, 'status' => 'duplicate']);
});
