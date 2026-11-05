<?php

use App\Models\EdgePrincipal;
use App\Models\User;
use App\Repositories\Core\CoreValue;
use App\Support\SyncV1\SyncBatch as LegacyBatch;
use App\Support\SyncV2\SyncBatch;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Support\AutomationOmissionFixture;
use Tests\Support\AutomationRegistrationFixture;

beforeEach(function () {
    config(['hydrobox.core_connection' => 'sqlite', 'hydrobox.core_device_key' => 'edge_main',
        'hydrobox.core_site_key' => 'university-lab', 'hydrobox_mqtt_v1.enabled' => true]);
    CarbonImmutable::setTestNow('2026-11-05T12:00:00.000Z');
    AutomationRegistrationFixture::installSqlite();
    $this->principal = EdgePrincipal::create(['principal_uuid' => (string) Str::uuid(),
        'site_key' => 'university-lab', 'device_key' => 'edge_main', 'name' => 'Synthetic omission test', 'is_active' => true]);
    Sanctum::actingAs($this->principal, ['sync:write']);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function postOmission($test, array $batch)
{
    return $test->postJson('/api/v1/sites/university-lab/sync/events', $batch, ['Idempotency-Key' => $batch['batch_uuid']]);
}

function omissionSideEffects(): array
{
    $result = [];
    foreach (['actuator_commands', 'actuator_states', 'automation_rules', 'local_command_registrations',
        'control_authority_changes', 'control_authority_heads', 'sync_outbox'] as $table) {
        $result[$table] = DB::table($table)->get()->toArray();
    }

    return $result;
}

it('imports original omissions after rule edits and later authority without physical side effects', function (int $index) {
    $fixture = AutomationOmissionFixture::seed(DB::connection(), $index);
    AutomationRegistrationFixture::intervene($fixture['change']);
    DB::table('actuator_commands')->where('command_uuid', $fixture['intent']['command_uuid'])->update(['status_key' => 'failed']);
    $before = omissionSideEffects();
    postOmission($this, $fixture['batch'])->assertAccepted()->assertJsonPath('data.0.status', 'accepted');
    $body = $fixture['batch']['events'][0]['payload'];
    $row = DB::table('automation_executions')->where('execution_uuid', $body['execution_uuid'])->first();
    expect($row->status_key)->toBe('skipped')->and($row->actuator_command_id)->toBeNull()
        ->and($row->started_at)->toBeNull()->and(CoreValue::utc($row->finished_at))->toBe($body['decided_at'])
        ->and(CoreValue::utc($row->scheduled_for))->toBe($body['scheduled_for'])
        ->and((int) $row->target_state)->toBe($body['target_state'])->and((int) $row->actuator_id)->toBe(3)
        ->and(DB::table('sync_ingest_events')->value('event_payload'))->toBe(LegacyBatch::encode($body))
        ->and(omissionSideEffects())->toEqual($before);
    $receipt = postOmission($this, $fixture['batch'])->assertAccepted()->json('data.0');
    CarbonImmutable::setTestNow('2027-01-01T12:00:00Z');
    expect(postOmission($this, $fixture['batch'])->assertAccepted()->json('data.0'))->toBe($receipt)
        ->and(DB::table('automation_executions')->count())->toBe(2)
        ->and(DB::table('sync_ingest_events')->count())->toBe(1)->and(omissionSideEffects())->toEqual($before);
})->with([0, 1, 2]);

it('rejects inconsistent winner authority or occurrence atomically with a permanent receipt', function (string $table, string $field, mixed $value) {
    $fixture = AutomationOmissionFixture::seed(DB::connection());
    DB::table($table)->update([$field => $value]);
    $before = omissionSideEffects();
    postOmission($this, $fixture['batch'])->assertAccepted()->assertJsonPath('data.0.status', 'rejected');
    expect(DB::table('sync_ingest_events')->count())->toBe(0)
        ->and(DB::table('automation_executions')->count())->toBe(1)->and(omissionSideEffects())->toEqual($before);
    postOmission($this, $fixture['batch'])->assertAccepted()->assertJsonPath('data.0.status', 'rejected');
})->with([
    ['local_command_registrations', 'intent_hash', str_repeat('0', 64)],
    ['local_command_registrations', 'intent_payload', '{}'],
    ['local_command_registrations', 'site_key', 'another_site'],
    ['control_authority_changes', 'change_hash', str_repeat('0', 64)],
    ['control_authority_changes', 'change_payload', '{}'],
    ['control_authority_changes', 'mode_key', 'local'],
    ['automation_executions', 'target_state', 1],
    ['automation_executions', 'scheduled_for', '2026-11-04 14:30:00.000002'],
]);

it('preserves legacy history collisions instead of adopting or rewriting them', function () {
    $fixture = AutomationOmissionFixture::seed(DB::connection());
    $body = $fixture['batch']['events'][0]['payload'];
    $row = (array) DB::table('automation_executions')->first();
    unset($row['automation_execution_id']);
    $row['execution_uuid'] = $body['execution_uuid'];
    $row['automation_rule_id'] = DB::table('automation_rules')->where('rule_uuid', $body['rule_uuid'])->value('automation_rule_id');
    $row['actuator_command_id'] = null;
    DB::table('automation_executions')->insert($row);
    $before = DB::table('automation_executions')->get()->toArray();
    postOmission($this, $fixture['batch'])->assertAccepted()->assertJsonPath('data.0.status', 'rejected');
    expect(DB::table('automation_executions')->get()->toArray())->toEqual($before);
});

it('keeps mixed legacy events and original receipts across v1 and v2 batches', function () {
    AutomationOmissionFixture::seed(DB::connection());
    $batch = json_decode(file_get_contents(base_path('docs/sync/v2/golden_batches.json')), true, flags: JSON_THROW_ON_ERROR)['valid'][3]['batch'];
    $old = ['batch_uuid' => LegacyBatch::batchUuidFor('edge_main', [$batch['events'][0]['event_uuid']]),
        'payload_version' => 1, 'device_key' => 'edge_main', 'events' => [$batch['events'][0]]];
    postOmission($this, $old)->assertAccepted()->assertJsonPath('data.0.status', 'accepted');
    postOmission($this, $batch)->assertAccepted()->assertJsonPath('data.0.status', 'duplicate')->assertJsonPath('data.1.status', 'accepted');
    expect(DB::table('sync_ingest_events')->count())->toBe(2)->and(DB::table('sync_event_receipts')->count())->toBe(2);
});

it('does not bypass version authentication scope or deterministic event identity', function () {
    $fixture = AutomationOmissionFixture::seed(DB::connection());
    $batch = $fixture['batch'];
    Sanctum::actingAs($this->principal, ['sync:read']);
    postOmission($this, $batch)->assertForbidden();
    Sanctum::actingAs(User::factory()->create(['role' => 'admin']), ['*']);
    postOmission($this, $batch)->assertForbidden();
    Sanctum::actingAs($this->principal, ['sync:write']);
    foreach ([1, 3, '2'] as $version) {
        postOmission($this, array_replace($batch, ['payload_version' => $version]))->assertUnprocessable();
    }
    // postJson normally serializes 2.0 as 2; preserve the actual invalid wire type.
    $this->call('POST', '/api/v1/sites/university-lab/sync/events', [], [], [],
        ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_IDEMPOTENCY_KEY' => $batch['batch_uuid']],
        json_encode(array_replace($batch, ['payload_version' => 2.0]), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION))->assertUnprocessable();
    $batch['events'][0]['event_uuid'] = (string) Str::uuid();
    $batch['batch_uuid'] = SyncBatch::batchUuidFor('edge_main', [$batch['events'][0]['event_uuid']]);
    postOmission($this, $batch)->assertAccepted()->assertJsonPath('data.0.status', 'rejected');
    expect(DB::table('automation_executions')->count())->toBe(1)->and(DB::table('sync_ingest_events')->count())->toBe(0);
});

it('rolls back the batch event projection and receipt together on an unexpected database failure', function () {
    $fixture = AutomationOmissionFixture::seed(DB::connection());
    DB::unprepared("CREATE TRIGGER fail_omission_receipt BEFORE INSERT ON sync_event_receipts BEGIN SELECT RAISE(ABORT, 'synthetic receipt failure'); END");
    $before = omissionSideEffects();
    postOmission($this, $fixture['batch'])->assertServerError();
    expect(DB::table('sync_ingest_batches')->count())->toBe(0)->and(DB::table('sync_ingest_events')->count())->toBe(0)
        ->and(DB::table('sync_event_receipts')->count())->toBe(0)->and(DB::table('automation_executions')->count())->toBe(1)
        ->and(omissionSideEffects())->toEqual($before);
});
