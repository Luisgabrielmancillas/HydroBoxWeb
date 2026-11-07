<?php

use App\Repositories\Core\SyncIngestRepository;
use App\Support\SyncV1\SyncBatch as LegacyBatch;
use App\Support\SyncV2\SyncBatch;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Support\LocalCommandMariaDbFixture;
use Tests\Support\PolicyAutomationOmissionFixture;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->db = LocalCommandMariaDbFixture::connect((int) getenv('HYDROBOX_LOCAL_COMMAND_TEST_PORT'),
        (string) getenv('HYDROBOX_LOCAL_COMMAND_TEST_MARKER'));
    CarbonImmutable::setTestNow('2026-11-06T12:20:00.000Z');
    $this->sync = app(SyncIngestRepository::class);
});

afterEach(function () {
    CarbonImmutable::setTestNow();
    DB::disconnect('local_registration_test');
});

it('stores original policy history on native Core12 without physical side effects', function (int $index) {
    $f = PolicyAutomationOmissionFixture::seed($this->db, $index, true);
    $before = [];
    foreach (['actuator_commands', 'actuator_states', 'local_command_registrations', 'control_authority_changes', 'control_authority_heads', 'sync_outbox'] as $table) {
        $before[$table] = $this->db->table($table)->get()->toArray();
    }
    $receipt = $this->sync->ingest($f['site'], 'edge_main', $f['batch']);
    expect($receipt[0]['status'])->toBe('accepted');
    $body = $f['body'];
    $row = $this->db->table('automation_executions')->where('execution_uuid', $body['execution_uuid'])->first();
    expect($row->scheduled_for)->toBe(CarbonImmutable::parse($body['scheduled_for'])->format('Y-m-d H:i:s.u'))
        ->and($row->finished_at)->toBe(CarbonImmutable::parse($body['decided_at'])->format('Y-m-d H:i:s.u'))
        ->and($row->action_key)->toBe($body['action']['action_key'])
        ->and($row->status_key)->toBe('skipped')->and($row->started_at)->toBeNull()->and($row->actuator_command_id)->toBeNull()
        ->and($this->db->table('sync_ingest_events')->where('site_key', $f['site'])->value('event_payload'))->toBe(LegacyBatch::encode($body));
    if (isset($body['action']['amount_ml'])) {
        expect($row->amount_ml)->toBe($body['action']['amount_ml']);
    } elseif (isset($body['action']['duration_seconds'])) {
        expect((int) $row->duration_seconds)->toBe($body['action']['duration_seconds']);
    } else {
        expect((int) $row->target_state)->toBe($body['action']['target_state']);
    }
    CarbonImmutable::setTestNow('2027-01-01T12:00:00Z');
    expect($this->sync->ingest($f['site'], 'edge_main', $f['batch'])[0])->toBe([...$receipt[0], 'status' => 'duplicate']);
    foreach ($before as $table => $rows) {
        expect($this->db->table($table)->get()->toArray())->toEqual($rows);
    }
})->with(range(0, 11));

it('rolls back canonical batch projection event and receipt when the last write fails', function () {
    $f = PolicyAutomationOmissionFixture::seed($this->db, 0, true);
    $this->db->unprepared("CREATE TRIGGER synthetic_policy_omission_receipt BEFORE INSERT ON sync_event_receipts FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic receipt failure'");
    try {
        expect(fn () => $this->sync->ingest($f['site'], 'edge_main', $f['batch']))->toThrow(QueryException::class);
        foreach (['sync_ingest_batches', 'sync_ingest_events', 'sync_event_receipts'] as $table) {
            expect($this->db->table($table)->where('site_key', $f['site'])->count())->toBe(0);
        }
        expect($this->db->table('automation_executions')->where('execution_uuid', $f['batch']['events'][0]['aggregate_key'])->count())->toBe(0);
    } finally {
        $this->db->unprepared('DROP TRIGGER synthetic_policy_omission_receipt');
    }
    expect($this->sync->ingest($f['site'], 'edge_main', $f['batch'])[0]['status'])->toBe('accepted');
});

it('serializes overlapping policy batches and preserves first immutable history', function (bool $conflict, int $index) {
    $f = PolicyAutomationOmissionFixture::seed($this->db, $index, true);
    $commandCount = $this->db->table('actuator_commands')->count();
    $f['batch'] = PolicyAutomationOmissionFixture::batch($f['site'], $f['body'], 2);
    $second = $f['batch'];
    if ($conflict) {
        $second['events'][0]['payload']['definition_hash'] = str_repeat('c', 64);
    }
    // Different batches carry the same event UUID: exercise receipt concurrency,
    // rather than only the simpler unique batch identity lock.
    $health = json_decode(file_get_contents(base_path('docs/sync/v2/golden_batches.json')), true, flags: JSON_THROW_ON_ERROR)['valid'][3]['batch']['events'][0];
    $health['event_uuid'] = (string) Str::uuid();
    array_unshift($second['events'], $health);
    $second['batch_uuid'] = SyncBatch::batchUuidFor('edge_main', array_column($second['events'], 'event_uuid'));
    $workers = [];
    $threads = [];
    $this->db->beginTransaction();
    $this->db->table('actuators')->where('actuator_key', 'fan')->lockForUpdate()->first();
    try {
        foreach ([$f['batch'], $second] as $batch) {
            $input = new InputStream;
            $worker = new Process([PHP_BINARY, base_path('scripts/local-command-test-worker.php')], base_path());
            $worker->setTimeout(30)->setInput($input);
            $input->write(json_encode(['port' => (int) getenv('HYDROBOX_LOCAL_COMMAND_TEST_PORT'),
                'marker' => getenv('HYDROBOX_LOCAL_COMMAND_TEST_MARKER'), 'mode' => 'policy_omission',
                'site_key' => $f['site'], 'batch' => $batch], JSON_THROW_ON_ERROR)."\n");
            $workers[] = [$worker, $input];
            $worker->start();
            expect($worker->waitUntil(fn ($type, $buffer) => str_contains($buffer, "READY\n")))->toBeTrue();
            expect(preg_match('/THREAD:([0-9]+)/', $worker->getOutput(), $match))->toBe(1);
            $threads[] = (int) $match[1];
        }
        foreach ($workers as [$worker, $input]) {
            $input->write("continue\n");
            $input->close();
            $worker->isRunning();
        }
        $deadline = microtime(true) + 10;
        do {
            foreach ($workers as [$worker]) {
                $worker->isRunning();
            }
            $engine = $this->db->selectOne('SHOW ENGINE INNODB STATUS')->Status;
            $waiting = [];
            foreach (preg_split('/^---TRANSACTION /m', $engine) as $transaction) {
                if (str_contains($transaction, 'LOCK WAIT')
                    && preg_match('/MariaDB thread id ([0-9]+),/', $transaction, $thread) === 1
                    && in_array((int) $thread[1], $threads, true)) {
                    $waiting[] = (int) $thread[1];
                }
            }
            if (count(array_unique($waiting)) === 2) {
                break;
            }
            usleep(20_000);
        } while (microtime(true) < $deadline);
        expect(count(array_unique($waiting)))->toBe(2, $engine);
        $this->db->commit();
        $statuses = [];
        foreach ($workers as [$worker]) {
            $worker->wait();
            expect($worker->getExitCode())->toBe(0, $worker->getErrorOutput());
            $lines = explode("\n", trim($worker->getOutput()));
            $result = json_decode(end($lines), true, flags: JSON_THROW_ON_ERROR);
            $receipt = collect($result['receipts'])->firstWhere('event_uuid', $f['batch']['events'][0]['event_uuid']);
            $statuses[] = $receipt['status'];
            if ($receipt['status'] === 'rejected') {
                expect($receipt['error_code'])->toBe('sync.event_payload_conflict');
            }
        }
        sort($statuses);
        expect($statuses)->toBe($conflict ? ['accepted', 'rejected'] : ['accepted', 'duplicate'])
            ->and($this->db->table('automation_executions')->where('execution_uuid', $f['batch']['events'][0]['aggregate_key'])->count())->toBe(1)
            ->and($this->db->table('sync_event_receipts')->where('site_key', $f['site'])->count())->toBe(2)
            ->and($this->db->table('actuator_commands')->count())->toBe($commandCount);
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
})->with([[false, 0], [true, 0], [false, 7], [true, 7]]);
