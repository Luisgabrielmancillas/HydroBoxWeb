<?php

namespace Tests\Support;

use App\Repositories\Core\LocalCommandRegistrationRepository;
use App\Support\SyncV1\AutomationRegistration;
use App\Support\SyncV2\SyncBatch;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

final class AutomationOmissionFixture
{
    public static function cases(): array
    {
        return json_decode(file_get_contents(base_path('docs/sync/automation-omission/v1/golden_omissions.json')), true, flags: JSON_THROW_ON_ERROR)['valid'];
    }

    public static function seed(ConnectionInterface $db, int $index = 0, bool $unique = false): array
    {
        $case = self::cases()[$index];
        $site = $unique ? 'omission_'.bin2hex(random_bytes(8)) : 'university-lab';
        if ($unique) {
            $ids = [(string) Str::uuid(), (string) Str::uuid()];
            sort($ids);
            $winnerFirst = strcmp($case['winner_registration']['actor']['rule_uuid'], $case['omission']['rule_uuid']) < 0;
            $case['winner_registration']['actor']['rule_uuid'] = $ids[$winnerFirst ? 0 : 1];
            $case['omission']['rule_uuid'] = $ids[$winnerFirst ? 1 : 0];
            foreach (['omission', 'winner_registration'] as $key) {
                $actor = $key === 'omission' ? $case[$key] : $case[$key]['actor'];
                $execution = Uuid::uuid5(Uuid::NAMESPACE_URL, 'hydrobox:automation-occurrence:v1:'.$actor['rule_uuid'].':'.$actor['scheduled_for'])->toString();
                if ($key === 'omission') {
                    $case[$key]['execution_uuid'] = $execution;
                } else {
                    $case[$key]['actor']['execution_uuid'] = $execution;
                    $case[$key]['command_uuid'] = AutomationRegistration::commandId($execution);
                }
            }
            $authority = (string) Str::uuid();
            $case['winner_registration']['authority_change_uuid'] = $authority;
            $case['omission']['authority_change_uuid'] = $authority;
            $case['omission']['winner_execution_uuid'] = $case['winner_registration']['actor']['execution_uuid'];
            $case['omission']['winner_command_uuid'] = $case['winner_registration']['command_uuid'];
        }
        $intent = $case['winner_registration'];
        $change = AutomationRegistrationFixture::seed($db, $intent, $site);
        $db->table('automation_rules')->insert([
            'rule_uuid' => $case['omission']['rule_uuid'], 'version' => 3,
            'name' => 'Synthetic edited losing calendar',
            'actuator_id' => $db->table('actuators')->where('actuator_key', 'water_pump')->value('actuator_id'),
            'action_key' => 'set_state', 'target_state' => 0, 'is_enabled' => false,
            'deleted_at' => '2026-11-04 12:00:00.000000', 'created_at' => '2026-11-01 12:00:00.000000',
        ]);
        app(LocalCommandRegistrationRepository::class)->register($site, 'edge_main', $intent);
        $batches = json_decode(file_get_contents(base_path('docs/sync/v2/golden_batches.json')), true, flags: JSON_THROW_ON_ERROR)['valid'];

        $batch = $batches[$index]['batch'];
        if ($unique) {
            $body = $case['omission'];
            $batch['events'][0] = array_replace($batch['events'][0], [
                'event_uuid' => Uuid::uuid5(Uuid::NAMESPACE_URL, 'hydrobox-sync-v1:'.$site.':edge_main:automation-omission:'.$body['execution_uuid'])->toString(),
                'aggregate_key' => $body['execution_uuid'], 'correlation_uuid' => $body['winner_command_uuid'], 'payload' => $body,
            ]);
            $batch['batch_uuid'] = SyncBatch::batchUuidFor('edge_main', [$batch['events'][0]['event_uuid']]);
        }

        return ['batch' => $batch, 'change' => $change, 'intent' => $intent, 'site' => $site];
    }
}
