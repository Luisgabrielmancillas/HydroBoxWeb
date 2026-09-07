<?php

use App\Models\User;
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
        $table->boolean('is_active');
    });
    Schema::create('nutrients', function (Blueprint $table) {
        $table->increments('nutrient_id');
        $table->string('nutrient_key');
        $table->unsignedInteger('dosing_actuator_id');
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
