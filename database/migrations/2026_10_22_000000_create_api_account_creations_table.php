<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_account_creations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_id')->constrained('users')->cascadeOnDelete();
            $table->string('site_key', 50);
            $table->uuid('operation_uuid');
            $table->uuid('user_uuid');
            $table->timestamp('created_at');
            // No request body, response snapshot, password or password fingerprint.
            $table->unique(['actor_id', 'site_key', 'operation_uuid'], 'account_creation_operation_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_account_creations');
    }
};
