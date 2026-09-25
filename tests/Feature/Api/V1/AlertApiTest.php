<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config()->set('hydrobox.core_connection', 'sqlite');
    Schema::create('alerts', function (Blueprint $table) {
        $table->increments('alert_id');
        $table->uuid('alert_uuid')->unique();
        $table->string('alert_key');
        $table->string('severity_key');
        $table->string('subject_type');
        $table->string('subject_key');
        $table->string('dedupe_key');
        $table->string('active_dedupe_key')->nullable()->unique();
        $table->string('status_key');
        $table->string('summary');
        $table->string('detail');
        $table->unsignedInteger('occurrence_count')->default(1);
        $table->dateTime('first_occurred_at');
        $table->dateTime('last_occurred_at');
        $table->dateTime('last_evaluated_at');
        $table->dateTime('acknowledged_at')->nullable();
        $table->dateTime('resolved_at')->nullable();
        $table->uuid('correlation_uuid')->nullable();
    });
    Schema::create('alert_acknowledgements', function (Blueprint $table) {
        $table->increments('alert_acknowledgement_id');
        $table->uuid('acknowledgement_uuid')->unique();
        $table->unsignedInteger('alert_id')->unique();
        $table->string('idempotency_key');
        $table->string('actor_type');
        $table->string('actor_key');
        $table->unsignedInteger('acknowledged_by_user_id')->nullable();
        $table->dateTime('acknowledged_at');
        $table->unique(['actor_type', 'actor_key', 'idempotency_key']);
    });
    Schema::create('alert_events', function (Blueprint $table) {
        $table->increments('alert_event_id');
        $table->uuid('event_uuid')->unique();
        $table->unsignedInteger('alert_id');
        $table->string('event_key');
        $table->string('severity_key');
        $table->string('reason_code');
        $table->string('actor_type')->nullable();
        $table->string('actor_key')->nullable();
        $table->unsignedInteger('actor_user_id')->nullable();
        $table->uuid('correlation_uuid')->nullable();
        $table->dateTime('occurred_at');
    });

    DB::table('alerts')->insert([
        [
            'alert_id' => 1,
            'alert_uuid' => '11111111-1111-4111-8111-111111111111',
            'alert_key' => 'edge_offline',
            'severity_key' => 'critical',
            'subject_type' => 'device',
            'subject_key' => 'edge_main',
            'dedupe_key' => 'edge_offline:device:edge_main',
            'active_dedupe_key' => 'edge_offline:device:edge_main',
            'status_key' => 'open',
            'summary' => 'Edge sin health reciente',
            'detail' => 'La evidencia superó el umbral.',
            'occurrence_count' => 2,
            'first_occurred_at' => '2026-09-24 10:00:00.000000',
            'last_occurred_at' => '2026-09-24 10:05:00.000000',
            'last_evaluated_at' => '2026-09-24 10:05:00.000000',
            'acknowledged_at' => null,
            'resolved_at' => null,
            'correlation_uuid' => null,
        ],
        [
            'alert_id' => 2,
            'alert_uuid' => '22222222-2222-4222-8222-222222222222',
            'alert_key' => 'telemetry_stale',
            'severity_key' => 'warning',
            'subject_type' => 'sensor',
            'subject_key' => 'ph',
            'dedupe_key' => 'telemetry_stale:sensor:ph',
            'active_dedupe_key' => null,
            'status_key' => 'resolved',
            'summary' => 'Telemetría antigua',
            'detail' => 'La lectura se recuperó.',
            'occurrence_count' => 1,
            'first_occurred_at' => '2026-09-24 09:00:00.000000',
            'last_occurred_at' => '2026-09-24 09:00:00.000000',
            'last_evaluated_at' => '2026-09-24 09:10:00.000000',
            'acknowledged_at' => null,
            'resolved_at' => '2026-09-24 09:10:00.000000',
            'correlation_uuid' => null,
        ],
    ]);
});

function authorizeAlertApi(array $abilities = ['alert:read', 'alert:acknowledge'], string $role = 'usuario'): User
{
    $user = User::factory()->create(['role' => $role]);
    DB::table('api_site_memberships')->insert([
        'user_id' => $user->id,
        'site_key' => 'university-lab',
        'is_active' => true,
    ]);
    Sanctum::actingAs($user, $abilities);

    return $user;
}

it('lists alert projections with filters and stable pagination metadata', function () {
    authorizeAlertApi(['alert:read']);

    $this->getJson('/api/v1/sites/university-lab/alerts?status_key=open&severity=critical&limit=1')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.alert_uuid', '11111111-1111-4111-8111-111111111111')
        ->assertJsonPath('data.0.occurrence_count', 2)
        ->assertJsonPath('data.0.resolved_at', null)
        ->assertJsonPath('meta.has_more', false);
});

it('acknowledges with the portable API actor without inventing a Core user id', function () {
    $user = authorizeAlertApi();
    $key = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
    $url = '/api/v1/sites/university-lab/alerts/11111111-1111-4111-8111-111111111111/acknowledgements';

    $this->postJson($url, [], ['Idempotency-Key' => $key])
        ->assertCreated()
        ->assertJsonPath('data.status_key', 'acknowledged');
    $this->postJson($url, [], ['Idempotency-Key' => $key])
        ->assertCreated()
        ->assertJsonPath('data.status_key', 'acknowledged');

    expect(DB::table('alert_acknowledgements')->count())->toBe(1)
        ->and(DB::table('alert_events')->count())->toBe(1)
        ->and(DB::table('alert_acknowledgements')->value('actor_type'))->toBe('api_user')
        ->and(DB::table('alert_acknowledgements')->value('actor_key'))->toBe($user->api_uuid)
        ->and(DB::table('alert_acknowledgements')->value('acknowledged_by_user_id'))->toBeNull();
});

it('rejects lifecycle and idempotency conflicts without changing history', function () {
    authorizeAlertApi();
    $key = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
    $open = '/api/v1/sites/university-lab/alerts/11111111-1111-4111-8111-111111111111/acknowledgements';
    $resolved = '/api/v1/sites/university-lab/alerts/22222222-2222-4222-8222-222222222222/acknowledgements';

    $this->postJson($open, [], ['Idempotency-Key' => $key])->assertCreated();
    $this->postJson($resolved, [], ['Idempotency-Key' => $key])
        ->assertConflict()->assertJsonPath('code', 'request.idempotency_conflict');
    $this->postJson($open, [], ['Idempotency-Key' => 'cccccccc-cccc-4ccc-8ccc-cccccccccccc'])
        ->assertConflict()->assertJsonPath('code', 'alert.lifecycle_conflict');

    expect(DB::table('alert_acknowledgements')->count())->toBe(1)
        ->and(DB::table('alert_events')->count())->toBe(1);
});

it('enforces alert scopes and validates acknowledgement identity', function () {
    authorizeAlertApi(['alert:read']);
    $url = '/api/v1/sites/university-lab/alerts/11111111-1111-4111-8111-111111111111/acknowledgements';

    $this->postJson($url, [], ['Idempotency-Key' => 'dddddddd-dddd-4ddd-8ddd-dddddddddddd'])
        ->assertForbidden()->assertJsonPath('code', 'authorization.scope_denied');
    $this->getJson('/api/v1/sites/university-lab/alerts?severity=urgent')
        ->assertUnprocessable()->assertJsonPath('code', 'request.validation_failed');
});
