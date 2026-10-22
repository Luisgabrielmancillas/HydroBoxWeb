<?php

use App\Models\User;
use App\Services\Auth\AccountLifecycleService;
use App\Services\Auth\HumanTokenService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

function lifecycleMembership(User $user, string $site = 'test-site', bool $active = true): void
{
    DB::table('api_site_memberships')->insert([
        'user_id' => $user->id, 'site_key' => $site, 'is_active' => $active,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

beforeEach(function () {
    config(['hydrobox.core_site_key' => 'test-site']);
    Mail::fake();
});

test('sole administrator cannot deactivate through the existing profile route', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $uuid = $admin->api_uuid;
    app(HumanTokenService::class)->issue($admin, 'synthetic-test');
    $this->actingAs($admin)->from('/profile')->delete('/profile', ['password' => 'password'])
        ->assertRedirect('/profile')->assertSessionHasErrorsIn('userDeletion', 'password');
    $this->assertAuthenticatedAs($admin);
    expect($admin->fresh()->estado)->toBe('Activo')->and($admin->fresh()->api_uuid)->toBe($uuid);
    expect(DB::table('personal_access_tokens')->count())->toBe(1);
    expect(DB::table('api_refresh_tokens')->whereNull('revoked_at')->count())->toBe(1);
});

test('last site administrator remains protected even with an administrator elsewhere', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $other = User::factory()->create(['role' => 'admin']);
    lifecycleMembership($admin);
    lifecycleMembership($other, 'another-site');
    expect(fn () => app(AccountLifecycleService::class)->deactivateOwn($admin, 'password'))
        ->toThrow(ValidationException::class);
    expect($admin->fresh()->estado)->toBe('Activo');
});

test('self deactivation preserves identity and membership but revokes all API families', function () {
    $user = User::factory()->create();
    lifecycleMembership($user);
    app(HumanTokenService::class)->issue($user, 'first-client');
    app(HumanTokenService::class)->issue($user, 'second-client');
    DB::table('api_camera_sessions')->insert([
        'session_uuid' => (string) Str::uuid(), 'site_key' => 'test-site',
        'user_id' => $user->id, 'idempotency_key' => (string) Str::uuid(),
        'status_key' => 'requested', 'token_hash' => hash('sha256', 'synthetic-grant'),
        'expires_at' => now()->addMinutes(5), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $uuid = $user->api_uuid;
    $this->actingAs($user)->delete('/profile', ['password' => 'password'])->assertRedirect('/');
    $this->assertGuest();
    expect($user->fresh()->api_uuid)->toBe($uuid)->and($user->fresh()->estado)->toBe('Inactivo');
    expect(DB::table('api_site_memberships')->where('user_id', $user->id)->count())->toBe(1);
    expect(DB::table('personal_access_tokens')->count())->toBe(0);
    expect(DB::table('api_refresh_tokens')->whereNull('revoked_at')->count())->toBe(0);
    expect(DB::table('api_camera_sessions')->value('status_key'))->toBe('closed');
    expect(DB::table('api_camera_sessions')->value('closed_at'))->not->toBeNull();
});

test('two administrators can deactivate only one sequentially', function () {
    $first = User::factory()->create(['role' => 'admin']);
    $second = User::factory()->create(['role' => 'admin']);
    lifecycleMembership($first);
    lifecycleMembership($second);
    app(AccountLifecycleService::class)->deactivateOwn($first, 'password');
    expect(fn () => app(AccountLifecycleService::class)->deactivateOwn($second, 'password'))
        ->toThrow(ValidationException::class);
    expect(User::where('role', 'admin')->where('estado', 'Activo')->count())->toBe(1);
});

test('approval and activation provision the configured site explicitly and atomically', function (string $action) {
    $admin = User::factory()->create(['role' => 'admin']);
    lifecycleMembership($admin);
    $pending = User::factory()->create(['estado' => 'Solicitado']);
    $unrelated = User::factory()->create();
    $this->actingAs($admin)->putJson(route('gestion.'.$action, $pending))
        ->assertOk()->assertJsonPath('ok', true);
    expect($pending->fresh()->estado)->toBe('Activo');
    expect(DB::table('api_site_memberships')->where('user_id', $pending->id)
        ->where('site_key', 'test-site')->where('is_active', true)->exists())->toBeTrue();
    expect(DB::table('api_site_memberships')->where('user_id', $unrelated->id)->exists())->toBeFalse();
})->with(['accept', 'activate']);

test('reject and suspend preserve account UUID while revoking access', function (string $action) {
    $admin = User::factory()->create(['role' => 'admin']);
    lifecycleMembership($admin);
    $user = User::factory()->create();
    lifecycleMembership($user);
    app(HumanTokenService::class)->issue($user, 'synthetic-client');
    $uuid = $user->api_uuid;
    $path = '/gestionusuarios/'.$user->id;
    ($action === 'reject' ? $this->actingAs($admin)->deleteJson($path)
        : $this->actingAs($admin)->putJson($path.'/suspend'))->assertOk();
    expect($user->fresh()->api_uuid)->toBe($uuid)->and($user->fresh()->estado)->toBe('Inactivo');
    expect(DB::table('personal_access_tokens')->where('tokenable_id', $user->id)->count())->toBe(0);
    expect(DB::table('api_refresh_tokens')->where('user_id', $user->id)->whereNull('revoked_at')->count())->toBe(0);
})->with(['reject', 'suspend']);

test('status changes reject foreign site accounts and actors without explicit site access', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $user = User::factory()->create(['estado' => 'Solicitado']);
    $this->actingAs($admin)->putJson(route('gestion.accept', $user))->assertForbidden();
    lifecycleMembership($admin);
    lifecycleMembership($user, 'other-site', false);
    $this->putJson(route('gestion.accept', $user))->assertNotFound();
    $this->deleteJson(route('gestion.reject', $user))->assertNotFound();
    expect($user->fresh()->estado)->toBe('Solicitado');
    expect(DB::table('api_site_memberships')->where('user_id', $user->id)->count())->toBe(1);
    Mail::assertNothingSent();
});

test('unconfigured site fails closed rather than granting guessed membership', function () {
    config(['hydrobox.core_site_key' => null]);
    $admin = User::factory()->create(['role' => 'admin']);
    $user = User::factory()->create(['estado' => 'Solicitado']);
    $this->actingAs($admin)->putJson(route('gestion.accept', $user))->assertStatus(503);
    expect($user->fresh()->estado)->toBe('Solicitado');
    expect(DB::table('api_site_memberships')->count())->toBe(0);
});

test('approval rollback leaves neither active status nor a partial membership', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    lifecycleMembership($admin);
    $pending = User::factory()->create(['estado' => 'Solicitado']);
    DB::unprepared("CREATE TRIGGER reject_synthetic_activation BEFORE UPDATE ON users WHEN NEW.estado = 'Activo' BEGIN SELECT RAISE(ABORT, 'synthetic write failure'); END");
    expect(fn () => app(AccountLifecycleService::class)->setOtherStatus($admin, $pending, 'Activo'))
        ->toThrow(QueryException::class);
    expect($pending->fresh()->estado)->toBe('Solicitado');
    expect(DB::table('api_site_memberships')->where('user_id', $pending->id)->exists())->toBeFalse();
    Mail::assertNothingSent();
});

test('approved Web user can obtain a normal API session with the granted site', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    lifecycleMembership($admin);
    $pending = User::factory()->create(['estado' => 'Solicitado']);
    $this->actingAs($admin)->putJson(route('gestion.accept', $pending))->assertOk();
    $this->app['auth']->forgetGuards();
    $token = $this->postJson('/api/v1/auth/token', [
        'email' => $pending->email, 'password' => 'password', 'device_name' => 'synthetic-client',
    ])->assertOk()->json('data.access_token');
    $this->app['auth']->forgetGuards();
    $this->withToken($token)->getJson('/api/v1/me')->assertOk()
        ->assertJsonPath('data.principal_uuid', $pending->api_uuid)
        ->assertJsonPath('data.site_keys', ['test-site']);
});

test('account listing hides foreign memberships and denies unprovisioned administrators', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $this->actingAs($admin)->getJson(route('gestion.table'))->assertForbidden();
    lifecycleMembership($admin);
    $pending = User::factory()->create(['name' => 'Visible pending request', 'estado' => 'Solicitado']);
    $local = User::factory()->create(['name' => 'Visible local account']);
    lifecycleMembership($local);
    $foreign = User::factory()->create(['name' => 'Hidden foreign account']);
    lifecycleMembership($foreign, 'foreign-site');
    $mixed = User::factory()->create(['name' => 'Hidden multisite account']);
    lifecycleMembership($mixed);
    lifecycleMembership($mixed, 'foreign-site', false);
    $table = $this->getJson(route('gestion.table'))->assertOk()->json('tbody');
    expect($table)->toContain($pending->name, $local->name)
        ->not->toContain($foreign->name, $mixed->name);
});

test('service rechecks stale actor status and current password under lock', function () {
    $user = User::factory()->create();
    $stale = clone $user;
    $user->update(['password' => 'changed-password']);
    expect(fn () => app(AccountLifecycleService::class)->deactivateOwn($stale, 'password'))
        ->toThrow(ValidationException::class);
    expect($user->fresh()->estado)->toBe('Activo');
    $admin = User::factory()->create(['role' => 'admin']);
    lifecycleMembership($admin);
    $staleAdmin = clone $admin;
    $admin->update(['estado' => 'Inactivo']);
    try {
        app(AccountLifecycleService::class)->setOtherStatus($staleAdmin, $user, 'Inactivo');
        $this->fail('Inactive administrator was admitted.');
    } catch (HttpException $error) {
        expect($error->getStatusCode())->toBe(403);
    }
    expect($user->fresh()->estado)->toBe('Activo');
});

test('operator cannot administer accounts and admin action cannot target itself', function () {
    $operator = User::factory()->create();
    $target = User::factory()->create(['estado' => 'Solicitado']);
    lifecycleMembership($operator);
    $this->actingAs($operator)->putJson(route('gestion.accept', $target))->assertForbidden();
    $admin = User::factory()->create(['role' => 'admin']);
    lifecycleMembership($admin);
    try {
        app(AccountLifecycleService::class)->setOtherStatus($admin, $admin, 'Inactivo');
        $this->fail('Administrative mutation admitted its own actor.');
    } catch (HttpException $error) {
        expect($error->getStatusCode())->toBe(403);
    }
    expect($admin->fresh()->estado)->toBe('Activo')->and($target->fresh()->estado)->toBe('Solicitado');
});
