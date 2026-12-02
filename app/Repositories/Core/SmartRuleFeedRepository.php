<?php

namespace App\Repositories\Core;

use App\Exceptions\ApiV1Exception;
use App\Support\ApiV1\CursorCodec;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

final class SmartRuleFeedRepository
{
    private const CURSOR_SCOPE = 'sync.smart-rules.v1';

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
        $items = $this->connection()->table('smart_rules as r')
            ->join('sensors as s', 's.sensor_id', '=', 'r.sensor_id')
            ->join('actuators as a', 'a.actuator_id', '=', 'r.actuator_id')
            ->where('r.is_enabled', 1)
            ->whereNull('r.deleted_at')
            ->orderBy('r.rule_uuid')
            ->get([
                'r.rule_uuid', 'r.version', 's.sensor_key', 'r.direction_key',
                'r.threshold_value', 'r.hysteresis', 'r.debounce_seconds',
                'r.cooldown_seconds', 'r.freshness_seconds', 'r.priority',
                'a.actuator_key', 'r.actuator_type', 'r.active_state',
                'r.inactive_state', 'r.is_enabled',
            ])
            ->map(fn (object $row): array => [
                'rule_uuid' => (string) $row->rule_uuid,
                'version' => (int) $row->version,
                'sensor_key' => (string) $row->sensor_key,
                'direction' => (string) $row->direction_key,
                'threshold' => (float) $row->threshold_value,
                'hysteresis' => (float) $row->hysteresis,
                'debounce_seconds' => (int) $row->debounce_seconds,
                'cooldown_seconds' => (int) $row->cooldown_seconds,
                'freshness_seconds' => (int) $row->freshness_seconds,
                'priority' => (int) $row->priority,
                'actuator_key' => (string) $row->actuator_key,
                'actuator_type' => (string) $row->actuator_type,
                'active_state' => (int) $row->active_state,
                'inactive_state' => (int) $row->inactive_state,
                'is_enabled' => (bool) $row->is_enabled,
            ])
            ->all();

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
                'The Smart Rule snapshot changed while it was being paginated. Restart from the first page.',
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
            'The cursor is invalid or belongs to another Smart Rule feed.',
            ['cursor' => ['The cursor is invalid or belongs to another Smart Rule feed.']],
        );
    }
}
