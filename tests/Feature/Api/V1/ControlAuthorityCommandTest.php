<?php

use App\Contracts\MqttV1Publisher;
use App\Exceptions\ApiV1Exception;
use App\Repositories\Core\ControlAuthorityRepository;
use App\Repositories\Core\ControlRepository;
use App\Repositories\Core\LocalCommandRegistrationRepository;
use App\Repositories\Core\MqttOutboxRepository;
use App\Repositories\Core\SyncCommandFeedRepository;
use App\Services\MqttV1\MqttIntentOutbox;
use App\Services\MqttV1\MqttOutboxWorker;
use App\Support\MqttV1\MqttContractException;
use App\Support\MqttV1\MqttEnvelope;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\ControlAuthorityTestDatabase;

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-10-24T12:00:01.123Z');
    config(['hydrobox.core_connection' => 'sqlite', 'hydrobox.core_site_key' => 'university-lab',
        'hydrobox.core_device_key' => 'edge_main', 'hydrobox_mqtt_v1.device_key' => 'edge_main',
        'hydrobox_mqtt_v1.enabled' => false]);
    ControlAuthorityTestDatabase::install();
    Schema::table('actuators', fn (Blueprint $table) => $table->boolean('is_active')->default(true));
    Schema::table('sync_outbox', function (Blueprint $table) {
        $table->string('event_type');
        $table->string('aggregate_type');
        $table->string('aggregate_key');
        $table->string('source_key');
        $table->unsignedSmallInteger('payload_version');
        $table->text('payload');
        $table->dateTime('occurred_at');
        $table->string('status_key');
        $table->unsignedInteger('attempt_count');
        $table->dateTime('next_attempt_at');
        $table->dateTime('last_attempt_at')->nullable();
        $table->dateTime('synced_at')->nullable();
        $table->string('last_error')->nullable();
        $table->dateTime('created_at');
        $table->dateTime('updated_at')->nullable();
    });
    $fixtures = json_decode(file_get_contents(base_path('docs/sync/control-authority/v1/golden_authority.json')), true, flags: JSON_THROW_ON_ERROR);
    $this->changes = array_map(fn (array $case) => [...$case['change'], 'site_key' => 'university-lab'], $fixtures['valid']);
    $this->authority = app(ControlAuthorityRepository::class);
    $this->commands = app(ControlRepository::class);
    $this->intent = ['command_uuid' => (string) Str::uuid(), 'actuator_key' => 'fan',
        'command_key' => 'set_state', 'target_state' => 1, 'expires_at' => '2026-10-24T12:01:00.000Z'];
});

afterEach(fn () => CarbonImmutable::setTestNow());

function commandAuthorityInitialize($test): void
{
    $test->authority->register($test->changes[0]);
}

function commandAuthorityIntervene($test): void
{
    $fact = json_decode(file_get_contents(base_path('docs/sync/local-command/v1/golden_registrations.json')), true, flags: JSON_THROW_ON_ERROR)['valid'][0]['registration'];
    $fact['command_uuid'] = $test->changes[1]['command_uuid'];
    app(LocalCommandRegistrationRepository::class)->register('university-lab', 'edge_main', $fact);
    $test->authority->register($test->changes[1]);
}

function commandAuthorityAssertFailure(callable $operation, string $code): void
{
    try {
        $operation();
        test()->fail('Expected an explicit failure.');
    } catch (ApiV1Exception $error) {
        expect($error->errorCode)->toBe($code);
    }
}

it('creates intent desired state and original precondition atomically regardless of MQTT without v1 dispatch', function (bool $mqtt) {
    config(['hydrobox_mqtt_v1.enabled' => $mqtt]);
    commandAuthorityInitialize($this);
    $result = $this->commands->createAuthorityCommand($this->intent);
    expect($result['status_key'])->toBe('pending')->and($result['sent_at'])->toBeNull()
        ->and($result['acknowledged_at'])->toBeNull()->and($result['physical_evidence']['reported_state'])->toBeNull()
        ->and(DB::table('command_authority_preconditions')->first())->toMatchObject([
            'actuator_id' => 3, 'site_key' => 'university-lab', 'device_key' => 'edge_main',
            'change_uuid' => $this->changes[0]['change_uuid'],
        ])->and(DB::table('actuator_states')->where('actuator_id', 3)->value('desired_state'))->toBe(1)
        ->and(DB::table('sync_outbox')->count())->toBe(0);
})->with([false, true]);

it('retries after local intervention expiry and clock expiry without rebasing or rewriting desired state', function () {
    commandAuthorityInitialize($this);
    $original = $this->commands->createAuthorityCommand($this->intent);
    $snapshot = DB::table('command_authority_preconditions')->first();
    commandAuthorityIntervene($this);
    DB::table('actuator_states')->where('actuator_id', 3)->update(['desired_state' => 0]);
    expect($this->commands->createAuthorityCommand($this->intent)['requested_at'])->toBe($original['requested_at']);
    $return = [...$this->changes[3], 'previous_change_uuid' => $this->changes[1]['change_uuid']];
    $this->authority->register($return);
    CarbonImmutable::setTestNow('2026-10-25T12:00:00Z');
    expect($this->commands->createAuthorityCommand($this->intent))->toBe($original)
        ->and(DB::table('command_authority_preconditions')->first())->toEqual($snapshot)
        ->and(DB::table('actuator_states')->where('actuator_id', 3)->value('desired_state'))->toBe(0)
        ->and(DB::table('actuator_commands')->where('origin_key', 'central')->where('actuator_id', 3)->count())->toBe(1);
});

it('never upgrades a v1 UUID or adopts a historical local UUID', function (bool $local) {
    commandAuthorityInitialize($this);
    if ($local) {
        commandAuthorityIntervene($this);
        $this->intent['command_uuid'] = $this->changes[1]['command_uuid'];
        $this->intent['expires_at'] = DB::table('actuator_commands')->where('command_uuid', $this->intent['command_uuid'])->value('expires_at');
    } else {
        $this->commands->createCommand($this->intent);
    }
    commandAuthorityAssertFailure(fn () => $this->commands->createAuthorityCommand($this->intent), 'request.idempotency_conflict');
    expect(DB::table('command_authority_preconditions')->count())->toBe(0);
})->with([false, true]);

it('retains existing v1 writer behavior even when an automatic head is present', function () {
    commandAuthorityInitialize($this);
    config(['hydrobox_mqtt_v1.enabled' => true]);
    $this->commands->createCommand($this->intent);
    expect(DB::table('command_authority_preconditions')->count())->toBe(0)
        ->and(json_decode(DB::table('sync_outbox')->value('payload'), true)['schema'])->toBe('hydrobox.command-request.v1');
});

it('rolls back a new intent desired state and snapshot when authority is absent local or from another scope', function (string $kind) {
    if ($kind !== 'missing') {
        commandAuthorityInitialize($this);
    }
    if ($kind === 'local') {
        commandAuthorityIntervene($this);
    } elseif ($kind === 'site') {
        config(['hydrobox.core_site_key' => 'another-site']);
    } elseif ($kind === 'device') {
        config(['hydrobox.core_device_key' => 'another_edge']);
    }
    $commands = DB::table('actuator_commands')->count();
    $states = DB::table('actuator_states')->get()->toArray();
    commandAuthorityAssertFailure(fn () => $this->commands->createAuthorityCommand($this->intent), 'sync.authority_conflict');
    expect(DB::table('actuator_commands')->count())->toBe($commands)
        ->and(DB::table('actuator_states')->get()->toArray())->toEqual($states)
        ->and(DB::table('command_authority_preconditions')->count())->toBe(0)
        ->and(DB::table('sync_outbox')->count())->toBe(0);
})->with(['missing', 'local', 'site', 'device']);

it('rejects an idempotent UUID from another scope or with modified physical intent without adopting a head', function (string $kind) {
    commandAuthorityInitialize($this);
    $this->commands->createAuthorityCommand($this->intent);
    if ($kind === 'site') {
        config(['hydrobox.core_site_key' => 'another-site']);
    } elseif ($kind === 'device') {
        config(['hydrobox.core_device_key' => 'another_edge']);
    } else {
        $this->intent['target_state'] = 0;
    }
    commandAuthorityAssertFailure(fn () => $this->commands->createAuthorityCommand($this->intent), 'request.idempotency_conflict');
    expect(DB::table('command_authority_preconditions')->value('change_uuid'))->toBe($this->changes[0]['change_uuid']);
})->with(['site', 'device', 'intent']);

it('rejects invalid deployment identity before creating an intent', function (mixed $site, mixed $device) {
    config(['hydrobox.core_site_key' => $site, 'hydrobox.core_device_key' => $device]);
    commandAuthorityAssertFailure(fn () => $this->commands->createAuthorityCommand($this->intent), 'sync.config_invalid');
    expect(DB::table('command_authority_preconditions')->count())->toBe(0);
})->with([[null, 'edge_main'], ['university-lab', null], ['BAD', 'edge_main'], ['university-lab', 'x'], [[], 'edge_main']]);

it('rejects unsupported or caller-controlled authority intents', function (array $changes) {
    commandAuthorityInitialize($this);
    $this->intent = [...$this->intent, ...$changes];
    commandAuthorityAssertFailure(fn () => $this->commands->createAuthorityCommand($this->intent), 'request.validation_failed');
    expect(DB::table('command_authority_preconditions')->count())->toBe(0);
})->with([
    [['command_key' => 'run_for', 'duration_ms' => 1000]], [['actuator_key' => 'flora_grow_pump']],
    [['target_state' => true]], [['target_state' => '1']], [['target_state' => 2]],
    [['authority_change_uuid' => null]], [['command_uuid' => 'not-a-uuid']],
]);

it('rolls back original intent and snapshot if persistence fails', function (string $table) {
    commandAuthorityInitialize($this);
    $operation = $table === 'actuator_states' ? 'UPDATE' : 'INSERT';
    DB::unprepared("CREATE TRIGGER synthetic_persistence_failure BEFORE $operation ON $table BEGIN SELECT RAISE(ABORT, 'synthetic failure'); END");
    expect(fn () => $this->commands->createAuthorityCommand($this->intent))->toThrow(QueryException::class);
    expect(DB::table('actuator_commands')->where('command_uuid', $this->intent['command_uuid'])->exists())->toBeFalse()
        ->and(DB::table('command_authority_preconditions')->count())->toBe(0)
        ->and(DB::table('actuator_states')->where('actuator_id', 3)->value('desired_state'))->toBe(0);
})->with(['actuator_states', 'command_authority_preconditions']);

it('rejects inactive actuators and expired new intents without snapshots or desired changes', function (bool $inactive) {
    commandAuthorityInitialize($this);
    if ($inactive) {
        DB::table('actuators')->where('actuator_id', 3)->update(['is_active' => false]);
    } else {
        $this->intent['expires_at'] = '2026-10-24T12:00:00.000Z';
    }
    commandAuthorityAssertFailure(fn () => $this->commands->createAuthorityCommand($this->intent), 'request.validation_failed');
    expect(DB::table('actuator_commands')->where('command_uuid', $this->intent['command_uuid'])->exists())->toBeFalse()
        ->and(DB::table('command_authority_preconditions')->count())->toBe(0)
        ->and(DB::table('actuator_states')->where('actuator_id', 3)->value('desired_state'))->toBe(0);
})->with([false, true]);

it('filters versioned rows before the v1 feed limit and never downgrades them', function () {
    commandAuthorityInitialize($this);
    $this->commands->createAuthorityCommand($this->intent);
    CarbonImmutable::setTestNow('2026-10-24T12:00:02.123Z');
    $v1 = [...$this->intent, 'command_uuid' => (string) Str::uuid()];
    $this->commands->createCommand($v1);
    $feed = app(SyncCommandFeedRepository::class)->page('university-lab', 'edge_main', 1, null);
    expect(array_column($feed['items'], 'message_id'))->toBe([$v1['command_uuid']])
        ->and($feed['items'][0]['schema'])->toBe('hydrobox.command-request.v1');
});

it('blocks appending a versioned command through the v1 outbox', function () {
    commandAuthorityInitialize($this);
    $this->commands->createAuthorityCommand($this->intent);
    config(['hydrobox_mqtt_v1.enabled' => true]);
    expect(fn () => app(MqttIntentOutbox::class)->appendCommand(DB::connection('sqlite'), $this->intent, CarbonImmutable::now('UTC')))
        ->toThrow(MqttContractException::class);
    expect(DB::table('sync_outbox')->count())->toBe(0);
});

it('rejects an injected v1 outbox payload for a versioned intent before any publication', function () {
    commandAuthorityInitialize($this);
    $this->commands->createAuthorityCommand($this->intent);
    $now = CarbonImmutable::now('UTC');
    $at = $now->format('Y-m-d H:i:s.u');
    $envelope = MqttEnvelope::command([...$this->intent, 'requested_at' => $now], 'university-lab', 'edge_main');
    DB::table('sync_outbox')->insert([
        'event_uuid' => $this->intent['command_uuid'], 'event_type' => 'mqtt.command.requested',
        'aggregate_type' => 'actuator_command', 'aggregate_key' => $this->intent['command_uuid'],
        'source_key' => 'web', 'payload_version' => 1, 'payload' => MqttEnvelope::encode($envelope),
        'occurred_at' => $at, 'status_key' => 'pending', 'attempt_count' => 0, 'next_attempt_at' => $at, 'created_at' => $at,
    ]);
    $publisher = Mockery::mock(MqttV1Publisher::class);
    $publisher->shouldNotReceive('publish');
    config(['hydrobox_mqtt_v1.enabled' => true]);
    $summary = (new MqttOutboxWorker(app(MqttOutboxRepository::class), $publisher))->run($now);
    expect($summary['rejected'])->toBe(1)->and($summary['accepted'])->toBe(0)
        ->and(DB::table('sync_outbox')->value('last_error'))->toBe('mqtt.payload_conflict')
        ->and(DB::table('command_authority_preconditions')->value('change_uuid'))->toBe($this->changes[0]['change_uuid']);
});
