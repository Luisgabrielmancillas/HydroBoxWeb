<?php

use App\Models\EdgePrincipal;
use App\Repositories\Core\ControlAuthorityRepository;
use App\Repositories\Core\SyncIngestRepository;
use App\Support\SyncV1\SyncBatch;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Support\ControlAuthorityTestDatabase;

beforeEach(function () {
    config(['hydrobox.core_connection' => 'sqlite', 'hydrobox.core_site_key' => 'university-lab',
        'hydrobox.core_device_key' => 'edge_main']);
    CarbonImmutable::setTestNow('2026-10-25T12:01:00Z');
    ControlAuthorityTestDatabase::install();
    $this->event = json_decode(file_get_contents(base_path('docs/sync/v1/golden_batches.json')), true, flags: JSON_THROW_ON_ERROR)['rejections'][0];
    $change = json_decode(file_get_contents(base_path('docs/sync/control-authority/v1/golden_authority.json')), true, flags: JSON_THROW_ON_ERROR)['valid'][0]['change'];
    $change['site_key'] = 'university-lab';
    $change['change_uuid'] = $this->event['payload']['authority_change_uuid'];
    app(ControlAuthorityRepository::class)->register($change);
    $this->commandId = DB::table('actuator_commands')->insertGetId([
        'command_uuid' => $this->event['payload']['command_uuid'], 'actuator_id' => 3,
        'command_key' => 'set_state', 'target_state' => 1, 'status_key' => 'pending',
        'requested_at' => '2026-10-25 11:59:00.000000', 'expires_at' => '2026-10-25 12:00:00.000000',
    ]);
    DB::table('command_authority_preconditions')->insert([
        'actuator_command_id' => $this->commandId, 'actuator_id' => 3, 'site_key' => 'university-lab',
        'device_key' => 'edge_main', 'change_uuid' => $change['change_uuid'],
    ]);
    $this->principal = EdgePrincipal::create(['principal_uuid' => (string) Str::uuid(),
        'site_key' => 'university-lab', 'device_key' => 'edge_main', 'name' => 'Synthetic rejection edge', 'is_active' => true]);
    Sanctum::actingAs($this->principal, ['sync:write']);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function rejectionBatch(array $event): array
{
    return ['batch_uuid' => SyncBatch::batchUuidFor('edge_main', [$event['event_uuid']]),
        'payload_version' => 1, 'device_key' => 'edge_main', 'events' => [$event]];
}

function submitRejection($test, ?array $event = null)
{
    $batch = rejectionBatch($event ?? $test->event);

    return $test->postJson('/api/v1/sites/university-lab/sync/events', $batch, ['Idempotency-Key' => $batch['batch_uuid']]);
}

function rejectedCommand($test): object
{
    return DB::table('actuator_commands')->where('actuator_command_id', $test->commandId)->first();
}

it('projects a pre-dispatch rejection once while preserving physical and desired state', function (string $reason, string $status, string $error) {
    $this->event['payload']['reason'] = $reason;
    DB::table('actuator_commands')->where('actuator_command_id', $this->commandId)
        ->update(['status_key' => 'sent', 'sent_at' => '2026-10-25 11:59:01.000000']);
    $states = DB::table('actuator_states')->get()->toArray();
    submitRejection($this)->assertStatus(202)->assertJsonPath('data.0.status', 'accepted');
    $original = rejectedCommand($this);
    expect($original->status_key)->toBe($status)->and($original->error_message)->toBe($error)
        ->and($original->sent_at)->toBe('2026-10-25 11:59:01.000000')->and($original->acknowledged_at)->toBeNull()
        ->and($original->failed_at)->toBe($status === 'failed' ? '2026-10-25 12:00:00.000000' : null);
    CarbonImmutable::setTestNow('2026-10-26T12:00:00Z');
    submitRejection($this)->assertStatus(202)->assertJsonPath('data.0.status', 'duplicate');
    expect(rejectedCommand($this))->toEqual($original)->and(DB::table('sync_ingest_events')->count())->toBe(1)
        ->and(DB::table('sync_event_receipts')->count())->toBe(1)->and(DB::table('sync_outbox')->count())->toBe(0)
        ->and(DB::table('actuator_states')->get()->toArray())->toEqual($states);
})->with([
    ['authority_conflict', 'failed', 'CONTROL_AUTHORITY_CONFLICT'],
    ['message_expired', 'expired', 'COMMAND_EXPIRED_BEFORE_DISPATCH'],
]);

it('rejects commands that do not match their immutable original scope or intent', function (string $kind) {
    $snapshots = DB::table('command_authority_preconditions');
    $commands = DB::table('actuator_commands')->where('actuator_command_id', $this->commandId);
    match ($kind) {
        'v1' => $snapshots->delete(),
        'local' => $commands->update(['origin_key' => 'edge_local']),
        'site' => $snapshots->update(['site_key' => 'another_site']),
        'device' => $snapshots->update(['device_key' => 'another_edge']),
        'actuator' => $snapshots->update(['actuator_id' => 1]),
        'pulse' => $commands->update(['command_key' => 'pulse', 'duration_ms' => 100]),
        'target' => $commands->update(['target_state' => null]),
        'generation' => $this->event['payload']['authority_change_uuid'] = (string) Str::uuid(),
        'payload-actuator' => $this->event['payload']['actuator_key'] = 'water_pump',
    };
    $before = rejectedCommand($this);
    submitRejection($this)->assertStatus(202)->assertJsonPath('data.0.status', 'rejected')
        ->assertJsonPath('data.0.error.code', 'sync.event_payload_conflict');
    expect(rejectedCommand($this))->toEqual($before)->and(DB::table('sync_ingest_events')->count())->toBe(0);
})->with(['v1', 'local', 'site', 'device', 'actuator', 'pulse', 'target', 'generation', 'payload-actuator']);

it('rejects premature expiration or decisions preceding the request', function (string $kind) {
    $this->event['payload']['reason'] = $kind === 'expiration' ? 'message_expired' : 'authority_conflict';
    $column = $kind === 'expiration' ? 'expires_at' : 'requested_at';
    DB::table('actuator_commands')->where('actuator_command_id', $this->commandId)->update([$column => '2026-10-25 12:00:00.000001']);
    submitRejection($this)->assertStatus(202)->assertJsonPath('data.0.status', 'rejected');
    expect(rejectedCommand($this)->status_key)->toBe('pending');
})->with(['expiration', 'request']);

it('preserves terminal causes and times without accepting contradictory physical evidence', function (string $status) {
    DB::table('actuator_commands')->where('actuator_command_id', $this->commandId)
        ->update(['status_key' => $status, 'error_message' => 'ORIGINAL', 'failed_at' => '2026-10-25 11:59:30']);
    $before = rejectedCommand($this);
    submitRejection($this)->assertStatus(202)->assertJsonPath('data.0.status', $status === 'acknowledged' ? 'rejected' : 'accepted');
    expect(rejectedCommand($this))->toEqual($before);
})->with(['failed', 'expired', 'acknowledged']);

it('rejects a pre-dispatch denial after physical acceptance even without a physical ACK', function () {
    $accepted = $this->event;
    $accepted['event_uuid'] = (string) Str::uuid();
    $accepted['event_type'] = 'command.accepted';
    $accepted['source_sequence'] = 40;
    $accepted['payload'] = ['command_uuid' => $this->event['payload']['command_uuid'],
        'boot_id' => '0123456789abcdef', 'edge_session' => (string) Str::uuid(), 'uptime_ms' => 1];
    submitRejection($this, $accepted)->assertStatus(202)->assertJsonPath('data.0.status', 'accepted');
    $before = rejectedCommand($this);
    submitRejection($this)->assertStatus(202)->assertJsonPath('data.0.status', 'rejected');
    expect(rejectedCommand($this))->toEqual($before)->and(DB::table('sync_ingest_events')->count())->toBe(1);
});

it('does not recheck the current authority head when projecting a historical decision', function () {
    DB::table('control_authority_heads')->delete();
    submitRejection($this)->assertStatus(202)->assertJsonPath('data.0.status', 'accepted');
});

it('enforces the existing Edge site and sync scope', function (string $kind) {
    if ($kind === 'scope') {
        Sanctum::actingAs($this->principal, ['control:write']);
    } else {
        $this->principal->update(['site_key' => 'another_site']);
    }
    submitRejection($this)->assertStatus($kind === 'site' ? 404 : 403);
    expect(DB::table('sync_ingest_events')->count())->toBe(0)->and(rejectedCommand($this)->status_key)->toBe('pending');
})->with(['scope', 'site']);

it('rolls back the decision, event and batch on an infrastructure failure', function () {
    DB::unprepared("CREATE TRIGGER synthetic_rejection_failure BEFORE INSERT ON sync_event_receipts BEGIN SELECT RAISE(ABORT, 'synthetic receipt failure'); END");
    expect(fn () => app(SyncIngestRepository::class)->ingest('university-lab', 'edge_main', rejectionBatch($this->event)))
        ->toThrow(QueryException::class);
    expect(rejectedCommand($this)->status_key)->toBe('pending')->and(DB::table('sync_ingest_events')->count())->toBe(0)
        ->and(DB::table('sync_ingest_batches')->count())->toBe(0);
});
