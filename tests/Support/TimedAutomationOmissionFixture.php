<?php

namespace Tests\Support;

use App\Repositories\Core\LocalCommandRegistrationRepository;
use App\Support\SyncV1\AutomationRegistration;
use App\Support\SyncV2\SyncBatch;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

final class TimedAutomationOmissionFixture
{
    public static function seed(ConnectionInterface $db, int $index = 0, bool $unique = false): array
    {
        $body = json_decode(file_get_contents(base_path('docs/sync/automation-omission/v2/golden_omissions.json')), true, flags: JSON_THROW_ON_ERROR)['valid'][$index]['omission'];
        $site = $unique ? 'timedomission_'.bin2hex(random_bytes(8)) : 'university-lab';
        $ids = [(string) Str::uuid(), (string) Str::uuid()];
        sort($ids);
        $conflict = in_array($body['reason'], ['duration_conflict', 'activation_conflict'], true);
        $body['rule_uuid'] = $ids[$conflict ? 0 : 1];
        $body['execution_uuid'] = self::executionId($body['rule_uuid'], $body['scheduled_for']);
        $intent = $change = null;
        if ($conflict) {
            $body['witness']['rule_uuid'] = $ids[1];
            $body['witness']['execution_uuid'] = self::executionId($ids[1], $body['scheduled_for']);
            self::seedRule($db, $ids[1]);
        } else {
            $intent = AutomationRegistrationFixture::intent();
            $intent['actor']['rule_uuid'] = $ids[0];
            $intent['actor']['execution_uuid'] = self::executionId($ids[0], $body['scheduled_for']);
            $intent['actor']['scheduled_for'] = $body['scheduled_for'];
            $intent['actor']['rule_version'] = 1;
            $intent['command_uuid'] = AutomationRegistration::commandId($intent['actor']['execution_uuid']);
            $intent['actuator_key'] = $body['actuator_key'];
            $intent['admitted_at'] = '2026-11-05T12:00:00.000001Z';
            if ($body['reason'] === 'redundant_duration') {
                $intent = AutomationRegistrationFixture::timedIntent($intent, $body['duration_seconds'] * 1000);
            } else {
                $intent['target_state'] = 0;
            }
            $change = AutomationRegistrationFixture::seed($db, $intent, $site);
            app(LocalCommandRegistrationRepository::class)->register($site, 'edge_main', $intent);
            $body['winner_execution_uuid'] = $intent['actor']['execution_uuid'];
            $body['winner_command_uuid'] = $intent['command_uuid'];
            $body['authority_change_uuid'] = $intent['authority_change_uuid'];
        }
        self::seedRule($db, $body['rule_uuid']);
        $event = json_decode(file_get_contents(base_path('docs/sync/v2/golden_batches.json')), true, flags: JSON_THROW_ON_ERROR)['valid'][0]['batch']['events'][0];
        $event = array_replace($event, [
            'event_uuid' => Uuid::uuid5(Uuid::NAMESPACE_URL, 'hydrobox-sync-v1:'.$site.':edge_main:automation-omission:'.$body['execution_uuid'])->toString(),
            'payload_version' => 2, 'aggregate_key' => $body['execution_uuid'], 'occurred_at' => $body['decided_at'],
            'correlation_uuid' => $body['winner_command_uuid'] ?? null, 'payload' => $body,
        ]);
        $batch = ['payload_version' => 2, 'device_key' => 'edge_main', 'events' => [$event],
            'batch_uuid' => SyncBatch::batchUuidFor('edge_main', [$event['event_uuid']])];

        return compact('site', 'body', 'batch', 'intent', 'change');
    }

    private static function executionId(string $rule, string $due): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'hydrobox:automation-occurrence:v1:'.$rule.':'.$due)->toString();
    }

    private static function seedRule(ConnectionInterface $db, string $rule): void
    {
        $db->table('automation_rules')->insert([
            'rule_uuid' => $rule, 'version' => 3, 'name' => 'Synthetic edited timed calendar',
            'actuator_id' => $db->table('actuators')->where('actuator_key', 'water_pump')->value('actuator_id'),
            'action_key' => 'set_state', 'target_state' => 0, 'is_enabled' => false,
            'deleted_at' => '2026-11-04 12:00:00.000000', 'created_at' => '2026-11-01 12:00:00.000000',
        ]);
    }
}
