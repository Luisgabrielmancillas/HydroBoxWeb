<?php

use App\Exceptions\ApiV1Exception;
use App\Models\ApiRefreshToken;
use App\Models\EdgePrincipal;
use App\Models\User;
use App\Services\Auth\HumanTokenService;
use App\Services\Camera\CameraSessionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-09-26T12:00:00Z');
    config()->set('hydrobox.core_site_key', 'university-lab');
    config()->set('hydrobox.core_device_key', 'edge_main');
    config()->set('hydrobox.camera', [
        'enabled' => true,
        'relay_base_url' => 'https://media.example.test',
        'signing_key' => 'synthetic-camera-signing-key-for-tests',
        'session_ttl_seconds' => 300,
        'publish_grant_ttl_seconds' => 60,
        'max_sessions_per_user' => 2,
    ]);
});

function cameraAuthenticate($case, User $user, array $abilities = ['camera:read']): void
{
    $pair = app(HumanTokenService::class)->issue($user, 'synthetic-camera-test');
    PersonalAccessToken::findToken($pair['access_token'])->forceFill(['abilities' => $abilities])->save();
    app('auth')->forgetGuards();
    $case->withToken($pair['access_token']);
}

function cameraUser($case, array $abilities = ['camera:read'], string $role = 'usuario'): User
{
    $user = User::factory()->create(['role' => $role, 'estado' => 'Activo']);
    DB::table('api_site_memberships')->insert([
        'user_id' => $user->id,
        'site_key' => 'university-lab',
        'is_active' => true,
    ]);
    cameraAuthenticate($case, $user, $abilities);

    return $user;
}

it('rejects unsafe relay URLs before minting any grant', function (string $url) {
    cameraUser($this);
    config()->set('hydrobox.camera.relay_base_url', $url);
    $this->postJson('/api/v1/sites/university-lab/camera-sessions', [], [
        'Idempotency-Key' => 'eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee',
    ])->assertStatus(503)->assertJsonPath('code', 'camera.unavailable');
    expect(DB::table('api_camera_sessions')->count())->toBe(0);
})->with([
    'http://media.example.test', 'https://user:pass@media.example.test',
    'https://media.example.test?secret=x', 'https://media.example.test#fragment',
    "https://media.example.test\n", 'https://media.example.test:0',
]);

it('creates an idempotent ephemeral WHEP session without storing its token', function () {
    cameraUser($this);
    $key = '11111111-1111-4111-8111-111111111111';
    $url = '/api/v1/sites/university-lab/camera-sessions';

    $first = $this->postJson($url, [], ['Idempotency-Key' => $key])
        ->assertCreated()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('data.transport', 'webrtc-whep')
        ->assertJsonPath('data.status', 'requested')
        ->assertJsonPath('data.playback_url', fn (string $value): bool => str_starts_with($value, 'https://media.example.test/whep/'));
    $token = $first->json('data.access_token');
    $sessionUuid = $first->json('data.session_uuid');

    $second = $this->postJson($url, [], ['Idempotency-Key' => $key])->assertCreated();
    expect($second->json('data.session_uuid'))->toBe($sessionUuid)
        ->and($second->json('data.access_token'))->toBe($token)
        ->and(DB::table('api_camera_sessions')->count())->toBe(1)
        ->and(DB::table('api_camera_sessions')->value('token_hash'))->toBe(hash('sha256', $token))
        ->and(DB::table('api_camera_sessions')->value('token_hash'))->not->toBe($token);
});

it('enforces scope site membership and per-user limits', function () {
    cameraUser($this, []);
    $this->postJson('/api/v1/sites/university-lab/camera-sessions', [], [
        'Idempotency-Key' => '22222222-2222-4222-8222-222222222222',
    ])->assertForbidden()->assertJsonPath('code', 'authorization.scope_denied');

    $user = cameraUser($this);
    foreach ([3, 4] as $digit) {
        $this->postJson('/api/v1/sites/university-lab/camera-sessions', [], [
            'Idempotency-Key' => "$digit$digit$digit$digit$digit$digit$digit$digit-$digit$digit$digit$digit-4$digit$digit$digit-8$digit$digit$digit-$digit$digit$digit$digit$digit$digit$digit$digit$digit$digit$digit$digit",
        ])->assertCreated();
    }
    $this->postJson('/api/v1/sites/university-lab/camera-sessions', [], [
        'Idempotency-Key' => '55555555-5555-4555-8555-555555555555',
    ])->assertConflict()->assertJsonPath('code', 'camera.session_limit');

    expect(DB::table('api_camera_sessions')->where('user_id', $user->id)->count())->toBe(2);
});

it('closes only the owning session idempotently and removes Edge demand', function () {
    $user = cameraUser($this);
    $created = $this->postJson('/api/v1/sites/university-lab/camera-sessions', [], [
        'Idempotency-Key' => '66666666-6666-4666-8666-666666666666',
    ])->assertCreated();
    $session = $created->json('data.session_uuid');

    $edge = EdgePrincipal::query()->create([
        'principal_uuid' => '77777777-7777-4777-8777-777777777777',
        'site_key' => 'university-lab',
        'device_key' => 'edge_main',
        'name' => 'Test Edge',
        'is_active' => true,
    ]);
    Sanctum::actingAs($edge, ['camera:publish']);
    $this->getJson('/api/v1/sites/university-lab/camera/demand')
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('data.active_sessions', 1)
        ->assertJsonPath('data.transport', 'webrtc-whip')
        ->assertJsonPath('data.publish_url', 'https://media.example.test/whip/sites/university-lab/edge_main');

    cameraAuthenticate($this, $user);
    $url = "/api/v1/sites/university-lab/camera-sessions/$session";
    $this->deleteJson($url)->assertNoContent();
    $this->deleteJson($url)->assertNoContent();

    Sanctum::actingAs($edge, ['camera:publish']);
    $this->getJson('/api/v1/sites/university-lab/camera/demand')
        ->assertOk()
        ->assertJsonPath('data.active_sessions', 0)
        ->assertJsonMissingPath('data.access_token');
});

it('fails closed when disabled or when another Edge requests demand', function () {
    cameraUser($this);
    config()->set('hydrobox.camera.enabled', false);
    $this->postJson('/api/v1/sites/university-lab/camera-sessions', [], [
        'Idempotency-Key' => '88888888-8888-4888-8888-888888888888',
    ])->assertServiceUnavailable()->assertJsonPath('code', 'camera.unavailable');

    config()->set('hydrobox.camera.enabled', true);
    $other = EdgePrincipal::query()->create([
        'principal_uuid' => '99999999-9999-4999-8999-999999999999',
        'site_key' => 'university-lab',
        'device_key' => 'edge_other',
        'name' => 'Other Edge',
        'is_active' => true,
    ]);
    Sanctum::actingAs($other, ['camera:publish']);
    $this->getJson('/api/v1/sites/university-lab/camera/demand')
        ->assertNotFound()->assertJsonPath('code', 'resource.not_found');
});

it('brokers the authenticated SCADA session without embedding a relay secret', function () {
    $user = User::factory()->create(['role' => 'usuario', 'estado' => 'Activo']);
    DB::table('api_site_memberships')->insert([
        'user_id' => $user->id,
        'site_key' => 'university-lab',
        'is_active' => true,
    ]);

    $response = $this->actingAs($user)->postJson('/scada/camera-sessions', [], [
        'Idempotency-Key' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
    ])->assertCreated()->assertHeader('Cache-Control', 'no-store, private');

    expect($response->json('data.transport'))->toBe('webrtc-whep')
        ->and($response->getContent())->not->toContain('synthetic-camera-signing-key-for-tests');
});

function independentCameraClients(): array
{
    $user = User::factory()->create(['role' => 'usuario', 'estado' => 'Activo']);
    DB::table('api_site_memberships')->insert([
        'user_id' => $user->id, 'site_key' => 'university-lab', 'is_active' => true,
    ]);
    $tokens = app(HumanTokenService::class);

    return [$user, $tokens->issue($user, 'synthetic-desktop'), $tokens->issue($user, 'synthetic-mobile')];
}

function openIndependentCamera($case, array $pair, ?string $key = null): array
{
    app('auth')->forgetGuards();

    return $case->withToken($pair['access_token'])->postJson('/api/v1/sites/university-lab/camera-sessions', [], [
        'Idempotency-Key' => $key ?? (string) Str::uuid(),
    ])->assertCreated()->assertJsonMissingPath('data.auth_family_uuid')->json('data');
}

function cameraDemandForTest(): array
{
    $edge = new EdgePrincipal(['site_key' => 'university-lab', 'device_key' => 'edge_main']);

    return app(CameraSessionService::class)->demand($edge);
}

it('logs out Desktop without closing Mobile camera or revoking its login for the same account', function () {
    [$user, $desktop, $mobile] = independentCameraClients();
    $first = openIndependentCamera($this, $desktop);
    $second = openIndependentCamera($this, $mobile);
    $family = ApiRefreshToken::query()->where('token_hash', hash('sha256', $desktop['refresh_token']))->value('family_uuid');
    expect(DB::table('api_camera_sessions')->where('session_uuid', $first['session_uuid'])->value('auth_family_uuid'))->toBe($family);

    app('auth')->forgetGuards();
    $this->withToken($desktop['access_token'])->postJson('/api/v1/auth/logout')->assertNoContent();
    expect(DB::table('api_camera_sessions')->where('session_uuid', $first['session_uuid'])->value('status_key'))->toBe('closed')
        ->and(DB::table('api_camera_sessions')->where('session_uuid', $second['session_uuid'])->value('closed_at'))->toBeNull()
        ->and(cameraDemandForTest()['active_sessions'])->toBe(1);
    app('auth')->forgetGuards();
    $this->withToken($mobile['access_token'])->getJson('/api/v1/me')->assertOk();
    app('auth')->forgetGuards();
    $this->withToken($desktop['access_token'])->getJson('/api/v1/me')->assertUnauthorized();
});

it('keeps a browser cookie grant available when the same account logs out Desktop API', function () {
    [$user, $desktop] = independentCameraClients();
    // SCADA uses this same service with a cookie-authenticated User, not an API family.
    $web = app(CameraSessionService::class)->create($user, 'university-lab', (string) Str::uuid());
    $first = openIndependentCamera($this, $desktop);
    app('auth')->forgetGuards();
    $this->withToken($desktop['access_token'])->postJson('/api/v1/auth/logout')->assertNoContent();
    expect(DB::table('api_camera_sessions')->where('session_uuid', $web['session_uuid'])->value('closed_at'))->toBeNull()
        ->and(DB::table('api_camera_sessions')->where('session_uuid', $first['session_uuid'])->value('status_key'))->toBe('closed')
        ->and(cameraDemandForTest()['active_sessions'])->toBe(1);
});

it('manual playback close targets one UUID not another viewer or the capture service', function () {
    [, $desktop, $mobile] = independentCameraClients();
    $first = openIndependentCamera($this, $desktop);
    $second = openIndependentCamera($this, $mobile);
    app('auth')->forgetGuards();
    $this->withToken($desktop['access_token'])->deleteJson('/api/v1/sites/university-lab/camera-sessions/'.$first['session_uuid'])->assertNoContent();
    expect(DB::table('api_camera_sessions')->where('session_uuid', $second['session_uuid'])->value('closed_at'))->toBeNull()
        ->and(cameraDemandForTest()['active_sessions'])->toBe(1);
});

it('rotates login tokens without changing camera ownership and rejects adoption from another login', function () {
    [, $desktop, $mobile] = independentCameraClients();
    $key = (string) Str::uuid();
    $first = openIndependentCamera($this, $desktop, $key);
    app('auth')->forgetGuards();
    $rotated = $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $desktop['refresh_token']])->assertOk()->json('data');
    $again = openIndependentCamera($this, $rotated, $key);
    expect($again['session_uuid'])->toBe($first['session_uuid']);
    app('auth')->forgetGuards();
    $this->withToken($mobile['access_token'])->postJson('/api/v1/sites/university-lab/camera-sessions', [], [
        'Idempotency-Key' => $key,
    ])->assertConflict()->assertJsonPath('code', 'camera.session_conflict')->assertJsonMissingPath('data.access_token');
    expect(DB::table('api_camera_sessions')->count())->toBe(1);
    app('auth')->forgetGuards();
    $this->withToken($rotated['access_token'])->postJson('/api/v1/auth/logout')->assertNoContent();
    expect(DB::table('api_camera_sessions')->value('status_key'))->toBe('closed');
});

it('refresh reuse revokes its family camera without closing another clients camera', function () {
    [, $desktop, $mobile] = independentCameraClients();
    $first = openIndependentCamera($this, $desktop);
    $second = openIndependentCamera($this, $mobile);
    app('auth')->forgetGuards();
    $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $desktop['refresh_token']])->assertOk();
    $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $desktop['refresh_token']])
        ->assertConflict()->assertJsonPath('code', 'auth.refresh_reused');
    expect(DB::table('api_camera_sessions')->where('session_uuid', $first['session_uuid'])->value('status_key'))->toBe('closed')
        ->and(DB::table('api_camera_sessions')->where('session_uuid', $second['session_uuid'])->value('closed_at'))->toBeNull()
        ->and(cameraDemandForTest()['active_sessions'])->toBe(1);
});

it('global account revocation still closes every family and browser camera', function () {
    [$user, $desktop, $mobile] = independentCameraClients();
    config()->set('hydrobox.camera.max_sessions_per_user', 3);
    app(CameraSessionService::class)->create($user, 'university-lab', (string) Str::uuid());
    openIndependentCamera($this, $desktop);
    openIndependentCamera($this, $mobile);
    app(HumanTokenService::class)->revokeAllForUser($user);
    expect(DB::table('api_camera_sessions')->whereNull('closed_at')->count())->toBe(0)
        ->and(DB::table('personal_access_tokens')->count())->toBe(0)
        ->and(cameraDemandForTest()['active_sessions'])->toBe(0);
});

it('rejects persistent access tokens without an issued family instead of creating unowned API grants', function () {
    [$user] = independentCameraClients();
    $unbound = $user->createToken('synthetic-unbound', ['camera:read'])->plainTextToken;
    app('auth')->forgetGuards();
    $this->withToken($unbound)->postJson('/api/v1/sites/university-lab/camera-sessions', [], [
        'Idempotency-Key' => (string) Str::uuid(),
    ])->assertUnauthorized()->assertJsonPath('code', 'auth.token_revoked');
    expect(DB::table('api_camera_sessions')->count())->toBe(0);
});

it('rejects an already deleted token object instead of treating it as cookie authentication', function () {
    [$user, $desktop] = independentCameraClients();
    $token = PersonalAccessToken::findToken($desktop['access_token']);
    $user->withAccessToken($token);
    $token->delete();
    expect($token->exists)->toBeFalse();
    try {
        app(CameraSessionService::class)->create($user, 'university-lab', (string) Str::uuid());
        $this->fail('Deleted access token created an unowned camera grant.');
    } catch (ApiV1Exception $error) {
        expect($error->status)->toBe(401);
    }
    expect(DB::table('api_camera_sessions')->count())->toBe(0);
});

it('upgrades camera ownership additively without guessing old browser or API owners', function () {
    $migration = require database_path('migrations/2026_10_23_000000_add_auth_family_to_api_camera_sessions.php');
    $migration->down();
    expect(Schema::hasColumn('api_camera_sessions', 'auth_family_uuid'))->toBeFalse();
    try {
        [$user] = independentCameraClients();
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
        ->and(DB::table('api_camera_sessions')->where('session_uuid', $uuid)->value('status_key'))->toBe('requested');
});
