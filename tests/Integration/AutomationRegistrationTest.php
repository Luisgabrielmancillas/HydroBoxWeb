<?php

use App\Exceptions\ApiV1Exception;
use App\Repositories\Core\LocalCommandRegistrationRepository;
use App\Support\SyncV1\AutomationRegistration;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Support\AutomationRegistrationFixture;
use Tests\Support\LocalCommandMariaDbFixture;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->db = LocalCommandMariaDbFixture::connect((int) getenv('HYDROBOX_LOCAL_COMMAND_TEST_PORT'),
        (string) getenv('HYDROBOX_LOCAL_COMMAND_TEST_MARKER'));
    CarbonImmutable::setTestNow('2026-11-04T12:00:00.000Z');
    $this->site = 'calendar_'.bin2hex(random_bytes(8));
    $this->intent = AutomationRegistrationFixture::intent();
    $this->change = AutomationRegistrationFixture::seed($this->db, $this->intent, $this->site);
    $this->registrations = app(LocalCommandRegistrationRepository::class);
});

afterEach(function () {
    CarbonImmutable::setTestNow();
    DB::disconnect('local_registration_test');
});

it('imports precise history on canonical Core10 and preserves its old authority after local intervention', function () {
    AutomationRegistrationFixture::intervene($this->change);
    $before = $this->db->table('actuator_states')->get()->toArray();
    $head = $this->db->table('control_authority_heads')->where('site_key', $this->site)->first();
    $receipt = $this->registrations->register($this->site, 'edge_main', $this->intent);
    AutomationRegistration::validateReceipt($receipt, $this->intent);
    $row = $this->db->table('automation_executions')->where('execution_uuid', $this->intent['actor']['execution_uuid'])->first();
    $command = $this->db->table('actuator_commands')->where('command_uuid', $this->intent['command_uuid'])->first();
    expect($row->scheduled_for)->toBe('2026-11-03 14:30:00.123456')
        ->and($command->requested_at)->toBe('2026-11-03 14:30:01.000001')
        ->and($row->actuator_command_id)->toBe($command->actuator_command_id)
        ->and((int) $row->target_state)->toBe(1)->and($command->status_key)->toBe('pending')
        ->and($command->sent_at)->toBeNull()->and($command->acknowledged_at)->toBeNull()
        ->and($this->db->table('actuator_states')->get()->toArray())->toEqual($before)
        ->and($this->db->table('control_authority_heads')->where('site_key', $this->site)->first())->toEqual($head);
    CarbonImmutable::setTestNow('2026-12-20T12:00:00Z');
    expect($this->registrations->register($this->site, 'edge_main', $this->intent))->toBe([...$receipt, 'status' => 'duplicate']);
});

it('rolls back every earlier write when the canonical occurrence insert fails', function () {
    $this->db->unprepared("CREATE TRIGGER synthetic_calendar_failure BEFORE INSERT ON automation_executions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic occurrence failure'");
    try {
        expect(fn () => $this->registrations->register($this->site, 'edge_main', $this->intent))->toThrow(QueryException::class);
        expect($this->db->table('actuator_commands')->where('command_uuid', $this->intent['command_uuid'])->count())->toBe(0)
            ->and($this->db->table('automation_executions')->where('execution_uuid', $this->intent['actor']['execution_uuid'])->count())->toBe(0)
            ->and($this->db->table('local_command_registrations')->where('site_key', $this->site)->count())->toBe(0);
    } finally {
        $this->db->unprepared('DROP TRIGGER synthetic_calendar_failure');
    }
    expect($this->registrations->register($this->site, 'edge_main', $this->intent)['status'])->toBe('registered');
});

it('respects canonical uniqueness when a legacy executor already reserved the occurrence', function () {
    $id = $this->db->table('automation_rules')->where('rule_uuid', $this->intent['actor']['rule_uuid'])->value('automation_rule_id');
    $this->db->table('automation_executions')->insert([
        'execution_uuid' => (string) Str::uuid(), 'automation_rule_id' => $id,
        'scheduled_for' => '2026-11-03 14:30:00.123456',
        'actuator_id' => $this->db->table('actuators')->where('actuator_key', 'fan')->value('actuator_id'),
        'action_key' => 'set_state', 'target_state' => 0, 'status_key' => 'running',
        'started_at' => '2026-11-03 14:30:00.123456',
    ]);
    try {
        $this->registrations->register($this->site, 'edge_main', $this->intent);
        $this->fail('Legacy reservation was overwritten.');
    } catch (ApiV1Exception $error) {
        expect($error->status)->toBe(409)->and($error->errorCode)->toBe('request.idempotency_conflict');
    }
    expect($this->db->table('actuator_commands')->where('command_uuid', $this->intent['command_uuid'])->count())->toBe(0)
        ->and($this->db->table('local_command_registrations')->where('site_key', $this->site)->count())->toBe(0);
});

it('serializes two calendar writers on the existing catalog lock without duplicate occurrences', function (bool $conflict, bool $timed) {
    if ($timed) {
        $this->intent = AutomationRegistrationFixture::timedIntent($this->intent);
    }
    $second = $this->intent;
    if ($conflict) {
        $second[$timed ? 'duration_ms' : 'target_state'] = $timed ? 2000 : 0;
    }
    $workers = [];
    $threads = [];
    $this->db->beginTransaction();
    $this->db->table('actuators')->where('actuator_key', 'fan')->lockForUpdate()->first();
    try {
        foreach ([$this->intent, $second] as $intent) {
            $input = new InputStream;
            $worker = new Process([PHP_BINARY, base_path('scripts/local-command-test-worker.php')], base_path());
            $worker->setTimeout(30)->setInput($input);
            $input->write(json_encode(['port' => (int) getenv('HYDROBOX_LOCAL_COMMAND_TEST_PORT'),
                'marker' => getenv('HYDROBOX_LOCAL_COMMAND_TEST_MARKER'), 'mode' => 'calendar',
                'site_key' => $this->site, 'intent' => $intent], JSON_THROW_ON_ERROR)."\n");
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
            $waiting = 0;
            foreach (preg_split('/^---TRANSACTION /m', $engine) as $transaction) {
                if (str_contains($transaction, 'LOCK WAIT') && str_contains($transaction, '`actuators`')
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
        expect($waiting)->toBe(2, $engine);
        $this->db->commit();
        $results = [];
        foreach ($workers as [$worker]) {
            $worker->wait();
            expect($worker->getExitCode())->toBe(0, $worker->getErrorOutput());
            $lines = explode("\n", trim($worker->getOutput()));
            $results[] = json_decode(end($lines), true, flags: JSON_THROW_ON_ERROR);
        }
        $statuses = array_column($results, 'status');
        sort($statuses);
        expect($statuses)->toBe($conflict ? [201, 409] : [200, 201]);
        $winner = collect($results)->firstWhere('status', 201)['receipt'];
        expect($this->db->table('actuator_commands')->where('command_uuid', $this->intent['command_uuid'])->count())->toBe(1)
            ->and($this->db->table('automation_executions')->where('execution_uuid', $this->intent['actor']['execution_uuid'])->count())->toBe(1)
            ->and($this->db->table('local_command_registrations')->where('site_key', $this->site)->count())->toBe(1)
            ->and($winner['intent_hash'])->toBeIn($timed
                ? [AutomationRegistration::timedIntentHash($this->intent), AutomationRegistration::timedIntentHash($second)]
                : [AutomationRegistration::intentHash($this->intent), AutomationRegistration::intentHash($second)])
            ->and($this->db->table('sync_outbox')->where('event_uuid', $this->intent['command_uuid'])->count())->toBe(0);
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
})->with([[false, false], [true, false], [false, true], [true, true]]);

it('imports precise timed facts on canonical Core11 without fake physical state', function (int $durationMs) {
    $timed = AutomationRegistrationFixture::timedIntent($this->intent, $durationMs);
    AutomationRegistrationFixture::intervene($this->change);
    $before = $this->db->table('actuator_states')->get()->toArray();
    $receipt = $this->registrations->register($this->site, 'edge_main', $timed);
    AutomationRegistration::validateTimedReceipt($receipt, $timed);
    $command = $this->db->table('actuator_commands')->where('command_uuid', $timed['command_uuid'])->first();
    $execution = $this->db->table('automation_executions')->where('execution_uuid', $timed['actor']['execution_uuid'])->first();
    expect($command->target_state)->toBeNull()->and((int) $command->duration_ms)->toBe($durationMs)
        ->and($command->status_key)->toBe('pending')->and($command->acknowledged_at)->toBeNull()
        ->and($execution->action_key)->toBe('run_for')->and($execution->target_state)->toBeNull()
        ->and((int) $execution->duration_seconds)->toBe(intdiv($durationMs, 1000))
        ->and($execution->scheduled_for)->toBe('2026-11-03 14:30:00.123456')
        ->and($this->db->table('actuator_states')->get()->toArray())->toEqual($before)
        ->and($this->db->table('sync_outbox')->where('event_uuid', $timed['command_uuid'])->count())->toBe(0);
    CarbonImmutable::setTestNow('2026-12-20T12:00:00Z');
    expect($this->registrations->register($this->site, 'edge_main', $timed))->toBe([...$receipt, 'status' => 'duplicate']);
})->with([1000, 15000, 86400000]);

it('rolls back timed facts if occurrence persistence fails without leaving a command', function () {
    $timed = AutomationRegistrationFixture::timedIntent($this->intent, 15000);
    $this->db->unprepared("CREATE TRIGGER synthetic_timed_failure BEFORE INSERT ON automation_executions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic timed failure'");
    try {
        expect(fn () => $this->registrations->register($this->site, 'edge_main', $timed))->toThrow(QueryException::class);
        expect($this->db->table('actuator_commands')->where('command_uuid', $timed['command_uuid'])->count())->toBe(0)
            ->and($this->db->table('local_command_registrations')->where('site_key', $this->site)->count())->toBe(0)
            ->and($this->db->table('automation_executions')->where('execution_uuid', $timed['actor']['execution_uuid'])->count())->toBe(0);
    } finally {
        $this->db->unprepared('DROP TRIGGER synthetic_timed_failure');
    }
    expect($this->registrations->register($this->site, 'edge_main', $timed)['status'])->toBe('registered');
});
