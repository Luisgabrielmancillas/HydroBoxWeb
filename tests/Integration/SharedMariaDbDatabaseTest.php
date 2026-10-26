<?php

use App\Models\User;
use App\Services\Auth\AdminAccountService;
use App\Services\Auth\HumanTokenService;
use App\Services\Auth\OwnProfileService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

uses(TestCase::class);

it('runs prefixed Laravel accounts and relations beside unchanged Core tables on MariaDB', function () {
    $port = getenv('HYDROBOX_ACCOUNT_TEST_PORT');
    $marker = getenv('HYDROBOX_ACCOUNT_TEST_MARKER');
    if ($port === false || $marker === false) {
        $this->markTestSkipped('Explicit ephemeral authentication database required.');
    }
    if (! ctype_digit($port) || (int) $port < 1024 || (int) $port > 65535 || (int) $port === 3306) {
        throw new RuntimeException('Only the isolated random loopback fixture port is allowed.');
    }
    $host = getenv('HYDROBOX_ACCOUNT_TEST_HOST') ?: '127.0.0.1';
    if (! in_array($host, ['127.0.0.1', 'host.docker.internal'], true)) {
        throw new RuntimeException('Only the isolated local fixture host is allowed.');
    }
    $core = config('database.connections.hydrobox_core');
    $web = config('database.connections.hydrobox_web');
    expect($web)->toBe([...$core, 'prefix' => 'web_']);
    $fixture = [
        'driver' => 'mariadb', 'host' => $host, 'port' => (int) $port,
        'database' => 'account_test', 'username' => 'root', 'password' => '',
        'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'strict' => true,
        'prefix_indexes' => true,
    ];
    config(['database.connections.shared_core_test' => $fixture]);
    $core = DB::connection('shared_core_test');
    expect($core->table('fixture_guard')->value('marker'))->toBe($marker);
    if (! $core->getSchemaBuilder()->hasTable('users')) {
        $core->getSchemaBuilder()->create('users', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('role_id');
        });
        $core->table('users')->insert(['id' => 1, 'role_id' => 1]);
    }
    $before = $core->table('users')->orderBy('id')->get()->toJson();
    config([
        'database.default' => 'shared_web_test',
        'database.connections.shared_web_test' => [...$fixture, 'prefix' => $web['prefix']],
        'hydrobox.core_connection' => 'shared_core_test',
        'hydrobox.core_site_key' => 'university-lab',
    ]);
    expect(Artisan::call('migrate', ['--database' => 'shared_web_test', '--force' => true]))->toBe(0);
    expect($core->getSchemaBuilder()->hasTable('api_idempotency_records'))->toBeTrue()
        ->and(DB::connection()->getSchemaBuilder()->hasTable('api_idempotency_records'))->toBeFalse();
    $user = User::factory()->create(['role' => 'admin', 'password' => Hash::make('synthetic-local-db-test')]);
    DB::table('api_site_memberships')->insert([
        'user_id' => $user->id, 'site_key' => 'university-lab', 'is_active' => true,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $foreignKeys = DB::connection()->getSchemaBuilder()->getForeignKeys('api_site_memberships');
    expect($foreignKeys[0]['foreign_table'])->toBe('web_users');
    $pair = app(HumanTokenService::class)->issue($user, 'synthetic-shared-db-test');
    expect(DB::table('api_refresh_tokens')->where('user_id', $user->id)->count())->toBe(1)
        ->and(DB::table('personal_access_tokens')->count())->toBe(1);
    $user->withAccessToken(PersonalAccessToken::findToken($pair['access_token']));
    $other = User::factory()->create();
    DB::table('api_site_memberships')->insert([
        'user_id' => $other->id, 'site_key' => 'university-lab', 'is_active' => true,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    expect(app(OwnProfileService::class)->read($user, 'university-lab')->api_uuid)->toBe($user->api_uuid)
        ->and(app(AdminAccountService::class)->page($user, 'university-lab', [])['items'])->toHaveCount(1);
    $this->post('/login', ['email' => $user->email, 'password' => 'synthetic-local-db-test'])->assertRedirect();
    $this->assertAuthenticatedAs($user);
    $this->get('/profile')->assertOk();
    $this->post('/logout')->assertRedirect('/');
    $this->assertGuest();
    expect($core->table('users')->orderBy('id')->get()->toJson())->toBe($before)
        ->and(DB::table('users')->where('id', $user->id)->value('api_uuid'))->toBe($user->api_uuid)
        ->and($pair['access_token'])->not->toBeEmpty();
});
