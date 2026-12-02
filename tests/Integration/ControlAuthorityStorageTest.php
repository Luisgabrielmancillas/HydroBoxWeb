<?php

use App\Exceptions\ApiV1Exception;
use App\Repositories\Core\ControlAuthorityRepository;
use App\Repositories\Core\ControlRepository;
use App\Repositories\Core\LocalCommandRegistrationRepository;
use App\Repositories\Core\SyncCommandFeedRepository;
use App\Repositories\Core\SyncIngestRepository;
use App\Support\MqttV1\MqttEnvelope;
use App\Support\SyncV1\ControlAuthority;
use App\Support\SyncV1\SyncBatch;
use App\Support\SyncV1\SyncContractException;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Support\LocalCommandMariaDbFixture;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->db = LocalCommandMariaDbFixture::connect((int) getenv('HYDROBOX_LOCAL_COMMAND_TEST_PORT'),
        (string) getenv('HYDROBOX_LOCAL_COMMAND_TEST_MARKER'));
    $fixtures = json_decode(file_get_contents(base_path('docs/sync/control-authority/v1/golden_authority.json')), true, flags: JSON_THROW_ON_ERROR);
    $this->changes = [];
    $site = 'authority_'.bin2hex(random_bytes(8));
    foreach ($fixtures['valid'] as $i => $fixture) {
        $change = $fixture['change'];
        $change['site_key'] = $site;
        $change['change_uuid'] = (string) Str::uuid();
        $change['previous_change_uuid'] = $i === 0 ? null : $this->changes[$i - 1]['change_uuid'];
        $change['command_uuid'] = $change['command_uuid'] === null ? null : (string) Str::uuid();
        $this->changes[] = $change;
    }
    $this->store = app(ControlAuthorityRepository::class);
});

afterEach(function () {
    CarbonImmutable::setTestNow();
    DB::disconnect('local_registration_test');
});

function authorityFact($test, int $index = 1, array $overrides = []): array
{
    $intent = json_decode(file_get_contents(base_path('docs/sync/local-command/v1/golden_registrations.json')), true, flags: JSON_THROW_ON_ERROR)['valid'][0]['registration'];
    $intent['command_uuid'] = $test->changes[$index]['command_uuid'];
    $intent = array_replace($intent, $overrides);
    app(LocalCommandRegistrationRepository::class)->register($test->changes[0]['site_key'], 'edge_main', $intent);

    return $intent;
}

function authorityHead($test): ?string
{
    return $test->db->table('control_authority_heads')->where('site_key', $test->changes[0]['site_key'])->value('change_uuid');
}

function authorityConflict(callable $operation): void
{
    try {
        $operation();
        test()->fail('Expected an explicit authority conflict.');
    } catch (ApiV1Exception|SyncContractException $error) {
        expect($error->errorCode)->toBe('sync.authority_conflict');
    }
}

function authorityCentralCommand($test): int
{
    return $test->db->table('actuator_commands')->insertGetId([
        'command_uuid' => (string) Str::uuid(), 'actuator_id' => $test->db->table('actuators')->where('actuator_key', 'fan')->value('actuator_id'),
        'command_key' => 'set_state', 'target_state' => 1, 'requested_at' => '2026-10-24 12:00:00.000000',
        'expires_at' => '2026-10-24 12:01:00.000000',
    ]);
}

it('persists the whole causal chain and returns original old receipts without regressing the head or dispatching', function () {
    authorityFact($this, 1);
    authorityFact($this, 2);
    $commands = $this->db->table('actuator_commands')->get()->toArray();
    $states = $this->db->table('actuator_states')->get()->toArray();
    $outbox = $this->db->table('sync_outbox')->count();
    $receipts = [];
    foreach ($this->changes as $change) {
        $receipt = $this->store->register($change);
        ControlAuthority::validateReceipt($receipt, $change);
        expect($receipt['status'])->toBe('registered');
        $receipts[] = $receipt;
    }
    CarbonImmutable::setTestNow('2026-10-25T12:00:00.000Z');
    foreach ($this->changes as $i => $change) {
        expect($this->store->register($change))->toBe([...$receipts[$i], 'status' => 'duplicate'])
            ->and(authorityHead($this))->toBe($this->changes[3]['change_uuid']);
    }
    expect($this->db->table('actuator_commands')->get()->toArray())->toEqual($commands)
        ->and($this->db->table('actuator_states')->get()->toArray())->toEqual($states)
        ->and($this->db->table('sync_outbox')->count())->toBe($outbox);
});

it('rejects a missing or mismatched admitted recovery fact', function (string $kind) {
    $this->store->register($this->changes[0]);
    if ($kind === 'actuator') {
        authorityFact($this, 1, ['actuator_key' => 'water_pump']);
    } elseif ($kind === 'actor') {
        authorityFact($this, 1, ['actor' => ['kind' => 'smart_rule', 'rule_uuid' => (string) Str::uuid(),
            'rule_version' => 1, 'evidence_key' => 'synthetic:1:air_temperature']]);
    } elseif ($kind === 'scope') {
        authorityFact($this, 1);
        $this->changes[1]['device_key'] = 'other_edge';
    }
    authorityConflict(fn () => $this->store->register($this->changes[1]));
    expect(authorityHead($this))->toBe($this->changes[0]['change_uuid']);
})->with(['missing', 'actor', 'actuator', 'scope']);

it('rejects stale predecessors, conflicting UUID bodies, reinitialization and command reuse across history', function () {
    authorityFact($this, 1);
    authorityFact($this, 2);
    foreach ($this->changes as $change) {
        $this->store->register($change);
    }
    $reused = [...$this->changes[1], 'change_uuid' => (string) Str::uuid(), 'previous_change_uuid' => $this->changes[3]['change_uuid']];
    $conflicts = [$reused, [...$this->changes[0], 'occurred_at' => '2026-10-24T12:00:02.000Z'],
        [...$this->changes[0], 'change_uuid' => (string) Str::uuid()],
        [...$this->changes[1], 'change_uuid' => (string) Str::uuid()]];
    foreach ($conflicts as $bad) {
        authorityConflict(fn () => $this->store->register($bad));
        expect(authorityHead($this))->toBe($this->changes[3]['change_uuid']);
    }
});

it('rolls back a new fact and receipt if updating the head fails', function (bool $existing) {
    $index = $existing ? 1 : 0;
    if ($existing) {
        $this->store->register($this->changes[0]);
        authorityFact($this, 1);
    }
    $operation = $existing ? 'UPDATE' : 'INSERT';
    $this->db->unprepared("CREATE TRIGGER synthetic_authority_failure BEFORE $operation ON control_authority_heads FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic head failure'");
    try {
        expect(fn () => $this->store->register($this->changes[$index]))->toThrow(QueryException::class);
        expect($this->db->table('control_authority_changes')->where('change_uuid', $this->changes[$index]['change_uuid'])->count())->toBe(0)
            ->and(authorityHead($this))->toBe($existing ? $this->changes[0]['change_uuid'] : null);
    } finally {
        $this->db->unprepared('DROP TRIGGER synthetic_authority_failure');
    }
})->with([false, true]);

it('captures the original command precondition transactionally even without MQTT and never rewrites it', function () {
    config(['hydrobox_mqtt_v1.enabled' => false]);
    $this->store->register($this->changes[0]);
    $id = $this->db->transaction(function () {
        $id = authorityCentralCommand($this);
        expect($this->store->captureCommandPrecondition($id, $this->changes[0]['site_key'], 'edge_main'))->toBe($this->changes[0]['change_uuid']);

        return $id;
    });
    authorityFact($this, 1);
    $this->store->register($this->changes[1]);
    $this->db->transaction(function () use ($id) {
        expect($this->store->captureCommandPrecondition($id, $this->changes[0]['site_key'], 'edge_main'))->toBe($this->changes[0]['change_uuid']);
    });
    expect($this->db->table('command_authority_preconditions')->where('actuator_command_id', $id)->value('change_uuid'))->toBe($this->changes[0]['change_uuid']);
    expect(fn () => $this->db->table('command_authority_preconditions')->where('actuator_command_id', $id)->delete())->toThrow(QueryException::class);
    expect(fn () => $this->db->table('actuator_commands')->where('actuator_command_id', $id)->update(['target_state' => 0]))->toThrow(QueryException::class);
    $this->db->table('actuator_commands')->where('actuator_command_id', $id)->update(['status_key' => 'sent', 'sent_at' => '2026-10-24 12:00:01']);
});

it('rejects capture without a transaction or automatic head and rolls back the new command', function (bool $local) {
    if ($local) {
        $this->store->register($this->changes[0]);
        authorityFact($this, 1);
        $this->store->register($this->changes[1]);
    }
    expect(fn () => $this->store->captureCommandPrecondition(1, $this->changes[0]['site_key'], 'edge_main'))->toThrow(LogicException::class);
    $before = $this->db->table('actuator_commands')->count();
    authorityConflict(fn () => $this->db->transaction(function () {
        $this->store->captureCommandPrecondition(authorityCentralCommand($this), $this->changes[0]['site_key'], 'edge_main');
    }));
    expect($this->db->table('actuator_commands')->count())->toBe($before);
})->with([false, true]);

it('serializes real concurrent initializations or successors and lost-receipt retries', function (string $mode) {
    if ($mode === 'successors') {
        $this->store->register($this->changes[0]);
        authorityFact($this, 1);
        authorityFact($this, 2);
        $first = $this->changes[1];
        $second = [...$this->changes[2], 'previous_change_uuid' => $this->changes[0]['change_uuid']];
    } else {
        $first = $this->changes[0];
        $second = $mode === 'duplicate' ? $first : [...$first, 'change_uuid' => (string) Str::uuid()];
    }
    $workers = [];
    $threads = [];
    $this->db->beginTransaction();
    $this->db->table('actuators')->where('actuator_key', 'fan')->lockForUpdate()->first();
    try {
        foreach ([$first, $second] as $change) {
            $input = new InputStream;
            $worker = new Process([PHP_BINARY, base_path('scripts/local-command-test-worker.php')], base_path());
            $worker->setTimeout(30)->setInput($input);
            $input->write(json_encode(['port' => (int) getenv('HYDROBOX_LOCAL_COMMAND_TEST_PORT'),
                'marker' => getenv('HYDROBOX_LOCAL_COMMAND_TEST_MARKER'), 'mode' => 'authority', 'change' => $change], JSON_THROW_ON_ERROR)."\n");
            $workers[] = [$worker, $input];
            $worker->start();
            expect($worker->waitUntil(fn ($type, $buffer) => str_contains($buffer, "READY\n")))->toBeTrue();
            expect(preg_match('/THREAD:([0-9]+)/', $worker->getOutput(), $match))->toBe(1);
            $threads[] = (int) $match[1];
        }
        foreach ($workers as [$worker, $input]) {
            $input->write("continue\n");
            $input->close();
            // Pump both process inputs before waiting for either result.
            $worker->isRunning();
        }
        $deadline = microtime(true) + 10;
        do {
            foreach ($workers as [$worker]) {
                $worker->isRunning();
            }
            // InnoDB's own transaction state proves both workers are blocked
            // on the catalog lock, not just launched at approximately the same time.
            $engine = $this->db->selectOne('SHOW ENGINE INNODB STATUS')->Status;
            $waiting = 0;
            foreach (preg_split('/^---TRANSACTION /m', $engine) as $transaction) {
                if (str_contains($transaction, 'LOCK WAIT')
                    && str_contains($transaction, 'index actuators_uq_actuator_key')
                    && preg_match('/MariaDB thread id ([0-9]+),/', $transaction, $thread) === 1
                    && in_array((int) $thread[1], $threads, true)) {
                    $waiting++;
                }
            }
            if ($waiting === 2) {
                break;
            }
            usleep(20_000);
        } while (microtime(true) < $deadline);
        expect($waiting)->toBe(2, json_encode([
            'threads' => $threads,
            'transactions' => $this->db->select('SELECT trx_mysql_thread_id, trx_state, trx_query FROM information_schema.INNODB_TRX'),
            'engine' => $engine,
            'processes' => $this->db->select('SHOW PROCESSLIST'),
            'workers' => array_map(fn ($entry) => [$entry[0]->getOutput(), $entry[0]->getErrorOutput()], $workers),
        ], JSON_THROW_ON_ERROR));
        $this->db->commit();
        $results = [];
        foreach ($workers as [$worker]) {
            try {
                $worker->wait();
            } catch (Throwable $error) {
                throw new RuntimeException($error->getMessage()."\n".$worker->getOutput()."\n".$worker->getErrorOutput(), previous: $error);
            }
            expect($worker->getExitCode())->toBe(0, $worker->getErrorOutput());
            $lines = explode("\n", trim($worker->getOutput()));
            $results[] = json_decode(end($lines), true, flags: JSON_THROW_ON_ERROR);
        }
        $statuses = array_column($results, 'status');
        sort($statuses);
        expect($statuses)->toBe($mode === 'duplicate' ? [200, 201] : [201, 409]);
        $winner = collect($results)->firstWhere('status', 201)['receipt'];
        expect(authorityHead($this))->toBe($winner['change_uuid']);
    } finally {
        if ($this->db->transactionLevel() > 0) {
            $this->db->rollBack();
        }
        foreach ($workers as [$worker, $input]) {
            $input->close();
            if ($worker->isRunning()) {
                $worker->stop(0);
            }
        }
    }
})->with(['initialize', 'successors', 'duplicate']);

function authorityWriterIntent(): array
{
    return ['command_uuid' => (string) Str::uuid(), 'actuator_key' => 'fan',
        'command_key' => 'set_state', 'target_state' => 1, 'expires_at' => '2026-10-24T12:01:00.000Z'];
}

it('projects original pre-dispatch rejections on canonical MariaDB with durable duplicate receipts', function (string $reason) {
    config(['hydrobox.core_site_key' => $this->changes[0]['site_key'], 'hydrobox_mqtt_v1.enabled' => false]);
    $this->store->register($this->changes[0]);
    $payload = authorityWriterIntent();
    app(ControlRepository::class)->createAuthorityCommand($payload);
    $event = json_decode(file_get_contents(base_path('docs/sync/v1/golden_batches.json')), true, flags: JSON_THROW_ON_ERROR)['rejections'][0];
    $event['event_uuid'] = (string) Str::uuid();
    $event['aggregate_key'] = $event['correlation_uuid'] = $event['payload']['command_uuid'] = $payload['command_uuid'];
    $event['payload']['authority_change_uuid'] = $this->changes[0]['change_uuid'];
    $event['payload']['reason'] = $reason;
    $event['occurred_at'] = $event['payload']['rejected_at'] = '2026-10-24T12:01:00.000Z';
    $site = $this->changes[0]['site_key'];
    $batch = ['batch_uuid' => SyncBatch::batchUuidFor('edge_main', [$event['event_uuid']]),
        'payload_version' => 1, 'device_key' => 'edge_main', 'events' => [$event]];
    CarbonImmutable::setTestNow('2026-10-24T12:02:00Z');
    $states = $this->db->table('actuator_states')->get()->toArray();
    $outbox = $this->db->table('sync_outbox')->count();
    $ingest = app(SyncIngestRepository::class);
    expect($ingest->ingest($site, 'edge_main', $batch)[0]['status'])->toBe('accepted');
    $original = $this->db->table('actuator_commands')->where('command_uuid', $payload['command_uuid'])->first();
    expect($original->status_key)->toBe($reason === 'authority_conflict' ? 'failed' : 'expired')
        ->and($original->sent_at)->toBeNull()->and($original->acknowledged_at)->toBeNull();
    // A lost response and a later head cannot change the original receipt/projection.
    CarbonImmutable::setTestNow('2026-10-25T12:00:00Z');
    expect($ingest->ingest($site, 'edge_main', $batch)[0]['status'])->toBe('duplicate')
        ->and($this->db->table('actuator_commands')->where('command_uuid', $payload['command_uuid'])->first())->toEqual($original)
        ->and($this->db->table('actuator_states')->get()->toArray())->toEqual($states)
        ->and($this->db->table('sync_outbox')->count())->toBe($outbox)
        ->and($this->db->table('sync_ingest_events')->where('event_uuid', $event['event_uuid'])->count())->toBe(1);
})->with(['authority_conflict', 'message_expired']);

it('rolls back pre-dispatch rejection projection and receipt on a real MariaDB failure', function () {
    config(['hydrobox.core_site_key' => $this->changes[0]['site_key'], 'hydrobox_mqtt_v1.enabled' => false]);
    $this->store->register($this->changes[0]);
    $payload = authorityWriterIntent();
    app(ControlRepository::class)->createAuthorityCommand($payload);
    $event = json_decode(file_get_contents(base_path('docs/sync/v1/golden_batches.json')), true, flags: JSON_THROW_ON_ERROR)['rejections'][0];
    $event['event_uuid'] = (string) Str::uuid();
    $event['aggregate_key'] = $event['correlation_uuid'] = $event['payload']['command_uuid'] = $payload['command_uuid'];
    $event['payload']['authority_change_uuid'] = $this->changes[0]['change_uuid'];
    $event['occurred_at'] = $event['payload']['rejected_at'] = '2026-10-24T12:00:02.000Z';
    $batch = ['batch_uuid' => SyncBatch::batchUuidFor('edge_main', [$event['event_uuid']]),
        'payload_version' => 1, 'device_key' => 'edge_main', 'events' => [$event]];
    $this->db->unprepared("CREATE TRIGGER synthetic_rejection_receipt_failure BEFORE INSERT ON sync_event_receipts FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic rejection receipt failure'");
    try {
        expect(fn () => app(SyncIngestRepository::class)->ingest($this->changes[0]['site_key'], 'edge_main', $batch))->toThrow(QueryException::class);
        expect($this->db->table('actuator_commands')->where('command_uuid', $payload['command_uuid'])->value('status_key'))->toBe('pending')
            ->and($this->db->table('sync_ingest_events')->where('event_uuid', $event['event_uuid'])->count())->toBe(0)
            ->and($this->db->table('sync_ingest_batches')->where('batch_uuid', $batch['batch_uuid'])->count())->toBe(0);
    } finally {
        $this->db->unprepared('DROP TRIGGER synthetic_rejection_receipt_failure');
    }
});

it('uses the real central writer to commit an immutable original snapshot with MQTT on or off and no v1 delivery', function (bool $mqtt) {
    config(['hydrobox.core_site_key' => $this->changes[0]['site_key'], 'hydrobox_mqtt_v1.enabled' => $mqtt]);
    $this->store->register($this->changes[0]);
    $payload = authorityWriterIntent();
    $outbox = $this->db->table('sync_outbox')->count();
    $writer = app(ControlRepository::class);
    $created = $writer->createAuthorityCommand($payload);
    $id = $this->db->table('actuator_commands')->where('command_uuid', $payload['command_uuid'])->value('actuator_command_id');
    $snapshot = $this->db->table('command_authority_preconditions')->where('actuator_command_id', $id)->first();
    $original = $this->store->commandEnvelope($payload['command_uuid'], CarbonImmutable::now('UTC'));
    expect($created['status_key'])->toBe('pending')->and($created['sent_at'])->toBeNull()
        ->and($snapshot->change_uuid)->toBe($this->changes[0]['change_uuid'])
        ->and($this->db->table('sync_outbox')->count())->toBe($outbox + ($mqtt ? 1 : 0));
    if ($mqtt) {
        $event = $this->db->table('sync_outbox')->where('event_uuid', $payload['command_uuid'])->first();
        expect($event->payload)->toBe(MqttEnvelope::encode($original))->and((int) $event->payload_version)->toBe(2);
    }
    authorityFact($this, 1);
    $this->store->register($this->changes[1]);
    expect($writer->createAuthorityCommand($payload))->toBe($created)
        ->and($this->db->table('command_authority_preconditions')->where('actuator_command_id', $id)->first())->toEqual($snapshot);
    $page = app(SyncCommandFeedRepository::class)->page($this->changes[0]['site_key'], 'edge_main', 100, null);
    expect(collect($page['items'])->firstWhere('message_id', $payload['command_uuid']))->toBe($original);
    expect(fn () => $this->db->table('actuator_commands')->where('actuator_command_id', $id)->update(['expires_at' => '2026-10-24 12:02:00']))
        ->toThrow(QueryException::class);
})->with([false, true]);

it('rolls back the real writer on missing local authority or a failure after capturing the snapshot', function (string $kind) {
    config(['hydrobox.core_site_key' => $this->changes[0]['site_key']]);
    if ($kind !== 'missing') {
        $this->store->register($this->changes[0]);
    }
    if ($kind === 'local') {
        authorityFact($this, 1);
        $this->store->register($this->changes[1]);
    }
    $payload = authorityWriterIntent();
    $states = $this->db->table('actuator_states')->get()->toArray();
    $outbox = $this->db->table('sync_outbox')->count();
    $snapshots = $this->db->table('command_authority_preconditions')->count();
    $failure = in_array($kind, ['desired_failure', 'outbox_failure'], true);
    if ($failure) {
        $operation = $kind === 'desired_failure' ? 'UPDATE ON actuator_states' : 'INSERT ON sync_outbox';
        $this->db->unprepared("CREATE TRIGGER synthetic_writer_failure BEFORE $operation FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic writer failure'");
    }
    try {
        if ($failure) {
            expect(fn () => app(ControlRepository::class)->createAuthorityCommand($payload))->toThrow(QueryException::class);
        } else {
            authorityConflict(fn () => app(ControlRepository::class)->createAuthorityCommand($payload));
        }
        expect($this->db->table('actuator_commands')->where('command_uuid', $payload['command_uuid'])->exists())->toBeFalse()
            ->and($this->db->table('command_authority_preconditions')->count())->toBe($snapshots)
            ->and($this->db->table('actuator_states')->get()->toArray())->toEqual($states)
            ->and($this->db->table('sync_outbox')->count())->toBe($outbox);
    } finally {
        if ($failure) {
            $this->db->unprepared('DROP TRIGGER synthetic_writer_failure');
        }
    }
})->with(['missing', 'local', 'desired_failure', 'outbox_failure']);

it('serializes central creation against a concurrent local authority transition without rebasing either', function (bool $commandFirst) {
    config(['hydrobox.core_site_key' => $this->changes[0]['site_key']]);
    $this->store->register($this->changes[0]);
    authorityFact($this, 1);
    $payload = authorityWriterIntent();
    $input = new InputStream;
    $worker = new Process([PHP_BINARY, base_path('scripts/local-command-test-worker.php')], base_path());
    $worker->setTimeout(30)->setInput($input);
    $this->db->beginTransaction();
    $this->db->table('actuators')->where('actuator_key', 'fan')->lockForUpdate()->first();
    try {
        if ($commandFirst) {
            app(ControlRepository::class)->createAuthorityCommand($payload);
        }
        $input->write(json_encode(['port' => (int) getenv('HYDROBOX_LOCAL_COMMAND_TEST_PORT'),
            'marker' => getenv('HYDROBOX_LOCAL_COMMAND_TEST_MARKER'),
            'mode' => $commandFirst ? 'authority' : 'authority_command',
            'site_key' => $this->changes[0]['site_key'], 'change' => $this->changes[1], 'command' => $payload], JSON_THROW_ON_ERROR)."\n");
        $worker->start();
        expect($worker->waitUntil(fn ($type, $buffer) => str_contains($buffer, "READY\n")))->toBeTrue();
        expect(preg_match('/THREAD:([0-9]+)/', $worker->getOutput(), $thread))->toBe(1);
        $input->write("continue\n");
        $input->close();
        $deadline = microtime(true) + 10;
        $waiting = false;
        $catalogIndex = $commandFirst ? 'actuators_uq_actuator_key' : 'PRIMARY';
        do {
            $worker->isRunning();
            $engine = $this->db->selectOne('SHOW ENGINE INNODB STATUS')->Status;
            foreach (preg_split('/^---TRANSACTION /m', $engine) as $transaction) {
                if (str_contains($transaction, 'LOCK WAIT')
                    && str_contains($transaction, 'index '.$catalogIndex.' of table `hydrobox`.`actuators`')
                    && str_contains($transaction, 'MariaDB thread id '.$thread[1].',')) {
                    $waiting = true;
                    break;
                }
            }
            if ($waiting) {
                break;
            }
            usleep(20_000);
        } while (microtime(true) < $deadline);
        expect($waiting)->toBeTrue($engine);
        if (! $commandFirst) {
            $this->store->register($this->changes[1]);
        }
        $this->db->commit();
        $worker->wait();
        expect($worker->getExitCode())->toBe(0, $worker->getErrorOutput());
        $lines = explode("\n", trim($worker->getOutput()));
        $result = json_decode(end($lines), true, flags: JSON_THROW_ON_ERROR);
        expect($result['status'])->toBe($commandFirst ? 201 : 409)
            ->and(authorityHead($this))->toBe($this->changes[1]['change_uuid']);
        $id = $this->db->table('actuator_commands')->where('command_uuid', $payload['command_uuid'])->value('actuator_command_id');
        if ($commandFirst) {
            expect($this->db->table('command_authority_preconditions')->where('actuator_command_id', $id)->value('change_uuid'))
                ->toBe($this->changes[0]['change_uuid']);
        } else {
            expect($id)->toBeNull()->and($result['code'])->toBe('sync.authority_conflict');
        }
    } finally {
        if ($this->db->transactionLevel() > 0) {
            $this->db->rollBack();
        }
        $input->close();
        if ($worker->isRunning()) {
            $worker->stop(0);
        }
    }
})->with([false, true]);
