<?php

namespace App\Repositories\Core;

use App\Exceptions\ApiV1Exception;
use App\Support\ApiV1\CursorCodec;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class AutomationRepository
{
    private function connection(): ConnectionInterface
    {
        return DB::connection(config('hydrobox.core_connection'));
    }

    public function page(int $limit, ?string $cursor): array
    {
        return $this->cursorPage(
            $this->ruleQuery()->whereNull('r.deleted_at'),
            $limit,
            $cursor,
            'r.created_at',
            'r.rule_uuid',
            fn (object $row): array => $this->mapRule($row),
        );
    }

    public function executionPage(int $limit, ?string $cursor, ?string $ruleUuid = null, bool $history = false): array
    {
        // Keep the default lean projection byte-shape compatible. Only an
        // explicit history projection reads the existing occurrence snapshot.
        if ($ruleUuid !== null && ! $this->connection()->table('automation_rules')->where('rule_uuid', $ruleUuid)->exists()) {
            throw new ApiV1Exception(404, 'resource.not_found', 'Resource not found', 'The requested automation was not found.');
        }
        $query = $this->connection()->table('automation_executions as e')
            ->join('automation_rules as r', 'r.automation_rule_id', '=', 'e.automation_rule_id')
            ->leftJoin('actuator_commands as ac', 'ac.actuator_command_id', '=', 'e.actuator_command_id')
            ->select([
                'e.execution_uuid', 'r.rule_uuid', 'e.scheduled_for',
                'e.status_key', 'ac.command_uuid', 'e.error_message',
            ]);
        if ($ruleUuid !== null) {
            $query->where('r.rule_uuid', $ruleUuid);
        }
        if ($history) {
            // Action and targets belong to e, NOT the mutable rule r. Catalog
            // joins recover stable logical keys only, never present-day names.
            $query->join('actuators as ea', 'ea.actuator_id', '=', 'e.actuator_id')
                ->leftJoin('nutrients as en', 'en.nutrient_id', '=', 'e.nutrient_id')
                ->addSelect('ea.actuator_key', 'en.nutrient_key', 'e.action_key',
                    'e.target_state', 'e.duration_seconds', 'e.amount_ml');
        }
        $scope = $ruleUuid !== null || $history ? [
            'resource' => 'automation-executions', 'site' => (string) config('hydrobox.core_site_key'),
            'rule' => $ruleUuid, 'projection' => $history ? 'history' : null,
        ] : null;

        return $this->cursorPage(
            $query, $limit, $cursor, 'e.scheduled_for', 'e.execution_uuid',
            fn (object $row): array => [
                'execution_uuid' => $row->execution_uuid,
                'rule_uuid' => $row->rule_uuid,
                'scheduled_for' => CoreValue::utc($row->scheduled_for),
                'status_key' => $row->status_key,
                'command_uuid' => $row->command_uuid,
                'error_message' => $row->error_message,
            ] + ($history ? ['action' => $this->executionAction($row)] : []),
            $scope,
        );
    }

    private function executionAction(object $row): array
    {
        $action = ['actuator_key' => $row->actuator_key, 'action_key' => $row->action_key];
        return $action + match ($row->action_key) {
            'set_state' => ['target_state' => (int) $row->target_state],
            'run_for' => ['duration_seconds' => (int) $row->duration_seconds],
            'nutrient_dose' => ['nutrient_key' => $row->nutrient_key, 'amount_ml' => (float) $row->amount_ml],
        };
    }

    public function find(string $uuid, bool $includeDeleted = false): ?array
    {
        $query = $this->ruleQuery()->where('r.rule_uuid', $uuid);
        if (! $includeDeleted) {
            $query->whereNull('r.deleted_at');
        }
        $row = $query->first();

        return $row === null ? null : $this->mapRule($row);
    }

    public function create(array $payload): array
    {
        $existing = $this->find($payload['rule_uuid'], true);
        if ($existing !== null) {
            if ($this->canonicalDefinition($existing) !== $this->canonicalPayload($payload)) {
                throw $this->conflict('The rule_uuid already exists with a different intent.');
            }

            return $existing;
        }

        $connection = $this->connection();
        [$action, $schedule, $weekdays] = $this->resolveDefinition($payload['action'], $payload['schedule']);
        $now = now('UTC')->format('Y-m-d H:i:s.u');

        try {
            $connection->transaction(function () use ($connection, $payload, $action, $schedule, $weekdays, $now): void {
                $ruleId = $connection->table('automation_rules')->insertGetId([
                    'rule_uuid' => $payload['rule_uuid'],
                    'version' => 1,
                    'name' => trim($payload['name']),
                    ...$action,
                    'created_by_user_id' => null,
                    'is_enabled' => false,
                    'deleted_at' => null,
                    'created_at' => $now,
                    'updated_at' => null,
                ]);
                $scheduleId = $connection->table('automation_schedules')->insertGetId([
                    'automation_rule_id' => $ruleId,
                    ...$schedule,
                    'next_run_at' => null,
                    'created_at' => $now,
                    'updated_at' => null,
                ]);
                $this->replaceWeekdays($connection, $scheduleId, $weekdays);
            }, 3);
        } catch (QueryException $exception) {
            $existing = $this->find($payload['rule_uuid'], true);
            if ($existing !== null) {
                if ($this->canonicalDefinition($existing) !== $this->canonicalPayload($payload)) {
                    throw $this->conflict('The rule_uuid already exists with a different intent.');
                }

                return $existing;
            }
            throw $exception;
        }

        return $this->find($payload['rule_uuid']);
    }

    public function update(string $uuid, int $expectedVersion, array $patch): ?array
    {
        $connection = $this->connection();

        return $connection->transaction(function () use ($connection, $uuid, $expectedVersion, $patch): ?array {
            $currentRow = $connection->table('automation_rules')->where('rule_uuid', $uuid)->whereNull('deleted_at')->lockForUpdate()->first();
            if ($currentRow === null) {
                return null;
            }
            if ((int) $currentRow->version !== $expectedVersion) {
                throw $this->versionConflict();
            }

            $current = $this->find($uuid);
            $actionInput = $patch['action'] ?? $current['action'];
            $scheduleInput = $patch['schedule'] ?? $current['schedule'];
            [$action, $schedule, $weekdays] = $this->resolveDefinition($actionInput, $scheduleInput);
            $now = now('UTC')->format('Y-m-d H:i:s.u');
            $updates = [
                'version' => $expectedVersion + 1,
                'name' => array_key_exists('name', $patch) ? trim($patch['name']) : $current['name'],
                ...$action,
                'is_enabled' => array_key_exists('is_enabled', $patch) ? (bool) $patch['is_enabled'] : $current['is_enabled'],
                'updated_at' => $now,
            ];
            $affected = $connection->table('automation_rules')
                ->where('automation_rule_id', $currentRow->automation_rule_id)
                ->where('version', $expectedVersion)
                ->update($updates);
            if ($affected !== 1) {
                throw $this->versionConflict();
            }

            $scheduleRow = $connection->table('automation_schedules')->where('automation_rule_id', $currentRow->automation_rule_id)->first();
            $connection->table('automation_schedules')->where('automation_schedule_id', $scheduleRow->automation_schedule_id)->update([
                ...$schedule,
                'next_run_at' => null,
                'updated_at' => $now,
            ]);
            $this->replaceWeekdays($connection, $scheduleRow->automation_schedule_id, $weekdays);

            return $this->find($uuid);
        }, 3);
    }

    public function delete(string $uuid, int $expectedVersion): bool
    {
        $connection = $this->connection();

        return $connection->transaction(function () use ($connection, $uuid, $expectedVersion): bool {
            $rule = $connection->table('automation_rules')->where('rule_uuid', $uuid)->whereNull('deleted_at')->lockForUpdate()->first();
            if ($rule === null) {
                return false;
            }
            if ((int) $rule->version !== $expectedVersion) {
                throw $this->versionConflict();
            }
            $now = now('UTC')->format('Y-m-d H:i:s.u');
            $connection->table('automation_schedules')->where('automation_rule_id', $rule->automation_rule_id)->update([
                'next_run_at' => null,
                'updated_at' => $now,
            ]);
            $affected = $connection->table('automation_rules')
                ->where('automation_rule_id', $rule->automation_rule_id)
                ->where('version', $expectedVersion)
                ->update([
                    'version' => $expectedVersion + 1,
                    'is_enabled' => false,
                    'deleted_at' => $now,
                    'updated_at' => $now,
                ]);
            if ($affected !== 1) {
                throw $this->versionConflict();
            }

            return true;
        }, 3);
    }

    private function ruleQuery()
    {
        return $this->connection()->table('automation_rules as r')
            ->join('actuators as a', 'a.actuator_id', '=', 'r.actuator_id')
            ->leftJoin('nutrients as n', 'n.nutrient_id', '=', 'r.nutrient_id')
            ->join('automation_schedules as s', 's.automation_rule_id', '=', 'r.automation_rule_id')
            ->select([
                'r.automation_rule_id', 'r.rule_uuid', 'r.version', 'r.name',
                'a.actuator_key', 'n.nutrient_key', 'r.action_key',
                'r.target_state', 'r.duration_seconds', 'r.amount_ml',
                'r.is_enabled', 'r.deleted_at', 'r.created_at', 'r.updated_at',
                's.automation_schedule_id', 's.schedule_type', 's.once_at_utc',
                's.time_of_day', 's.timezone_name', 's.next_run_at',
                's.misfire_grace_seconds',
            ]);
    }

    private function mapRule(object $row): array
    {
        $action = ['actuator_key' => $row->actuator_key, 'action_key' => $row->action_key];
        if ($row->action_key === 'set_state') {
            $action['target_state'] = (int) $row->target_state;
        } elseif ($row->action_key === 'run_for') {
            $action['duration_seconds'] = (int) $row->duration_seconds;
        } else {
            $action['nutrient_key'] = $row->nutrient_key;
            $action['amount_ml'] = (float) $row->amount_ml;
        }

        $schedule = [
            'schedule_type' => $row->schedule_type,
            'misfire_grace_seconds' => (int) $row->misfire_grace_seconds,
        ];
        if ($row->schedule_type === 'once') {
            $schedule['once_at'] = CoreValue::utc($row->once_at_utc);
        } else {
            $schedule['time_of_day'] = substr((string) $row->time_of_day, 0, 8);
            $schedule['timezone_name'] = $row->timezone_name;
            if ($row->schedule_type === 'weekdays') {
                $schedule['iso_weekdays'] = $this->connection()->table('automation_schedule_weekdays')
                    ->where('automation_schedule_id', $row->automation_schedule_id)
                    ->orderBy('iso_weekday')->pluck('iso_weekday')->map(fn ($day): int => (int) $day)->all();
            }
        }

        return [
            'rule_uuid' => $row->rule_uuid,
            'version' => (int) $row->version,
            'name' => $row->name,
            'action' => $action,
            'schedule' => $schedule,
            'is_enabled' => (bool) $row->is_enabled,
            'deleted_at' => CoreValue::utc($row->deleted_at),
            'next_run_at' => CoreValue::utc($row->next_run_at),
            'updated_at' => CoreValue::utc($row->updated_at ?? $row->created_at),
        ];
    }

    private function resolveDefinition(array $action, array $schedule): array
    {
        $connection = $this->connection();
        $actuator = $connection->table('actuators')->where('actuator_key', $action['actuator_key'] ?? null)->where('is_active', true)->first();
        if ($actuator === null) {
            throw $this->validation('action.actuator_key', 'The selected actuator_key is invalid.');
        }

        $resolvedAction = [
            'actuator_id' => $actuator->actuator_id,
            'nutrient_id' => null,
            'action_key' => $action['action_key'] ?? '',
            'target_state' => null,
            'duration_seconds' => null,
            'amount_ml' => null,
        ];
        if (($action['action_key'] ?? null) === 'set_state'
            && array_key_exists('target_state', $action)
            && ! array_key_exists('duration_seconds', $action)
            && ! array_key_exists('nutrient_key', $action)
            && ! array_key_exists('amount_ml', $action)) {
            $resolvedAction['target_state'] = (int) $action['target_state'];
        } elseif (($action['action_key'] ?? null) === 'run_for'
            && isset($action['duration_seconds'])
            && (int) $action['duration_seconds'] > 0
            && ! array_key_exists('target_state', $action)
            && ! array_key_exists('nutrient_key', $action)
            && ! array_key_exists('amount_ml', $action)) {
            $resolvedAction['duration_seconds'] = (int) $action['duration_seconds'];
        } elseif (($action['action_key'] ?? null) === 'nutrient_dose'
            && isset($action['nutrient_key'], $action['amount_ml'])
            && (float) $action['amount_ml'] > 0
            && ! array_key_exists('target_state', $action)
            && ! array_key_exists('duration_seconds', $action)) {
            $nutrient = $connection->table('nutrients')->where('nutrient_key', $action['nutrient_key'])->where('dosing_actuator_id', $actuator->actuator_id)->where('is_active', true)->first();
            if ($nutrient === null) {
                throw $this->validation('action.nutrient_key', 'The nutrient does not belong to the selected actuator.');
            }
            $resolvedAction['nutrient_id'] = $nutrient->nutrient_id;
            $resolvedAction['amount_ml'] = $action['amount_ml'];
        } else {
            throw $this->validation('action', 'The action payload is invalid for action_key.');
        }

        $type = $schedule['schedule_type'] ?? '';
        $resolvedSchedule = [
            'schedule_type' => $type,
            'once_at_utc' => null,
            'time_of_day' => null,
            'timezone_name' => null,
            'misfire_grace_seconds' => (int) ($schedule['misfire_grace_seconds'] ?? 0),
        ];
        $weekdays = [];
        if ($resolvedSchedule['misfire_grace_seconds'] < 1 || $resolvedSchedule['misfire_grace_seconds'] > 3600) {
            throw $this->validation('schedule.misfire_grace_seconds', 'misfire_grace_seconds must be between 1 and 3600.');
        }
        if ($type === 'once'
            && isset($schedule['once_at'])
            && ! array_key_exists('time_of_day', $schedule)
            && ! array_key_exists('timezone_name', $schedule)
            && ! array_key_exists('iso_weekdays', $schedule)) {
            $resolvedSchedule['once_at_utc'] = CarbonImmutable::parse($schedule['once_at'])->utc()->format('Y-m-d H:i:s.u');
        } elseif (in_array($type, ['daily', 'weekdays'], true)
            && isset($schedule['time_of_day'], $schedule['timezone_name'])
            && ! array_key_exists('once_at', $schedule)
            && ($type === 'weekdays' || ! array_key_exists('iso_weekdays', $schedule))) {
            try {
                new \DateTimeZone($schedule['timezone_name']);
            } catch (\Exception) {
                throw $this->validation('schedule.timezone_name', 'timezone_name must be a valid IANA timezone.');
            }
            $resolvedSchedule['time_of_day'] = $schedule['time_of_day'];
            $resolvedSchedule['timezone_name'] = $schedule['timezone_name'];
            if ($type === 'weekdays') {
                $weekdays = array_values(array_unique(array_map('intval', $schedule['iso_weekdays'] ?? [])));
                sort($weekdays);
                if ($weekdays === [] || min($weekdays) < 1 || max($weekdays) > 7) {
                    throw $this->validation('schedule.iso_weekdays', 'iso_weekdays must contain unique ISO days 1 through 7.');
                }
            }
        } else {
            throw $this->validation('schedule', 'The schedule payload is invalid for schedule_type.');
        }

        return [$resolvedAction, $resolvedSchedule, $weekdays];
    }

    private function replaceWeekdays(ConnectionInterface $connection, int $scheduleId, array $weekdays): void
    {
        $connection->table('automation_schedule_weekdays')->where('automation_schedule_id', $scheduleId)->delete();
        if ($weekdays !== []) {
            $connection->table('automation_schedule_weekdays')->insert(array_map(
                fn (int $day): array => ['automation_schedule_id' => $scheduleId, 'iso_weekday' => $day],
                $weekdays,
            ));
        }
    }

    private function cursorPage($query, int $limit, ?string $cursor, string $timeColumn, string $uuidColumn, callable $mapper, ?array $scope = null): array
    {
        $decoded = CursorCodec::decode($cursor);
        if ($decoded !== null && (! isset($decoded['at'], $decoded['uuid']) || ($decoded['scope'] ?? null) !== $scope)) {
            throw $this->validation('cursor', 'The cursor is invalid or no longer usable.');
        }
        if ($decoded !== null) {
            $query->where(function ($query) use ($decoded, $timeColumn, $uuidColumn): void {
                $query->where($timeColumn, '<', $decoded['at'])->orWhere(function ($query) use ($decoded, $timeColumn, $uuidColumn): void {
                    $query->where($timeColumn, '=', $decoded['at'])->where($uuidColumn, '<', $decoded['uuid']);
                });
            });
        }
        $rows = $query->orderByDesc($timeColumn)->orderByDesc($uuidColumn)->limit($limit + 1)->get();
        $hasMore = $rows->count() > $limit;
        $visible = $rows->take($limit);
        $last = $visible->last();
        $timeField = str($timeColumn)->after('.')->toString();
        $uuidField = str($uuidColumn)->after('.')->toString();

        return [
            'items' => $visible->map($mapper)->all(),
            'has_more' => $hasMore,
            'next_cursor' => $hasMore && $last !== null ? CursorCodec::encode(
                ['at' => (string) $last->{$timeField}, 'uuid' => (string) $last->{$uuidField}]
                + ($scope !== null ? ['scope' => $scope] : []),
            ) : null,
        ];
    }

    private function canonicalDefinition(array $rule): array
    {
        return ['rule_uuid' => $rule['rule_uuid'], 'name' => $rule['name'], 'action' => $rule['action'], 'schedule' => $rule['schedule']];
    }

    private function canonicalPayload(array $payload): array
    {
        $payload['name'] = trim($payload['name']);
        if (isset($payload['schedule']['iso_weekdays'])) {
            sort($payload['schedule']['iso_weekdays']);
        }

        return $payload;
    }

    private function validation(string $field, string $message): ApiV1Exception
    {
        return new ApiV1Exception(422, 'request.validation_failed', 'Validation failed', $message, [$field => [$message]]);
    }

    private function conflict(string $message): ApiV1Exception
    {
        return new ApiV1Exception(409, 'request.idempotency_conflict', 'Idempotency conflict', $message);
    }

    private function versionConflict(): ApiV1Exception
    {
        return new ApiV1Exception(412, 'resource.version_conflict', 'Resource version conflict', 'If-Match does not match the current automation version.');
    }
}
