<?php

namespace App\Repositories\Core;

use App\Exceptions\ApiV1Exception;
use App\Support\ApiV1\CursorCodec;
use App\Support\ApiV1\SmartRuleInput;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** Human management of existing Core v7 definitions, never execution. */
final class SmartRuleRepository
{
    private function connection(): ConnectionInterface
    {
        return DB::connection(config('hydrobox.core_connection'));
    }

    private function query(): Builder
    {
        return $this->connection()->table('smart_rules as r')
            ->join('sensors as s', 's.sensor_id', '=', 'r.sensor_id')
            ->join('actuators as a', 'a.actuator_id', '=', 'r.actuator_id')
            ->select('r.*', 's.sensor_key', 'a.actuator_key')->whereNull('r.deleted_at');
    }

    private function map(object $row): array
    {
        return [
            'rule_uuid' => $row->rule_uuid, 'version' => (int) $row->version,
            'name' => $row->name, 'sensor_key' => $row->sensor_key,
            'direction' => $row->direction_key,
            'threshold' => SmartRuleInput::decimal((string) $row->threshold_value),
            'hysteresis' => SmartRuleInput::decimal((string) $row->hysteresis),
            'debounce_seconds' => (int) $row->debounce_seconds,
            'cooldown_seconds' => (int) $row->cooldown_seconds,
            'freshness_seconds' => (int) $row->freshness_seconds,
            'priority' => (int) $row->priority, 'actuator_key' => $row->actuator_key,
            'actuator_type' => $row->actuator_type, 'active_state' => (int) $row->active_state,
            'inactive_state' => (int) $row->inactive_state, 'is_enabled' => (bool) $row->is_enabled,
            'deleted_at' => null, 'created_at' => CoreValue::utc($row->created_at),
            'updated_at' => CoreValue::utc($row->updated_at),
        ];
    }

    public function find(string $uuid): ?array
    {
        $row = $this->query()->where('r.rule_uuid', $uuid)->first();

        return $row === null ? null : $this->map($row);
    }

    public function page(string $site, int $limit, ?string $cursor): array
    {
        $query = $this->query();
        $decoded = CursorCodec::decode($cursor);
        if ($decoded !== null) {
            $keys = array_keys($decoded);
            sort($keys);
            if ($keys !== ['resource', 'site', 'uuid'] || ($decoded['resource'] ?? null) !== 'human.smart-rules.v1'
                || ($decoded['site'] ?? null) !== $site || ! is_string($decoded['uuid'] ?? null)
                || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $decoded['uuid']) !== 1) {
                throw new ApiV1Exception(422, 'request.validation_failed', 'Validation failed', 'Cursor belongs to another resource or site.');
            }
            $query->where('r.rule_uuid', '>', $decoded['uuid']);
        }
        // UUID keyset uses the existing unique index; no new total or snapshot.
        $rows = $query->orderBy('r.rule_uuid')->limit($limit + 1)->get();
        $visible = $rows->take($limit);
        $hasMore = $rows->count() > $limit;

        return [
            'items' => $visible->map(fn (object $row): array => $this->map($row))->all(),
            'has_more' => $hasMore,
            'next_cursor' => $hasMore ? CursorCodec::encode([
                'resource' => 'human.smart-rules.v1', 'site' => $site, 'uuid' => $visible->last()->rule_uuid,
            ]) : null,
        ];
    }

    private function resolve(array $definition): array
    {
        $values = SmartRuleInput::definition($definition);
        $sensor = $this->connection()->table('sensors')->where('sensor_key', $values['sensor_key'])->where('is_active', 1)->lockForUpdate()->first();
        $actuator = $this->connection()->table('actuators')->where('actuator_key', $values['actuator_key'])->where('is_active', 1)->lockForUpdate()->first();
        if ($sensor === null || $actuator === null || ! in_array($actuator->actuator_type, ['water_pump', 'light', 'fan'], true)) {
            throw new ApiV1Exception(422, 'request.validation_failed', 'Validation failed', 'An active sensor and supported active actuator are required.');
        }

        return [
            'name' => $values['name'], 'sensor_id' => $sensor->sensor_id,
            'direction_key' => $values['direction'], 'threshold_value' => $values['threshold'],
            'hysteresis' => $values['hysteresis'], 'debounce_seconds' => $values['debounce_seconds'],
            'cooldown_seconds' => $values['cooldown_seconds'], 'freshness_seconds' => $values['freshness_seconds'],
            'priority' => $values['priority'], 'actuator_id' => $actuator->actuator_id,
            'actuator_type' => $actuator->actuator_type, 'active_state' => $values['active_state'],
            'inactive_state' => $values['inactive_state'],
        ];
    }

    public function create(array $payload): array
    {
        $connection = $this->connection();
        try {
            return $connection->transaction(function () use ($connection, $payload): array {
                if ($connection->table('smart_rules')->where('rule_uuid', $payload['rule_uuid'])->exists()) {
                    throw $this->uuidConflict();
                }
                $connection->table('smart_rules')->insert([
                    ...$this->resolve($payload), 'rule_uuid' => $payload['rule_uuid'], 'version' => 1,
                    'created_by_user_id' => null, 'is_enabled' => false, 'deleted_at' => null,
                    'created_at' => now('UTC')->format('Y-m-d H:i:s.u'), 'updated_at' => null,
                ]);

                return $this->find($payload['rule_uuid']);
            });
        } catch (QueryException $exception) {
            // Only a real UUID collision is a semantic conflict, not any DB error.
            if ($connection->table('smart_rules')->where('rule_uuid', $payload['rule_uuid'])->lockForUpdate()->exists()) {
                throw $this->uuidConflict();
            }
            throw $exception;
        }
    }

    public function mutate(string $uuid, int $expectedVersion, ?array $patch): ?array
    {
        $connection = $this->connection();

        return $connection->transaction(function () use ($connection, $uuid, $expectedVersion, $patch): ?array {
            $row = $connection->table('smart_rules')->where('rule_uuid', $uuid)->whereNull('deleted_at')->lockForUpdate()->first();
            if ($row === null) {
                return null;
            }
            if ((int) $row->version !== $expectedVersion) {
                throw new ApiV1Exception(412, 'resource.version_conflict', 'Resource version conflict', 'If-Match does not match the current Smart Rule version.');
            }
            if ((bool) $row->is_enabled) {
                throw new ApiV1Exception(409, 'smart_rule.active_mutation_blocked', 'Active rule', 'Only paused definitions can be edited or deleted.');
            }
            if ($expectedVersion >= 4294967295) {
                throw new ApiV1Exception(409, 'resource.version_exhausted', 'Version exhausted', 'The definition version cannot be incremented.');
            }
            $updates = $patch === null ? ['deleted_at' => now('UTC')->format('Y-m-d H:i:s.u'), 'is_enabled' => false]
                : $this->resolve(array_replace($this->find($uuid), $patch));
            $connection->table('smart_rules')->where('smart_rule_id', $row->smart_rule_id)->update([
                ...$updates, 'version' => $expectedVersion + 1, 'updated_at' => now('UTC')->format('Y-m-d H:i:s.u'),
            ]);

            return $patch === null ? [] : $this->find($uuid);
        });
    }

    private function uuidConflict(): ApiV1Exception
    {
        return new ApiV1Exception(409, 'request.idempotency_conflict', 'UUID conflict', 'The rule_uuid already exists, including logically deleted definitions.');
    }
}
