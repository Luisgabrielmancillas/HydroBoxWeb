<?php

use App\Models\EdgePrincipal;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

function cameraUser(array $abilities = ['camera:read'], string $role = 'usuario'): User
{
    $user = User::factory()->create(['role' => $role, 'estado' => 'Activo']);
    DB::table('api_site_memberships')->insert([
        'user_id' => $user->id,
        'site_key' => 'university-lab',
        'is_active' => true,
    ]);
    Sanctum::actingAs($user, $abilities);

    return $user;
}

it('rejects unsafe relay URLs before minting any grant', function (string $url) {
    cameraUser();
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
    cameraUser();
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
    cameraUser([]);
    $this->postJson('/api/v1/sites/university-lab/camera-sessions', [], [
        'Idempotency-Key' => '22222222-2222-4222-8222-222222222222',
    ])->assertForbidden()->assertJsonPath('code', 'authorization.scope_denied');

    $user = cameraUser();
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
    $user = cameraUser();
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

    Sanctum::actingAs($user, ['camera:read']);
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
    cameraUser();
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
