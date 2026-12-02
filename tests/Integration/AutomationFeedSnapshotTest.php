<?php

use App\Exceptions\ApiV1Exception;
use App\Repositories\Core\AutomationFeedRepository;
use App\Repositories\Core\AutomationRepository;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\LocalCommandMariaDbFixture;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->db = LocalCommandMariaDbFixture::connect((int) getenv('HYDROBOX_LOCAL_COMMAND_TEST_PORT'), (string) getenv('HYDROBOX_LOCAL_COMMAND_TEST_MARKER'));
    $this->db->beginTransaction();
    $this->definitions = json_decode(file_get_contents(base_path('docs/sync/automation/v1/golden_definitions.json')), true, flags: JSON_THROW_ON_ERROR)['definitions'];
    foreach ($this->definitions as $definition) {
        app(AutomationRepository::class)->create(array_intersect_key($definition, array_flip(['rule_uuid', 'name', 'action', 'schedule'])));
        $this->db->table('automation_rules')->where('rule_uuid', $definition['rule_uuid'])->update([
            'version' => $definition['version'], 'is_enabled' => true, 'updated_at' => '2026-11-03 12:00:00.000000',
        ]);
    }
});

afterEach(function () {
    $this->db->disableQueryLog();
    $this->db->rollBack();
    CarbonImmutable::setTestNow();
    DB::disconnect('local_registration_test');
});

it('projects exact calendar definitions from canonical MariaDB without changing commands or scheduler cursor', function () {
    $before = $this->db->table('automation_schedules')->pluck('next_run_at')->all();
    $executions = $this->db->table('automation_executions')->orderBy('execution_uuid')->get()->toJson();
    $commands = $this->db->table('actuator_commands')->orderBy('command_uuid')->get()->toJson();
    $page = app(AutomationFeedRepository::class)->page('university-lab', 'edge_main', 100, null);
    expect($page['items'])->toBe($this->definitions)
        ->and($page['has_more'])->toBeFalse()
        ->and($this->db->table('automation_schedules')->pluck('next_run_at')->all())->toBe($before)
        ->and($this->db->table('automation_executions')->orderBy('execution_uuid')->get()->toJson())->toBe($executions)
        ->and($this->db->table('actuator_commands')->orderBy('command_uuid')->get()->toJson())->toBe($commands);
});

it('obtains all rule and weekday fields in a single MariaDB statement rather than per-rule queries', function () {
    $this->db->enableQueryLog();
    $this->db->flushQueryLog();
    $page = app(AutomationFeedRepository::class)->page('university-lab', 'edge_main', 1, null);
    $queries = $this->db->getQueryLog();
    expect($queries)->toHaveCount(1)->and($page['items'])->toBe([$this->definitions[0]])
        ->and($queries[0]['query'])->toContain('automation_schedule_weekdays');
});

it('rejects a MariaDB calendar continuation after a definition changes and omits disabled definitions', function () {
    $feed = app(AutomationFeedRepository::class);
    $first = $feed->page('university-lab', 'edge_main', 1, null);
    $this->db->table('automation_rules')->where('version', 2)->update(['is_enabled' => false, 'version' => 4]);
    try {
        $feed->page('university-lab', 'edge_main', 1, $first['next_cursor']);
        $this->fail('A changed snapshot must reject its old cursor.');
    } catch (ApiV1Exception $error) {
        expect($error->errorCode)->toBe('sync.snapshot_changed');
    }
    $fresh = $feed->page('university-lab', 'edge_main', 100, null);
    expect(array_column($fresh['items'], 'rule_uuid'))->toBe([$this->definitions[0]['rule_uuid'], $this->definitions[2]['rule_uuid']]);
});
