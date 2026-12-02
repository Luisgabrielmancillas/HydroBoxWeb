<?php

namespace App\Repositories\Core;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

class CatalogRepository
{
    private function connection(): ConnectionInterface
    {
        return DB::connection(config('hydrobox.core_connection'));
    }

    public function crops(): array
    {
        return $this->connection()->table('crops')
            ->orderBy('crop_key')
            ->get(['crop_key', 'name', 'description', 'default_cycle_days', 'is_active'])
            ->map(fn (object $row): array => [
                'crop_key' => $row->crop_key,
                'name' => $row->name,
                'description' => $row->description,
                'default_cycle_days' => $row->default_cycle_days === null
                    ? null
                    : (int) $row->default_cycle_days,
                'is_active' => (bool) $row->is_active,
            ])->all();
    }

    public function sensors(): array
    {
        return $this->connection()->table('sensors')
            ->orderBy('display_order')
            ->get(['sensor_key', 'name', 'unit_symbol', 'description', 'display_order', 'is_active'])
            ->map(fn (object $row): array => [
                'sensor_key' => $row->sensor_key,
                'name' => $row->name,
                'unit_symbol' => $row->unit_symbol,
                'description' => $row->description,
                'display_order' => (int) $row->display_order,
                'is_active' => (bool) $row->is_active,
            ])->all();
    }

    public function actuators(): array
    {
        return $this->connection()->table('actuators as a')
            ->leftJoin('actuator_states as s', 's.actuator_id', '=', 'a.actuator_id')
            ->orderBy('a.display_order')
            ->get([
                'a.actuator_key', 'a.name', 'a.actuator_type', 'a.safe_state',
                'a.is_active', 's.desired_state', 's.reported_state',
                's.availability_key', 's.desired_changed_at', 's.reported_at',
                's.last_seen_at',
            ])
            ->map(fn (object $row): array => [
                'actuator_key' => $row->actuator_key,
                'name' => $row->name,
                'actuator_type' => $row->actuator_type,
                'safe_state' => (int) $row->safe_state,
                'is_active' => (bool) $row->is_active,
                'state' => [
                    'desired_state' => (int) ($row->desired_state ?? $row->safe_state),
                    'reported_state' => $row->reported_state === null ? null : (int) $row->reported_state,
                    'availability_key' => $row->availability_key ?? 'unknown',
                    'desired_changed_at' => CoreValue::utc($row->desired_changed_at),
                    'reported_at' => CoreValue::utc($row->reported_at),
                    'last_seen_at' => CoreValue::utc($row->last_seen_at),
                ],
            ])->all();
    }

    public function nutrients(): array
    {
        return $this->connection()->table('nutrients as n')
            ->join('actuators as a', 'a.actuator_id', '=', 'n.dosing_actuator_id')
            ->orderBy('n.display_order')
            ->get(['n.nutrient_key', 'n.name', 'a.actuator_key', 'n.description', 'n.is_active'])
            ->map(fn (object $row): array => [
                'nutrient_key' => $row->nutrient_key,
                'name' => $row->name,
                'dosing_actuator_key' => $row->actuator_key,
                'description' => $row->description,
                'is_active' => (bool) $row->is_active,
            ])->all();
    }

    public function sensorRanges(string $cropKey): ?array
    {
        $cropExists = $this->connection()->table('crops')
            ->where('crop_key', $cropKey)
            ->exists();

        if (! $cropExists) {
            return null;
        }

        return $this->connection()->table('crop_sensor_ranges as r')
            ->join('crops as c', 'c.crop_id', '=', 'r.crop_id')
            ->join('sensors as s', 's.sensor_id', '=', 'r.sensor_id')
            ->where('c.crop_key', $cropKey)
            ->orderBy('s.display_order')
            ->get(['s.sensor_key', 's.unit_symbol', 'r.min_value', 'r.max_value'])
            ->map(fn (object $row): array => [
                'sensor_key' => $row->sensor_key,
                'unit_symbol' => $row->unit_symbol,
                'min_value' => (float) $row->min_value,
                'max_value' => (float) $row->max_value,
            ])->all();
    }
}
