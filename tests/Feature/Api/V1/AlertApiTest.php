<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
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

it('shows durable alerts in Web and filters by state and severity', function () {
    $user = authorizeAlertApi();
    $this->actingAs($user, 'web');

    $this->get('/alertas')
        ->assertOk()
        ->assertSee('Alertas del sistema')
        ->assertSee('El equipo principal dejó de responder')
        ->assertSee('Lectura sin actualizar')
        ->assertSee('Confirmar alerta')
        ->assertDontSee('btn-notificaciones');
    $this->get('/alertas?status_key=resolved&severity=warning')
        ->assertOk()
        ->assertSee('pH del agua')
        ->assertDontSee('Confirmar alerta')
        ->assertDontSee('El equipo principal dejó de responder');
    $this->get('/alertas?cursor=invalid')->assertUnprocessable();
    $this->get('/alertas?severity=urgent')->assertUnprocessable();
});

it('confirms an alert in Web and exposes the same durable state to API clients', function (string $role) {
    $user = authorizeAlertApi(role: $role);
    $this->actingAs($user, 'web');
    $this->getJson('/alertas/abiertas')->assertOk()->assertExactJson(['open' => 1]);

    $uuid = '11111111-1111-4111-8111-111111111111';
    $payload = ['idempotency_key' => 'eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee'];
    $url = "/alertas/{$uuid}/confirmar?severity=critical";
    for ($attempt = 0; $attempt < 2; $attempt++) {
        $this->post($url, $payload)
            ->assertRedirect('/alertas?severity=critical')
            ->assertSessionHas('success', 'Alerta confirmada.');
    }

    $this->getJson('/alertas/abiertas')->assertOk()->assertExactJson(['open' => 0]);
    $this->get('/alertas?status_key=acknowledged')->assertOk()->assertSee('Confirmada')->assertDontSee('Confirmar alerta');
    $this->post('/alertas/22222222-2222-4222-8222-222222222222/confirmar', $payload)->assertSessionHas('error');

    Sanctum::actingAs($user, ['alert:read']);
    $this->getJson('/api/v1/sites/university-lab/alerts?status_key=acknowledged')
        ->assertOk()->assertJsonPath('data.0.alert_uuid', $uuid);
    expect(DB::table('alert_acknowledgements')->count())->toBe(1)
        ->and(DB::table('alert_acknowledgements')->value('actor_key'))->toBe($user->api_uuid)
        ->and(DB::table('alert_events')->count())->toBe(1);
})->with(['admin', 'usuario']);

it('requires an authenticated site member for the Web alert list, badge and acknowledgement', function () {
    $url = '/alertas/11111111-1111-4111-8111-111111111111/confirmar';
    $payload = ['idempotency_key' => 'ffffffff-ffff-4fff-8fff-ffffffffffff'];
    $this->get('/alertas')->assertRedirect(route('login'));
    $this->getJson('/alertas/abiertas')->assertUnauthorized();
    $this->postJson($url, $payload)->assertUnauthorized();

    $this->actingAs(User::factory()->create(['role' => 'admin']), 'web');
    $this->get('/alertas')->assertForbidden();
    $this->getJson('/alertas/abiertas')->assertForbidden();
    $this->postJson($url, $payload)->assertForbidden();
    expect(DB::table('alert_acknowledgements')->count())->toBe(0);
});

it('marks 37 open alerts in one operation across Web and API and does not consume future alerts on replay', function () {
    $user = authorizeAlertApi();
    $seed = (array) DB::table('alerts')->where('alert_id', 1)->first();
    unset($seed['alert_id']);
    $copy = function (int $index) use ($seed): void {
        DB::table('alerts')->insert([
            'alert_uuid' => (string) Str::uuid(),
            'dedupe_key' => 'batch:'.$index,
            'active_dedupe_key' => 'batch:'.$index,
        ] + $seed);
    };
    for ($index = 1; $index <= 36; $index++) {
        $copy($index);
    }

    $this->actingAs($user, 'web');
    $this->get('/alertas?status_key=resolved')->assertOk()->assertSee('37 abiertas')->assertSee('Marcar todas como leídas');
    $key = '97777777-7777-4777-8777-777777777777';
    $this->post('/alertas/confirmar?status_key=resolved', ['idempotency_key' => $key])
        ->assertRedirect('/alertas?status_key=resolved')
        ->assertSessionHas('success', 'Se marcaron 37 alertas como leídas.');
    $this->getJson('/alertas/abiertas')->assertExactJson(['open' => 0]);
    expect(DB::table('alerts')->where('status_key', 'resolved')->count())->toBe(1)
        ->and(DB::table('alert_acknowledgements')->where('actor_key', $user->api_uuid)->count())->toBe(37)
        ->and(DB::table('alert_events')->where('event_key', 'acknowledged')->count())->toBe(37);

    $copy(37);
    Sanctum::actingAs($user, ['alert:read', 'alert:acknowledge']);
    $site = '/api/v1/sites/university-lab/alerts';
    $this->postJson($site.'/acknowledgements', [], ['Idempotency-Key' => $key])
        ->assertOk()->assertJsonPath('data.acknowledged_count', 37);
    $this->getJson($site.'?status_key=open')->assertOk()->assertJsonCount(1, 'data');
    $this->postJson($site.'/acknowledgements', [], ['Idempotency-Key' => '98888888-8888-4888-8888-888888888888'])
        ->assertOk()->assertJsonPath('data.acknowledged_count', 1);
    $this->getJson($site.'?status_key=open')->assertOk()->assertJsonCount(0, 'data');
});

it('protects acknowledgement in bulk with the same membership and scope rules', function () {
    $key = '99999999-9999-4999-8999-999999999999';
    $this->actingAs(User::factory()->create(), 'web');
    $this->post('/alertas/confirmar', ['idempotency_key' => $key])->assertForbidden();

    authorizeAlertApi(['alert:read']);
    $this->postJson('/api/v1/sites/university-lab/alerts/acknowledgements', [], ['Idempotency-Key' => $key])->assertForbidden();
    expect(DB::table('alert_acknowledgements')->count())->toBe(0);
});
