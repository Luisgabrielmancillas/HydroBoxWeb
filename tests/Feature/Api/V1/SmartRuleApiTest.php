<?php

use App\Models\EdgePrincipal;
use App\Models\User;
use App\Repositories\Core\SmartRuleFeedRepository;
use App\Support\ApiV1\CursorCodec;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config()->set('hydrobox.core_connection', 'sqlite');
    Schema::create('sensors', function (Blueprint $table) {
        $table->increments('sensor_id');
        $table->string('sensor_key')->unique();
        $table->boolean('is_active');
    });
    Schema::create('actuators', function (Blueprint $table) {
        $table->increments('actuator_id');
        $table->string('actuator_key')->unique();
        $table->string('actuator_type');
        $table->boolean('is_active');
    });
    Schema::create('smart_rules', function (Blueprint $table) {
        $table->increments('smart_rule_id');
        $table->uuid('rule_uuid')->unique();
        $table->unsignedInteger('version');
        $table->string('name', 100);
        $table->unsignedInteger('sensor_id');
        $table->string('direction_key');
        $table->decimal('threshold_value', 12, 4);
        $table->decimal('hysteresis', 12, 4);
        $table->unsignedInteger('debounce_seconds');
        $table->unsignedInteger('cooldown_seconds');
        $table->unsignedInteger('freshness_seconds');
        $table->unsignedInteger('priority');
        $table->unsignedInteger('actuator_id');
        $table->string('actuator_type');
        $table->unsignedInteger('active_state');
        $table->unsignedInteger('inactive_state');
        $table->unsignedInteger('created_by_user_id')->nullable();
        $table->boolean('is_enabled');
        $table->dateTime('deleted_at')->nullable();
        $table->dateTime('created_at');
        $table->dateTime('updated_at')->nullable();
    });
    foreach (['actuator_commands', 'sync_outbox', 'actuator_states'] as $name) {
        Schema::create($name, fn (Blueprint $table) => $table->increments('id'));
    }
    DB::table('sensors')->insert(['sensor_id' => 1, 'sensor_key' => 'air_temperature', 'is_active' => true]);
    DB::table('actuators')->insert([
        ['actuator_id' => 1, 'actuator_key' => 'fan', 'actuator_type' => 'fan', 'is_active' => true],
        ['actuator_id' => 2, 'actuator_key' => 'flora_grow_pump', 'actuator_type' => 'dosing_pump', 'is_active' => true],
    ]);
});

function smartRuleHuman(array $scopes = ['automation:read', 'automation:write'], string $role = 'admin'): User
{
    $user = User::factory()->create(['role' => $role]);
    DB::table('api_site_memberships')->insert(['user_id' => $user->id, 'site_key' => 'university-lab', 'is_active' => true]);
    Sanctum::actingAs($user, $scopes);

    return $user;
}

function smartRulePayload(array $overrides = []): array
{
    return array_replace([
        'rule_uuid' => '66666666-6666-4666-8666-666666666666', 'name' => 'Ventilar',
        'sensor_key' => 'air_temperature', 'direction' => 'above', 'threshold' => '28.1234',
        'hysteresis' => '1.5', 'debounce_seconds' => 0, 'cooldown_seconds' => 120,
        'freshness_seconds' => 60, 'priority' => 50, 'actuator_key' => 'fan',
        'active_state' => 1, 'inactive_state' => 0,
    ], $overrides);
}

function createSmartRule($test, array $overrides = [], ?string $key = null)
{
    return $test->postJson('/api/v1/sites/university-lab/smart-rules', smartRulePayload($overrides), [
        'Idempotency-Key' => $key ?? (string) Str::uuid(),
    ]);
}

it('creates paused definitions with exact human decimals and no Core actor or physical writes', function () {
    smartRuleHuman();
    $result = createSmartRule($this, ['name' => ' Ventilar ', 'threshold' => '-99999999.9999', 'hysteresis' => '99999999.9999'])
        ->assertCreated()->assertJsonPath('data.name', 'Ventilar')->assertJsonPath('data.version', 1)
        ->assertJsonPath('data.is_enabled', false)->assertJsonPath('data.actuator_type', 'fan')
        ->assertJsonPath('data.threshold', '-99999999.9999')->assertJsonPath('data.hysteresis', '99999999.9999');
    expect(array_keys($result->json('data')))->not->toContain('smart_rule_id', 'sensor_id', 'actuator_id', 'created_by_user_id');
    expect(DB::table('smart_rules')->value('created_by_user_id'))->toBeNull();
    $this->getJson('/api/v1/sites/university-lab/smart-rules/'.smartRulePayload()['rule_uuid'])->assertOk()->assertHeader('ETag', '"1"');
    foreach (['actuator_commands', 'sync_outbox', 'actuator_states'] as $table) {
        expect(DB::table($table)->count())->toBe(0);
    }
});

it('replays normalized create intent without adopting duplicate UUIDs or resurrecting tombstones', function () {
    smartRuleHuman();
    $key = (string) Str::uuid();
    createSmartRule($this, ['threshold' => '-0.0'], $key)->assertCreated()->assertJsonPath('data.threshold', '0.0000');
    createSmartRule($this, ['threshold' => '0.0000'], $key)->assertCreated();
    createSmartRule($this, ['threshold' => '1'], $key)->assertConflict();
    createSmartRule($this)->assertConflict();
    $url = '/api/v1/sites/university-lab/smart-rules/'.smartRulePayload()['rule_uuid'];
    $this->deleteJson($url, [], ['If-Match' => '"1"'])->assertNoContent();
    createSmartRule($this)->assertConflict();
    createSmartRule($this, ['threshold' => '0'], $key)->assertCreated()->assertJsonPath('data.version', 1);
    $this->getJson($url)->assertNotFound(); // Replay is original response, not current state.
    expect(DB::table('smart_rules')->count())->toBe(1)->and((int) DB::table('smart_rules')->value('version'))->toBe(2);
});

it('merges partial edits under the version check and logically deletes without overwriting newer data', function () {
    smartRuleHuman();
    createSmartRule($this)->assertCreated();
    $url = '/api/v1/sites/university-lab/smart-rules/'.smartRulePayload()['rule_uuid'];
    $this->patchJson($url, ['threshold' => '0.0001'], ['If-Match' => '"1"'])
        ->assertOk()->assertHeader('ETag', '"2"')->assertJsonPath('data.threshold', '0.0001')
        ->assertJsonPath('data.hysteresis', '1.5000')->assertJsonPath('data.is_enabled', false);
    $this->patchJson($url, ['name' => 'stale'], ['If-Match' => '"1"'])->assertStatus(412);
    $this->deleteJson($url, [], ['If-Match' => '"1"'])->assertStatus(412);
    $this->patchJson($url, ['inactive_state' => 1], ['If-Match' => '"2"'])->assertUnprocessable();
    $this->deleteJson($url, [], ['If-Match' => '"2"'])->assertNoContent()->assertContent('');
    $this->deleteJson($url, [], ['If-Match' => '"3"'])->assertNotFound();
    $this->getJson('/api/v1/sites/university-lab/smart-rules')->assertOk()->assertJsonCount(0, 'data');
    expect((int) DB::table('smart_rules')->value('version'))->toBe(3)->and(DB::table('smart_rules')->value('deleted_at'))->not->toBeNull();
});

it('keeps active definitions read only and preserves the exact Edge feed through paused CRUD', function () {
    smartRuleHuman();
    createSmartRule($this)->assertCreated();
    DB::table('smart_rules')->update(['is_enabled' => true]); // Existing active rule, not an API enable.
    $feed = app(SmartRuleFeedRepository::class);
    $before = $feed->page('university-lab', 'edge_main', 100, null);
    $url = '/api/v1/sites/university-lab/smart-rules/'.smartRulePayload()['rule_uuid'];
    $this->getJson($url)->assertOk()->assertJsonPath('data.is_enabled', true);
    $this->patchJson($url, ['name' => 'do not change'], ['If-Match' => '"1"'])->assertConflict()->assertJsonPath('code', 'smart_rule.active_mutation_blocked');
    $this->deleteJson($url, [], ['If-Match' => '"1"'])->assertConflict();
    $this->deleteJson($url, [], ['If-Match' => '"2"'])->assertStatus(412);
    $uuid = '77777777-7777-4777-8777-777777777777';
    createSmartRule($this, ['rule_uuid' => $uuid])->assertCreated();
    $this->patchJson(str_replace(smartRulePayload()['rule_uuid'], $uuid, $url), ['name' => 'paused edit'], ['If-Match' => '"1"'])->assertOk();
    $this->deleteJson(str_replace(smartRulePayload()['rule_uuid'], $uuid, $url), [], ['If-Match' => '"2"'])->assertNoContent();
    expect($feed->page('university-lab', 'edge_main', 100, null))->toBe($before);
    foreach (['actuator_commands', 'sync_outbox', 'actuator_states'] as $table) {
        expect(DB::table($table)->count())->toBe(0);
    }
});

it('validates catalogs for writes but can read inactive historical targets', function () {
    smartRuleHuman();
    createSmartRule($this, ['actuator_key' => 'flora_grow_pump'])->assertUnprocessable();
    createSmartRule($this, ['sensor_key' => 'missing_sensor'])->assertUnprocessable();
    createSmartRule($this)->assertCreated();
    DB::table('sensors')->update(['is_active' => false]);
    $url = '/api/v1/sites/university-lab/smart-rules/'.smartRulePayload()['rule_uuid'];
    $this->getJson($url)->assertOk();
    $this->patchJson($url, ['name' => 'requires valid catalog'], ['If-Match' => '"1"'])->assertUnprocessable();
    DB::table('actuators')->where('actuator_key', 'fan')->update(['is_active' => false]);
    $this->getJson($url)->assertOk();
    $this->deleteJson($url, [], ['If-Match' => '"1"'])->assertNoContent();
});

it('requires current human role scope active membership and configured site', function () {
    $this->getJson('/api/v1/sites/university-lab/smart-rules')->assertUnauthorized();
    $operator = smartRuleHuman(['automation:read', 'automation:write'], 'usuario');
    $this->getJson('/api/v1/sites/university-lab/smart-rules')->assertOk();
    createSmartRule($this)->assertForbidden();
    $this->deleteJson('/api/v1/sites/university-lab/smart-rules/'.smartRulePayload()['rule_uuid'], [], ['If-Match' => '"1"'])->assertForbidden();
    $operator->update(['role' => 'admin']);
    Sanctum::actingAs($operator, ['catalog:read']);
    $this->getJson('/api/v1/sites/university-lab/smart-rules')->assertForbidden();
    Sanctum::actingAs($operator, ['automation:read', 'automation:write']);
    $this->getJson('/api/v1/sites/other-site/smart-rules')->assertNotFound();
    DB::table('api_site_memberships')->update(['is_active' => false]);
    $this->getJson('/api/v1/sites/university-lab/smart-rules')->assertNotFound();
    $edge = EdgePrincipal::create(['principal_uuid' => (string) Str::uuid(), 'site_key' => 'university-lab', 'device_key' => 'edge_main', 'name' => 'Test Edge', 'is_active' => true]);
    Sanctum::actingAs($edge, ['automation:read', 'automation:write']);
    $this->getJson('/api/v1/sites/university-lab/smart-rules')->assertForbidden();
    createSmartRule($this)->assertForbidden();
});

it('pages both paused and active definitions and rejects foreign or invalid query cursors', function () {
    smartRuleHuman();
    createSmartRule($this)->assertCreated();
    createSmartRule($this, ['rule_uuid' => '77777777-7777-4777-8777-777777777777'])->assertCreated();
    DB::table('smart_rules')->where('rule_uuid', smartRulePayload()['rule_uuid'])->update(['is_enabled' => true]);
    $url = '/api/v1/sites/university-lab/smart-rules';
    $cursor = $this->getJson($url.'?limit=1')->assertOk()->assertJsonPath('meta.has_more', true)->assertJsonPath('data.0.is_enabled', true)->json('meta.next_cursor');
    $this->getJson($url.'?cursor='.urlencode($cursor))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.is_enabled', false)->assertJsonPath('meta.next_cursor', null);
    foreach (['?limit=0', '?limit=101', '?cursor=bad', '?is_enabled=true'] as $query) {
        $this->getJson($url.$query)->assertUnprocessable();
    }
    foreach (['site' => 'other-site', 'resource' => 'sync.smart-rules.v1'] as $field => $value) {
        $foreign = array_replace(CursorCodec::decode($cursor), [$field => $value]);
        $this->getJson($url.'?cursor='.urlencode(CursorCodec::encode($foreign)))->assertUnprocessable();
    }
});

it('rejects malformed preconditions empty patch missing idempotency and immutable input', function () {
    smartRuleHuman();
    $url = '/api/v1/sites/university-lab/smart-rules/'.smartRulePayload()['rule_uuid'];
    $this->postJson('/api/v1/sites/university-lab/smart-rules', smartRulePayload())->assertUnprocessable();
    foreach (['', '*', 'W/"1"', '"0"', '"4294967296"', '"1", "2"'] as $etag) {
        $this->deleteJson($url, [], ['If-Match' => $etag])->assertUnprocessable();
    }
    createSmartRule($this)->assertCreated();
    $this->patchJson($url, [], ['If-Match' => '"1"'])->assertUnprocessable();
    foreach (['is_enabled' => true, 'rule_uuid' => (string) Str::uuid(), 'version' => 7, 'created_by_user_id' => 1, 'actuator_type' => 'fan', 'sensor_id' => 1] as $field => $value) {
        $this->patchJson($url, [$field => $value], ['If-Match' => '"1"'])->assertUnprocessable();
    }
});

it('rejects noncanonical scalar inputs rather than rounding or coercing', function (array $invalid) {
    smartRuleHuman();
    createSmartRule($this, $invalid)->assertUnprocessable();
    expect(DB::table('smart_rules')->count())->toBe(0);
})->with([
    [['threshold' => 1.5]], [['threshold' => 'NaN']], [['threshold' => 'INF']], [['threshold' => '1e2']],
    [['threshold' => '0.00001']], [['threshold' => '100000000']], [['threshold' => '-100000000']],
    [['threshold' => '01']], [['hysteresis' => '-0.1']], [['hysteresis' => 0]],
    [['priority' => true]], [['priority' => '50']], [['priority' => 101]], [['priority' => -1]],
    [['debounce_seconds' => 3601]], [['cooldown_seconds' => 86401]], [['freshness_seconds' => 0]],
    [['freshness_seconds' => 3601]], [['active_state' => true]], [['active_state' => 2]],
    [['inactive_state' => 1]], [['direction' => 'between']], [['name' => '   ']],
    [['is_enabled' => false]], [['actuator_id' => 1]], [['rule_uuid' => 'not-a-uuid']],
]);
