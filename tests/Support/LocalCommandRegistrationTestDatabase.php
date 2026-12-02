<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class LocalCommandRegistrationTestDatabase
{
    public static function install(): void
    {
        SyncV1TestDatabase::installCore();
        Schema::table('actuator_commands', function (Blueprint $table) {
            $table->unsignedInteger('requested_by_user_id')->nullable();
        });
        Schema::create('local_command_registrations', function (Blueprint $table) {
            $table->unsignedInteger('actuator_command_id')->primary();
            $table->string('origin_key')->default('edge_local');
            $table->string('site_key');
            $table->string('device_key');
            $table->string('intent_hash', 64);
            $table->text('intent_payload');
            $table->dateTime('registered_at', 3);
            $table->foreign('actuator_command_id')->references('actuator_command_id')->on('actuator_commands');
        });
        Schema::create('sync_outbox', function (Blueprint $table) {
            $table->increments('sync_outbox_id');
            $table->uuid('event_uuid');
        });
        DB::table('actuators')->insert(['actuator_id' => 3, 'actuator_key' => 'fan']);
        DB::table('actuator_states')->insert(['actuator_id' => 3, 'desired_state' => 0]);
    }
}
