<?php

use App\Repositories\Core\ControlRepository;
use App\Repositories\Core\LocalCommandRegistrationRepository;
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
    $this->db = LocalCommandMariaDbFixture::connect(
        (int) getenv('HYDROBOX_LOCAL_COMMAND_TEST_PORT'),
        (string) getenv('HYDROBOX_LOCAL_COMMAND_TEST_MARKER'),
    );
    $this->intent = json_decode(file_get_contents(base_path('docs/sync/local-command/v1/golden_registrations.json')),
        true, flags: JSON_THROW_ON_ERROR)['valid'][0]['registration'];
    $this->intent['command_uuid'] = (string) Str::uuid();
});

afterEach(function () {
    CarbonImmutable::setTestNow();
    DB::disconnect('local_registration_test');
});

it('resolves real concurrent UUID admission without replay or partial registration', function (string $winner, string $workerMode, int $status) {
    $intent = $this->intent;
    $uuid = $intent['command_uuid'];
    $command = ['command_uuid' => $uuid, 'actuator_key' => 'fan', 'command_key' => 'set_state',
        'target_state' => 1, 'expires_at' => '2026-10-24T12:00:05.000Z'];
    $input = new InputStream;
    $worker = new Process([PHP_BINARY, base_path('scripts/local-command-test-worker.php')], base_path());
    $worker->setTimeout(30)->setInput($input);
    $input->write(json_encode(['port' => (int) getenv('HYDROBOX_LOCAL_COMMAND_TEST_PORT'),
        'marker' => getenv('HYDROBOX_LOCAL_COMMAND_TEST_MARKER'), 'mode' => $workerMode,
        'intent' => $intent, 'command' => $command], JSON_THROW_ON_ERROR)."\n");
    try {
        $worker->start();
        expect($worker->waitUntil(fn ($type, $buffer) => str_contains($buffer, "READY\n")))->toBeTrue();
        $receipt = null;
        if ($winner === 'central') {
            app(ControlRepository::class)->createCommand($command);
        } else {
            if ($winner === 'different_actor') {
                $intent['actor']['generation'] = (string) Str::uuid();
            }
            $receipt = app(LocalCommandRegistrationRepository::class)->register('university-lab', 'edge_main', $intent);
        }
        $input->write("continue\n");
        $input->close();
        $worker->wait();
        expect($worker->getExitCode())->toBe(0);
        $lines = explode("\n", trim($worker->getOutput()));
        $result = json_decode(end($lines), true, flags: JSON_THROW_ON_ERROR);
        expect($result['status'])->toBe($status);
        if ($status === 200) {
            expect($result['receipt'])->toBe([...$receipt, 'status' => 'duplicate']);
        } else {
            expect($result['code'])->toBe('request.idempotency_conflict');
        }
        expect($this->db->table('actuator_commands')->where('command_uuid', $uuid)->count())->toBe(1);
        $id = $this->db->table('actuator_commands')->where('command_uuid', $uuid)->value('actuator_command_id');
        expect($this->db->table('local_command_registrations')->where('actuator_command_id', $id)->count())->toBe($winner === 'central' ? 0 : 1)
            ->and($this->db->table('sync_outbox')->where('event_uuid', $uuid)->count())->toBe($winner === 'central' ? 1 : 0)
            ->and($this->db->table('actuator_commands')->where('command_uuid', $uuid)->value('status_key'))->toBe('pending');
    } finally {
        $input->close();
        if ($worker->isRunning()) {
            $worker->stop(0);
        }
    }
})->with(['identical retry' => ['local', 'local', 200],
    'different local actor' => ['different_actor', 'local', 409],
    'central wins UUID' => ['central', 'local', 409],
    'local wins UUID' => ['local', 'central', 409]]);

it('rolls back the local parent on a real MariaDB receipt insertion failure', function () {
    $uuid = $this->intent['command_uuid'];
    $this->db->unprepared("CREATE TRIGGER synthetic_registration_failure BEFORE INSERT ON local_command_registrations FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic receipt failure'");
    try {
        try {
            app(LocalCommandRegistrationRepository::class)->register('university-lab', 'edge_main', $this->intent);
            $this->fail('A failed receipt must not commit a parent command.');
        } catch (QueryException) {
            expect($this->db->table('actuator_commands')->where('command_uuid', $uuid)->count())->toBe(0)
                ->and($this->db->table('sync_outbox')->where('event_uuid', $uuid)->count())->toBe(0);
        }
    } finally {
        $this->db->unprepared('DROP TRIGGER synthetic_registration_failure');
    }
});
