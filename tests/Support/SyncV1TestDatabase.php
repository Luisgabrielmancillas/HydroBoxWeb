<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class SyncV1TestDatabase
{
    public static function installCore(): void
    {
        Schema::create('crops', function (Blueprint $table) {
            $table->increments('crop_id');
            $table->string('crop_key')->unique();
        });
        Schema::create('crop_cycles', function (Blueprint $table) {
            $table->increments('crop_cycle_id');
            $table->uuid('cycle_uuid')->unique();
            $table->unsignedInteger('crop_id');
            $table->dateTime('started_at')->nullable();
            $table->dateTime('ended_at')->nullable();
        });
        Schema::create('sensors', function (Blueprint $table) {
            $table->increments('sensor_id');
            $table->string('sensor_key')->unique();
        });
        Schema::create('measurement_batches', function (Blueprint $table) {
            $table->increments('measurement_batch_id');
            $table->uuid('event_uuid')->unique();
            $table->unsignedInteger('crop_id')->nullable();
            $table->unsignedInteger('crop_cycle_id')->nullable();
            $table->string('source_key');
            $table->string('source_record_key')->nullable();
            $table->dateTime('captured_at');
            $table->dateTime('ingested_at');
        });
        Schema::create('measurement_values', function (Blueprint $table) {
            $table->unsignedInteger('measurement_batch_id');
            $table->unsignedInteger('sensor_id');
            $table->decimal('value', 12, 4);
            $table->primary(['measurement_batch_id', 'sensor_id']);
        });
        Schema::create('actuators', function (Blueprint $table) {
            $table->increments('actuator_id');
            $table->string('actuator_key')->unique();
        });
        Schema::create('actuator_states', function (Blueprint $table) {
            $table->unsignedInteger('actuator_id')->primary();
            $table->unsignedTinyInteger('desired_state')->default(0);
            $table->unsignedTinyInteger('reported_state')->nullable();
            $table->string('availability_key')->default('unknown');
            $table->dateTime('desired_changed_at')->nullable();
            $table->dateTime('reported_at')->nullable();
            $table->dateTime('last_seen_at')->nullable();
        });
        Schema::create('actuator_commands', function (Blueprint $table) {
            $table->string('origin_key')->default('central');
            $table->increments('actuator_command_id');
            $table->uuid('command_uuid')->unique();
            $table->unsignedInteger('actuator_id');
            $table->string('command_key');
            $table->unsignedTinyInteger('target_state')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('status_key')->default('pending');
            $table->dateTime('requested_at');
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('acknowledged_at')->nullable();
            $table->dateTime('failed_at')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->string('error_message')->nullable();
        });
        Schema::create('nutrients', function (Blueprint $table) {
            $table->increments('nutrient_id');
            $table->string('nutrient_key')->unique();
            $table->unsignedInteger('dosing_actuator_id');
        });
        Schema::create('nutrient_applications', function (Blueprint $table) {
            $table->increments('nutrient_application_id');
            $table->uuid('application_uuid')->unique();
            $table->unsignedInteger('nutrient_id');
            $table->unsignedInteger('actuator_id');
            $table->unsignedInteger('crop_cycle_id')->nullable();
            $table->unsignedInteger('requested_by_user_id')->nullable();
            $table->decimal('amount_ml', 10, 3);
            $table->string('evidence_basis')->nullable();
            $table->dateTime('applied_at');
            $table->dateTime('recorded_at');
            $table->string('notes')->nullable();
        });
        Schema::create('dosing_requests', function (Blueprint $table) {
            $table->increments('dosing_request_id');
            $table->uuid('request_uuid')->unique();
            $table->unsignedInteger('nutrient_id');
            $table->unsignedInteger('actuator_id');
            $table->unsignedInteger('requested_by_user_id')->nullable();
            $table->decimal('amount_ml', 10, 3);
            $table->string('status_key')->default('pending');
            $table->uuid('command_uuid')->nullable()->unique();
            $table->unsignedInteger('actuator_command_id')->nullable();
            $table->unsignedInteger('nutrient_application_id')->nullable()->unique();
            $table->dateTime('requested_at');
            $table->dateTime('expires_at');
            $table->dateTime('correlated_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('failed_at')->nullable();
            $table->string('error_message')->nullable();
            $table->dateTime('updated_at')->nullable();
        });
        Schema::create('sync_ingest_batches', function (Blueprint $table) {
            $table->increments('sync_ingest_batch_id');
            $table->uuid('batch_uuid')->unique();
            $table->string('site_key');
            $table->string('device_key');
            $table->unsignedSmallInteger('payload_version');
            $table->unsignedSmallInteger('event_count');
            $table->string('request_hash', 64);
            $table->dateTime('received_at');
        });
        Schema::create('sync_ingest_events', function (Blueprint $table) {
            $table->increments('sync_ingest_event_id');
            $table->unsignedInteger('sync_ingest_batch_id');
            $table->uuid('event_uuid')->unique();
            $table->string('site_key');
            $table->string('device_key');
            $table->unsignedBigInteger('source_sequence');
            $table->string('event_type');
            $table->unsignedSmallInteger('payload_version');
            $table->dateTime('occurred_at');
            $table->string('aggregate_type');
            $table->string('aggregate_key');
            $table->uuid('correlation_uuid')->nullable();
            $table->uuid('causation_uuid')->nullable();
            $table->text('event_payload');
            $table->string('event_hash', 64);
            $table->dateTime('received_at');
            $table->unique(['site_key', 'device_key', 'source_sequence']);
        });
        Schema::create('sync_event_receipts', function (Blueprint $table) {
            $table->increments('sync_event_receipt_id');
            $table->unsignedInteger('sync_ingest_batch_id');
            $table->unsignedInteger('sync_ingest_event_id')->nullable()->unique();
            $table->uuid('event_uuid')->unique();
            $table->string('site_key');
            $table->string('device_key');
            $table->string('event_hash', 64);
            $table->string('status_key');
            $table->string('error_code')->nullable();
            $table->dateTime('received_at');
        });

        self::seedCore();
    }

    private static function seedCore(): void
    {
        DB::table('crops')->insert(['crop_id' => 1, 'crop_key' => 'lettuce']);
        DB::table('crop_cycles')->insert([
            'crop_cycle_id' => 1,
            'cycle_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            'crop_id' => 1,
            'started_at' => '2026-09-01 00:00:00.000000',
            'ended_at' => null,
        ]);
        DB::table('sensors')->insert([
            ['sensor_id' => 1, 'sensor_key' => 'water_level'],
            ['sensor_id' => 2, 'sensor_key' => 'ph'],
        ]);
        DB::table('actuators')->insert([
            ['actuator_id' => 1, 'actuator_key' => 'water_pump'],
            ['actuator_id' => 2, 'actuator_key' => 'flora_grow_pump'],
        ]);
        DB::table('actuator_states')->insert([
            ['actuator_id' => 1, 'desired_state' => 0],
            ['actuator_id' => 2, 'desired_state' => 0],
        ]);
        DB::table('nutrients')->insert([
            'nutrient_id' => 1,
            'nutrient_key' => 'flora_grow',
            'dosing_actuator_id' => 2,
        ]);
        DB::table('actuator_commands')->insert([
            [
                'actuator_command_id' => 1,
                'command_uuid' => '33333333-3333-4333-8333-333333333333',
                'actuator_id' => 1,
                'command_key' => 'set_state',
                'target_state' => 1,
                'status_key' => 'pending',
                'requested_at' => '2026-09-09 07:59:00.000000',
                'expires_at' => '2026-09-09 09:30:00.000000',
            ],
            [
                'actuator_command_id' => 2,
                'command_uuid' => '66666666-6666-4666-8666-666666666666',
                'actuator_id' => 1,
                'command_key' => 'set_state',
                'target_state' => 0,
                'status_key' => 'pending',
                'requested_at' => '2026-09-09 07:59:00.000000',
                'expires_at' => '2026-09-09 08:00:03.000000',
            ],
        ]);
        DB::table('dosing_requests')->insert([
            'dosing_request_id' => 1,
            'request_uuid' => '44444444-4444-4444-8444-444444444444',
            'nutrient_id' => 1,
            'actuator_id' => 2,
            'amount_ml' => 12.500,
            'status_key' => 'pending',
            'requested_at' => '2026-09-09 07:59:00.000000',
            'expires_at' => '2026-09-09 09:30:00.000000',
        ]);
    }
}
