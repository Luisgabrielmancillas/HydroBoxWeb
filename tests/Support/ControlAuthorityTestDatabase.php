<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SQLite route fixture only. Canonical MariaDB DDL remains in Desktop/database. */
final class ControlAuthorityTestDatabase
{
    public static function install(): void
    {
        LocalCommandRegistrationTestDatabase::install();
        Schema::create('control_authority_changes', function (Blueprint $table) {
            $table->uuid('change_uuid')->primary();
            $table->string('site_key');
            $table->string('device_key');
            $table->unsignedInteger('actuator_id');
            $table->uuid('previous_change_uuid')->nullable();
            $table->string('mode_key');
            $table->unsignedInteger('local_command_id')->nullable()->unique();
            $table->string('change_hash', 64);
            $table->text('change_payload');
            $table->dateTime('registered_at', 3);
            $table->unique(['site_key', 'device_key', 'actuator_id', 'previous_change_uuid']);
            $table->foreign('actuator_id')->references('actuator_id')->on('actuators');
            $table->foreign('local_command_id')->references('actuator_command_id')->on('local_command_registrations');
        });
        Schema::create('control_authority_heads', function (Blueprint $table) {
            $table->string('site_key');
            $table->string('device_key');
            $table->unsignedInteger('actuator_id');
            $table->uuid('change_uuid');
            $table->primary(['site_key', 'device_key', 'actuator_id']);
            $table->foreign('change_uuid')->references('change_uuid')->on('control_authority_changes');
        });
        Schema::create('command_authority_preconditions', function (Blueprint $table) {
            $table->unsignedInteger('actuator_command_id')->primary();
            $table->unsignedInteger('actuator_id');
            $table->string('site_key');
            $table->string('device_key');
            $table->uuid('change_uuid');
            $table->foreign('actuator_command_id')->references('actuator_command_id')->on('actuator_commands');
            $table->foreign('change_uuid')->references('change_uuid')->on('control_authority_changes');
        });
    }
}
