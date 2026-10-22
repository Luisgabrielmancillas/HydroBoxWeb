<?php

use App\Models\User;
use App\Services\Auth\AccountLifecycleService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $port = getenv('HYDROBOX_ACCOUNT_TEST_PORT');
    $marker = getenv('HYDROBOX_ACCOUNT_TEST_MARKER');
    if ($port === false || $marker === false) {
        $this->markTestSkipped('Explicit ephemeral authentication database required.');
    }
    if (! ctype_digit($port) || (int) $port < 1024 || (int) $port > 65535 || (int) $port === 3306) {
        throw new RuntimeException('Use the random loopback port of the isolated account fixture.');
    }
    config(['database.default' => 'account_test', 'database.connections.account_test' => [
        'driver' => 'mysql', 'host' => '127.0.0.1', 'port' => (int) $port,
        'database' => 'account_test', 'username' => 'root', 'password' => '',
        'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'strict' => true,
    ]]);
    // No migration or mutation before verifying ownership of the disposable DB.
    expect(DB::table('fixture_guard')->value('marker'))->toBe($marker);
    if (! Schema::hasTable('users')) {
        foreach ([
            '0001_01_01_000000_create_users_table.php',
            '2025_11_03_193540_add_role_to_users_table.php',
            '2025_11_07_052525_add_estado_to_users_table.php',
            '2025_11_20_213216_create_personal_access_tokens_table.php',
            '2026_09_06_000000_create_api_site_memberships_table.php',
            '2026_09_15_000000_create_api_refresh_tokens_table.php',
            '2026_09_26_000000_create_api_camera_sessions_table.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
    }
    DB::table('users')->delete(); // Synthetic rows only, after marker check.
});

it('serializes simultaneous self deactivations and preserves the last administrator', function (bool $siteScoped) {
    $first = User::factory()->create(['role' => 'admin']);
    $second = User::factory()->create(['role' => 'admin']);
    if ($siteScoped) {
        // A third active admin elsewhere must not bypass this site's invariant.
        $foreign = User::factory()->create(['role' => 'admin']);
        foreach ([$first, $second, $foreign] as $user) {
            DB::table('api_site_memberships')->insert([
                'user_id' => $user->id, 'site_key' => $user->is($foreign) ? 'foreign-site' : 'test-site',
                'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
    $db = DB::connection();
    $db->beginTransaction();
    app(AccountLifecycleService::class)->deactivateOwn($first, 'password');
    $worker = new Process([PHP_BINARY, '-r', <<<'PHP'
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->loadEnvironmentFrom('.env.testing.example');
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default'=>'account_test','database.connections.account_test'=>[
    'driver'=>'mysql','host'=>'127.0.0.1','port'=>(int)$argv[2],
    'database'=>'account_test','username'=>'root','password'=>'','strict'=>true,
]]);
if (Illuminate\Support\Facades\DB::table('fixture_guard')->value('marker') !== $argv[3]) { exit(2); }
$user = App\Models\User::findOrFail((int)$argv[4]);
echo "READY\n"; flush();
try { app(App\Services\Auth\AccountLifecycleService::class)->deactivateOwn($user, 'password'); echo "UNEXPECTED\n"; exit(3); }
catch (Illuminate\Validation\ValidationException $error) { echo "PROTECTED\n"; exit(0); }
PHP, base_path(), getenv('HYDROBOX_ACCOUNT_TEST_PORT'), getenv('HYDROBOX_ACCOUNT_TEST_MARKER'), (string) $second->id]);
    $worker->setTimeout(15);
    try {
        $worker->start();
        expect($worker->waitUntil(fn ($type, $output) => str_contains($output, 'READY')))->toBeTrue();
        $deadline = microtime(true) + 5;
        do {
            $waiting = (int) $db->selectOne("SELECT COUNT(*) AS waiting FROM information_schema.INNODB_LOCK_WAITS w JOIN information_schema.INNODB_TRX t ON t.trx_id = w.requesting_trx_id WHERE t.trx_query LIKE '%users%' AND t.trx_mysql_thread_id <> CONNECTION_ID()")->waiting;
            if ($waiting > 0) {
                break;
            }
            usleep(20000);
        } while (microtime(true) < $deadline);
        expect($waiting)->toBeGreaterThan(0);
        $db->commit();
        $worker->wait();
        expect($worker->getExitCode())->toBe(0)->and($worker->getOutput())->toContain('PROTECTED');
        expect($first->fresh()->estado)->toBe('Inactivo')->and($second->fresh()->estado)->toBe('Activo');
        expect(User::count())->toBe($siteScoped ? 3 : 2);
    } finally {
        if ($db->transactionLevel() > 0) {
            $db->rollBack();
        }
        $worker->stop(1);
    }
})->with(['global account guard' => false, 'site account guard' => true]);

it('provisions membership with status on the authentication DB and retains membership creation history', function () {
    config(['hydrobox.core_site_key' => 'test-site']);
    $admin = User::factory()->create(['role' => 'admin']);
    $pending = User::factory()->create(['estado' => 'Solicitado']);
    DB::table('api_site_memberships')->insert([
        'user_id' => $admin->id, 'site_key' => 'test-site', 'is_active' => true,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $service = app(AccountLifecycleService::class);
    $service->setOtherStatus($admin, $pending, 'Activo');
    expect($pending->fresh()->estado)->toBe('Activo');
    $membership = DB::table('api_site_memberships')->where('user_id', $pending->id);
    expect((bool) $membership->value('is_active'))->toBeTrue();
    $created = '2020-01-01 00:00:00';
    $membership->update(['created_at' => $created, 'is_active' => false]);
    $service->setOtherStatus($admin, $pending, 'Inactivo');
    $service->setOtherStatus($admin, $pending, 'Activo');
    expect($membership->value('created_at'))->toBe($created);
    expect((bool) $membership->value('is_active'))->toBeTrue();
    expect($membership->count())->toBe(1);
});
