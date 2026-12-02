<?php

use App\Models\EdgePrincipal;
use App\Repositories\Core\AutomationRepository;
use App\Repositories\Core\CoreValue;
use App\Repositories\Core\SyncIngestRepository;
use App\Support\SyncV1\SyncBatch as LegacyBatch;
use App\Support\SyncV2\SyncBatch;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Ramsey\Uuid\Uuid;
use Tests\Support\AutomationRegistrationFixture;
use Tests\Support\TimedAutomationOmissionFixture;

beforeEach(function () {
    config(['hydrobox.core_connection' => 'sqlite', 'hydrobox.core_device_key' => 'edge_main',
        'hydrobox.core_site_key' => 'university-lab', 'hydrobox_mqtt_v1.enabled' => true]);
    CarbonImmutable::setTestNow('2026-11-05T12:00:10.000Z');
    AutomationRegistrationFixture::installSqlite();
    DB::table('actuators')->insert(['actuator_id' => 4, 'actuator_key' => 'led_lamp']);
    $principal = EdgePrincipal::create(['principal_uuid' => (string) Str::uuid(), 'site_key' => 'university-lab',
        'device_key' => 'edge_main', 'name' => 'Synthetic timed omission', 'is_active' => true]);
    Sanctum::actingAs($principal, ['sync:write']);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function postTimedOmission($test, array $batch)
{
    return $test->postJson('/api/v1/sites/university-lab/sync/events', $batch, ['Idempotency-Key' => $batch['batch_uuid']]);
}

function timedOmissionPhysicalState(): array
{
    $rows = [];
    foreach (['actuator_commands', 'actuator_states', 'local_command_registrations', 'control_authority_changes',
        'control_authority_heads', 'sync_outbox'] as $table) {
        $rows[$table] = DB::table($table)->get()->toArray();
    }

    return $rows;
}

it('imports timed omissions and winnerless conflicts after edits with no physical side effects', function (int $index) {
    $f = TimedAutomationOmissionFixture::seed(DB::connection(), $index);
    if ($f['change'] !== null) {
        AutomationRegistrationFixture::intervene($f['change']);
    }
    $before = timedOmissionPhysicalState();
    postTimedOmission($this, $f['batch'])->assertAccepted()->assertJsonPath('data.0.status', 'accepted');
    $row = DB::table('automation_executions')->where('execution_uuid', $f['body']['execution_uuid'])->first();
    $timed = array_key_exists('duration_seconds', $f['body']);
    expect($row->action_key)->toBe($timed ? 'run_for' : 'set_state')
        ->and($timed ? (int) $row->duration_seconds : $row->duration_seconds)->toBe($f['body']['duration_seconds'] ?? null)
        ->and($timed ? $row->target_state : (int) $row->target_state)->toBe($timed ? null : 1)
        ->and($row->status_key)->toBe('skipped')
        ->and($row->actuator_command_id)->toBeNull()->and($row->started_at)->toBeNull()
        ->and(CoreValue::utc($row->scheduled_for))->toBe($f['body']['scheduled_for'])
        ->and(CoreValue::utc($row->finished_at))->toBe($f['body']['decided_at'])
        ->and($row->error_message)->toContain($f['body']['reason'] === 'duration_conflict' ? 'conflicto' : 'Omitida')
        ->and(timedOmissionPhysicalState())->toEqual($before)
        ->and(DB::table('sync_ingest_events')->value('event_payload'))->toBe(LegacyBatch::encode($f['body']));
    $history = app(AutomationRepository::class)->executionPage(1, null, $f['body']['rule_uuid'], true)['items'][0];
    expect($history['error_message'])->toBe($row->error_message)->and($history['command_uuid'])->toBeNull()
        ->and($history['action'])->toBe(['actuator_key' => $f['body']['actuator_key'], 'action_key' => $timed ? 'run_for' : 'set_state']
            + ($timed ? ['duration_seconds' => $f['body']['duration_seconds']] : ['target_state' => 1]));
    $receipt = postTimedOmission($this, $f['batch'])->assertAccepted()->json('data.0');
    CarbonImmutable::setTestNow('2027-01-01T12:00:00Z');
    expect(postTimedOmission($this, $f['batch'])->assertAccepted()->json('data.0'))->toBe($receipt)
        ->and(timedOmissionPhysicalState())->toEqual($before);
})->with(range(0, 8));

it('rejects unknown witness versions and invalid original winning evidence permanently', function (int $index, string $table, string $field, mixed $value) {
    $f = TimedAutomationOmissionFixture::seed(DB::connection(), $index);
    DB::table($table)->update([$field => $value]);
    $before = timedOmissionPhysicalState();
    postTimedOmission($this, $f['batch'])->assertAccepted()->assertJsonPath('data.0.status', 'rejected');
    postTimedOmission($this, $f['batch'])->assertAccepted()->assertJsonPath('data.0.status', 'rejected');
    expect(DB::table('sync_ingest_events')->count())->toBe(0)->and(timedOmissionPhysicalState())->toEqual($before);
})->with([
    [2, 'automation_rules', 'version', 0],
    [0, 'local_command_registrations', 'intent_hash', str_repeat('0', 64)],
    [1, 'local_command_registrations', 'intent_payload', '{}'],
    [0, 'control_authority_changes', 'mode_key', 'local'],
    [1, 'automation_executions', 'duration_seconds', 1],
]);

it('keeps opposite conflict members independent of delivery order', function (int $index) {
    $f = TimedAutomationOmissionFixture::seed(DB::connection(), $index);
    $before = timedOmissionPhysicalState();
    $first = $f['batch'];
    $other = $f['body'];
    $ownFields = ['execution_uuid', 'rule_uuid', 'rule_version', 'definition_hash', 'snapshot_revision', 'duration_seconds', 'target_state'];
    $other['witness'] = array_intersect_key($f['body'], array_flip($ownFields));
    unset($other['duration_seconds'], $other['target_state']);
    foreach ($f['body']['witness'] as $field => $value) {
        $other[$field] = $value;
    }
    $second = $first;
    $second['events'][0] = array_replace($first['events'][0], ['event_uuid' => Uuid::uuid5(Uuid::NAMESPACE_URL,
        'hydrobox-sync-v1:university-lab:edge_main:automation-omission:'.$other['execution_uuid'])->toString(),
        'source_sequence' => $first['events'][0]['source_sequence'] + 1, 'aggregate_key' => $other['execution_uuid'], 'payload' => $other]);
    $second['batch_uuid'] = SyncBatch::batchUuidFor('edge_main', [$second['events'][0]['event_uuid']]);
    foreach ([$second, $first] as $batch) {
        postTimedOmission($this, $batch)->assertAccepted()->assertJsonPath('data.0.status', 'accepted');
    }
    expect(DB::table('automation_executions')->count())->toBe(2)
        ->and(timedOmissionPhysicalState())->toEqual($before);
})->with([2, 7, 8]);

it('rolls back timed projection event and receipt on unexpected final write failure', function () {
    $f = TimedAutomationOmissionFixture::seed(DB::connection(), 2);
    DB::unprepared("CREATE TRIGGER synthetic_timed_receipt BEFORE INSERT ON sync_event_receipts BEGIN SELECT RAISE(ABORT, 'synthetic receipt failure'); END");
    try {
        expect(fn () => app(SyncIngestRepository::class)->ingest($f['site'], 'edge_main', $f['batch']))->toThrow(QueryException::class);
        foreach (['automation_executions', 'sync_ingest_events', 'sync_ingest_batches', 'sync_event_receipts'] as $table) {
            expect(DB::table($table)->count())->toBe(0);
        }
    } finally {
        DB::unprepared('DROP TRIGGER synthetic_timed_receipt');
    }
    postTimedOmission($this, $f['batch'])->assertAccepted()->assertJsonPath('data.0.status', 'accepted');
});
