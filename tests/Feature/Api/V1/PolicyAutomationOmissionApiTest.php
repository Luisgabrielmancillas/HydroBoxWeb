<?php

use App\Models\EdgePrincipal;
use App\Repositories\Core\AutomationRepository;
use App\Repositories\Core\ControlAuthorityRepository;
use App\Repositories\Core\LocalCommandRegistrationRepository;
use App\Repositories\Core\SyncIngestRepository;
use App\Support\SyncV1\SyncBatch as LegacyBatch;
use App\Support\SyncV2\SyncBatch;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Support\AutomationRegistrationFixture;
use Tests\Support\PolicyAutomationOmissionFixture;

beforeEach(function () {
    config(['hydrobox.core_connection' => 'sqlite', 'hydrobox.core_device_key' => 'edge_main',
        'hydrobox.core_site_key' => 'university-lab', 'hydrobox_mqtt_v1.enabled' => true]);
    CarbonImmutable::setTestNow('2026-11-06T12:20:00.000Z');
    AutomationRegistrationFixture::installSqlite();
    $this->principal = EdgePrincipal::create(['principal_uuid' => (string) Str::uuid(), 'site_key' => 'university-lab',
        'device_key' => 'edge_main', 'name' => 'Synthetic policy omissions', 'is_active' => true]);
    Sanctum::actingAs($this->principal, ['sync:write']);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function postPolicyOmission($test, array $batch)
{
    return $test->postJson('/api/v1/sites/university-lab/sync/events', $batch, ['Idempotency-Key' => $batch['batch_uuid']]);
}

function policyPhysicalSnapshot(): array
{
    $snapshot = [];
    foreach (['actuator_commands', 'actuator_states', 'local_command_registrations', 'control_authority_changes', 'control_authority_heads', 'sync_outbox'] as $table) {
        $snapshot[$table] = DB::table($table)->get()->toArray();
    }

    return $snapshot;
}

it('imports original policy history after edits without physical side effects', function (int $index) {
    $f = PolicyAutomationOmissionFixture::seed(DB::connection(), $index);
    $before = policyPhysicalSnapshot();
    postPolicyOmission($this, $f['batch'])->assertAccepted()->assertJsonPath('data.0.status', 'accepted');
    $row = DB::table('automation_executions')->where('execution_uuid', $f['body']['execution_uuid'])->first();
    $action = $f['body']['action'];
    expect($row->action_key)->toBe($action['action_key'])->and($row->status_key)->toBe('skipped')
        ->and($row->actuator_command_id)->toBeNull()->and($row->started_at)->toBeNull()
        ->and($row->error_message)->toStartWith('Omitida')->and(policyPhysicalSnapshot())->toEqual($before);
    if ($action['action_key'] === 'nutrient_dose') {
        expect(number_format((float) $row->amount_ml, 3, '.', ''))->toBe($action['amount_ml']);
    } elseif ($action['action_key'] === 'run_for') {
        expect((int) $row->duration_seconds)->toBe($action['duration_seconds']);
    } else {
        expect((int) $row->target_state)->toBe($action['target_state']);
    }
    $history = app(AutomationRepository::class)->executionPage(1, null, $f['body']['rule_uuid'], true)['items'][0];
    expect($history['command_uuid'])->toBeNull()->and($history['action']['action_key'])->toBe($action['action_key'])
        ->and($history['action']['actuator_key'])->toBe($action['actuator_key'])
        ->and(DB::table('sync_ingest_events')->value('event_payload'))->toBe(LegacyBatch::encode($f['body']));
    $receipt = postPolicyOmission($this, $f['batch'])->assertAccepted()->json('data.0');
    CarbonImmutable::setTestNow('2027-01-01T12:00:00Z');
    expect(postPolicyOmission($this, $f['batch'])->assertAccepted()->json('data.0'))->toBe($receipt)
        ->and(DB::table('automation_executions')->count())->toBe(1)
        ->and(policyPhysicalSnapshot())->toEqual($before);
})->with(range(0, 11));

it('uses historical authority rather than the latest head', function () {
    $f = PolicyAutomationOmissionFixture::seed(DB::connection(), 6);
    $returned = [...$f['initial'], 'change_uuid' => (string) Str::uuid(), 'previous_change_uuid' => $f['local']['change_uuid'],
        'reason' => 'local_period_elapsed', 'occurred_at' => '2026-11-06T12:14:00.000Z'];
    app(ControlAuthorityRepository::class)->register($returned);
    $before = policyPhysicalSnapshot();
    postPolicyOmission($this, $f['batch'])->assertAccepted()->assertJsonPath('data.0.status', 'accepted');
    expect(policyPhysicalSnapshot())->toEqual($before);
});

it('rejects unknown authority and foreign scope without projecting an occurrence', function (string $failure) {
    $f = PolicyAutomationOmissionFixture::seed(DB::connection(), 6);
    if ($failure === 'unknown') {
        $f['body']['proof']['change_uuid'] = (string) Str::uuid();
        $batch = PolicyAutomationOmissionFixture::batch($f['site'], $f['body']);
    } else {
        $batch = PolicyAutomationOmissionFixture::batch('other-site', $f['body']);
    }
    $before = policyPhysicalSnapshot();
    $receipt = app(SyncIngestRepository::class)->ingest($failure === 'unknown' ? $f['site'] : 'other-site', 'edge_main', $batch);
    expect($receipt[0]['status'])->toBe('rejected')->and(DB::table('automation_executions')->count())->toBe(0)
        ->and(policyPhysicalSnapshot())->toEqual($before);
})->with(['unknown', 'foreign']);

it('does not accept a policy projection without the Edge sync scope', function () {
    $f = PolicyAutomationOmissionFixture::seed(DB::connection());
    Sanctum::actingAs($this->principal, ['sync:read']);
    postPolicyOmission($this, $f['batch'])->assertForbidden();
    expect(DB::table('automation_executions')->count())->toBe(0);
});

it('rejects inconsistent original authority rather than trusting its UUID', function (string $failure) {
    $f = PolicyAutomationOmissionFixture::seed(DB::connection(), $failure === 'ancestry' ? 7 : 6);
    if ($failure === 'automatic') {
        $f['body']['proof']['change_uuid'] = $f['initial']['change_uuid'];
    } elseif ($failure === 'ancestry') {
        // A local generation cannot serve as the requested automatic ancestor.
        $f['body']['proof']['requested_change_uuid'] = $f['local']['change_uuid'];
    } else {
        $query = DB::table('control_authority_changes')->where('change_uuid', $f['local']['change_uuid']);
        if ($failure === 'hash') {
            $query->update(['change_hash' => str_repeat('f', 64)]);
        } elseif ($failure === 'device') {
            $query->update(['device_key' => 'edge_other']);
        } else {
            // Re-sign a valid future declaration: content/hash alone is insufficient.
            $change = [...$f['local'], 'occurred_at' => '2026-11-06T12:11:00.000Z'];
            $query->update(['change_payload' => LegacyBatch::canonicalJson($change),
                'change_hash' => LegacyBatch::canonicalHash($change)]);
        }
    }
    $before = policyPhysicalSnapshot();
    postPolicyOmission($this, PolicyAutomationOmissionFixture::batch($f['site'], $f['body']))
        ->assertAccepted()->assertJsonPath('data.0.status', 'rejected');
    expect(DB::table('automation_executions')->count())->toBe(0)->and(policyPhysicalSnapshot())->toEqual($before);
})->with(['automatic', 'ancestry', 'hash', 'device', 'future']);

it('rejects unknown calendar versions and occurrence identity collisions', function (string $failure) {
    $f = PolicyAutomationOmissionFixture::seed(DB::connection());
    if ($failure === 'version') {
        $f['body']['rule_version'] = 4;
        $batch = PolicyAutomationOmissionFixture::batch($f['site'], $f['body']);
    } else {
        $batch = $f['batch'];
        $batch['events'][0]['event_uuid'] = (string) Str::uuid();
        $batch['batch_uuid'] = SyncBatch::batchUuidFor('edge_main', [$batch['events'][0]['event_uuid']]);
    }
    postPolicyOmission($this, $batch)->assertAccepted()->assertJsonPath('data.0.status', 'rejected');
    expect(DB::table('automation_executions')->count())->toBe(0);
})->with(['version', 'identity']);

it('rejects a foreign registered command as evidence of an external hold', function () {
    $f = PolicyAutomationOmissionFixture::seed(DB::connection(), 8);
    $intent = json_decode(file_get_contents(base_path('docs/sync/local-command/v1/golden_registrations.json')), true, flags: JSON_THROW_ON_ERROR)['valid'][0]['registration'];
    $intent['command_uuid'] = $f['body']['proof']['hold']['command_uuid'];
    $intent['actuator_key'] = $f['body']['action']['actuator_key'];
    app(LocalCommandRegistrationRepository::class)->register('other-site', 'edge_main', $intent);
    $before = policyPhysicalSnapshot();
    postPolicyOmission($this, $f['batch'])->assertAccepted()->assertJsonPath('data.0.status', 'rejected');
    expect(DB::table('automation_executions')->count())->toBe(0)->and(policyPhysicalSnapshot())->toEqual($before);
});

it('does not mistake a known calendar command for an external intervention', function () {
    $f = PolicyAutomationOmissionFixture::seed(DB::connection(), 8);
    $intent = AutomationRegistrationFixture::intent();
    $intent['actuator_key'] = $f['body']['action']['actuator_key'];
    AutomationRegistrationFixture::seed(DB::connection(), $intent, $f['site']);
    app(LocalCommandRegistrationRepository::class)->register($f['site'], 'edge_main', $intent);
    $f['body']['proof']['hold']['command_uuid'] = $intent['command_uuid'];
    $before = policyPhysicalSnapshot();
    postPolicyOmission($this, PolicyAutomationOmissionFixture::batch($f['site'], $f['body']))
        ->assertAccepted()->assertJsonPath('data.0.status', 'rejected');
    expect(DB::table('automation_executions')->where('execution_uuid', $f['body']['execution_uuid'])->count())->toBe(0)
        ->and(policyPhysicalSnapshot())->toEqual($before);
});

it('keeps Sync1 closed for the policy payload2 variant', function () {
    $f = PolicyAutomationOmissionFixture::seed(DB::connection());
    $batch = [...$f['batch'], 'payload_version' => 1,
        'batch_uuid' => LegacyBatch::batchUuidFor('edge_main', [$f['batch']['events'][0]['event_uuid']])];
    postPolicyOmission($this, $batch)->assertAccepted()->assertJsonPath('data.0.status', 'rejected');
    expect(DB::table('automation_executions')->count())->toBe(0);
});
