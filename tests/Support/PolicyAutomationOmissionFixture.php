<?php

namespace Tests\Support;

use App\Repositories\Core\ControlAuthorityRepository;
use App\Repositories\Core\LocalCommandRegistrationRepository;
use App\Support\SyncV2\SyncBatch;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

final class PolicyAutomationOmissionFixture
{
    public static function seed(ConnectionInterface $db, int $index = 0, bool $unique = false): array
    {
        $body = json_decode(file_get_contents(base_path('docs/sync/automation-policy/v1/golden_omissions.json')), true, flags: JSON_THROW_ON_ERROR)['valid'][$index]['omission'];
        $site = $unique ? 'policy_'.bin2hex(random_bytes(8)) : 'university-lab';
        if ($unique) {
            $body['rule_uuid'] = (string) Str::uuid();
            $body['execution_uuid'] = Uuid::uuid5(Uuid::NAMESPACE_URL,
                'hydrobox:automation-occurrence:v1:'.$body['rule_uuid'].':'.$body['scheduled_for'])->toString();
        }
        if ($db->getDriverName() === 'sqlite') {
            foreach (['fan', 'water_pump', 'led_lamp', 'flora_grow_pump', 'flora_bloom_pump', 'flora_micro_pump'] as $key) {
                if (! $db->table('actuators')->where('actuator_key', $key)->exists()) {
                    $db->table('actuators')->insert(['actuator_key' => $key]);
                }
            }
            foreach (['grow', 'bloom', 'micro'] as $name) {
                if (! $db->table('nutrients')->where('nutrient_key', 'flora_'.$name)->exists()) {
                    $db->table('nutrients')->insert(['nutrient_key' => 'flora_'.$name,
                        'dosing_actuator_id' => $db->table('actuators')->where('actuator_key', 'flora_'.$name.'_pump')->value('actuator_id')]);
                }
            }
        }
        // Deliberately edited/deleted current definition differs from the fact.
        $db->table('automation_rules')->insert(['rule_uuid' => $body['rule_uuid'], 'version' => 3,
            'name' => 'Synthetic edited policy calendar', 'is_enabled' => false,
            'actuator_id' => $db->table('actuators')->where('actuator_key', 'water_pump')->value('actuator_id'),
            'action_key' => 'set_state', 'target_state' => 0,
            'created_at' => '2026-11-01 12:00:00.000000', 'deleted_at' => '2026-11-05 12:00:00.000000']);
        $initial = $local = $observed = null;
        if (in_array($body['reason'], ['local_priority', 'authority_changed'], true)) {
            $initial = ['schema' => 'hydrobox.control-authority-change.v1', 'site_key' => $site,
                'device_key' => 'edge_main', 'actuator_key' => $body['action']['actuator_key'],
                'change_uuid' => (string) Str::uuid(), 'previous_change_uuid' => null,
                'mode' => 'automatic', 'reason' => 'initialized', 'command_uuid' => null,
                'occurred_at' => '2026-11-06T11:00:00.000Z', 'hold_ms' => 0];
            $repo = app(ControlAuthorityRepository::class);
            $repo->register($initial);
            $intent = json_decode(file_get_contents(base_path('docs/sync/local-command/v1/golden_registrations.json')), true, flags: JSON_THROW_ON_ERROR)['valid'][0]['registration'];
            $intent['command_uuid'] = (string) Str::uuid();
            $intent['actuator_key'] = $initial['actuator_key'];
            $intent['admitted_at'] = $body['reason'] === 'local_priority' ? '2026-11-06T12:09:00.000Z' : '2026-11-06T12:04:00.000Z';
            app(LocalCommandRegistrationRepository::class)->register($site, 'edge_main', $intent);
            $local = [...$initial, 'change_uuid' => (string) Str::uuid(), 'previous_change_uuid' => $initial['change_uuid'],
                'mode' => 'local', 'reason' => 'local_command', 'command_uuid' => $intent['command_uuid'],
                'occurred_at' => $intent['admitted_at'], 'hold_ms' => 300_000];
            $repo->register($local);
            if ($body['reason'] === 'local_priority') {
                $body['proof']['change_uuid'] = $local['change_uuid'];
            } else {
                $observed = [...$initial, 'change_uuid' => (string) Str::uuid(), 'previous_change_uuid' => $local['change_uuid'],
                    'reason' => 'local_period_elapsed', 'occurred_at' => '2026-11-06T12:09:00.000Z'];
                $repo->register($observed);
                $body['proof']['requested_change_uuid'] = $initial['change_uuid'];
                $body['proof']['observed_change_uuid'] = $observed['change_uuid'];
            }
        }
        $batch = self::batch($site, $body);

        return compact('site', 'body', 'batch', 'initial', 'local', 'observed');
    }

    public static function batch(string $site, array $body, int $sequence = 1): array
    {
        $event = ['event_uuid' => Uuid::uuid5(Uuid::NAMESPACE_URL,
            'hydrobox-sync-v1:'.$site.':edge_main:automation-omission:'.$body['execution_uuid'])->toString(),
            'event_type' => 'automation.occurrence_omitted', 'payload_version' => 2, 'source_key' => 'edge_main',
            'source_sequence' => $sequence, 'occurred_at' => $body['decided_at'], 'aggregate_type' => 'automation_execution',
            'aggregate_key' => $body['execution_uuid'], 'correlation_uuid' => null, 'causation_uuid' => null, 'payload' => $body];

        return ['payload_version' => 2, 'device_key' => 'edge_main', 'events' => [$event],
            'batch_uuid' => SyncBatch::batchUuidFor('edge_main', [$event['event_uuid']])];
    }
}
