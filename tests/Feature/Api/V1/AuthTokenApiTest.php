<?php

use App\Models\ApiRefreshToken;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function issueHumanToken(Tests\TestCase $case, array $overrides = []): array
{
    $payload = array_merge([
        'email' => 'operator@example.test',
        'password' => 'synthetic-password',
        'device_name' => 'test-device',
    ], $overrides);

    return $case->postJson('/api/v1/auth/token', $payload)
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                'token_type',
                'access_token',
                'access_expires_at',
                'refresh_token',
                'refresh_expires_at',
            ],
            'meta' => ['api_version', 'request_id'],
        ])
        ->json('data');
}

test('active user receives short access and hashed rotating refresh tokens', function () {
    $user = User::factory()->create([
        'email' => 'operator@example.test',
        'password' => 'synthetic-password',
        'role' => 'usuario',
        'estado' => 'Activo',
    ]);

    $tokens = issueHumanToken($this);

    expect($tokens['token_type'])->toBe('Bearer')
        ->and($tokens['access_token'])->not->toBe($tokens['refresh_token'])
        ->and(strlen($tokens['refresh_token']))->toBeGreaterThanOrEqual(64)
        ->and(CarbonImmutable::parse($tokens['access_expires_at'])->diffInSeconds(now(), true))->toBeBetween(899, 900)
        ->and(CarbonImmutable::parse($tokens['refresh_expires_at'])->diffInDays(now(), true))->toBeBetween(29.99, 30.0)
        ->and(Str::isUuid($user->refresh()->api_uuid))->toBeTrue();

    $access = DB::table('personal_access_tokens')->first();
    $refresh = ApiRefreshToken::query()->firstOrFail();

    expect($access->tokenable_id)->toBe($user->id)
        ->and($access->token)->not->toBe($tokens['access_token'])
        ->and($refresh->token_hash)->toBe(hash('sha256', $tokens['refresh_token']))
        ->and($refresh->token_hash)->not->toBe($tokens['refresh_token'])
        ->and($refresh->used_at)->toBeNull()
        ->and($refresh->revoked_at)->toBeNull();

    $abilities = json_decode($access->abilities, true, flags: JSON_THROW_ON_ERROR);
    expect($abilities)->toContain('profile:read', 'catalog:read')
        ->not->toContain('command:write');
});

test('invalid credentials and inactive accounts have one uniform response', function () {
    User::factory()->create([
        'email' => 'operator@example.test',
        'password' => 'synthetic-password',
        'estado' => 'Inactivo',
    ]);

    foreach ([
        ['email' => 'missing@example.test', 'password' => 'synthetic-password'],
        ['email' => 'operator@example.test', 'password' => 'wrong-password'],
        ['email' => 'operator@example.test', 'password' => 'synthetic-password'],
    ] as $credentials) {
        $this->postJson('/api/v1/auth/token', [
            ...$credentials,
            'device_name' => 'test-device',
        ])->assertUnauthorized()
            ->assertJsonPath('code', 'auth.invalid_credentials')
            ->assertJsonMissingPath('errors.password');
    }

    expect(DB::table('personal_access_tokens')->count())->toBe(0)
        ->and(ApiRefreshToken::query()->count())->toBe(0);
});

test('refresh rotates both tokens and reuse revokes the whole family', function () {
    User::factory()->create([
        'email' => 'operator@example.test',
        'password' => 'synthetic-password',
        'estado' => 'Activo',
    ]);
    $first = issueHumanToken($this);

    $second = $this->postJson('/api/v1/auth/refresh', [
        'refresh_token' => $first['refresh_token'],
    ])->assertOk()->json('data');

    expect($second['access_token'])->not->toBe($first['access_token'])
        ->and($second['refresh_token'])->not->toBe($first['refresh_token'])
        ->and(DB::table('personal_access_tokens')->count())->toBe(1)
        ->and(ApiRefreshToken::query()->whereNotNull('used_at')->count())->toBe(1);

    $this->withToken($first['access_token'])
        ->getJson('/api/v1/sites/university-lab/catalogs/crops')
        ->assertUnauthorized();

    $this->postJson('/api/v1/auth/refresh', [
        'refresh_token' => $first['refresh_token'],
    ])->assertConflict()->assertJsonPath('code', 'auth.refresh_reused');

    expect(DB::table('personal_access_tokens')->count())->toBe(0)
        ->and(ApiRefreshToken::query()->whereNull('revoked_at')->count())->toBe(0);

    $this->withToken($second['access_token'])
        ->getJson('/api/v1/sites/university-lab/catalogs/crops')
        ->assertUnauthorized();
});

test('logout revokes the current token family', function () {
    User::factory()->create([
        'email' => 'operator@example.test',
        'password' => 'synthetic-password',
        'estado' => 'Activo',
    ]);
    $tokens = issueHumanToken($this);

    $this->withToken($tokens['access_token'])
        ->postJson('/api/v1/auth/logout')
        ->assertNoContent()
        ->assertHeader('X-Request-Id');

    expect(DB::table('personal_access_tokens')->count())->toBe(0)
        ->and(ApiRefreshToken::query()->whereNull('revoked_at')->count())->toBe(0);

    $this->postJson('/api/v1/auth/refresh', [
        'refresh_token' => $tokens['refresh_token'],
    ])->assertUnauthorized()->assertJsonPath('code', 'auth.token_revoked');
});

test('expired refresh token is terminal and cannot issue another pair', function () {
    User::factory()->create([
        'email' => 'operator@example.test',
        'password' => 'synthetic-password',
        'estado' => 'Activo',
    ]);
    $tokens = issueHumanToken($this);
    ApiRefreshToken::query()->update(['expires_at' => now()->subSecond()]);

    $this->postJson('/api/v1/auth/refresh', [
        'refresh_token' => $tokens['refresh_token'],
    ])->assertUnauthorized()->assertJsonPath('code', 'auth.token_expired');

    expect(ApiRefreshToken::query()->whereNotNull('revoked_at')->count())->toBe(1)
        ->and(DB::table('personal_access_tokens')->count())->toBe(0);
});

test('auth validation rejects unknown fields without echoing secrets', function () {
    $this->postJson('/api/v1/auth/token', [
        'email' => 'operator@example.test',
        'password' => 'synthetic-password',
        'device_name' => 'test-device',
        'unexpected' => 'value',
    ])->assertUnprocessable()
        ->assertJsonPath('code', 'request.validation_failed')
        ->assertJsonMissing(['synthetic-password']);
});

test('me returns the canonical principal without exposing credentials', function () {
    $user = User::factory()->create([
        'email' => 'operator@example.test',
        'password' => 'synthetic-password',
        'role' => 'usuario',
        'estado' => 'Activo',
    ]);
    DB::table('api_site_memberships')->insert([
        ['user_id' => $user->id, 'site_key' => 'site-z', 'is_active' => true],
        ['user_id' => $user->id, 'site_key' => 'site-a', 'is_active' => true],
        ['user_id' => $user->id, 'site_key' => 'site-disabled', 'is_active' => false],
    ]);
    $tokens = issueHumanToken($this);

    $this->withToken($tokens['access_token'])
        ->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.principal_uuid', $user->api_uuid)
        ->assertJsonPath('data.principal_type', 'user')
        ->assertJsonPath('data.role_key', 'operator')
        ->assertJsonPath('data.status_key', 'active')
        ->assertJsonPath('data.site_keys', ['site-a', 'site-z'])
        ->assertJsonPath('data.email', 'operator@example.test')
        ->assertJsonMissingPath('data.password')
        ->assertJsonMissingPath('data.refresh_token');
});

test('password changes and suspension revoke every token family', function () {
    $user = User::factory()->create([
        'email' => 'operator@example.test',
        'password' => 'synthetic-password',
        'estado' => 'Activo',
    ]);
    $first = issueHumanToken($this, ['device_name' => 'phone-a']);
    $second = issueHumanToken($this, ['device_name' => 'phone-b']);

    $user->update(['password' => 'new-synthetic-password']);

    expect(DB::table('personal_access_tokens')->count())->toBe(0)
        ->and(ApiRefreshToken::query()->whereNull('revoked_at')->count())->toBe(0);
    $this->withToken($first['access_token'])->getJson('/api/v1/me')->assertUnauthorized();
    $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $second['refresh_token']])
        ->assertUnauthorized()
        ->assertJsonPath('code', 'auth.token_revoked');

    $third = $this->postJson('/api/v1/auth/token', [
        'email' => 'operator@example.test',
        'password' => 'new-synthetic-password',
        'device_name' => 'phone-c',
    ])->assertOk()->json('data');
    $user->update(['estado' => 'Inactivo']);

    expect(DB::table('personal_access_tokens')->count())->toBe(0)
        ->and(ApiRefreshToken::query()->whereNull('revoked_at')->count())->toBe(0);
    $this->postJson('/api/v1/auth/refresh', ['refresh_token' => $third['refresh_token']])
        ->assertUnauthorized()
        ->assertJsonPath('code', 'auth.token_revoked');
});

test('auth rate limit uses the API problem contract', function () {
    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $this->postJson('/api/v1/auth/token', [
            'email' => 'limited@example.test',
            'password' => 'invalid-password',
            'device_name' => 'test-device',
        ])->assertUnauthorized();
    }

    $this->postJson('/api/v1/auth/token', [
        'email' => 'limited@example.test',
        'password' => 'invalid-password',
        'device_name' => 'test-device',
    ])->assertTooManyRequests()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertHeader('Retry-After')
        ->assertJsonPath('code', 'request.rate_limited')
        ->assertJsonStructure(['request_id']);
});
