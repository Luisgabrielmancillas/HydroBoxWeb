<?php

use App\Exceptions\ApiV1Exception;
use App\Models\User;
use App\Services\Auth\HumanTokenService;
use App\Services\Auth\OwnProfileService;
use App\Services\Camera\CameraSessionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

function ownProfileIdentity(TestCase $case, array $attributes = []): array
{
    $user = User::factory()->create($attributes);
    DB::table('api_site_memberships')->insert(['user_id' => $user->id, 'site_key' => 'university-lab', 'is_active' => true]);
    $tokens = app(HumanTokenService::class)->issue($user, 'synthetic-profile-test');
    $case->withToken($tokens['access_token']);

    return [$user, $tokens];
}

test('profile is an own-only portable DTO for both human roles', function (string $role) {
    [$user] = ownProfileIdentity($this, ['role' => $role, 'name' => 'Nombre completo no separable']);
    $response = $this->getJson('/api/v1/sites/university-lab/profile')->assertOk()
        ->assertHeader('ETag', OwnProfileService::etag($user))->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('data.user_uuid', $user->api_uuid)->assertJsonPath('data.version', 1)
        ->assertJsonPath('data.name', $user->name)->assertJsonPath('data.first_name', null)
        ->assertJsonPath('data.phone', null)->assertJsonPath('data.role_key', $role === 'admin' ? 'administrator' : 'operator');
    expect(array_keys($response->json('data')))->toBe([
        'user_uuid', 'name', 'first_name', 'paternal_last_name', 'maternal_last_name',
        'phone', 'email', 'email_verified_at', 'role_key', 'status_key', 'version',
    ]);
    if ($role === 'usuario') {
        $this->postJson('/api/v1/sites/university-lab/commands', [])->assertForbidden();
    }
})->with(['usuario', 'admin']);

test('partial edits preserve legacy names and unrelated account fields', function () {
    [$user] = ownProfileIdentity($this, ['name' => 'Nombre completo conservado']);
    $verified = $user->email_verified_at;
    $this->withHeader('If-Match', OwnProfileService::etag($user))->patchJson('/api/v1/sites/university-lab/profile', ['phone' => '+52 (55) 1234-5678'])
        ->assertOk()->assertJsonPath('data.version', 2)->assertJsonPath('data.phone', '+52 (55) 1234-5678');
    $user->refresh();
    expect($user->name)->toBe('Nombre completo conservado')->and($user->first_name)->toBeNull()
        ->and($user->email_verified_at->equalTo($verified))->toBeTrue()->and($user->role)->toBe('usuario');
    $this->withHeader('If-Match', OwnProfileService::etag($user))->patchJson('/api/v1/sites/university-lab/profile', ['phone' => null])
        ->assertOk()->assertJsonPath('data.phone', null)->assertJsonPath('data.version', 3);
});

test('explicit structured names are composed consistently without guessing old components', function () {
    [$user] = ownProfileIdentity($this);
    $this->withHeader('If-Match', OwnProfileService::etag($user))->patchJson('/api/v1/sites/university-lab/profile', [
        'first_name' => 'Ana María', 'paternal_last_name' => 'Del Río', 'maternal_last_name' => 'López',
    ])->assertOk()->assertJsonPath('data.name', 'Ana María Del Río López');
    $this->withHeader('If-Match', OwnProfileService::etag($user->refresh()))->patchJson('/api/v1/sites/university-lab/profile', ['maternal_last_name' => null])
        ->assertOk()->assertJsonPath('data.name', 'Ana María Del Río')->assertJsonPath('data.first_name', 'Ana María');
    $this->withHeader('If-Match', OwnProfileService::etag($user->refresh()))->patchJson('/api/v1/sites/university-lab/profile', ['name' => 'Conflicting display name'])
        ->assertUnprocessable()->assertJsonPath('code', 'request.validation_failed');
    expect($user->refresh()->name)->toBe('Ana María Del Río');
});

test('profile rejects unknown privilege fields and never echoes password input', function (string $field) {
    [$user] = ownProfileIdentity($this);
    $this->withHeader('If-Match', OwnProfileService::etag($user))->patchJson('/api/v1/sites/university-lab/profile', [$field => 'synthetic-sensitive-value'])
        ->assertUnprocessable()->assertJsonPath('code', 'request.validation_failed')->assertDontSee('synthetic-sensitive-value');
    expect((int) $user->refresh()->account_version)->toBe(1)->and($user->role)->toBe('usuario');
})->with(['id', 'user_uuid', 'role', 'estado', 'password', 'account_version']);

test('profile validates names phone duplicate email and empty edits without partial writes', function (array $input) {
    [$user] = ownProfileIdentity($this);
    User::factory()->create(['email' => 'occupied@example.test']);
    $this->withHeader('If-Match', OwnProfileService::etag($user))->patchJson('/api/v1/sites/university-lab/profile', $input)
        ->assertUnprocessable()->assertJsonPath('code', 'request.validation_failed');
    expect((int) $user->refresh()->account_version)->toBe(1)->and($user->phone)->toBeNull();
})->with([
    [[]], [['phone' => 'abc']], [['name' => "Bad\x01Name"]], [['first_name' => str_repeat('a', 81)]],
    [['first_name' => null]], [['paternal_last_name' => 'Unknown first']],
    [['name' => 'Full', 'first_name' => 'First']], [['phone' => '1234', 'email' => 'occupied@example.test']],
]);

test('profile requires a strong resource-bound ETag and never silently replays edits', function () {
    [$user] = ownProfileIdentity($this);
    $path = '/api/v1/sites/university-lab/profile';
    foreach (['', '*', 'W/'.OwnProfileService::etag($user), '"1"'] as $etag) {
        $this->withHeader('If-Match', $etag)->patchJson($path, ['phone' => '1234'])->assertUnprocessable();
    }
    $this->withHeader('If-Match', '"'.Str::uuid().':1"')->patchJson($path, ['phone' => '1234'])
        ->assertStatus(412)->assertJsonPath('code', 'resource.version_conflict');
    $etag = OwnProfileService::etag($user);
    $this->withHeader('If-Match', $etag)->patchJson($path, ['phone' => '1234'])->assertOk();
    $this->patchJson($path, ['phone' => '5678'])->assertStatus(412);
    expect($user->refresh()->phone)->toBe('1234');
});

test('account version is monotonic across stale ordinary model writes and invalidates old API edits', function () {
    [$user] = ownProfileIdentity($this);
    $stale = User::findOrFail($user->id);
    $user->update(['name' => 'First update']);
    $stale->update(['phone' => '1234']);
    expect((int) $user->refresh()->account_version)->toBe(3)->and($user->name)->toBe('First update');
    $this->withHeader('If-Match', '"'.$user->api_uuid.':1"')->patchJson('/api/v1/sites/university-lab/profile', ['phone' => '5678'])
        ->assertStatus(412);
});

test('changing email clears verification but a canonical equivalent does not', function () {
    [$user] = ownProfileIdentity($this, ['email' => 'before@example.test']);
    $this->withHeader('If-Match', OwnProfileService::etag($user))->patchJson('/api/v1/sites/university-lab/profile', ['email' => 'BEFORE@EXAMPLE.TEST'])
        ->assertOk()->assertJsonPath('data.version', 1);
    expect($user->refresh()->email_verified_at)->not->toBeNull();
    $this->patchJson('/api/v1/sites/university-lab/profile', ['email' => 'after@example.test'])
        ->assertOk()->assertJsonPath('data.email_verified_at', null)->assertJsonPath('data.version', 2);
});

test('old tokens require a new issue or rotation to gain profile write scope', function () {
    [$user] = ownProfileIdentity($this);
    $old = $user->createToken('old-client', ['profile:read'], now()->addMinutes(15))->plainTextToken;
    $this->withToken($old)->getJson('/api/v1/sites/university-lab/profile')->assertOk();
    $this->withHeader('If-Match', OwnProfileService::etag($user))->patchJson('/api/v1/sites/university-lab/profile', ['phone' => '1234'])->assertForbidden();
    expect((int) $user->refresh()->account_version)->toBe(1);
});

test('profile site scope and membership cannot be bypassed', function () {
    [$user] = ownProfileIdentity($this);
    $this->getJson('/api/v1/sites/foreign-site/profile')->assertNotFound();
    DB::table('api_site_memberships')->where('user_id', $user->id)->update(['is_active' => false]);
    $this->getJson('/api/v1/sites/university-lab/profile')->assertNotFound();
    $this->withHeader('If-Match', OwnProfileService::etag($user))->patchJson('/api/v1/sites/university-lab/profile', ['phone' => '1234'])->assertNotFound();
});

test('password update revokes every family and camera grant and requires ordinary login again', function () {
    [$user, $tokens] = ownProfileIdentity($this);
    app(HumanTokenService::class)->issue($user, 'second-device');
    DB::table('api_camera_sessions')->insert([
        'session_uuid' => (string) Str::uuid(), 'site_key' => 'university-lab', 'user_id' => $user->id,
        'idempotency_key' => (string) Str::uuid(), 'status_key' => 'requested',
        'token_hash' => hash('sha256', 'synthetic-grant'), 'expires_at' => now()->addMinutes(5),
    ]);
    $this->withHeader('If-Match', OwnProfileService::etag($user))->putJson('/api/v1/sites/university-lab/profile/password', [
        'current_password' => 'password', 'password' => 'new-synthetic-password', 'password_confirmation' => 'new-synthetic-password',
    ])->assertNoContent();
    expect(Hash::check('new-synthetic-password', $user->refresh()->password))->toBeTrue()
        ->and((int) $user->account_version)->toBe(2);
    expect(DB::table('personal_access_tokens')->count())->toBe(0)
        ->and(DB::table('api_refresh_tokens')->whereNull('revoked_at')->count())->toBe(0)
        ->and(DB::table('api_camera_sessions')->value('status_key'))->toBe('closed');
    $this->getJson('/api/v1/sites/university-lab/profile')->assertUnauthorized();
    $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $tokens['refresh_token']])->assertUnauthorized();
    $this->postJson('/api/v1/auth/token', ['email' => $user->email, 'password' => 'password', 'device_name' => 'test'])->assertUnauthorized();
    $this->postJson('/api/v1/auth/token', ['email' => $user->email, 'password' => 'new-synthetic-password', 'device_name' => 'test'])->assertOk();
});

test('password failures keep old credentials and do not echo supplied secrets', function (array $changes, int $status) {
    [$user] = ownProfileIdentity($this);
    $input = array_merge(['current_password' => 'password', 'password' => 'new-synthetic-password', 'password_confirmation' => 'new-synthetic-password'], $changes);
    $this->withHeader('If-Match', OwnProfileService::etag($user))->putJson('/api/v1/sites/university-lab/profile/password', $input)
        ->assertStatus($status)->assertJsonPath('code', 'request.validation_failed')->assertDontSee($input['password']);
    expect(Hash::check('password', $user->refresh()->password))->toBeTrue()->and((int) $user->account_version)->toBe(1);
})->with([
    [['current_password' => 'wrong-current-password'], 422],
    [['password_confirmation' => 'different-confirmation'], 422],
    [['password' => str_repeat('á', 37), 'password_confirmation' => str_repeat('á', 37)], 422],
    [['password' => "synthetic\0password", 'password_confirmation' => "synthetic\0password"], 422],
    [['user_uuid' => 'unexpected-target'], 422],
]);

test('an already revoked request cannot mutate the profile after admission', function () {
    [$user, $tokens] = ownProfileIdentity($this);
    $actor = $user->withAccessToken(PersonalAccessToken::findToken($tokens['access_token']));
    app(HumanTokenService::class)->revokeCurrentFamily($actor);
    try {
        app(OwnProfileService::class)->update($actor, $user->api_uuid, 1, ['phone' => '1234'], 'university-lab');
        $this->fail('Revoked in-flight actor must not write.');
    } catch (ApiV1Exception $error) {
        expect($error->status)->toBe(401);
    }
    expect($user->refresh()->phone)->toBeNull();
});

test('token issue rechecks the credential snapshot after password change', function () {
    $user = User::factory()->create();
    $stale = clone $user;
    $user->update(['password' => 'new-synthetic-password']);
    expect(fn () => app(HumanTokenService::class)->issue($stale, 'test-device'))->toThrow(ApiV1Exception::class);
    expect(DB::table('personal_access_tokens')->count())->toBe(0);
});

test('revoked in-flight API identity cannot create a camera grant after password revocation', function () {
    [$user, $tokens] = ownProfileIdentity($this);
    config(['hydrobox.camera' => [
        'enabled' => true, 'relay_base_url' => 'https://media.example.test',
        'signing_key' => 'synthetic-camera-signing-key-for-tests', 'session_ttl_seconds' => 300,
        'publish_grant_ttl_seconds' => 60, 'max_sessions_per_user' => 2,
    ]]);
    $actor = $user->withAccessToken(PersonalAccessToken::findToken($tokens['access_token']));
    app(HumanTokenService::class)->revokeAllForUser($actor);
    try {
        app(CameraSessionService::class)->create($actor, 'university-lab', (string) Str::uuid());
        $this->fail('Revoked API request created a camera grant.');
    } catch (ApiV1Exception $error) {
        expect($error->status)->toBe(401);
    }
    expect(DB::table('api_camera_sessions')->count())->toBe(0);
});

test('bcrypt accepts exactly 72 bytes of Unicode without truncation', function () {
    [$user] = ownProfileIdentity($this);
    $password = str_repeat('á', 36);
    $this->withHeader('If-Match', OwnProfileService::etag($user))->putJson('/api/v1/sites/university-lab/profile/password', [
        'current_password' => 'password', 'password' => $password, 'password_confirmation' => $password,
    ])->assertNoContent();
    expect(Hash::check($password, $user->refresh()->password))->toBeTrue();
});

test('failed password persistence rolls back and does not expose credential bindings', function () {
    [$user] = ownProfileIdentity($this);
    $hash = $user->password;
    DB::unprepared("CREATE TRIGGER reject_synthetic_password BEFORE UPDATE ON users WHEN NEW.password <> OLD.password BEGIN SELECT RAISE(ABORT, 'synthetic database fault'); END");
    $this->withHeader('If-Match', OwnProfileService::etag($user))->putJson('/api/v1/sites/university-lab/profile/password', [
        'current_password' => 'password', 'password' => 'new-synthetic-password', 'password_confirmation' => 'new-synthetic-password',
    ])->assertStatus(503)->assertJsonPath('code', 'account.password_unavailable')
        ->assertDontSee($hash)->assertDontSee('new-synthetic-password')->assertDontSee('synthetic database fault');
    expect($user->refresh()->password)->toBe($hash)->and((int) $user->account_version)->toBe(1);
    expect(DB::table('personal_access_tokens')->count())->toBe(1);
});
