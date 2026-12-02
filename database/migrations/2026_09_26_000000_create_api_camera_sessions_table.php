<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_camera_sessions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('session_uuid')->unique();
            $table->string('site_key', 50);
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->uuid('idempotency_key');
            $table->string('status_key', 20)->default('requested');
            $table->char('token_hash', 64);
            $table->dateTime('expires_at');
            $table->dateTime('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['site_key', 'user_id', 'idempotency_key'], 'camera_session_idempotency_unique');
            $table->index(['site_key', 'status_key', 'expires_at'], 'camera_session_demand_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_camera_sessions');
    }
};
