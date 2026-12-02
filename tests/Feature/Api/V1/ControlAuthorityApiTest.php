<?php

use App\Models\EdgePrincipal;
use App\Models\User;
use App\Support\SyncV1\ControlAuthority;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Support\ControlAuthorityTestDatabase;

const AUTHORITY_API_URL = '/api/v1/sites/university-lab/sync/control-authority';

beforeEach(function () {
    config(['hydrobox.core_connection' => 'sqlite', 'hydrobox.core_site_key' => 'university-lab',
        'hydrobox.core_device_key' => 'edge_main', 'hydrobox_mqtt_v1.enabled' => true]);
    CarbonImmutable::setTestNow('2026-10-24T12:07:30.123Z');
    ControlAuthorityTestDatabase::install();
});

afterEach(fn () => CarbonImmutable::setTestNow());

function authorityApiChange(int $index = 0): array
{
    $fixtures = json_decode(file_get_contents(__DIR__.'/../../../../docs/sync/control-authority/v1/golden_authority.json'), true, flags: JSON_THROW_ON_ERROR);

    return [...$fixtures['valid'][$index]['change'], 'site_key' => 'university-lab'];
}

function authorityApiEdge(array $abilities = ['sync:write']): EdgePrincipal
{
    $principal = EdgePrincipal::create(['principal_uuid' => (string) Str::uuid(), 'site_key' => 'university-lab',
        'device_key' => 'edge_main', 'name' => 'Synthetic authority test', 'is_active' => true]);
    Sanctum::actingAs($principal, $abilities);

    return $principal;
}

function postAuthorityChange($test, ?array $change = null)
{
    $change ??= authorityApiChange();

    return $test->postJson(AUTHORITY_API_URL, $change, ['Idempotency-Key' => $change['change_uuid']]);
}

function postAuthorityRaw($test, string $body, ?string $key = null, string $type = 'application/json')
{
    return $test->call('POST', AUTHORITY_API_URL, [], [], [], [
        'CONTENT_TYPE' => $type, 'HTTP_ACCEPT' => 'application/json',
        'HTTP_IDEMPOTENCY_KEY' => $key ?? authorityApiChange()['change_uuid'],
    ], $body);
}

function authorityApiRegisterFact($test, int $index = 1, string $actor = 'local_recovery'): void
{
    $intent = json_decode(file_get_contents(__DIR__.'/../../../../docs/sync/local-command/v1/golden_registrations.json'), true, flags: JSON_THROW_ON_ERROR)['valid'][0]['registration'];
    $intent['command_uuid'] = authorityApiChange($index)['command_uuid'];
    if ($actor !== 'local_recovery') {
        // Deliberately inconsistent historical fixture; not a supported write API.
        $intent['actor']['kind'] = $actor;
    }
    if ($actor === 'local_recovery') {
        $test->postJson('/api/v1/sites/university-lab/sync/local-commands', $intent,
            ['Idempotency-Key' => $intent['command_uuid']])->assertCreated();
    } else {
        $id = DB::table('actuator_commands')->insertGetId([
            'command_uuid' => $intent['command_uuid'], 'actuator_id' => 3, 'origin_key' => 'edge_local',
            'command_key' => 'set_state', 'target_state' => 1, 'status_key' => 'pending',
            'requested_at' => '2026-10-24 12:00:00', 'expires_at' => '2026-10-24 12:00:05',
        ], 'actuator_command_id');
        DB::table('local_command_registrations')->insert(['actuator_command_id' => $id, 'origin_key' => 'edge_local',
            'site_key' => 'university-lab', 'device_key' => 'edge_main', 'intent_hash' => str_repeat('a', 64),
            'intent_payload' => json_encode($intent), 'registered_at' => '2026-10-24 12:00:01']);
    }
}

it('uses the existing authenticated Edge route and configured device boundary', function () {
    $route = collect(Route::getRoutes()->getRoutes())->first(fn ($route) => $route->uri() === 'api/v1/sites/{site_key}/sync/control-authority');
    expect($route->methods())->toBe(['POST'])
        ->and($route->gatherMiddleware())->toContain('auth:sanctum', 'api.v1.core-site', 'throttle:api-edge',
            'api.v1.edge:sync:write', 'api.v1.core-device');
});

it('registers causal initialization intervention renewal and return without physical side effects', function () {
    authorityApiEdge();
    authorityApiRegisterFact($this, 1);
    authorityApiRegisterFact($this, 2);
    $commands = DB::table('actuator_commands')->get()->toArray();
    $states = DB::table('actuator_states')->get()->toArray();
    foreach (range(0, 3) as $index) {
        $change = authorityApiChange($index);
        $response = postAuthorityChange($this, $change)->assertCreated()->assertHeader('X-Request-Id');
        ControlAuthority::validateReceipt($response->json('data'), $change);
        expect($response->json('data.registered_at'))->toBe('2026-10-24T12:07:30.123Z')
            ->and(DB::table('control_authority_heads')->value('change_uuid'))->toBe($change['change_uuid']);
    }
    expect(DB::table('control_authority_changes')->count())->toBe(4)
        ->and(DB::table('actuator_commands')->get()->toArray())->toEqual($commands)
        ->and(DB::table('actuator_states')->get()->toArray())->toEqual($states)
        ->and(DB::table('sync_outbox')->count())->toBe(0);
});

it('returns old original receipts without restoring heads after response loss or changed field order', function () {
    authorityApiEdge();
    $original = postAuthorityChange($this)->assertCreated()->json('data');
    authorityApiRegisterFact($this);
    postAuthorityChange($this, authorityApiChange(1))->assertCreated();
    CarbonImmutable::setTestNow('2026-12-01T00:00:00Z');
    $receipt = postAuthorityChange($this, array_reverse(authorityApiChange(), true))->assertOk()->json('data');
    expect($receipt)->toBe([...$original, 'status' => 'duplicate'])
        ->and(DB::table('control_authority_changes')->count())->toBe(2)
        ->and(DB::table('control_authority_heads')->value('change_uuid'))->toBe(authorityApiChange(1)['change_uuid']);
});

it('never orders transitions by UTC or UUID magnitude', function () {
    authorityApiEdge();
    postAuthorityChange($this)->assertCreated();
    authorityApiRegisterFact($this);
    $change = [...authorityApiChange(1), 'occurred_at' => '2026-10-23T01:00:00.000Z'];
    postAuthorityChange($this, $change)->assertCreated();
    expect(DB::table('control_authority_heads')->value('change_uuid'))->toBe($change['change_uuid']);
});

it('requires authentication before parsing and Edge scope rather than human administrator authority', function () {
    postAuthorityRaw($this, '{')->assertUnauthorized();
    Sanctum::actingAs(User::factory()->create(['role' => 'admin']), ['*']);
    postAuthorityRaw($this, '{')->assertForbidden();
    authorityApiEdge(['sync:read']);
    postAuthorityRaw($this, '{')->assertForbidden();
    expect(DB::table('control_authority_changes')->count())->toBe(0);
});

it('rechecks principal and deployment scope before returning even duplicate receipts', function (string $fault, int $status) {
    $edge = authorityApiEdge();
    postAuthorityChange($this)->assertCreated();
    match ($fault) {
        'inactive' => $edge->is_active = false,
        'site' => $edge->site_key = 'other-site',
        'device' => $edge->device_key = 'other_edge',
        'no-device' => config(['hydrobox.core_device_key' => null]),
        'no-site' => config(['hydrobox.core_site_key' => null]),
    };
    Sanctum::actingAs($edge, ['sync:write']);
    postAuthorityChange($this)->assertStatus($status);
    expect(DB::table('control_authority_changes')->count())->toBe(1);
})->with(['inactive' => ['inactive', 404], 'site' => ['site', 404], 'device' => ['device', 404],
    'no-device' => ['no-device', 503], 'no-site' => ['no-site', 503]]);

it('binds body site and device to the authenticated identity', function (string $field, string $value) {
    authorityApiEdge();
    postAuthorityChange($this, [...authorityApiChange(), $field => $value])->assertForbidden()->assertJsonPath('code', 'sync.identity_mismatch');
    expect(DB::table('control_authority_changes')->count())->toBe(0);
})->with([['site_key', 'other-site'], ['device_key', 'other_edge']]);

it('requires a canonical matching idempotency key', function (?string $header, int $status) {
    authorityApiEdge();
    $headers = $header === null ? [] : ['Idempotency-Key' => $header];
    $this->postJson(AUTHORITY_API_URL, authorityApiChange(), $headers)->assertStatus($status);
    expect(DB::table('control_authority_changes')->count())->toBe(0);
})->with(['absent' => [null, 422], 'invalid' => ['synthetic-invalid', 422],
    'uppercase' => ['AAAAAAAA-AAAA-4AAA-8AAA-AAAAAAAAAAAA', 422],
    'different' => ['aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 409]]);

it('rejects duplicate decoded keys even when values agree or escaped spelling differs', function (string $suffix) {
    authorityApiEdge();
    $json = json_encode(authorityApiChange());
    postAuthorityRaw($this, substr($json, 0, -1).','.$suffix.'}')->assertUnprocessable()->assertJsonPath('code', 'sync.control_authority_invalid');
    expect(DB::table('control_authority_changes')->count())->toBe(0);
})->with(['same' => '"hold_ms":0', 'escaped' => '"\u0068old_ms":0',
    'last-wins' => '"hold_ms":300000', 'null-value' => '"previous_change_uuid":null']);

it('rejects malformed non-object or non-json bodies without leaking body contents', function (string $body, string $type) {
    authorityApiEdge();
    $response = postAuthorityRaw($this, $body, type: $type)->assertUnprocessable()->assertJsonPath('code', 'sync.control_authority_invalid');
    expect($response->getContent())->not->toContain('synthetic-private-value')
        ->and(DB::table('control_authority_changes')->count())->toBe(0);
})->with(['syntax' => ['{"synthetic-private-value":', 'application/json'],
    'invalid-utf8' => ["{\"schema\":\"\xFF\"}", 'application/json'],
    'surrogate' => ['{"schema":"\uD800"}', 'application/json'],
    'list' => ['[]', 'application/json'], 'null' => ['null', 'application/json'],
    'scalar' => ['"synthetic-private-value"', 'application/json'],
    'depth' => [str_repeat('[', 40).'0'.str_repeat(']', 40), 'application/json'],
    'non-json' => ['{}', 'text/plain']]);

it('accepts whitespace escaped keys and the exact body byte limit but rejects overflow', function () {
    authorityApiEdge();
    $json = str_replace('"schema"', '"\u0073chema"', json_encode(authorityApiChange()));
    postAuthorityRaw($this, str_pad($json, 4096, ' '))->assertCreated();
    postAuthorityRaw($this, str_pad($json, 4097, ' '))->assertStatus(413)->assertJsonPath('code', 'request.payload_too_large');
    expect(DB::table('control_authority_changes')->count())->toBe(1);
});

it('does not coerce numbers or accept unknown and nested fields', function (string $field, mixed $value) {
    authorityApiEdge();
    $body = json_encode([...authorityApiChange(), $field => $value], JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    postAuthorityRaw($this, $body)->assertUnprocessable()->assertJsonPath('code', 'sync.control_authority_invalid');
    expect(DB::table('control_authority_changes')->count())->toBe(0);
})->with([['hold_ms', 0.0], ['hold_ms', false], ['hold_ms', '0'], ['hold_ms', null],
    ['schema', ['nested' => 'value']], ['unknown', ['schema' => 'a', 'hold_ms' => 0]]]);

it('does not replace a UUID body or admit a successor of a stale or absent head', function (string $fault) {
    authorityApiEdge();
    postAuthorityChange($this)->assertCreated();
    $change = match ($fault) {
        'uuid-body' => [...authorityApiChange(), 'occurred_at' => '2026-10-23T00:00:00.000Z'],
        'second-init' => [...authorityApiChange(), 'change_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'],
        'stale' => authorityApiChange(2),
        'automatic-return' => [...authorityApiChange(3), 'previous_change_uuid' => authorityApiChange()['change_uuid']],
    };
    postAuthorityChange($this, $change)->assertConflict()->assertJsonPath('code', 'sync.authority_conflict');
    expect(DB::table('control_authority_changes')->count())->toBe(1)
        ->and(DB::table('control_authority_heads')->value('change_uuid'))->toBe(authorityApiChange()['change_uuid']);
})->with(['uuid-body', 'second-init', 'stale', 'automatic-return']);

it('requires an already registered recovery fact for the same actuator and scope', function (string $fault) {
    authorityApiEdge();
    postAuthorityChange($this)->assertCreated();
    if ($fault !== 'missing') {
        authorityApiRegisterFact($this, actor: $fault === 'actor' ? 'rule' : 'local_recovery');
        if ($fault === 'device') {
            DB::table('local_command_registrations')->update(['device_key' => 'other_edge']);
        } elseif ($fault === 'actuator') {
            DB::table('actuator_commands')->where('command_uuid', authorityApiChange(1)['command_uuid'])->update(['actuator_id' => 1]);
        }
    }
    postAuthorityChange($this, authorityApiChange(1))->assertConflict();
    expect(DB::table('control_authority_changes')->count())->toBe(1);
})->with(['missing', 'actor', 'device', 'actuator']);

it('never renews authority twice with the same original command even after automatic return', function () {
    authorityApiEdge();
    authorityApiRegisterFact($this);
    postAuthorityChange($this)->assertCreated();
    postAuthorityChange($this, authorityApiChange(1))->assertCreated();
    $return = [...authorityApiChange(3), 'previous_change_uuid' => authorityApiChange(1)['change_uuid']];
    postAuthorityChange($this, $return)->assertCreated();
    $reuse = [...authorityApiChange(1), 'change_uuid' => '55555555-5555-4555-8555-555555555555',
        'previous_change_uuid' => $return['change_uuid']];
    postAuthorityChange($this, $reuse)->assertConflict();
    expect(DB::table('control_authority_changes')->count())->toBe(3)
        ->and(DB::table('control_authority_heads')->value('change_uuid'))->toBe($return['change_uuid']);
});

it('rolls back the new change and receipt when head persistence fails without exposing SQL', function (bool $existing) {
    authorityApiEdge();
    if ($existing) {
        postAuthorityChange($this)->assertCreated();
        authorityApiRegisterFact($this);
    }
    $event = $existing ? 'UPDATE' : 'INSERT';
    DB::unprepared("CREATE TRIGGER synthetic_authority_failure BEFORE {$event} ON control_authority_heads BEGIN SELECT RAISE(ABORT, 'synthetic-private-db-failure'); END");
    $response = postAuthorityChange($this, authorityApiChange($existing ? 1 : 0))->assertStatus(503)->assertJsonPath('code', 'service.unavailable');
    expect($response->getContent())->not->toContain('synthetic-private-db-failure', 'SQL', 'intent_payload')
        ->and(DB::table('control_authority_changes')->count())->toBe($existing ? 1 : 0)
        ->and(DB::table('control_authority_heads')->value('change_uuid'))->toBe($existing ? authorityApiChange()['change_uuid'] : null);
})->with([false, true]);

it('reports missing Core v9 storage instead of fabricating receipts or legacy fallback', function () {
    authorityApiEdge();
    Schema::drop('control_authority_heads');
    Schema::drop('control_authority_changes');
    postAuthorityChange($this)->assertStatus(503)->assertJsonPath('code', 'service.unavailable');
    expect(Schema::hasTable('control_authority_changes'))->toBeFalse();
});

it('reauthenticates a real bearer before resolving a duplicate receipt', function () {
    $edge = EdgePrincipal::create(['principal_uuid' => (string) Str::uuid(), 'site_key' => 'university-lab',
        'device_key' => 'edge_main', 'name' => 'Synthetic revoked bearer', 'is_active' => true]);
    $token = $edge->createToken('synthetic-test-only', ['sync:write'])->plainTextToken;
    $this->withHeader('Authorization', 'Bearer '.$token);
    $this->app['auth']->forgetGuards();
    postAuthorityChange($this)->assertCreated();
    $edge->tokens()->delete();
    $this->app['auth']->forgetGuards();
    postAuthorityChange($this)->assertUnauthorized();
    expect(DB::table('control_authority_changes')->count())->toBe(1);
});

it('honors existing Edge throttling and Retry-After without modifying the receipt', function () {
    $edge = authorityApiEdge();
    // Lower only the test limiter threshold, not production configuration.
    RateLimiter::for('api-edge', fn () => Limit::perMinute(1)->by($edge->principal_uuid));
    postAuthorityChange($this)->assertCreated();
    postAuthorityChange($this)->assertStatus(429)->assertHeader('Retry-After')->assertJsonPath('code', 'request.rate_limited');
    expect(DB::table('control_authority_changes')->count())->toBe(1);
});

it('rejects every shared invalid change fixture at the HTTP boundary without persistence', function () {
    authorityApiEdge();
    $fixtures = json_decode(file_get_contents(__DIR__.'/../../../../docs/sync/control-authority/v1/golden_authority.json'), true, flags: JSON_THROW_ON_ERROR);
    foreach ($fixtures['invalid_changes'] as $case) {
        $change = authorityApiChange(1);
        if ($case['delete'] ?? false) {
            unset($change[$case['path']]);
        } else {
            $change[$case['path']] = $case['value'];
        }
        $response = postAuthorityRaw($this, json_encode($change, JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR), authorityApiChange(1)['change_uuid']);
        $this->assertSame(422, $response->status(), $case['name']);
    }
    expect(DB::table('control_authority_changes')->count())->toBe(0);
});
