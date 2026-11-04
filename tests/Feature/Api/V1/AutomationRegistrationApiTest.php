<?php

use App\Models\EdgePrincipal;
use App\Models\User;
use App\Repositories\Core\CoreValue;
use App\Support\SyncV1\AutomationRegistration;
use App\Support\SyncV1\SyncBatch;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Support\AutomationRegistrationFixture;

beforeEach(function () {
    config(['hydrobox.core_connection' => 'sqlite', 'hydrobox.core_device_key' => 'edge_main',
        'hydrobox.core_site_key' => 'university-lab', 'hydrobox_mqtt_v1.enabled' => true]);
    CarbonImmutable::setTestNow('2026-11-04T12:00:00.000Z');
    AutomationRegistrationFixture::installSqlite();
    $this->intent = AutomationRegistrationFixture::intent();
    $this->change = AutomationRegistrationFixture::seed(DB::connection(), $this->intent, 'university-lab');
    $this->principal = EdgePrincipal::create(['principal_uuid' => (string) Str::uuid(),
        'site_key' => 'university-lab', 'device_key' => 'edge_main', 'name' => 'Synthetic calendar test', 'is_active' => true]);
    Sanctum::actingAs($this->principal, ['sync:write', 'sync:read']);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function postCalendarFact($test, ?array $intent = null)
{
    $intent ??= $test->intent;

    return $test->postJson('/api/v1/sites/university-lab/sync/local-commands', $intent,
        ['Idempotency-Key' => $intent['command_uuid']]);
}

function calendarDatabaseSnapshot(): array
{
    $result = [];
    foreach (['actuator_commands', 'actuator_states', 'automation_rules', 'automation_executions',
        'local_command_registrations', 'control_authority_changes', 'control_authority_heads', 'sync_outbox'] as $table) {
        $result[$table] = DB::table($table)->get()->toArray();
    }

    return $result;
}

it('imports the original calendar occurrence and pending intent atomically without control side effects', function () {
    $before = calendarDatabaseSnapshot();
    $receipt = postCalendarFact($this)->assertCreated()->json('data');
    AutomationRegistration::validateReceipt($receipt, $this->intent);
    $command = DB::table('actuator_commands')->where('command_uuid', $this->intent['command_uuid'])->first();
    $execution = DB::table('automation_executions')->where('execution_uuid', $this->intent['actor']['execution_uuid'])->first();
    expect($command->origin_key)->toBe('edge_local')->and($command->status_key)->toBe('pending')
        ->and($command->sent_at)->toBeNull()->and($command->acknowledged_at)->toBeNull()
        ->and($command->requested_by_user_id)->toBeNull()
        ->and(CoreValue::utc($command->requested_at))->toBe($this->intent['admitted_at'])
        ->and((int) $execution->actuator_command_id)->toBe((int) $command->actuator_command_id)
        ->and((int) $execution->actuator_id)->toBe(3)->and((int) $execution->target_state)->toBe(1)
        ->and($execution->status_key)->toBe('dispatched')
        ->and(CoreValue::utc($execution->scheduled_for))->toBe($this->intent['actor']['scheduled_for'])
        ->and(DB::table('local_command_registrations')->where('actuator_command_id', $command->actuator_command_id)->value('intent_payload'))
        ->toBe(SyncBatch::canonicalJson($this->intent));
    $after = calendarDatabaseSnapshot();
    foreach (['actuator_states', 'automation_rules', 'control_authority_changes', 'control_authority_heads', 'sync_outbox'] as $table) {
        expect($after[$table])->toEqual($before[$table]);
    }
    $this->getJson('/api/v1/sites/university-lab/sync/commands')->assertOk()->assertJsonCount(0, 'data');
});

it('accepts history under its original automatic generation after a newer local intervention', function () {
    $intervention = AutomationRegistrationFixture::intervene($this->change);
    $head = DB::table('control_authority_heads')->get()->toArray();
    postCalendarFact($this)->assertCreated();
    expect(DB::table('control_authority_heads')->value('change_uuid'))->toBe($intervention['change_uuid'])
        ->and(DB::table('control_authority_heads')->get()->toArray())->toEqual($head);
});

it('returns the original receipt after response loss beyond the age window and never replays history', function () {
    $first = postCalendarFact($this)->assertCreated()->json('data');
    AutomationRegistrationFixture::intervene($this->change);
    DB::table('actuator_commands')->where('command_uuid', $this->intent['command_uuid'])->update(['status_key' => 'acknowledged']);
    CarbonImmutable::setTestNow('2026-12-20T12:00:00Z');
    $before = calendarDatabaseSnapshot();
    expect(postCalendarFact($this, array_reverse($this->intent, true))->assertOk()->json('data'))->toBe([...$first, 'status' => 'duplicate']);
    expect(calendarDatabaseSnapshot())->toEqual($before);
});

it('does not bypass authentication actor scope or the existing age window', function () {
    $before = calendarDatabaseSnapshot();
    Sanctum::actingAs($this->principal, ['sync:read']);
    postCalendarFact($this)->assertForbidden();
    Sanctum::actingAs(User::factory()->create(['role' => 'admin']), ['*']);
    postCalendarFact($this)->assertForbidden();
    Sanctum::actingAs($this->principal, ['sync:write']);
    CarbonImmutable::setTestNow('2026-12-20T12:00:00Z');
    postCalendarFact($this)->assertUnprocessable()->assertJsonPath('code', 'sync.window_exceeded');
    expect(calendarDatabaseSnapshot())->toEqual($before);
});

it('rejects a missing or inconsistent historical authority without importing partial evidence', function (string $field, mixed $replacement) {
    DB::table('control_authority_changes')->where('change_uuid', $this->intent['authority_change_uuid'])->update([$field => $replacement]);
    $before = calendarDatabaseSnapshot();
    postCalendarFact($this)->assertConflict()->assertJsonPath('code', 'sync.authority_conflict');
    expect(calendarDatabaseSnapshot())->toEqual($before);
})->with([
    ['site_key', 'another_site'], ['device_key', 'another_edge'], ['actuator_id', 1],
    ['mode_key', 'local'], ['change_hash', str_repeat('0', 64)], ['change_payload', '{}'],
]);

it('rejects a future rule version and a changed body for the same occurrence', function () {
    $changed = $this->intent;
    $changed['actor']['rule_version'] = 4;
    $before = calendarDatabaseSnapshot();
    postCalendarFact($this, $changed)->assertConflict();
    expect(calendarDatabaseSnapshot())->toEqual($before);
    postCalendarFact($this)->assertCreated();
    $before = calendarDatabaseSnapshot();
    $changed = $this->intent;
    $changed['target_state'] = 0;
    postCalendarFact($this, $changed)->assertConflict();
    expect(calendarDatabaseSnapshot())->toEqual($before);
});

it('rolls back intent and receipt if occurrence insertion fails and admits the same fact after repair', function () {
    DB::unprepared("CREATE TRIGGER synthetic_occurrence_failure BEFORE INSERT ON automation_executions BEGIN SELECT RAISE(ABORT, 'synthetic occurrence failure'); END");
    $before = calendarDatabaseSnapshot();
    try {
        postCalendarFact($this)->assertStatus(503);
        expect(calendarDatabaseSnapshot())->toEqual($before);
    } finally {
        DB::unprepared('DROP TRIGGER synthetic_occurrence_failure');
    }
    postCalendarFact($this)->assertCreated();
    expect(DB::table('automation_executions')->count())->toBe(1);
});

it('treats a damaged old occurrence as conflict rather than reconstructing new history', function () {
    postCalendarFact($this)->assertCreated();
    DB::table('automation_executions')->where('execution_uuid', $this->intent['actor']['execution_uuid'])->delete();
    $before = calendarDatabaseSnapshot();
    postCalendarFact($this)->assertConflict();
    expect(calendarDatabaseSnapshot())->toEqual($before);
});
