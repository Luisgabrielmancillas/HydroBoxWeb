<?php

use App\Contracts\CropManagementDataSource;
use App\Models\EdgePrincipal;
use App\Models\User;
use App\Repositories\Core\AutomationRepository;
use App\Support\ApiV1\CursorCodec;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config()->set('hydrobox.core_connection', 'sqlite');
    Schema::create('actuators', function (Blueprint $table) {
        $table->increments('actuator_id');
        $table->string('actuator_key');
        $table->string('actuator_type');
        $table->string('name')->default('Ventilador');
        $table->integer('safe_state')->default(0);
        $table->integer('display_order')->default(1);
        $table->boolean('is_active');
    });
    Schema::create('actuator_states', function (Blueprint $table) {
        $table->increments('actuator_id');
        $table->integer('desired_state')->nullable();
        $table->integer('reported_state')->nullable();
        $table->string('availability_key')->nullable();
        $table->dateTime('desired_changed_at')->nullable();
        $table->dateTime('reported_at')->nullable();
        $table->dateTime('last_seen_at')->nullable();
    });
    Schema::create('nutrients', function (Blueprint $table) {
        $table->increments('nutrient_id');
        $table->string('nutrient_key');
        $table->unsignedInteger('dosing_actuator_id');
        $table->string('name')->default('Flora Grow');
        $table->string('description')->nullable();
        $table->integer('display_order')->default(1);
        $table->boolean('is_active');
    });
    Schema::create('automation_rules', function (Blueprint $table) {
        $table->increments('automation_rule_id');
        $table->uuid('rule_uuid')->unique();
        $table->unsignedInteger('version')->default(1);
        $table->string('name');
        $table->unsignedInteger('actuator_id');
        $table->unsignedInteger('nutrient_id')->nullable();
        $table->string('action_key');
        $table->boolean('target_state')->nullable();
        $table->unsignedInteger('duration_seconds')->nullable();
        $table->decimal('amount_ml', 10, 3)->nullable();
        $table->unsignedInteger('created_by_user_id')->nullable();
        $table->boolean('is_enabled')->default(false);
        $table->dateTime('deleted_at')->nullable();
        $table->dateTime('created_at');
        $table->dateTime('updated_at')->nullable();
    });
    Schema::create('automation_schedules', function (Blueprint $table) {
        $table->increments('automation_schedule_id');
        $table->unsignedInteger('automation_rule_id');
        $table->string('schedule_type');
        $table->dateTime('once_at_utc')->nullable();
        $table->time('time_of_day')->nullable();
        $table->string('timezone_name')->nullable();
        $table->dateTime('next_run_at')->nullable();
        $table->unsignedSmallInteger('misfire_grace_seconds');
        $table->dateTime('created_at');
        $table->dateTime('updated_at')->nullable();
    });
    Schema::create('automation_schedule_weekdays', function (Blueprint $table) {
        $table->unsignedInteger('automation_schedule_id');
        $table->unsignedTinyInteger('iso_weekday');
    });
    Schema::create('actuator_commands', function (Blueprint $table) {
        $table->string('origin_key')->default('central');
        $table->increments('actuator_command_id');
        $table->uuid('command_uuid');
    });
    Schema::create('automation_executions', function (Blueprint $table) {
        $table->increments('automation_execution_id');
        $table->uuid('execution_uuid');
        $table->unsignedInteger('automation_rule_id');
        $table->dateTime('scheduled_for');
        $table->string('status_key');
        $table->unsignedInteger('actuator_command_id')->nullable();
        $table->string('error_message', 500)->nullable();
        // Core already stores these occurrence snapshots; legacy lean fixtures
        // below deliberately omit them to prove the default response is intact.
        $table->unsignedInteger('actuator_id')->nullable();
        $table->unsignedInteger('nutrient_id')->nullable();
        $table->string('action_key')->nullable();
        $table->boolean('target_state')->nullable();
        $table->unsignedInteger('duration_seconds')->nullable();
        $table->decimal('amount_ml', 10, 3)->nullable();
    });
    DB::table('actuators')->insert([
        ['actuator_id' => 1, 'actuator_key' => 'fan', 'actuator_type' => 'fan', 'is_active' => true],
        ['actuator_id' => 2, 'actuator_key' => 'flora_grow_pump', 'actuator_type' => 'dosing_pump', 'is_active' => true],
    ]);
    DB::table('nutrients')->insert(['nutrient_id' => 1, 'nutrient_key' => 'flora_grow', 'dosing_actuator_id' => 2, 'is_active' => true]);
});

function authorizeAutomationApi(array $abilities = ['automation:read', 'automation:write']): User
{
    $user = User::factory()->create(['role' => 'admin']);
    DB::table('api_site_memberships')->insert(['user_id' => $user->id, 'site_key' => 'university-lab', 'is_active' => true]);
    Sanctum::actingAs($user, $abilities);

    return $user;
}

function automationPayload(): array
{
    return [
        'rule_uuid' => '66666666-6666-4666-8666-666666666666',
        'name' => 'Ventilación diaria',
        'action' => ['actuator_key' => 'fan', 'action_key' => 'set_state', 'target_state' => 1],
        'schedule' => ['schedule_type' => 'daily', 'time_of_day' => '08:30:00', 'timezone_name' => 'America/Mexico_City', 'misfire_grace_seconds' => 300],
    ];
}

it('manages shared calendar definitions through HTML forms without emitting commands', function () {
    $this->withoutVite();
    config()->set('hydrobox.web_domain_source', 'core');
    $this->mock(CropManagementDataSource::class, fn ($crops) => $crops
        ->shouldReceive('selectedCrop')->andReturn((object) ['nombre' => 'Albahaca']));
    $admin = authorizeAutomationApi();
    $this->actingAs($admin, 'web');
    $index = route('scada.automations.index');
    $payload = automationPayload();
    $uuid = $payload['rule_uuid'];
    $payload['action']['target_state'] = '1';
    $payload['schedule']['time_of_day'] = '08:30';
    $payload['schedule']['misfire_grace_seconds'] = '300';

    $this->get(route('scada.automations.create'))->assertOk()->assertSee('Ventilador');
    $this->post(route('scada.automations.store'), $payload)->assertRedirect($index)->assertSessionHasNoErrors();
    $this->post(route('scada.automations.store'), $payload)->assertRedirect($index)->assertSessionHasNoErrors();
    expect(DB::table('automation_rules')->count())->toBe(1);
    $this->get($index)->assertOk()->assertSee('Ventilación diaria')
        ->assertSeeTextInOrder(['Automatizaciones del cultivo', 'Hortaliza seleccionada:', 'Albahaca', 'Calendarios de ejecución']);
    $this->get(route('scada.automations.edit', $uuid))->assertOk()->assertSee('Ventilación diaria');
    $this->patch(route('scada.automations.update', $uuid), array_replace($payload, ['version' => '1', 'name' => 'Ventilación de banco']))
        ->assertRedirect($index)->assertSessionHasNoErrors();
    $this->patch(route('scada.automations.state', $uuid), ['version' => '1', 'is_enabled' => '1'])
        ->assertRedirect($index)->assertSessionHasErrors('definition');
    $this->patch(route('scada.automations.state', $uuid), ['version' => '2', 'is_enabled' => '1'])
        ->assertRedirect($index)->assertSessionHasNoErrors();

    Sanctum::actingAs($admin, ['automation:read', 'automation:write']);
    $this->getJson('/api/v1/sites/university-lab/automations/'.$uuid)
        ->assertOk()->assertJsonPath('data.name', 'Ventilación de banco')
        ->assertJsonPath('data.version', 3)->assertJsonPath('data.is_enabled', true);

    $this->actingAs($admin, 'web');
    $this->patch(route('scada.automations.state', $uuid), ['version' => '3', 'is_enabled' => '0'])
        ->assertRedirect($index)->assertSessionHasNoErrors();
    $member = User::factory()->create(['role' => 'usuario']);
    DB::table('api_site_memberships')->insert(['user_id' => $member->id, 'site_key' => 'university-lab', 'is_active' => true]);
    $this->actingAs($member, 'web')->get($index)->assertOk()->assertSee('Ventilación de banco');
    $this->delete(route('scada.automations.destroy', $uuid), ['version' => '4'])->assertForbidden();
    $this->actingAs($admin, 'web')->delete(route('scada.automations.destroy', $uuid), ['version' => '4'])
        ->assertRedirect($index)->assertSessionHasNoErrors();
    $this->get($index)->assertOk()->assertDontSee('Ventilación de banco');
    expect(DB::table('actuator_commands')->count())->toBe(0);
});

it('creates automations disabled and exposes a strong version ETag', function () {
    authorizeAutomationApi();
    $payload = automationPayload();
    $this->postJson('/api/v1/sites/university-lab/automations', $payload, [
        'Idempotency-Key' => 'ffffffff-ffff-4fff-8fff-ffffffffffff',
    ])->assertCreated()->assertJsonPath('data.version', 1)->assertJsonPath('data.is_enabled', false);

    $this->getJson('/api/v1/sites/university-lab/automations/'.$payload['rule_uuid'])
        ->assertOk()->assertHeader('ETag', '"1"')->assertJsonPath('data.action.action_key', 'set_state');
});

it('increments version atomically and rejects stale writers', function () {
    authorizeAutomationApi();
    $payload = automationPayload();
    $this->postJson('/api/v1/sites/university-lab/automations', $payload, ['Idempotency-Key' => 'ffffffff-ffff-4fff-8fff-ffffffffffff'])->assertCreated();
    $url = '/api/v1/sites/university-lab/automations/'.$payload['rule_uuid'];

    $this->patchJson($url, ['name' => 'Ventilación segura', 'is_enabled' => true], ['If-Match' => '"1"'])
        ->assertOk()->assertHeader('ETag', '"2"')->assertJsonPath('data.version', 2)->assertJsonPath('data.is_enabled', true);
    $this->patchJson($url, ['name' => 'Escritura obsoleta'], ['If-Match' => '"1"'])
        ->assertStatus(412)->assertJsonPath('code', 'resource.version_conflict');
});

it('soft deletes only with the current ETag', function () {
    authorizeAutomationApi();
    $payload = automationPayload();
    $this->postJson('/api/v1/sites/university-lab/automations', $payload, ['Idempotency-Key' => 'ffffffff-ffff-4fff-8fff-ffffffffffff'])->assertCreated();
    $url = '/api/v1/sites/university-lab/automations/'.$payload['rule_uuid'];

    $this->deleteJson($url, [], ['If-Match' => '"1"'])->assertNoContent();
    $this->getJson($url)->assertNotFound();
    expect((int) DB::table('automation_rules')->value('version'))->toBe(2)
        ->and((int) DB::table('automation_rules')->value('is_enabled'))->toBe(0)
        ->and(DB::table('automation_rules')->value('deleted_at'))->not->toBeNull();
});

it('validates typed nutrient actions and weekday schedules', function () {
    authorizeAutomationApi();
    $payload = automationPayload();
    $payload['rule_uuid'] = '77777777-7777-4777-8777-777777777777';
    $payload['action'] = ['actuator_key' => 'flora_grow_pump', 'action_key' => 'nutrient_dose', 'nutrient_key' => 'flora_grow', 'amount_ml' => 4.5];
    $payload['schedule'] = ['schedule_type' => 'weekdays', 'time_of_day' => '07:00:00', 'timezone_name' => 'America/Mexico_City', 'iso_weekdays' => [5, 1, 3], 'misfire_grace_seconds' => 30];

    $this->postJson('/api/v1/sites/university-lab/automations', $payload, ['Idempotency-Key' => '88888888-8888-4888-8888-888888888888'])
        ->assertCreated()->assertJsonPath('data.schedule.iso_weekdays', [1, 3, 5])->assertJsonPath('data.action.amount_ml', 4.5);
});

it('lists immutable execution projections without treating dispatched as ack', function () {
    authorizeAutomationApi(['automation:read']);
    DB::table('automation_rules')->insert([
        'automation_rule_id' => 1, 'rule_uuid' => '66666666-6666-4666-8666-666666666666', 'version' => 1,
        'name' => 'Fixture', 'actuator_id' => 1, 'action_key' => 'set_state', 'target_state' => 1,
        'is_enabled' => false, 'created_at' => '2026-09-06 10:00:00.000000',
    ]);
    DB::table('automation_schedules')->insert(['automation_schedule_id' => 1, 'automation_rule_id' => 1, 'schedule_type' => 'once', 'once_at_utc' => '2026-09-06 11:00:00.000000', 'misfire_grace_seconds' => 300, 'created_at' => '2026-09-06 10:00:00.000000']);
    DB::table('automation_executions')->insert(['execution_uuid' => '99999999-9999-4999-8999-999999999999', 'automation_rule_id' => 1, 'scheduled_for' => '2026-09-06 11:00:00.000000', 'status_key' => 'dispatched']);

    $this->getJson('/api/v1/sites/university-lab/automation-executions')
        ->assertOk()->assertJsonPath('data.0.status_key', 'dispatched')->assertJsonPath('data.0.command_uuid', null);
});

it('rejects ambiguous action payloads and missing strong preconditions', function () {
    authorizeAutomationApi();
    $payload = automationPayload();
    $payload['action']['duration_seconds'] = 30;
    $this->postJson('/api/v1/sites/university-lab/automations', $payload, [
        'Idempotency-Key' => 'ffffffff-ffff-4fff-8fff-ffffffffffff',
    ])->assertUnprocessable()->assertJsonPath('code', 'request.validation_failed');

    unset($payload['action']['duration_seconds']);
    $this->postJson('/api/v1/sites/university-lab/automations', $payload, [
        'Idempotency-Key' => 'eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee',
    ])->assertCreated();
    $this->patchJson('/api/v1/sites/university-lab/automations/'.$payload['rule_uuid'], [
        'name' => 'Sin precondición',
    ])->assertUnprocessable()->assertJsonPath('errors.If-Match.0', 'If-Match must match "<version>".');
});

function seedAutomationHistory(): array
{
    $rules = ['aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'];
    foreach ($rules as $offset => $uuid) {
        DB::table('automation_rules')->insert([
            'automation_rule_id' => $offset + 1, 'rule_uuid' => $uuid, 'version' => 9,
            'name' => 'Current edited name', 'actuator_id' => 2, 'nutrient_id' => 1,
            'action_key' => 'nutrient_dose', 'amount_ml' => 50,
            'is_enabled' => false, 'created_at' => '2026-09-06 10:00:00',
        ]);
    }
    // A different rule sorts first; filtering must happen before LIMIT.
    foreach ([2, 1, 1, 1] as $offset => $ruleId) {
        DB::table('automation_executions')->insert([
            'execution_uuid' => sprintf('99999999-9999-4999-8999-%012d', $offset + 1),
            'automation_rule_id' => $ruleId, 'scheduled_for' => $offset === 0 ? '2026-09-06 12:00:00' : '2026-09-06 11:00:00',
            'status_key' => ['running', 'dispatched', 'skipped', 'failed'][$offset],
            'actuator_id' => $offset === 3 ? 2 : 1,
            'nutrient_id' => $offset === 3 ? 1 : null,
            'action_key' => ['set_state', 'set_state', 'run_for', 'nutrient_dose'][$offset],
            'target_state' => $offset < 2 ? 0 : null,
            'duration_seconds' => $offset === 2 ? 123 : null,
            'amount_ml' => $offset === 3 ? 1.125 : null,
        ]);
    }

    return $rules;
}

it('projects stored actions rather than edited rules and preserves soft deleted history', function () {
    authorizeAutomationApi(['automation:read']);
    [$uuid] = seedAutomationHistory();
    DB::table('automation_rules')->where('rule_uuid', $uuid)->update(['deleted_at' => '2026-09-07 10:00:00']);
    DB::table('actuators')->update(['is_active' => false]);
    DB::table('nutrients')->update(['is_active' => false]);

    $rows = $this->getJson('/api/v1/sites/university-lab/automation-executions?projection=history&rule_uuid='.$uuid)
        ->assertOk()->assertJsonPath('meta.has_more', false)->json('data');
    expect(array_column($rows, 'action'))->toBe([
        ['actuator_key' => 'flora_grow_pump', 'action_key' => 'nutrient_dose', 'nutrient_key' => 'flora_grow', 'amount_ml' => 1.125],
        ['actuator_key' => 'fan', 'action_key' => 'run_for', 'duration_seconds' => 123],
        ['actuator_key' => 'fan', 'action_key' => 'set_state', 'target_state' => 0],
    ])->and(array_column($rows, 'status_key'))->toBe(['failed', 'skipped', 'dispatched']);
    foreach ($rows as $row) {
        expect(array_keys($row))->toBe(['execution_uuid', 'rule_uuid', 'scheduled_for', 'status_key', 'command_uuid', 'error_message', 'action']);
        expect($row['command_uuid'])->toBeNull(); // dispatched is not physical ACK.
    }
    expect(DB::table('automation_executions')->count())->toBe(4)
        ->and(DB::table('automation_rules')->where('rule_uuid', $uuid)->value('version'))->toBe(9);
});

it('filters before keyset paging and binds history cursors to the same query', function () {
    $user = authorizeAutomationApi(['automation:read']);
    [$uuid, $other] = seedAutomationHistory();
    $base = '/api/v1/sites/university-lab/automation-executions';
    $query = ['projection' => 'history', 'rule_uuid' => $uuid, 'limit' => 1];
    $seen = [];
    do {
        $response = $this->getJson($base.'?'.http_build_query($query))->assertOk();
        $seen[] = $response->json('data.0.execution_uuid');
        $query['cursor'] = $response->json('meta.next_cursor');
    } while ($response->json('meta.has_more'));
    expect($seen)->toBe([
        '99999999-9999-4999-8999-000000000004',
        '99999999-9999-4999-8999-000000000003',
        '99999999-9999-4999-8999-000000000002',
    ]);

    $cursor = $this->getJson($base.'?'.http_build_query(array_diff_key($query, ['cursor' => true])))
        ->assertOk()->json('meta.next_cursor');
    foreach ([[], ['projection' => 'history'], ['rule_uuid' => $uuid],
        ['projection' => 'history', 'rule_uuid' => $other]] as $changed) {
        $this->getJson($base.'?'.http_build_query($changed + ['cursor' => $cursor]))
            ->assertUnprocessable()->assertJsonPath('code', 'request.validation_failed');
    }
    config()->set('hydrobox.core_site_key', 'other-core');
    DB::table('api_site_memberships')->insert(['user_id' => $user->id, 'site_key' => 'other-core', 'is_active' => true]);
    $this->getJson('/api/v1/sites/other-core/automation-executions?'.http_build_query(['projection' => 'history', 'rule_uuid' => $uuid, 'cursor' => $cursor]))
        ->assertUnprocessable();
});

it('keeps legacy lean projection and unfiltered cursors while offering global snapshots', function () {
    authorizeAutomationApi(['automation:read']);
    seedAutomationHistory();
    $base = '/api/v1/sites/university-lab/automation-executions';
    $first = $this->getJson($base.'?limit=1')->assertOk();
    expect(array_keys($first->json('data.0')))->toBe([
        'execution_uuid', 'rule_uuid', 'scheduled_for', 'status_key', 'command_uuid', 'error_message',
    ]);
    $cursor = $first->json('meta.next_cursor');
    $this->getJson($base.'?'.http_build_query(['limit' => 1, 'cursor' => $cursor]))
        ->assertOk()->assertJsonPath('data.0.execution_uuid', '99999999-9999-4999-8999-000000000004');
    $this->getJson($base.'?'.http_build_query(['projection' => 'history', 'cursor' => $cursor]))->assertUnprocessable();
    $this->getJson($base.'?projection=history')->assertOk()->assertJsonCount(4, 'data');
});

it('distinguishes known empty history from an unknown rule', function () {
    authorizeAutomationApi(['automation:read']);
    [$uuid] = seedAutomationHistory();
    DB::table('automation_executions')->delete(); // Ephemeral in-memory fixture only.
    $base = '/api/v1/sites/university-lab/automation-executions?projection=history&rule_uuid=';
    $this->getJson($base.$uuid)->assertOk()->assertJsonPath('data', [])->assertJsonPath('meta.has_more', false);
    $this->getJson($base.'cccccccc-cccc-4ccc-8ccc-cccccccccccc')
        ->assertNotFound()->assertJsonPath('code', 'resource.not_found');
});

it('validates explicit history options without relaxing read scope or site access', function () {
    $user = authorizeAutomationApi(['automation:read']);
    $user->update(['role' => 'usuario']); // Existing human API maps this role to operator.
    [$uuid] = seedAutomationHistory();
    $base = '/api/v1/sites/university-lab/automation-executions';
    foreach (['rule_uuid=bad', 'rule_uuid=', 'rule_uuid[]=x', 'projection=', 'projection=full', 'projection[]=history'] as $query) {
        $this->getJson($base.'?'.$query)->assertUnprocessable()->assertJsonPath('code', 'request.validation_failed');
    }
    $this->getJson($base.'?projection=history&rule_uuid='.$uuid)->assertOk();
    $this->getJson('/api/v1/sites/other-lab/automation-executions?projection=history')->assertNotFound();
    Sanctum::actingAs($user, ['automation:write']);
    $this->getJson($base.'?projection=history')->assertForbidden();
    Sanctum::actingAs($user, ['automation:read']);
    DB::table('api_site_memberships')->where('user_id', $user->id)->update(['is_active' => false]);
    $this->getJson($base.'?projection=history')->assertNotFound();
});

function seedEdgeAutomationDefinitions(): array
{
    $definitions = json_decode(file_get_contents(base_path('docs/sync/automation/v1/golden_definitions.json')), true, 512, JSON_THROW_ON_ERROR)['definitions'];
    DB::table('actuators')->insert(['actuator_id' => 3, 'actuator_key' => 'water_pump', 'actuator_type' => 'water_pump', 'is_active' => true]);
    foreach ($definitions as $definition) {
        app(AutomationRepository::class)->create(array_intersect_key($definition, array_flip(['rule_uuid', 'name', 'action', 'schedule'])));
        DB::table('automation_rules')->where('rule_uuid', $definition['rule_uuid'])->update([
            'is_enabled' => true, 'version' => $definition['version'], 'updated_at' => '2026-11-03 12:00:00.000000',
        ]);
    }
    DB::table('automation_schedules')->update(['next_run_at' => '2026-11-04 12:00:00.000000']);

    return $definitions;
}

function edgeAutomationReader(array $abilities = ['sync:read']): EdgePrincipal
{
    $edge = EdgePrincipal::firstOrCreate(
        ['site_key' => 'university-lab', 'device_key' => 'edge_main'],
        ['principal_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'name' => 'Synthetic Edge reader', 'is_active' => true],
    );
    Sanctum::actingAs($edge, $abilities);
    config()->set('hydrobox.core_device_key', 'edge_main');

    return $edge;
}

it('serves exact versioned automation definitions to Edge without changing cursors or commands', function () {
    $definitions = seedEdgeAutomationDefinitions();
    edgeAutomationReader();
    $before = DB::table('automation_schedules')->pluck('next_run_at')->all();
    $this->getJson('/api/v1/sites/university-lab/sync/automations')->assertOk()
        ->assertJsonPath('data', $definitions)->assertJsonPath('meta.has_more', false);
    expect(DB::table('automation_schedules')->pluck('next_run_at')->all())->toBe($before)
        ->and(DB::table('automation_executions')->count())->toBe(0)
        ->and(DB::table('actuator_commands')->count())->toBe(0);
});

it('paginates an automation snapshot with ETag and complete sorted weekdays', function () {
    $definitions = seedEdgeAutomationDefinitions();
    edgeAutomationReader();
    $first = $this->getJson('/api/v1/sites/university-lab/sync/automations?limit=1')->assertOk();
    $revision = $first->json('meta.revision');
    expect($revision)->toMatch('/^[0-9a-f]{64}$/');
    $first->assertHeader('ETag', '"'.$revision.'"')->assertJsonPath('data', [$definitions[0]]);
    $second = $this->getJson('/api/v1/sites/university-lab/sync/automations?limit=1&cursor='.urlencode($first->json('meta.next_cursor')))
        ->assertOk()->assertJsonPath('data', [$definitions[1]])->assertJsonPath('meta.revision', $revision);
    $this->getJson('/api/v1/sites/university-lab/sync/automations?limit=1&cursor='.urlencode($second->json('meta.next_cursor')))
        ->assertOk()->assertJsonPath('data', [$definitions[2]])->assertJsonPath('meta.next_cursor', null);
    $this->withHeader('If-None-Match', '"'.$revision.'"')->getJson('/api/v1/sites/university-lab/sync/automations')
        ->assertStatus(304)->assertContent('');
});

it('changes automation revision for weekday edits pause and deletion without exposing old definitions', function () {
    seedEdgeAutomationDefinitions();
    edgeAutomationReader();
    $url = '/api/v1/sites/university-lab/sync/automations';
    $first = $this->getJson($url.'?limit=1')->assertOk();
    DB::table('automation_schedule_weekdays')->where('iso_weekday', 5)->update(['iso_weekday' => 7]);
    $this->getJson($url.'?cursor='.urlencode($first->json('meta.next_cursor')))
        ->assertConflict()->assertJsonPath('code', 'sync.snapshot_changed');
    $second = $this->getJson($url)->assertOk();
    expect($second->json('meta.revision'))->not->toBe($first->json('meta.revision'));
    DB::table('automation_rules')->where('version', 1)->update(['is_enabled' => false]);
    DB::table('automation_rules')->where('version', 2)->update(['deleted_at' => '2026-11-03 12:00:00']);
    $this->getJson($url)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.schedule.iso_weekdays', [1, 3, 7]);
    DB::table('automation_rules')->update(['is_enabled' => false]);
    $this->getJson($url)->assertOk()->assertJsonPath('data', [])->assertJsonPath('meta.next_cursor', null);
});

it('rejects foreign automation cursor scope site device extra fields and stale revision', function () {
    seedEdgeAutomationDefinitions();
    edgeAutomationReader();
    $url = '/api/v1/sites/university-lab/sync/automations';
    $cursor = $this->getJson($url.'?limit=1')->assertOk()->json('meta.next_cursor');
    foreach (['scope' => 'sync.smart-rules.v1', 'site_key' => 'other-site', 'device_key' => 'edge_other', 'extra' => true, 'v' => 2] as $key => $value) {
        $changed = CursorCodec::encode(array_replace(CursorCodec::decode($cursor), [$key => $value]));
        $this->getJson($url.'?cursor='.urlencode($changed))->assertUnprocessable();
    }
    DB::table('automation_rules')->where('version', 1)->update(['version' => 4]);
    $this->getJson($url.'?cursor='.urlencode($cursor))->assertConflict();
});

it('protects automation feed using Edge scope identity device site and current active status', function () {
    $url = '/api/v1/sites/university-lab/sync/automations';
    $this->getJson($url)->assertUnauthorized();
    authorizeAutomationApi();
    $this->getJson($url)->assertForbidden();
    edgeAutomationReader(['sync:write']);
    $this->getJson($url)->assertForbidden();
    $edge = edgeAutomationReader();
    $this->getJson($url)->assertOk();
    $this->getJson('/api/v1/sites/other-site/sync/automations')->assertNotFound();
    config()->set('hydrobox.core_device_key', 'edge_other');
    $this->getJson($url)->assertNotFound();
    config()->set('hydrobox.core_device_key', 'edge_main');
    $edge->update(['is_active' => false]);
    $this->getJson($url)->assertNotFound();
});

it('rejects invalid automation feed pagination before querying definitions', function (string $query) {
    edgeAutomationReader();
    $this->getJson('/api/v1/sites/university-lab/sync/automations?'.$query)->assertUnprocessable();
})->with(['limit=0', 'limit=101', 'limit=wrong', 'cursor=not-a-cursor']);
