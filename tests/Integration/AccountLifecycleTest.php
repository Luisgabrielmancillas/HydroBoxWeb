<?php

use App\Exceptions\ApiV1Exception;
use App\Models\User;
use App\Services\Auth\AccountLifecycleService;
use App\Services\Auth\AdminAccountService;
use App\Services\Auth\HumanTokenService;
use App\Services\Auth\OwnProfileService;
use App\Services\Camera\CameraSessionService;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class);

it('preserves other clients camera grants and rejects stale post-logout admissions on MariaDB', function () {
    config(['hydrobox.camera' => [
        'enabled' => true, 'relay_base_url' => 'https://media.example.test',
        'signing_key' => 'synthetic-camera-signing-key-for-tests', 'session_ttl_seconds' => 300,
        'publish_grant_ttl_seconds' => 60, 'max_sessions_per_user' => 3,
    ]]);
    $user = User::factory()->create(['role' => 'usuario']);
    $auth = app(HumanTokenService::class);
    $camera = app(CameraSessionService::class);
    $desktop = $auth->issue($user, 'synthetic-desktop');
    $mobile = $auth->issue($user, 'synthetic-mobile');
    $web = $camera->create($user, 'university-lab', (string) Str::uuid());
    $stale = clone $user;
    $stale->withAccessToken(PersonalAccessToken::findToken($desktop['access_token']));
    $first = $camera->create($stale, 'university-lab', (string) Str::uuid());
    $user->withAccessToken(PersonalAccessToken::findToken($mobile['access_token']));
    $second = $camera->create($user, 'university-lab', (string) Str::uuid());
    $auth->revokeCurrentFamily($stale);
    expect(DB::table('api_camera_sessions')->where('session_uuid', $first['session_uuid'])->value('status_key'))->toBe('closed')
        ->and(DB::table('api_camera_sessions')->whereIn('session_uuid', [$web['session_uuid'], $second['session_uuid']])->whereNull('closed_at')->count())->toBe(2)
        ->and(PersonalAccessToken::findToken($mobile['access_token']))->not->toBeNull();
    try {
        $camera->create($stale, 'university-lab', (string) Str::uuid());
        $this->fail('Retired API login created a camera grant.');
    } catch (ApiV1Exception $error) {
        expect($error->status)->toBe(401);
    }
    expect(DB::table('api_camera_sessions')->count())->toBe(3);
    $auth->revokeAllForUser($user);
    expect(DB::table('api_camera_sessions')->whereNull('closed_at')->count())->toBe(0);
});

it('upgrades and rolls back only camera ownership metadata on the guarded MariaDB fixture', function () {
    $migration = require database_path('migrations/2026_10_23_000000_add_auth_family_to_api_camera_sessions.php');
    $migration->down();
    try {
        $user = User::factory()->create();
        DB::table('api_camera_sessions')->insert([
            'session_uuid' => $uuid = (string) Str::uuid(), 'site_key' => 'university-lab',
            'user_id' => $user->id, 'idempotency_key' => (string) Str::uuid(),
            'status_key' => 'requested', 'token_hash' => hash('sha256', 'synthetic-legacy-grant'),
            'expires_at' => now()->addMinutes(5),
        ]);
    } finally {
        $migration->up();
    }
    expect(DB::table('api_camera_sessions')->where('session_uuid', $uuid)->value('auth_family_uuid'))->toBeNull()
        ->and(DB::table('api_camera_sessions')->count())->toBe(1);
});

function accountWorkerIsWaiting(Connection $observer, int $connectionId): bool
{
    // INNODB_TRX/LOCK_WAITS snapshots missed this wait on PHP/Linux while
    // SHOW ENGINE reported the exact waiting thread and record lock. Do not
    // print the status: it can contain synthetic credential row contents.
    $status = $observer->selectOne('SHOW ENGINE INNODB STATUS')->Status;
    foreach (preg_split('/(?=---TRANSACTION)/', $status) as $transaction) {
        if (str_contains($transaction, 'MariaDB thread id '.$connectionId.',') && str_contains($transaction, 'LOCK WAIT')) {
            return true;
        }
    }

    return false;
}

beforeEach(function () {
    $port = getenv('HYDROBOX_ACCOUNT_TEST_PORT');
    $marker = getenv('HYDROBOX_ACCOUNT_TEST_MARKER');
    $host = getenv('HYDROBOX_ACCOUNT_TEST_HOST') ?: '127.0.0.1';
    if ($port === false || $marker === false) {
        $this->markTestSkipped('Explicit ephemeral authentication database required.');
    }
    if (! ctype_digit($port) || (int) $port < 1024 || (int) $port > 65535 || (int) $port === 3306) {
        throw new RuntimeException('Use the random loopback port of the isolated account fixture.');
    }
    if (! in_array($host, ['127.0.0.1', 'host.docker.internal'], true)) {
        throw new RuntimeException('Only the isolated local fixture host is allowed.');
    }
    config(['database.default' => 'account_test', 'database.connections.account_test' => [
        'driver' => 'mysql', 'host' => $host, 'port' => (int) $port,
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
            '2026_10_21_000000_add_personal_profile_to_users_table.php',
            '2026_10_22_000000_create_api_account_creations_table.php',
            '2026_10_23_000000_add_auth_family_to_api_camera_sessions.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
    }
    // Sanctum's polymorphic access tokens have no user foreign key.
    DB::table('personal_access_tokens')->delete();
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
    config(['database.connections.account_observer' => config('database.connections.account_test')]);
    $observer = DB::connection('account_observer');
    expect($observer->selectOne("SELECT ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'account_test' AND TABLE_NAME = 'users'")->engine)->toBe('InnoDB');
    $db->beginTransaction();
    app(AccountLifecycleService::class)->deactivateOwn($first, 'password');
    $worker = new Process([PHP_BINARY, '-r', <<<'PHP'
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->loadEnvironmentFrom('.env.testing.example');
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default'=>'account_test','database.connections.account_test'=>[
    'driver'=>'mysql','host'=>$argv[5],'port'=>(int)$argv[2],
    'database'=>'account_test','username'=>'root','password'=>'','strict'=>true,
]]);
if (Illuminate\Support\Facades\DB::table('fixture_guard')->value('marker') !== $argv[3]) { exit(2); }
$user = App\Models\User::findOrFail((int)$argv[4]);
echo 'READY:'.Illuminate\Support\Facades\DB::selectOne('SELECT CONNECTION_ID() AS id')->id."\n"; flush();
try { app(App\Services\Auth\AccountLifecycleService::class)->deactivateOwn($user, 'password'); echo "UNEXPECTED\n"; exit(3); }
catch (Illuminate\Validation\ValidationException $error) { echo "PROTECTED\n"; exit(0); }
PHP, base_path(), getenv('HYDROBOX_ACCOUNT_TEST_PORT'), getenv('HYDROBOX_ACCOUNT_TEST_MARKER'), (string) $second->id, getenv('HYDROBOX_ACCOUNT_TEST_HOST') ?: '127.0.0.1']);
    $worker->setTimeout(15);
    try {
        $worker->start();
        expect($worker->waitUntil(fn ($type, $output) => str_contains($output, 'READY')))->toBeTrue();
        $this->assertSame(1, preg_match('/READY:([0-9]+)/', $worker->getOutput(), $ready));
        $workerConnection = (int) $ready[1];
        $deadline = microtime(true) + 5;
        do {
            $waiting = accountWorkerIsWaiting($observer, $workerConnection);
            if ($waiting > 0) {
                break;
            }
            usleep(20000);
        } while (microtime(true) < $deadline);
        $this->assertTrue($waiting, 'No record-lock wait observed for the isolated worker.');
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

it('upgrades existing personal accounts on MariaDB without guessing names or altering credentials', function () {
    $user = User::factory()->create(['name' => str_repeat('á', 255)]);
    $fields = ['name', 'api_uuid', 'email', 'password', 'estado', 'role'];
    $before = (array) DB::table('users')->where('id', $user->id)->first($fields);
    $migration = require database_path('migrations/2026_10_21_000000_add_personal_profile_to_users_table.php');
    $migration->down();
    $migration->up();
    expect((array) DB::table('users')->where('id', $user->id)->first($fields))->toBe($before);
    $user->refresh();
    expect($user->first_name)->toBeNull()->and($user->paternal_last_name)->toBeNull()
        ->and($user->maternal_last_name)->toBeNull()->and($user->phone)->toBeNull()
        ->and((int) $user->account_version)->toBe(1);
});

it('serializes own profile writes and refresh against a committed password change', function (string $operation) {
    $user = User::factory()->create();
    $tokens = app(HumanTokenService::class)->issue($user, 'synthetic-integration');
    config(['database.connections.account_observer' => config('database.connections.account_test')]);
    $observer = DB::connection('account_observer');
    $db = DB::connection();
    $db->beginTransaction();
    $profiles = app(OwnProfileService::class);
    if ($operation === 'profile') {
        $profiles->update($user, $user->api_uuid, 1, ['phone' => '1234']);
    } else {
        $profiles->changePassword($user, $user->api_uuid, 1, [
            'current_password' => 'password', 'password' => 'new-password', 'password_confirmation' => 'new-password',
        ]);
    }
    $expectedStatus = $operation === 'profile' ? 412 : 401;
    $worker = new Process([PHP_BINARY, '-r', <<<'PHP'
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->loadEnvironmentFrom('.env.testing.example');
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default'=>'account_test','database.connections.account_test'=>[
    'driver'=>'mysql','host'=>$argv[4],'port'=>(int)$argv[2],
    'database'=>'account_test','username'=>'root','password'=>'','strict'=>true,
]]);
if (Illuminate\Support\Facades\DB::table('fixture_guard')->value('marker') !== $argv[3]) { exit(2); }
$input = json_decode(file_get_contents('php://stdin'), true, flags: JSON_THROW_ON_ERROR);
$user = App\Models\User::findOrFail($input['id']);
echo 'READY:'.Illuminate\Support\Facades\DB::selectOne('SELECT CONNECTION_ID() AS id')->id."\n"; flush();
try {
    if ($input['operation'] === 'profile') {
        app(App\Services\Auth\OwnProfileService::class)->update($user, $input['uuid'], 1, ['phone'=>'5678']);
    } else {
        app(App\Services\Auth\HumanTokenService::class)->rotate($input['refresh']);
    }
    echo "UNEXPECTED\n"; exit(3);
} catch (App\Exceptions\ApiV1Exception $error) { echo 'STATUS:'.$error->status."\n"; exit($error->status === $input['expected'] ? 0 : 4); }
PHP, base_path(), getenv('HYDROBOX_ACCOUNT_TEST_PORT'), getenv('HYDROBOX_ACCOUNT_TEST_MARKER'), getenv('HYDROBOX_ACCOUNT_TEST_HOST') ?: '127.0.0.1']);
    // Synthetic refresh token stays off the process command line and test output.
    $worker->setInput(json_encode(['id' => $user->id, 'uuid' => $user->api_uuid, 'operation' => $operation,
        'refresh' => $tokens['refresh_token'], 'expected' => $expectedStatus], JSON_THROW_ON_ERROR));
    $worker->setTimeout(15);
    try {
        $worker->start();
        expect($worker->waitUntil(fn ($type, $output) => str_contains($output, 'READY')))->toBeTrue();
        $this->assertSame(1, preg_match('/READY:([0-9]+)/', $worker->getOutput(), $ready));
        $deadline = microtime(true) + 5;
        do {
            $waiting = accountWorkerIsWaiting($observer, (int) $ready[1]);
            if ($waiting) {
                break;
            }
            usleep(20000);
        } while (microtime(true) < $deadline);
        $this->assertTrue($waiting, 'Expected the second operation to wait for the owning account lock.');
        $db->commit();
        $worker->wait();
        expect($worker->getExitCode())->toBe(0)->and($worker->getOutput())->toContain('STATUS:'.$expectedStatus);
        expect((int) $user->refresh()->account_version)->toBe(2);
        if ($operation === 'profile') {
            expect($user->phone)->toBe('1234');
        } else {
            expect(DB::table('personal_access_tokens')->count())->toBe(0)
                ->and(DB::table('api_refresh_tokens')->whereNull('revoked_at')->count())->toBe(0);
        }
    } finally {
        if ($db->transactionLevel() > 0) {
            $db->rollBack();
        }
        $worker->stop(1);
    }
})->with(['profile', 'password-refresh']);

it('serializes administrative creation against duplicate admission and actor deactivation', function (string $mode) {
    config(['hydrobox.core_site_key' => 'test-site']);
    $actor = User::factory()->create(['role' => 'admin']);
    $other = User::factory()->create(['role' => 'admin']);
    foreach ([$actor, $other] as $admin) {
        DB::table('api_site_memberships')->insert(['user_id' => $admin->id, 'site_key' => 'test-site', 'is_active' => true]);
    }
    $pair = app(HumanTokenService::class)->issue($actor, 'synthetic-creation');
    $token = PersonalAccessToken::findToken($pair['access_token']);
    $actor->withAccessToken($token);
    $key = (string) Str::uuid();
    $input = ['name' => 'Synthetic created account', 'email' => 'created@example.test', 'role_key' => 'operator',
        'password' => 'synthetic-new-password', 'password_confirmation' => 'synthetic-new-password'];
    config(['database.connections.account_observer' => config('database.connections.account_test')]);
    $observer = DB::connection('account_observer');
    $db = DB::connection();
    $db->beginTransaction();
    if ($mode === 'duplicate') {
        $first = app(AdminAccountService::class)->create($actor, 'test-site', $key, $input);
        expect($first['already_completed'])->toBeFalse();
    } else {
        app(AccountLifecycleService::class)->deactivateOwn($actor, 'password');
    }
    $worker = new Process([PHP_BINARY, '-r', <<<'PHP'
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->loadEnvironmentFrom('.env.testing.example');
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['hydrobox.core_site_key'=>'test-site','database.default'=>'account_test','database.connections.account_test'=>[
    'driver'=>'mysql','host'=>$argv[4],'port'=>(int)$argv[2],
    'database'=>'account_test','username'=>'root','password'=>'','strict'=>true,
]]);
if (Illuminate\Support\Facades\DB::table('fixture_guard')->value('marker') !== $argv[3]) { exit(2); }
$input = json_decode(file_get_contents('php://stdin'), true, flags: JSON_THROW_ON_ERROR);
$actor = App\Models\User::findOrFail($input['actor']);
$actor->withAccessToken(Laravel\Sanctum\PersonalAccessToken::findOrFail($input['token']));
echo 'READY:'.Illuminate\Support\Facades\DB::selectOne('SELECT CONNECTION_ID() AS id')->id."\n"; flush();
try {
    $result = app(App\Services\Auth\AdminAccountService::class)->create($actor, 'test-site', $input['key'], $input['fields']);
    if ($input['mode'] === 'duplicate' && $result['already_completed']) { echo "DEDUPLICATED\n"; exit(0); }
    echo "UNEXPECTED\n"; exit(3);
} catch (App\Exceptions\ApiV1Exception $error) {
    if ($input['mode'] === 'deactivate' && $error->status === 401) { echo "REVOKED\n"; exit(0); }
    exit(4);
}
PHP, base_path(), getenv('HYDROBOX_ACCOUNT_TEST_PORT'), getenv('HYDROBOX_ACCOUNT_TEST_MARKER'), getenv('HYDROBOX_ACCOUNT_TEST_HOST') ?: '127.0.0.1']);
    $worker->setInput(json_encode(['actor' => $actor->id, 'token' => $token->id, 'key' => $key, 'fields' => $input, 'mode' => $mode], JSON_THROW_ON_ERROR));
    $worker->setTimeout(15);
    try {
        $worker->start();
        expect($worker->waitUntil(fn ($type, $output) => str_contains($output, 'READY')))->toBeTrue();
        $this->assertSame(1, preg_match('/READY:([0-9]+)/', $worker->getOutput(), $ready));
        $deadline = microtime(true) + 5;
        do {
            $waiting = accountWorkerIsWaiting($observer, (int) $ready[1]);
            if ($waiting) {
                break;
            }
            usleep(20000);
        } while (microtime(true) < $deadline);
        $this->assertTrue($waiting, 'Creation must wait for the administrative fence.');
        $db->commit();
        $worker->wait();
        expect($worker->getExitCode())->toBe(0)->and($worker->getOutput())->toContain($mode === 'duplicate' ? 'DEDUPLICATED' : 'REVOKED');
        expect(DB::table('api_account_creations')->count())->toBe($mode === 'duplicate' ? 1 : 0)
            ->and(User::where('email', 'created@example.test')->count())->toBe($mode === 'duplicate' ? 1 : 0)
            ->and(DB::table('api_site_memberships')->count())->toBe($mode === 'duplicate' ? 3 : 2);
    } finally {
        if ($db->transactionLevel() > 0) {
            $db->rollBack();
        }
        $worker->stop(1);
    }
})->with(['duplicate', 'deactivate']);

it('serializes account writes against stale versions and mutually deactivating administrators', function (string $mode) {
    config(['hydrobox.core_site_key' => 'test-site']);
    $first = User::factory()->create(['role' => 'admin']);
    $second = User::factory()->create(['role' => 'admin']);
    $target = User::factory()->create();
    foreach ([$first, $second, $target] as $user) {
        DB::table('api_site_memberships')->insert(['user_id' => $user->id, 'site_key' => 'test-site', 'is_active' => true]);
    }
    foreach ([$first, $second] as $admin) {
        $pair = app(HumanTokenService::class)->issue($admin, 'synthetic-admin-write');
        $admin->withAccessToken(PersonalAccessToken::findToken($pair['access_token']));
    }
    $workerActor = $mode === 'mutual-deactivation' ? $second : $first;
    $workerTarget = $mode === 'mutual-deactivation' ? $first : $target;
    $etag = OwnProfileService::etag($workerTarget);
    config(['database.connections.account_observer' => config('database.connections.account_test')]);
    $observer = DB::connection('account_observer');
    $db = DB::connection();
    $db->beginTransaction();
    $service = app(AdminAccountService::class);
    if ($mode === 'mutual-deactivation') {
        $service->deactivate($first, 'test-site', $second->api_uuid, OwnProfileService::etag($second));
    } else {
        $service->update($first, 'test-site', $target->api_uuid, OwnProfileService::etag($target), ['phone' => '1234']);
    }
    $worker = new Process([PHP_BINARY, '-r', <<<'PHP'
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->loadEnvironmentFrom('.env.testing.example');
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['hydrobox.core_site_key'=>'test-site','database.default'=>'account_test','database.connections.account_test'=>[
    'driver'=>'mysql','host'=>$argv[4],'port'=>(int)$argv[2],
    'database'=>'account_test','username'=>'root','password'=>'','strict'=>true,
]]);
if (Illuminate\Support\Facades\DB::table('fixture_guard')->value('marker') !== $argv[3]) { exit(2); }
$input = json_decode(file_get_contents('php://stdin'), true, flags: JSON_THROW_ON_ERROR);
$actor = App\Models\User::findOrFail($input['actor']);
$actor->withAccessToken(Laravel\Sanctum\PersonalAccessToken::findOrFail($input['token']));
echo 'READY:'.Illuminate\Support\Facades\DB::selectOne('SELECT CONNECTION_ID() AS id')->id."\n"; flush();
try {
    $service = app(App\Services\Auth\AdminAccountService::class);
    if ($input['mode'] === 'mutual-deactivation') {
        $service->deactivate($actor, 'test-site', $input['target'], $input['etag']);
    } else {
        $service->resetPassword($actor, 'test-site', $input['target'], $input['etag'], ['password'=>'new-synthetic-password', 'password_confirmation'=>'new-synthetic-password']);
    }
    echo "UNEXPECTED\n"; exit(3);
} catch (App\Exceptions\ApiV1Exception $error) {
    echo 'STATUS:'.$error->status."\n";
    exit($error->status === ($input['mode'] === 'mutual-deactivation' ? 401 : 412) ? 0 : 4);
}
PHP, base_path(), getenv('HYDROBOX_ACCOUNT_TEST_PORT'), getenv('HYDROBOX_ACCOUNT_TEST_MARKER'), getenv('HYDROBOX_ACCOUNT_TEST_HOST') ?: '127.0.0.1']);
    $worker->setInput(json_encode(['actor' => $workerActor->id, 'token' => $workerActor->currentAccessToken()->id,
        'target' => $workerTarget->api_uuid, 'etag' => $etag, 'mode' => $mode], JSON_THROW_ON_ERROR));
    $worker->setTimeout(15);
    try {
        $worker->start();
        expect($worker->waitUntil(fn ($type, $output) => str_contains($output, 'READY')))->toBeTrue();
        $this->assertSame(1, preg_match('/READY:([0-9]+)/', $worker->getOutput(), $ready));
        $deadline = microtime(true) + 5;
        do {
            $waiting = accountWorkerIsWaiting($observer, (int) $ready[1]);
            if ($waiting) {
                break;
            }
            usleep(20000);
        } while (microtime(true) < $deadline);
        $this->assertTrue($waiting, 'The second account write must wait on the administrative fence.');
        $db->commit();
        $worker->wait();
        expect($worker->getExitCode())->toBe(0)->and($worker->getOutput())->toContain('STATUS:'.($mode === 'mutual-deactivation' ? 401 : 412));
        expect($first->fresh()->estado)->toBe('Activo')->and(User::count())->toBe(3);
        if ($mode === 'mutual-deactivation') {
            expect($second->fresh()->estado)->toBe('Inactivo')
                ->and(User::where('role', 'admin')->where('estado', 'Activo')->count())->toBe(1);
        } else {
            expect($target->refresh()->phone)->toBe('1234')->and((int) $target->account_version)->toBe(2)
                ->and(Hash::check('password', $target->password))->toBeTrue();
        }
    } finally {
        if ($db->transactionLevel() > 0) {
            $db->rollBack();
        }
        $worker->stop(1);
    }
})->with(['stale-reset', 'mutual-deactivation']);
