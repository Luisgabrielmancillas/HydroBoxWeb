<?php

use App\Exceptions\ApiV1Exception;
use App\Models\User;
use App\Services\Auth\AdminAccountService;
use App\Services\Auth\HumanTokenService;
use App\Services\Auth\OwnProfileService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

function mutationIdentity($case, string $role = 'admin'): array
{
    $actor = User::factory()->create(['role' => $role]);
    DB::table('api_site_memberships')->insert(['user_id' => $actor->id, 'site_key' => 'university-lab', 'is_active' => true]);
    $pair = app(HumanTokenService::class)->issue($actor, 'synthetic-mutation');
    app('auth')->forgetGuards();
    $case->withToken($pair['access_token']);

    return [$actor, $pair];
}

function mutationTarget(array $attributes = [], ?string $site = 'university-lab'): User
{
    $user = User::factory()->create($attributes);
    if ($site !== null) {
        DB::table('api_site_memberships')->insert(['user_id' => $user->id, 'site_key' => $site, 'is_active' => true, 'created_at' => '2020-01-01 00:00:00']);
    }

    return $user;
}

test('administrative partial edits share own profile rules and preserve unedited fields', function () {
    mutationIdentity($this);
    $target = mutationTarget(['first_name' => 'Ana', 'paternal_last_name' => 'Del Río', 'maternal_last_name' => 'López', 'phone' => '1234']);
    $hash = $target->password;
    $this->withHeader('If-Match', OwnProfileService::etag($target))->patchJson('/api/v1/sites/university-lab/users/'.$target->api_uuid, [
        'first_name' => 'Ana María', 'email' => 'CHANGED@EXAMPLE.TEST',
    ])->assertOk()->assertJsonPath('data.name', 'Ana María Del Río López')->assertJsonPath('data.phone', '1234')
        ->assertJsonPath('data.version', 2)->assertJsonPath('data.email_verified_at', null)->assertHeader('ETag', '"'.$target->api_uuid.':2"');
    expect($target->refresh()->email)->toBe('changed@example.test')->and($target->password)->toBe($hash)->and($target->role)->toBe('usuario');
});

test('profile plus approval is atomic and reactivation retains membership history', function () {
    mutationIdentity($this);
    $target = mutationTarget(['estado' => 'Solicitado'], null);
    $path = '/api/v1/sites/university-lab/users/'.$target->api_uuid;
    $this->withHeader('If-Match', OwnProfileService::etag($target))->patchJson($path, ['phone' => '1234'])->assertOk()->assertJsonPath('data.status_key', 'requested');
    expect(DB::table('api_site_memberships')->where('user_id', $target->id)->count())->toBe(0);
    $this->withHeader('If-Match', OwnProfileService::etag($target->refresh()))->patchJson($path, ['first_name' => 'Ana', 'status_key' => 'active'])
        ->assertOk()->assertJsonPath('data.version', 3)->assertJsonPath('data.status_key', 'active');
    $membership = DB::table('api_site_memberships')->where('user_id', $target->id);
    expect((bool) $membership->value('is_active'))->toBeTrue();
    $membership->update(['is_active' => false, 'created_at' => '2020-01-01 00:00:00']);
    $this->withHeader('If-Match', OwnProfileService::etag($target->refresh()))->patchJson($path, ['status_key' => 'active'])
        ->assertOk()->assertJsonPath('data.version', 4);
    $currentMembership = DB::table('api_site_memberships')->where('user_id', $target->id)->first();
    expect(DB::table('api_site_memberships')->where('user_id', $target->id)->count())->toBe(1)
        ->and(substr($currentMembership->created_at, 0, 10))->toBe('2020-01-01');
});

test('all administrative writes require strong identity bound preconditions and never replay stale forms', function () {
    mutationIdentity($this);
    $target = mutationTarget();
    $path = '/api/v1/sites/university-lab/users/'.$target->api_uuid;
    foreach (['', '*', 'W/'.OwnProfileService::etag($target), '"1"', '"'.$target->api_uuid.':4294967296"'] as $etag) {
        $this->withHeader('If-Match', $etag)->patchJson($path, ['phone' => '1234'])->assertUnprocessable();
    }
    $this->withHeader('If-Match', '"'.Str::uuid().':1"')->patchJson($path, ['phone' => '1234'])->assertStatus(412);
    $old = OwnProfileService::etag($target);
    $this->withHeader('If-Match', $old)->patchJson($path, ['phone' => '1234'])->assertOk();
    $this->patchJson($path, ['phone' => '5678'])->assertStatus(412);
    $this->deleteJson($path)->assertStatus(412);
    $this->putJson($path.'/password', ['password' => 'new-synthetic-password', 'password_confirmation' => 'new-synthetic-password'])->assertStatus(412);
    expect($target->refresh()->phone)->toBe('1234')->and($target->estado)->toBe('Activo')->and(Hash::check('password', $target->password))->toBeTrue();
});

test('administrative edits reject privilege password and malformed fields without partial changes', function (array $input) {
    mutationIdentity($this);
    $target = mutationTarget();
    $this->withHeader('If-Match', OwnProfileService::etag($target))->patchJson('/api/v1/sites/university-lab/users/'.$target->api_uuid, $input)
        ->assertUnprocessable()->assertJsonPath('code', 'request.validation_failed');
    expect((int) $target->refresh()->account_version)->toBe(1)->and($target->phone)->toBeNull()->and($target->role)->toBe('usuario');
})->with([
    [[]], [['role_key' => 'administrator']], [['user_uuid' => (string) Str::uuid()]], [['account_version' => 2]],
    [['password' => 'synthetic-not-an-edit']], [['status_key' => 'requested']], [['status_key' => null]],
    [['phone' => 'letters']], [['first_name' => null]], [['name' => 'Full', 'first_name' => 'Mixed']],
]);

test('logical deactivation preserves UUID and history while revoking target API families and camera grants', function () {
    [$actor] = mutationIdentity($this);
    $target = mutationTarget();
    app(HumanTokenService::class)->issue($target, 'first-device');
    app(HumanTokenService::class)->issue($target, 'second-device');
    DB::table('api_camera_sessions')->insert(['session_uuid' => (string) Str::uuid(), 'site_key' => 'university-lab',
        'user_id' => $target->id, 'idempotency_key' => (string) Str::uuid(), 'status_key' => 'requested',
        'token_hash' => hash('sha256', 'synthetic-grant'), 'expires_at' => now()->addMinutes(5)]);
    $path = '/api/v1/sites/university-lab/users/'.$target->api_uuid;
    $this->withHeader('If-Match', OwnProfileService::etag($target))->deleteJson($path)->assertNoContent();
    expect($target->refresh()->estado)->toBe('Inactivo')->and((int) $target->account_version)->toBe(2)->and(User::count())->toBe(2);
    expect(DB::table('personal_access_tokens')->where('tokenable_id', $target->id)->count())->toBe(0)
        ->and(DB::table('api_refresh_tokens')->where('user_id', $target->id)->whereNull('revoked_at')->count())->toBe(0)
        ->and(DB::table('api_camera_sessions')->where('user_id', $target->id)->value('status_key'))->toBe('closed');
    $this->getJson($path)->assertOk()->assertJsonPath('data.user_uuid', $target->api_uuid)->assertJsonPath('data.status_key', 'inactive');
    $this->deleteJson($path)->assertStatus(412);
    $this->withHeader('If-Match', OwnProfileService::etag($target))->deleteJson($path)->assertNoContent();
    expect((int) $target->refresh()->account_version)->toBe(2);
    $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.principal_uuid', $actor->api_uuid);
});

test('administrative password reset affects only another account and revokes its access', function (string $role) {
    [$actor] = mutationIdentity($this);
    $actorHash = $actor->password;
    $target = mutationTarget(['role' => $role]);
    app(HumanTokenService::class)->issue($target, 'synthetic-target');
    DB::table('api_camera_sessions')->insert(['session_uuid' => (string) Str::uuid(), 'site_key' => 'university-lab',
        'user_id' => $target->id, 'idempotency_key' => (string) Str::uuid(), 'status_key' => 'requested',
        'token_hash' => hash('sha256', 'synthetic-reset-grant'), 'expires_at' => now()->addMinutes(5)]);
    $this->withHeader('If-Match', OwnProfileService::etag($target))->putJson('/api/v1/sites/university-lab/users/'.$target->api_uuid.'/password', [
        'password' => 'reset-synthetic-password', 'password_confirmation' => 'reset-synthetic-password',
    ])->assertNoContent();
    expect(Hash::check('reset-synthetic-password', $target->refresh()->password))->toBeTrue()
        ->and((int) $target->account_version)->toBe(2)->and($actor->refresh()->password)->toBe($actorHash)
        ->and(DB::table('personal_access_tokens')->where('tokenable_id', $target->id)->count())->toBe(0)
        ->and(DB::table('api_refresh_tokens')->where('user_id', $target->id)->whereNull('revoked_at')->count())->toBe(0)
        ->and(DB::table('api_camera_sessions')->where('user_id', $target->id)->value('status_key'))->toBe('closed');
    $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.principal_uuid', $actor->api_uuid);
})->with(['usuario', 'admin']);

test('reset errors preserve password version and sessions without echoing secrets', function (array $changes) {
    mutationIdentity($this);
    $target = mutationTarget();
    app(HumanTokenService::class)->issue($target, 'synthetic-target');
    $hash = $target->password;
    $this->withHeader('If-Match', OwnProfileService::etag($target))->putJson('/api/v1/sites/university-lab/users/'.$target->api_uuid.'/password',
        array_replace(['password' => 'new-synthetic-password', 'password_confirmation' => 'new-synthetic-password'], $changes))
        ->assertUnprocessable()->assertDontSee('new-synthetic-password')->assertDontSee($hash);
    expect($target->refresh()->password)->toBe($hash)->and((int) $target->account_version)->toBe(1)
        ->and(DB::table('personal_access_tokens')->where('tokenable_id', $target->id)->count())->toBe(1);
})->with([
    [['password_confirmation' => 'mismatch']], [['current_password' => 'not-an-own-profile-operation']],
    [['password' => str_repeat('á', 37), 'password_confirmation' => str_repeat('á', 37)]],
    [['password' => "synthetic\0password", 'password_confirmation' => "synthetic\0password"]],
]);

test('administrative mutations cannot target self foreign or unrelated active identities', function () {
    [$actor] = mutationIdentity($this);
    foreach ([$actor, mutationTarget([], 'foreign-site'), mutationTarget([], null)] as $target) {
        $path = '/api/v1/sites/university-lab/users/'.$target->api_uuid;
        $this->withHeader('If-Match', OwnProfileService::etag($target))->patchJson($path, ['phone' => '1234'])->assertNotFound();
        $this->deleteJson($path)->assertNotFound();
        $this->putJson($path.'/password', ['password' => 'new-synthetic-password', 'password_confirmation' => 'new-synthetic-password'])->assertNotFound();
        expect((int) $target->refresh()->account_version)->toBe(1);
    }
});

test('operator and revoked stale admin cannot mutate through broad or previously admitted credentials', function () {
    [$operator] = mutationIdentity($this, 'usuario');
    $broad = $operator->createToken('synthetic-broad', ['*'])->plainTextToken;
    $target = mutationTarget();
    $path = '/api/v1/sites/university-lab/users/'.$target->api_uuid;
    $this->withToken($broad)->withHeader('If-Match', OwnProfileService::etag($target))->patchJson($path, ['phone' => '1234'])->assertForbidden();
    $this->deleteJson($path)->assertForbidden();
    $this->putJson($path.'/password', ['password' => 'new-synthetic-password', 'password_confirmation' => 'new-synthetic-password'])->assertForbidden();
    [$admin, $pair] = mutationIdentity($this);
    $admin->withAccessToken(PersonalAccessToken::findToken($pair['access_token']));
    app(HumanTokenService::class)->revokeAllForUser($admin);
    try {
        app(AdminAccountService::class)->deactivate($admin, 'university-lab', $target->api_uuid, OwnProfileService::etag($target));
        $this->fail('Revoked stale actor wrote to another account.');
    } catch (ApiV1Exception $error) {
        expect($error->status)->toBe(401);
    }
    expect($target->refresh()->estado)->toBe('Activo');
});

test('failed profile approval or reset rolls back and reports no SQL credential bindings', function (string $operation) {
    mutationIdentity($this);
    $target = mutationTarget(['estado' => 'Solicitado'], null);
    $hash = $target->password;
    $path = '/api/v1/sites/university-lab/users/'.$target->api_uuid;
    $this->withHeader('If-Match', OwnProfileService::etag($target));
    if ($operation === 'reset') {
        DB::unprepared("CREATE TRIGGER reject_reset BEFORE UPDATE ON users WHEN NEW.password <> OLD.password BEGIN SELECT RAISE(ABORT, 'synthetic secret binding fault'); END");
        $response = $this->putJson($path.'/password', ['password' => 'new-synthetic-password', 'password_confirmation' => 'new-synthetic-password']);
    } else {
        DB::unprepared("CREATE TRIGGER reject_approval BEFORE UPDATE ON users WHEN NEW.estado = 'Activo' BEGIN SELECT RAISE(ABORT, 'synthetic secret binding fault'); END");
        $response = $this->patchJson($path, ['phone' => '1234', 'status_key' => 'active']);
    }
    $response->assertStatus(503)->assertJsonPath('code', 'account.write_unavailable')
        ->assertDontSee($hash)->assertDontSee('new-synthetic-password')->assertDontSee('synthetic secret binding fault');
    expect($target->refresh()->estado)->toBe('Solicitado')->and($target->phone)->toBeNull()
        ->and($target->password)->toBe($hash)->and((int) $target->account_version)->toBe(1)
        ->and(DB::table('api_site_memberships')->where('user_id', $target->id)->count())->toBe(0);
})->with(['approval', 'reset']);

test('resetting inactive or requested accounts does not activate or provision them', function (string $state) {
    mutationIdentity($this);
    $target = mutationTarget(['estado' => $state], $state === 'Solicitado' ? null : 'university-lab');
    $this->withHeader('If-Match', OwnProfileService::etag($target))->putJson('/api/v1/sites/university-lab/users/'.$target->api_uuid.'/password', [
        'password' => 'new-synthetic-password', 'password_confirmation' => 'new-synthetic-password',
    ])->assertNoContent();
    expect($target->refresh()->estado)->toBe($state)
        ->and(DB::table('api_site_memberships')->where('user_id', $target->id)->count())->toBe($state === 'Solicitado' ? 0 : 1);
})->with(['Solicitado', 'Inactivo']);

test('deactivation rejects extra fields instead of applying an ambiguous request', function () {
    mutationIdentity($this);
    $target = mutationTarget();
    $this->withHeader('If-Match', OwnProfileService::etag($target))->deleteJson('/api/v1/sites/university-lab/users/'.$target->api_uuid, ['status_key' => 'active'])
        ->assertUnprocessable();
    expect($target->refresh()->estado)->toBe('Activo')->and((int) $target->account_version)->toBe(1);
});
