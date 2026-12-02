<?php

use App\Exceptions\ApiV1Exception;
use App\Models\ApiRefreshToken;
use App\Models\User;
use App\Services\Auth\HumanTokenService;
use App\Services\Camera\LocalCameraGrantService;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\PersonalAccessToken;

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-11-10T12:00:00Z');
    config()->set('hydrobox.core_site_key', 'university-lab');
    config()->set('hydrobox.core_device_key', 'edge_main');
    config()->set('hydrobox.camera.local_enabled', true);
    config()->set('hydrobox.camera.session_ttl_seconds', 300);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function localCameraFixture(): array
{
    $user = User::factory()->create(['role' => 'usuario', 'estado' => 'Activo']);
    DB::table('api_site_memberships')->insert([
        'user_id' => $user->id, 'site_key' => 'university-lab', 'is_active' => true,
    ]);
    $pair = app(HumanTokenService::class)->issue($user, 'synthetic-local-camera');
    $user->withAccessToken(PersonalAccessToken::findToken($pair['access_token']));

    return [$user, $pair, app(LocalCameraGrantService::class)];
}

function issueLocalCameraProof($service, $user): array
{
    return $service->issue($user, 'university-lab', 'edge_main', str_repeat('a', 64));
}

function verifyLocalCameraProof($service, array $proof): array
{
    return $service->verify('university-lab', 'edge_main', str_repeat('a', 64), $proof['grant']);
}

it('issues an opaque local-only proof and checks a live permission without creating WHEP demand', function () {
    [$user, $pair, $service] = localCameraFixture();
    config()->set('hydrobox.camera.enabled', false);
    config()->set('hydrobox.camera.relay_base_url', null);
    $proof = issueLocalCameraProof($service, $user);
    expect($proof['transport'])->toBe('unix-local')
        ->and($proof['expires_at'])->toBe('2026-11-10T12:05:00.000000Z')
        ->and(str_contains($proof['grant'], $pair['access_token']))->toBeFalse()
        ->and(DB::table('api_camera_sessions')->count())->toBe(0);
    $expected = ['v' => 1, 'scope' => 'camera.local.read', 'site_key' => 'university-lab',
        'device_key' => 'edge_main', 'valid_for_ms' => 1000];
    expect(verifyLocalCameraProof($service, $proof))->toBe($expected)
        ->and(verifyLocalCameraProof($service, $proof))->toBe($expected);
});

it('denies another site device or channel challenge', function ($site, $device, $challenge) {
    [$user, , $service] = localCameraFixture();
    $proof = issueLocalCameraProof($service, $user);
    expect(fn () => $service->verify($site, $device, $challenge, $proof['grant']))->toThrow(ApiV1Exception::class);
})->with([
    ['other-site', 'edge_main', str_repeat('a', 64)],
    ['university-lab', 'other_device', str_repeat('a', 64)],
    ['university-lab', 'edge_main', str_repeat('b', 64)],
]);

it('denies malformed or tampered grants with a fixed error and no original exception', function ($value) {
    [, , $service] = localCameraFixture();
    try {
        $service->verify('university-lab', 'edge_main', str_repeat('a', 64), $value);
        $this->fail('Malformed proof was accepted.');
    } catch (ApiV1Exception $error) {
        expect($error->getMessage())->toBe('The local camera permission cannot be verified.')
            ->and($error->getPrevious())->toBeNull();
    }
})->with(['', 'remote-whep-token', 'api-lcam-grant-1.invalid-private-input', str_repeat('x', 3073)]);

it('rejects expired proof at the exact boundary', function () {
    [$user, , $service] = localCameraFixture();
    $proof = issueLocalCameraProof($service, $user);
    CarbonImmutable::setTestNow('2026-11-10T12:05:00Z');
    expect(fn () => verifyLocalCameraProof($service, $proof))->toThrow(ApiV1Exception::class);
});

it('revalidates account membership and token on every verification', function (string $change) {
    [$user, , $service] = localCameraFixture();
    $proof = issueLocalCameraProof($service, $user);
    match ($change) {
        'account' => DB::table('users')->where('id', $user->id)->update(['estado' => 'Inactivo']),
        'membership' => DB::table('api_site_memberships')->where('user_id', $user->id)->update(['is_active' => false]),
        'scope' => $user->currentAccessToken()->forceFill(['abilities' => ['telemetry:read']])->save(),
        'token' => $user->currentAccessToken()->delete(),
        'token-expiry' => $user->currentAccessToken()->forceFill(['expires_at' => CarbonImmutable::now('UTC')])->save(),
        'family-expiry' => ApiRefreshToken::query()->where('user_id', $user->id)->update(['expires_at' => CarbonImmutable::now('UTC')]),
    };
    expect(fn () => verifyLocalCameraProof($service, $proof))->toThrow(ApiV1Exception::class);
})->with(['account', 'membership', 'scope', 'token', 'token-expiry', 'family-expiry']);

it('preserves camera read access after a change between the two permitted roles', function () {
    [$user, , $service] = localCameraFixture();
    $proof = issueLocalCameraProof($service, $user);
    DB::table('users')->where('id', $user->id)->update(['role' => 'admin']);
    expect(verifyLocalCameraProof($service, $proof)['valid_for_ms'])->toBe(1000);
    DB::table('users')->where('id', $user->id)->update(['role' => 'usuario']);
    expect(verifyLocalCameraProof($service, $proof)['valid_for_ms'])->toBe(1000);
});

it('survives refresh in the same family and denies after that login logs out', function () {
    [$user, $pair, $service] = localCameraFixture();
    $proof = issueLocalCameraProof($service, $user);
    $new = app(HumanTokenService::class)->rotate($pair['refresh_token']);
    expect(verifyLocalCameraProof($service, $proof)['valid_for_ms'])->toBe(1000);
    $user->withAccessToken(PersonalAccessToken::findToken($new['access_token']));
    app(HumanTokenService::class)->revokeCurrentFamily($user);
    expect(fn () => verifyLocalCameraProof($service, $proof))->toThrow(ApiV1Exception::class);
});

it('does not revoke a second login when the first login closes', function () {
    [$user, , $service] = localCameraFixture();
    $first = issueLocalCameraProof($service, $user);
    $firstAccess = $user->currentAccessToken();
    $secondPair = app(HumanTokenService::class)->issue($user, 'synthetic-other-client');
    $user->withAccessToken(PersonalAccessToken::findToken($secondPair['access_token']));
    $second = issueLocalCameraProof($service, $user);
    $user->withAccessToken($firstAccess);
    app(HumanTokenService::class)->revokeCurrentFamily($user);
    expect(fn () => verifyLocalCameraProof($service, $first))->toThrow(ApiV1Exception::class);
    expect(verifyLocalCameraProof($service, $second)['valid_for_ms'])->toBe(1000);
});

it('requires a real bound login and its current scope at issue time', function (string $change) {
    [$user, , $service] = localCameraFixture();
    match ($change) {
        'no-login' => $user->withAccessToken(null),
        'no-family' => ApiRefreshToken::query()->where('user_id', $user->id)->delete(),
        'revoked-token' => $user->currentAccessToken()->delete(),
        'no-scope' => $user->currentAccessToken()->forceFill(['abilities' => []])->save(),
    };
    expect(fn () => issueLocalCameraProof($service, $user))->toThrow(ApiV1Exception::class);
})->with(['no-login', 'no-family', 'revoked-token', 'no-scope']);

it('fails closed without opt-in or canonical binding', function (string $key, mixed $value) {
    [$user, , $service] = localCameraFixture();
    config()->set($key, $value);
    expect(fn () => issueLocalCameraProof($service, $user))->toThrow(ApiV1Exception::class);
})->with([
    ['hydrobox.camera.local_enabled', false], ['hydrobox.camera.local_enabled', 'true'],
    ['hydrobox.core_device_key', null], ['hydrobox.core_site_key', 'invalid/name'],
    ['hydrobox.camera.session_ttl_seconds', 0], ['hydrobox.camera.session_ttl_seconds', 301],
]);

it('rejects a valid envelope with another purpose or an open payload shape', function (string $change) {
    [$user, , $service] = localCameraFixture();
    $proof = issueLocalCameraProof($service, $user);
    $prefix = 'api-lcam-grant-1.';
    $claims = json_decode(Crypt::decryptString(substr($proof['grant'], strlen($prefix))), true);
    if ($change === 'purpose') {
        $claims['purpose'] = 'camera-playback';
    } else {
        $claims['unexpected'] = 'private';
    }
    $proof['grant'] = $prefix.Crypt::encryptString(json_encode($claims));
    expect(fn () => verifyLocalCameraProof($service, $proof))->toThrow(ApiV1Exception::class);
})->with(['purpose', 'extra-field']);

it('exchanges a human login for a channel proof and verifies it without a human bearer', function () {
    [, $pair] = localCameraFixture();
    $body = ['device_key' => 'edge_main', 'challenge' => str_repeat('a', 64)];
    $proof = $this->withToken($pair['access_token'])->postJson(
        '/api/v1/sites/university-lab/camera-local/grants', $body)
        ->assertCreated()->assertHeader('Cache-Control', 'no-store, private')->json('data');
    app('auth')->forgetGuards();
    $this->withHeader('Authorization', '')->postJson(
        '/api/v1/sites/university-lab/camera-local/verify', $body + ['grant' => $proof['grant']])
        ->assertOk()->assertJsonPath('data.valid_for_ms', 1000)
        ->assertJsonMissingPath('data.user_id')->assertJsonMissingPath('data.family_uuid');
});

it('requires human authentication and camera scope to issue through HTTP', function () {
    [, $pair] = localCameraFixture();
    $body = ['device_key' => 'edge_main', 'challenge' => str_repeat('a', 64)];
    $url = '/api/v1/sites/university-lab/camera-local/grants';
    $this->postJson($url, $body)->assertUnauthorized();
    PersonalAccessToken::findToken($pair['access_token'])->forceFill(['abilities' => ['telemetry:read']])->save();
    app('auth')->forgetGuards();
    $this->withToken($pair['access_token'])->postJson($url, $body)->assertForbidden();
});

it('rejects open or mistyped JSON requests without reflecting their contents', function (array $extra) {
    [, $pair] = localCameraFixture();
    $body = array_replace(['device_key' => 'edge_main', 'challenge' => str_repeat('a', 64)], $extra);
    $this->withToken($pair['access_token'])->postJson(
        '/api/v1/sites/university-lab/camera-local/grants', $body)
        ->assertUnprocessable()->assertDontSee('synthetic-private-value');
})->with([
    [['unexpected' => 'synthetic-private-value']], [['challenge' => true]],
    [['device_key' => ['synthetic-private-value']]], [['challenge' => str_repeat('A', 64)]],
]);

it('rate limits verification even when the supplied proof is invalid', function () {
    RateLimiter::for('api-camera-local-verify', fn () => Limit::perMinute(2)->by('synthetic-verification-test'));
    $body = ['device_key' => 'edge_main', 'challenge' => str_repeat('a', 64),
        'grant' => 'api-lcam-grant-1.invalid-private-input'];
    $url = '/api/v1/sites/university-lab/camera-local/verify';
    $this->postJson($url, $body)->assertForbidden();
    $this->postJson($url, $body)->assertForbidden();
    $this->postJson($url, $body)->assertStatus(429);
});
