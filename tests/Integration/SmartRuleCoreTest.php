<?php

use App\Exceptions\ApiV1Exception;
use App\Repositories\Core\SmartRuleRepository;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $port = getenv('HYDROBOX_SMART_RULE_TEST_PORT');
    $marker = getenv('HYDROBOX_SMART_RULE_TEST_MARKER');
    if ($port === false || $marker === false) {
        $this->markTestSkipped('Explicit ephemeral Core v7 fixture is required.');
    }
    if (! ctype_digit($port) || (int) $port < 1024 || (int) $port > 65535 || (int) $port === 3306) {
        throw new RuntimeException('Use the random loopback port of the isolated test container.');
    }
    config()->set('database.connections.smart_rule_test', [
        'driver' => 'mysql', 'host' => '127.0.0.1', 'port' => (int) $port,
        'database' => 'hydrobox', 'username' => 'root', 'password' => '',
        'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'strict' => true,
    ]);
    config()->set('hydrobox.core_connection', 'smart_rule_test');
    $db = DB::connection('smart_rule_test');
    // No mutation until the fixture's random marker was verified. Never default
    // to the development connection or use credentials from local .env.
    expect($db->table('smart_rule_test_guard')->value('marker'))->toBe($marker);
    expect((int) $db->table('schema_versions')->max('version_number'))->toBe(7);
    $db->table('smart_rules')->delete();
});

function coreSmartDefinition(): array
{
    return [
        'rule_uuid' => '88888888-8888-4888-8888-888888888888', 'name' => 'Core test',
        'sensor_key' => 'air_temperature', 'direction' => 'above', 'threshold' => '99999999.9999',
        'hysteresis' => '0.0001', 'debounce_seconds' => 3600, 'cooldown_seconds' => 86400,
        'freshness_seconds' => 3600, 'priority' => 100, 'actuator_key' => 'fan',
        'active_state' => 1, 'inactive_state' => 0,
    ];
}

it('preserves MariaDB precision foreign keys versioning soft delete and no physical effects', function () {
    $repo = app(SmartRuleRepository::class);
    $db = DB::connection('smart_rule_test');
    $states = $db->table('actuator_states')->orderBy('actuator_id')->get()->toJson();
    $created = $repo->create(coreSmartDefinition());
    expect($created['threshold'])->toBe('99999999.9999')->and($created['hysteresis'])->toBe('0.0001')->and($created['is_enabled'])->toBeFalse();
    $updated = $repo->mutate($created['rule_uuid'], 1, ['threshold' => '-99999999.9999', 'name' => 'changed']);
    expect($updated['threshold'])->toBe('-99999999.9999')->and($updated['version'])->toBe(2);
    try {
        $repo->mutate($created['rule_uuid'], 1, ['name' => 'stale']);
        test()->fail('Stale writer must fail.');
    } catch (ApiV1Exception $exception) {
        expect($exception->status)->toBe(412);
    }
    $repo->mutate($created['rule_uuid'], 2, null);
    expect($repo->find($created['rule_uuid']))->toBeNull()->and((int) $db->table('smart_rules')->value('version'))->toBe(3);
    expect($db->table('actuator_commands')->count())->toBe(0)->and($db->table('sync_outbox')->count())->toBe(0);
    expect($db->table('actuator_states')->orderBy('actuator_id')->get()->toJson())->toBe($states);
});

it('uses real Core CHECK constraints and rejects invalid catalog writes without changing a definition', function () {
    $repo = app(SmartRuleRepository::class);
    $created = $repo->create(coreSmartDefinition());
    try {
        DB::connection('smart_rule_test')->table('smart_rules')->update(['hysteresis' => '-0.0001']);
        test()->fail('Core CHECK must reject a negative hysteresis.');
    } catch (QueryException $exception) {
        expect((string) $exception->getCode())->toBe('23000');
    }
    try {
        $repo->mutate($created['rule_uuid'], 1, ['actuator_key' => 'flora_grow_pump']);
        test()->fail('Dosing pump must fail.');
    } catch (ApiV1Exception $exception) {
        expect($exception->status)->toBe(422);
    }
    expect($repo->find($created['rule_uuid']))->toBe($created);
});

it('serializes a concurrent writer then rechecks its stale version after the lock is released', function () {
    $repo = app(SmartRuleRepository::class);
    $created = $repo->create(coreSmartDefinition());
    $db = DB::connection('smart_rule_test');
    $db->beginTransaction();
    $db->table('smart_rules')->where('rule_uuid', $created['rule_uuid'])->lockForUpdate()->first();
    $worker = new Process([PHP_BINARY, '-r', <<<'PHP'
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->loadEnvironmentFrom('.env.testing.example');
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config()->set('database.connections.lock_test', ['driver'=>'mysql','host'=>'127.0.0.1','port'=>(int)$argv[2],'database'=>'hydrobox','username'=>'root','password'=>'','strict'=>true]);
config()->set('hydrobox.core_connection', 'lock_test');
if (Illuminate\Support\Facades\DB::connection('lock_test')->table('smart_rule_test_guard')->value('marker') !== $argv[3]) { exit(2); }
echo "READY\n";
flush();
try { app(App\Repositories\Core\SmartRuleRepository::class)->mutate($argv[4], 1, ['name'=>'losing writer']); echo "UNEXPECTED\n"; exit(3); }
catch (App\Exceptions\ApiV1Exception $error) { echo $error->status."\n"; exit($error->status === 412 ? 0 : 4); }
PHP, base_path(), getenv('HYDROBOX_SMART_RULE_TEST_PORT'), getenv('HYDROBOX_SMART_RULE_TEST_MARKER'), $created['rule_uuid']]);
    $worker->setTimeout(15);
    try {
        $worker->start();
        expect($worker->waitUntil(fn ($type, $output) => str_contains($output, 'READY')))->toBeTrue();
        $deadline = microtime(true) + 5;
        do {
            $waiting = (int) $db->selectOne("SELECT COUNT(*) AS waiting FROM information_schema.INNODB_LOCK_WAITS w JOIN information_schema.INNODB_TRX t ON t.trx_id = w.requesting_trx_id WHERE t.trx_query LIKE '%smart_rules%'")->waiting;
            if ($waiting > 0) {
                break;
            }
            usleep(20000);
        } while (microtime(true) < $deadline);
        expect($waiting)->toBeGreaterThan(0);
        // This update is the winning transaction. The child must not see an
        // older repeatable-read snapshot after obtaining its FOR UPDATE lock.
        $db->table('smart_rules')->where('rule_uuid', $created['rule_uuid'])->update(['name' => 'winning writer', 'version' => 2]);
        $db->commit();
        $worker->wait();
        expect($worker->getExitCode())->toBe(0)->and($worker->getOutput())->toContain('412');
        expect($repo->find($created['rule_uuid'])['name'])->toBe('winning writer');
    } finally {
        if ($db->transactionLevel() > 0) {
            $db->rollBack();
        }
        $worker->stop(1);
    }
});
