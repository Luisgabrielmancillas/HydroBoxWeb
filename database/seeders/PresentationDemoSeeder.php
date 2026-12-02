<?php

namespace Database\Seeders;

use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;
use Ramsey\Uuid\Uuid;

/** Explicit local presentation data. Never registered in DatabaseSeeder. */
class PresentationDemoSeeder extends Seeder
{
    public const SOURCE = 'presentation_demo';

    public function run(): void
    {
        $db = DB::connection(config('hydrobox.core_connection'));
        if (! app()->environment('local') || config('hydrobox_mqtt_v1.enabled') || $db->getDriverName() !== 'mariadb'
            || ! in_array($db->getConfig('host'), ['127.0.0.1', 'localhost'], true)
            || $db->getDatabaseName() !== 'hydrobox'
            || (int) $db->table('schema_versions')->max('version_number') !== 10) {
            throw new LogicException('Presentation data requires local hydrobox Core10 MariaDB with MQTT disabled.');
        }
        $now = CarbonImmutable::now('UTC')->startOfMinute();
        $db->transaction(function () use ($db, $now): void {
            $this->measurements($db, $now);
            $this->definitions($db, $now);
        });
        $this->command?->info('Synthetic presentation data ready. DEMO rules remain paused; no commands or hardware state written.');
    }

    /** Deterministic illustrative values, not an agronomic model or sensor feed. */
    public static function readingsAt(int $timestamp, int $crop): array
    {
        $day = 2 * M_PI * ($timestamp % 86400) / 86400;
        $offset = ($crop % 6) * 0.04;

        return [
            'ph' => round(6.02 + 0.18 * sin($timestamp / 54000) + $offset, 2),
            'water_temperature' => round(20.7 + 1.4 * sin($day - 1) + $offset, 2),
            'orp' => round(347 + 19 * sin($timestamp / 39000) + $crop, 2),
            'water_level' => round(18 - 1.8 * sin($timestamp / 61000) ** 2 + $offset, 2),
            'air_temperature' => round(22.1 + 3.1 * sin($day - 1.2) + $offset, 2),
            'air_humidity' => round(63 - 7 * sin($day - 1.2) + 1.2 * cos($timestamp / 19000), 2),
        ];
    }

    private function measurements(ConnectionInterface $db, CarbonImmutable $now): void
    {
        $sensors = $db->table('sensors')->pluck('sensor_id', 'sensor_key');
        if (array_diff(array_keys(self::readingsAt(0, 0)), $sensors->keys()->all())) {
            throw new LogicException('The six canonical sensors are required.');
        }
        $active = $db->table('crop_cycles')->where('is_active', 1)->first();
        if ($active === null) {
            throw new LogicException('Select a crop first; the demo never changes the active cycle.');
        }
        $existing = $db->table('measurement_batches')->where('source_key', self::SOURCE)
            ->pluck('event_uuid')->flip();
        $batches = [];
        $readings = [];
        foreach ($db->table('crops')->where('is_active', 1)->orderBy('crop_id')->get() as $crop) {
            $latest = (int) $crop->crop_id === (int) $active->crop_id ? $now : $now->subHour();
            $slots = [];
            $hour = intdiv($latest->timestamp, 7200) * 7200;
            for ($i = 0; $i <= 31 * 12; $i++) {
                $slots[$hour - $i * 7200] = true;
            }
            $minute = intdiv($latest->timestamp, 300) * 300;
            for ($i = 0; $i <= 72; $i++) {
                $slots[$minute - $i * 300] = true;
            }
            $slots[$latest->timestamp] = true;
            foreach (array_keys($slots) as $timestamp) {
                $record = $crop->crop_key.':'.$timestamp;
                $uuid = Uuid::uuid5(Uuid::NAMESPACE_URL, self::SOURCE.':'.$record)->toString();
                if ($existing->has($uuid)) {
                    continue;
                }
                $captured = CarbonImmutable::createFromTimestampUTC($timestamp);
                $cycle = (int) $crop->crop_id === (int) $active->crop_id
                    && ($active->started_at === null || $captured->gte(CarbonImmutable::parse($active->started_at, 'UTC')))
                    ? $active->crop_cycle_id : null;
                $batches[] = ['event_uuid' => $uuid, 'crop_id' => $crop->crop_id,
                    'crop_cycle_id' => $cycle, 'source_key' => self::SOURCE, 'source_record_key' => $record,
                    'captured_at' => $captured->format('Y-m-d H:i:s'), 'ingested_at' => $now->format('Y-m-d H:i:s')];
                $readings[$uuid] = self::readingsAt($timestamp, (int) $crop->crop_id);
            }
        }
        foreach (array_chunk($batches, 200) as $chunk) {
            $db->table('measurement_batches')->insert($chunk);
        }
        $ids = $db->table('measurement_batches')->where('source_key', self::SOURCE)
            ->pluck('measurement_batch_id', 'event_uuid');
        $values = [];
        foreach ($readings as $uuid => $sample) {
            foreach ($sample as $key => $value) {
                $values[] = ['measurement_batch_id' => $ids[$uuid], 'sensor_id' => $sensors[$key], 'value' => $value];
            }
        }
        foreach (array_chunk($values, 500) as $chunk) {
            $db->table('measurement_values')->insert($chunk);
        }
    }

    private function definitions(ConnectionInterface $db, CarbonImmutable $now): void
    {
        $actuators = $db->table('actuators')->get()->keyBy('actuator_key');
        $sensors = $db->table('sensors')->pluck('sensor_id', 'sensor_key');
        $nutrient = $db->table('nutrients')->where('nutrient_key', 'flora_micro')->first();
        if ($nutrient === null || ! $actuators->has('led_lamp') || ! $actuators->has('water_pump') || ! $actuators->has('fan')) {
            throw new LogicException('The canonical actuator and nutrient catalogs are required.');
        }
        $definitions = [
            ['Luz de mañana', $actuators['led_lamp']->actuator_id, 'set_state', 1, null, null, null, 'daily', '07:00:00'],
            ['Recirculación programada', $actuators['water_pump']->actuator_id, 'run_for', null, 90, null, null, 'weekdays', '10:00:00'],
            ['Ventilación de mediodía', $actuators['fan']->actuator_id, 'set_state', 1, null, null, null, 'daily', '13:00:00'],
            ['Dosificación ilustrativa', $nutrient->dosing_actuator_id, 'nutrient_dose', null, null, $nutrient->nutrient_id, 4, 'once', null],
        ];
        foreach ($definitions as $i => [$name, $actuator, $action, $target, $duration, $nutrientId, $amount, $schedule, $time]) {
            $uuid = $this->uuid($i + 1);
            $rule = $db->table('automation_rules')->where('rule_uuid', $uuid)->first();
            if ($rule !== null) {
                $this->assertOwnedPaused($rule);

                continue;
            }
            $ruleId = $db->table('automation_rules')->insertGetId([
                'rule_uuid' => $uuid, 'version' => 1, 'name' => 'DEMO · '.$name,
                'actuator_id' => $actuator, 'action_key' => $action, 'target_state' => $target,
                'duration_seconds' => $duration, 'nutrient_id' => $nutrientId, 'amount_ml' => $amount,
                'created_by_user_id' => null, 'is_enabled' => 0, 'created_at' => $now->subDays(10), 'updated_at' => $now,
            ]);
            $scheduleId = $db->table('automation_schedules')->insertGetId([
                'automation_rule_id' => $ruleId, 'schedule_type' => $schedule,
                'once_at_utc' => $schedule === 'once' ? $now->subDay()->setTime(16, 0) : null,
                'time_of_day' => $time, 'timezone_name' => $schedule === 'once' ? null : 'America/Mexico_City',
                'next_run_at' => null, 'misfire_grace_seconds' => 300, 'created_at' => $now, 'updated_at' => $now,
            ]);
            if ($schedule === 'weekdays') {
                foreach ([1, 3, 5] as $day) {
                    $db->table('automation_schedule_weekdays')->insert(['automation_schedule_id' => $scheduleId, 'iso_weekday' => $day]);
                }
            }
            $occurrences = [];
            for ($day = 1; count($occurrences) < ($schedule === 'once' ? 1 : 3); $day++) {
                $local = $now->setTimezone('America/Mexico_City')->subDays($day);
                if ($schedule === 'weekdays' && ! in_array($local->dayOfWeekIso, [1, 3, 5], true)) {
                    continue;
                }
                $occurrences[] = $schedule === 'once' ? $now->subDay()->setTime(16, 0)
                    : $local->setTimeFromTimeString($time)->utc();
            }
            foreach ($occurrences as $index => $at) {
                $db->table('automation_executions')->insert([
                    'execution_uuid' => $this->uuid(1000 + $i * 10 + $index + 1), 'automation_rule_id' => $ruleId,
                    'scheduled_for' => $at, 'actuator_id' => $actuator, 'action_key' => $action,
                    'target_state' => $target, 'duration_seconds' => $duration, 'nutrient_id' => $nutrientId,
                    'amount_ml' => $amount, 'status_key' => 'skipped', 'actuator_command_id' => null,
                    'error_message' => 'DEMO: registro ilustrativo, sin envío ni ejecución física.',
                    'started_at' => null, 'finished_at' => $at, 'created_at' => $at,
                ]);
            }
        }
        $rules = [
            ['Ventilar por temperatura', 'air_temperature', 'above', 26, 'fan', 1, 0],
            ['Ventilar por humedad', 'air_humidity', 'above', 75, 'fan', 1, 0],
            ['Detener riego por nivel bajo', 'water_level', 'below', 8, 'water_pump', 0, 1],
        ];
        foreach ($rules as $i => [$name, $sensor, $direction, $threshold, $actuator, $on, $off]) {
            $uuid = $this->uuid(101 + $i);
            $rule = $db->table('smart_rules')->where('rule_uuid', $uuid)->first();
            if ($rule !== null) {
                $this->assertOwnedPaused($rule);

                continue;
            }
            $device = $actuators[$actuator];
            $db->table('smart_rules')->insert([
                'rule_uuid' => $uuid, 'version' => 1, 'name' => 'DEMO · '.$name, 'sensor_id' => $sensors[$sensor],
                'direction_key' => $direction, 'threshold_value' => $threshold, 'hysteresis' => 1,
                'debounce_seconds' => 30, 'cooldown_seconds' => 300, 'freshness_seconds' => 300, 'priority' => 50,
                'actuator_id' => $device->actuator_id, 'actuator_type' => $device->actuator_type,
                'active_state' => $on, 'inactive_state' => $off, 'created_by_user_id' => null,
                'is_enabled' => 0, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    private function uuid(int $id): string
    {
        return '00000027-0000-4026-8026-'.str_pad((string) $id, 12, '0', STR_PAD_LEFT);
    }

    private function assertOwnedPaused(object $rule): void
    {
        if (! str_starts_with($rule->name, 'DEMO · ') || (bool) $rule->is_enabled) {
            throw new LogicException('Existing demo rule was changed or enabled; inspect it before seeding again.');
        }
    }
}
