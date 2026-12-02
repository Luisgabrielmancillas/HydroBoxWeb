<?php

namespace App\Repositories\Core;

use App\Exceptions\ApiV1Exception;
use App\Support\ApiV1\CursorCodec;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

final class AutomationFeedRepository
{
    private const CURSOR_SCOPE = 'sync.automations.v1';

    private function connection(): ConnectionInterface
    {
        return DB::connection(config('hydrobox.core_connection'));
    }

    public function page(
        string $siteKey,
        string $deviceKey,
        int $limit,
        ?string $cursor,
    ): array {
        $connection = $this->connection();
        // One statement covers weekdays and rule fields in the same DB snapshot.
        $rows = $connection->table('automation_rules as r')
            ->join('actuators as a', 'a.actuator_id', '=', 'r.actuator_id')
            ->leftJoin('nutrients as n', 'n.nutrient_id', '=', 'r.nutrient_id')
            ->join('automation_schedules as s', 's.automation_rule_id', '=', 'r.automation_rule_id')
            ->leftJoin('automation_schedule_weekdays as w', 'w.automation_schedule_id', '=', 's.automation_schedule_id')
            ->where('r.is_enabled', 1)->whereNull('r.deleted_at')
            ->orderBy('r.rule_uuid')->orderBy('w.iso_weekday')
            ->limit(70001)->select([
                'r.rule_uuid', 'r.version', 'r.name', 'r.action_key', 'r.target_state',
                'r.duration_seconds', 'r.amount_ml', 'r.created_at', 'r.updated_at',
                'a.actuator_key', 'n.nutrient_key', 's.schedule_type', 's.once_at_utc',
                's.time_of_day', 's.timezone_name', 's.misfire_grace_seconds', 'w.iso_weekday',
            ])->cursor();
        $definitions = [];
        $rowCount = 0;
        foreach ($rows as $row) {
            if (++$rowCount > 70000) {
                throw new ApiV1Exception(503, 'sync.snapshot_too_large', 'Snapshot too large', 'The Automation snapshot exceeds the supported limit.');
            }
            $uuid = (string) $row->rule_uuid;
            if (! isset($definitions[$uuid])) {
                if (count($definitions) >= 10000) {
                    throw new ApiV1Exception(503, 'sync.snapshot_too_large', 'Snapshot too large', 'The Automation snapshot exceeds the supported limit.');
                }
                $action = ['actuator_key' => (string) $row->actuator_key, 'action_key' => (string) $row->action_key];
                $action += match ($row->action_key) {
                    'set_state' => ['target_state' => (int) $row->target_state],
                    'run_for' => ['duration_seconds' => (int) $row->duration_seconds],
                    'nutrient_dose' => ['nutrient_key' => (string) $row->nutrient_key, 'amount_ml' => (float) $row->amount_ml],
                };
                $schedule = ['schedule_type' => (string) $row->schedule_type, 'misfire_grace_seconds' => (int) $row->misfire_grace_seconds];
                if ($row->schedule_type === 'once') {
                    $schedule['once_at'] = CoreValue::utc($row->once_at_utc);
                } else {
                    $schedule += ['time_of_day' => substr((string) $row->time_of_day, 0, 8), 'timezone_name' => (string) $row->timezone_name];
                    if ($row->schedule_type === 'weekdays') {
                        $schedule['iso_weekdays'] = [];
                    }
                }
                $definitions[$uuid] = [
                    'rule_uuid' => $uuid, 'version' => (int) $row->version, 'name' => (string) $row->name,
                    'action' => $action, 'schedule' => $schedule, 'is_enabled' => true,
                    'updated_at' => CoreValue::utc($row->updated_at ?? $row->created_at),
                ];
            }
            if ($row->schedule_type === 'weekdays' && $row->iso_weekday !== null) {
                $definitions[$uuid]['schedule']['iso_weekdays'][] = (int) $row->iso_weekday;
            }
        }
        $items = array_values($definitions);

        $revision = hash(
            'sha256',
            json_encode($items, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION),
        );
        $position = $this->decodeCursor($cursor, $siteKey, $deviceKey, $revision);
        if ($position !== null) {
            $items = array_values(array_filter(
                $items,
                fn (array $item): bool => strcmp($item['rule_uuid'], $position) > 0,
            ));
        }
        $hasMore = count($items) > $limit;
        $visible = array_slice($items, 0, $limit);
        $last = $visible === [] ? null : $visible[array_key_last($visible)]['rule_uuid'];

        return [
            'items' => $visible,
            'has_more' => $hasMore,
            'next_cursor' => ! $hasMore || $last === null
                ? null
                : CursorCodec::encode([
                    'v' => 1,
                    'scope' => self::CURSOR_SCOPE,
                    'site_key' => $siteKey,
                    'device_key' => $deviceKey,
                    'revision' => $revision,
                    'uuid' => $last,
                ]),
            'revision' => $revision,
        ];
    }

    private function decodeCursor(
        ?string $cursor,
        string $siteKey,
        string $deviceKey,
        string $revision,
    ): ?string {
        $decoded = CursorCodec::decode($cursor);
        if ($decoded === null) {
            return null;
        }
        $actual = array_keys($decoded);
        sort($actual);
        if ($actual !== ['device_key', 'revision', 'scope', 'site_key', 'uuid', 'v']
            || ($decoded['v'] ?? null) !== 1
            || ($decoded['scope'] ?? null) !== self::CURSOR_SCOPE
            || ! is_string($decoded['site_key'] ?? null)
            || ! hash_equals($siteKey, $decoded['site_key'])
            || ! is_string($decoded['device_key'] ?? null)
            || ! hash_equals($deviceKey, $decoded['device_key'])
            || ! is_string($decoded['uuid'] ?? null)
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $decoded['uuid']) !== 1
            || ! is_string($decoded['revision'] ?? null)) {
            throw $this->invalidCursor();
        }
        if (! hash_equals($revision, $decoded['revision'])) {
            throw new ApiV1Exception(
                409,
                'sync.snapshot_changed',
                'Snapshot changed',
                'The Automation snapshot changed while it was being paginated. Restart from the first page.',
            );
        }

        return $decoded['uuid'];
    }

    private function invalidCursor(): ApiV1Exception
    {
        return new ApiV1Exception(
            422,
            'request.validation_failed',
            'Validation failed',
            'The cursor is invalid or belongs to another Automation feed.',
            ['cursor' => ['The cursor is invalid or belongs to another Automation feed.']],
        );
    }
}
