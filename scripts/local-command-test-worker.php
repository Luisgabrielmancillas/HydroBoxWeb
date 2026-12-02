<?php

use App\Exceptions\ApiV1Exception;
use App\Repositories\Core\ControlAuthorityRepository;
use App\Repositories\Core\ControlRepository;
use App\Repositories\Core\LocalCommandRegistrationRepository;
use App\Repositories\Core\SyncIngestRepository;
use App\Support\SyncV1\SyncContractException;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Tests\Support\LocalCommandMariaDbFixture;

// Disposable MariaDB concurrency worker, not an application entry point.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->loadEnvironmentFrom('.env.testing.example');
$app->make(Kernel::class)->bootstrap();

try {
    $input = json_decode(fgets(STDIN, 8192), true, flags: JSON_THROW_ON_ERROR);
    $db = LocalCommandMariaDbFixture::connect($input['port'], $input['marker']);
    $paused = false;
    $mode = $input['mode'];
    $db->listen(function ($event) use (&$paused, $mode): void {
        // Pause AFTER the real empty lookup so another connection can win.
        // No sleeps, metadata lock detector, simulated SQL or timing assumption.
        if (! in_array($mode, ['authority', 'authority_command', 'calendar', 'omission', 'policy_omission'], true) && ! $paused && str_contains($event->sql, 'from `actuator_commands` as `ac`')) {
            $paused = true;
            echo "READY\n";
            fflush(STDOUT);
            if (trim((string) fgets(STDIN)) !== 'continue') {
                throw new RuntimeException('Fixture barrier was not released.');
            }
        }
    });
    if (in_array($input['mode'], ['authority', 'authority_command', 'calendar', 'omission', 'policy_omission'], true)) {
        echo 'THREAD:'.$db->selectOne('SELECT CONNECTION_ID() AS id')->id."\n";
        echo "READY\n";
        fflush(STDOUT);
        if (trim((string) fgets(STDIN)) !== 'continue') {
            throw new RuntimeException('Fixture barrier was not released.');
        }
        if (in_array($mode, ['omission', 'policy_omission'], true)) {
            CarbonImmutable::setTestNow($mode === 'policy_omission' ? '2026-11-06T12:20:00.000Z' : '2026-11-05T12:00:00.000Z');
            $result = ['status' => 202, 'receipts' => app(SyncIngestRepository::class)->ingest($input['site_key'], 'edge_main', $input['batch'])];
        } elseif ($mode === 'calendar') {
            CarbonImmutable::setTestNow('2026-11-04T12:00:00.000Z');
            $receipt = app(LocalCommandRegistrationRepository::class)->register($input['site_key'], 'edge_main', $input['intent']);
            $result = ['status' => $receipt['status'] === 'registered' ? 201 : 200, 'receipt' => $receipt];
        } elseif ($mode === 'authority_command') {
            config(['hydrobox.core_site_key' => $input['site_key']]);
            app(ControlRepository::class)->createAuthorityCommand($input['command']);
            $result = ['status' => 202];
        } else {
            $receipt = app(ControlAuthorityRepository::class)->register($input['change']);
            $result = ['status' => $receipt['status'] === 'registered' ? 201 : 200, 'receipt' => $receipt];
        }
    } elseif ($input['mode'] === 'local') {
        $receipt = app(LocalCommandRegistrationRepository::class)
            ->register('university-lab', 'edge_main', $input['intent']);
        $result = ['status' => $receipt['status'] === 'registered' ? 201 : 200, 'receipt' => $receipt];
    } elseif ($input['mode'] === 'central') {
        app(ControlRepository::class)->createCommand($input['command']);
        $result = ['status' => 202];
    } else {
        throw new RuntimeException('Unknown fixture mode.');
    }
} catch (ApiV1Exception $error) {
    $result = ['status' => $error->status, 'code' => $error->errorCode];
} catch (SyncContractException $error) {
    $result = ['status' => 409, 'code' => $error->errorCode];
} catch (Throwable) {
    fwrite(STDERR, "Disposable registration worker failed.\n");
    exit(2);
}
echo json_encode($result, JSON_THROW_ON_ERROR)."\n";
