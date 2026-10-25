<?php

namespace App\Repositories\Core;

use App\Exceptions\ApiV1Exception;
use App\Support\ApiV1\CursorCodec;
use App\Support\MqttV1\MqttEnvelope;
use App\Support\SyncV1\ControlAuthority;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class SyncCommandFeedRepository
{
    private const CURSOR_SCOPE = 'sync.commands.v1';

    private const KINDS = ['command', 'dosing_request'];

    private function connection(): ConnectionInterface
    {
        return DB::connection(config('hydrobox.core_connection'));
    }

    public function page(
        string $siteKey,
        string $deviceKey,
        int $limit,
        ?string $cursor,
        ?CarbonImmutable $now = null,
    ): array {
        $clock = ($now ?? CarbonImmutable::now('UTC'))->utc();
        $position = $this->decodeCursor($cursor, $siteKey, $deviceKey);
        $databaseNow = $clock->format('Y-m-d H:i:s.u');

        $commands = $this->connection()->table('actuator_commands as ac')
            ->join('actuators as a', 'a.actuator_id', '=', 'ac.actuator_id')
            ->where('ac.origin_key', 'central')
            ->whereIn('ac.status_key', ['pending', 'sent'])
            ->where('ac.expires_at', '>', $databaseNow)
            ->select([
                'ac.command_uuid', 'a.actuator_key', 'ac.command_key',
                'ac.target_state', 'ac.duration_ms', 'ac.requested_at',
                'ac.expires_at',
            ]);
        if ($this->connection()->getSchemaBuilder()->hasTable('command_authority_preconditions')) {
            $commands->leftJoin('command_authority_preconditions as p', 'p.actuator_command_id', '=', 'ac.actuator_command_id')
                ->addSelect(['p.change_uuid as authority_change_uuid', 'p.site_key as authority_site_key', 'p.device_key as authority_device_key'])
                ->where(function (Builder $query) use ($siteKey, $deviceKey): void {
                    // Scope BEFORE LIMIT: foreign snapshots are not v1 rows.
                    $query->whereNull('p.actuator_command_id')->orWhere(function (Builder $query) use ($siteKey, $deviceKey): void {
                        $query->where('p.site_key', $siteKey)->where('p.device_key', $deviceKey);
                    });
                });
        }
        $this->after($commands, $position, 'command', 'ac.requested_at', 'ac.command_uuid');

        $dosing = $this->connection()->table('dosing_requests as dr')
            ->join('nutrients as n', 'n.nutrient_id', '=', 'dr.nutrient_id')
            ->join('actuators as a', 'a.actuator_id', '=', 'dr.actuator_id')
            ->where('dr.status_key', 'pending')
            ->where('dr.expires_at', '>', $databaseNow)
            ->select([
                'dr.request_uuid', 'n.nutrient_key', 'a.actuator_key',
                'dr.amount_ml', 'dr.requested_at', 'dr.expires_at',
            ]);
        $this->after($dosing, $position, 'dosing_request', 'dr.requested_at', 'dr.request_uuid');

        $candidates = [];
        foreach ($commands->orderBy('ac.requested_at')->orderBy('ac.command_uuid')->limit($limit + 1)->get() as $row) {
            $intent = [
                'command_uuid' => $row->command_uuid,
                'actuator_key' => $row->actuator_key,
                'command_key' => $row->command_key,
                'target_state' => $row->target_state === null ? null : (int) $row->target_state,
                'duration_ms' => $row->duration_ms === null ? null : (int) $row->duration_ms,
                'requested_at' => CoreValue::utc($row->requested_at),
                'expires_at' => CoreValue::utc($row->expires_at),
            ];
            if (($row->authority_change_uuid ?? null) !== null) {
                $envelope = ControlAuthority::command($intent, $row->authority_site_key, $row->authority_device_key, $row->authority_change_uuid);
                ControlAuthority::validateCommand(ControlAuthority::commandTopic($siteKey, $deviceKey), $envelope, $clock);
            } else {
                $envelope = MqttEnvelope::command($intent, $siteKey, $deviceKey);
                MqttEnvelope::validate(MqttEnvelope::commandTopic($siteKey, $deviceKey), $envelope, $clock);
            }
            $candidates[] = $this->candidate($row->requested_at, 'command', $row->command_uuid, $envelope);
        }
        foreach ($dosing->orderBy('dr.requested_at')->orderBy('dr.request_uuid')->limit($limit + 1)->get() as $row) {
            $envelope = MqttEnvelope::dosing([
                'request_uuid' => $row->request_uuid,
                'nutrient_key' => $row->nutrient_key,
                'actuator_key' => $row->actuator_key,
                'amount_ml' => $row->amount_ml,
                'requested_at' => CoreValue::utc($row->requested_at),
                'expires_at' => CoreValue::utc($row->expires_at),
            ], $siteKey, $deviceKey);
            MqttEnvelope::validate(MqttEnvelope::dosingTopic($siteKey, $deviceKey), $envelope, $clock);
            $candidates[] = $this->candidate($row->requested_at, 'dosing_request', $row->request_uuid, $envelope);
        }

        usort($candidates, function (array $left, array $right): int {
            foreach ([0, 1, 2] as $index) {
                $comparison = strcmp($left['position'][$index], $right['position'][$index]);
                if ($comparison !== 0) {
                    return $comparison;
                }
            }

            return 0;
        });
        $hasMore = count($candidates) > $limit;
        $visible = array_slice($candidates, 0, $limit);
        $last = $visible === [] ? null : $visible[array_key_last($visible)];

        return [
            'items' => array_column($visible, 'envelope'),
            'has_more' => $hasMore,
            'next_cursor' => $last === null
                ? $cursor
                : CursorCodec::encode([
                    'v' => 1,
                    'scope' => self::CURSOR_SCOPE,
                    'site_key' => $siteKey,
                    'device_key' => $deviceKey,
                    'at' => $last['position'][0],
                    'kind' => $last['position'][1],
                    'uuid' => $last['position'][2],
                ]),
        ];
    }

    private function after(Builder $query, ?array $position, string $kind, string $timeColumn, string $uuidColumn): void
    {
        if ($position === null) {
            return;
        }

        $kindOrder = array_search($kind, self::KINDS, true);
        $cursorKindOrder = array_search($position['kind'], self::KINDS, true);
        if ($kindOrder > $cursorKindOrder) {
            $query->where($timeColumn, '>=', $position['at']);

            return;
        }
        if ($kindOrder < $cursorKindOrder) {
            $query->where($timeColumn, '>', $position['at']);

            return;
        }

        $query->where(function (Builder $query) use ($position, $timeColumn, $uuidColumn): void {
            $query->where($timeColumn, '>', $position['at'])
                ->orWhere(function (Builder $query) use ($position, $timeColumn, $uuidColumn): void {
                    $query->where($timeColumn, '=', $position['at'])
                        ->where($uuidColumn, '>', $position['uuid']);
                });
        });
    }

    private function decodeCursor(?string $cursor, string $siteKey, string $deviceKey): ?array
    {
        $decoded = CursorCodec::decode($cursor);
        if ($decoded === null) {
            return null;
        }

        $expected = ['at', 'device_key', 'kind', 'scope', 'site_key', 'uuid', 'v'];
        $actual = array_keys($decoded);
        sort($actual);
        if ($actual !== $expected
            || ($decoded['v'] ?? null) !== 1
            || ($decoded['scope'] ?? null) !== self::CURSOR_SCOPE
            || ! is_string($decoded['site_key'] ?? null)
            || ! hash_equals($siteKey, $decoded['site_key'])
            || ! is_string($decoded['device_key'] ?? null)
            || ! hash_equals($deviceKey, $decoded['device_key'])
            || ! in_array($decoded['kind'] ?? null, self::KINDS, true)
            || ! is_string($decoded['at'] ?? null)
            || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\.\d{6}$/D', $decoded['at']) !== 1
            || ! is_string($decoded['uuid'] ?? null)
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $decoded['uuid']) !== 1) {
            throw $this->invalidCursor();
        }

        return $decoded;
    }

    private function candidate(mixed $at, string $kind, string $uuid, array $envelope): array
    {
        return [
            'position' => [(string) $at, $kind, $uuid],
            'envelope' => $envelope,
        ];
    }

    private function invalidCursor(): ApiV1Exception
    {
        return new ApiV1Exception(
            422,
            'request.validation_failed',
            'Validation failed',
            'The cursor is invalid or belongs to another feed.',
            ['cursor' => ['The cursor is invalid or belongs to another feed.']],
        );
    }
}
