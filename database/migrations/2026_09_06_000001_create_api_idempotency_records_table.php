<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection(config('hydrobox.core_connection'))
            ->create('api_idempotency_records', function (Blueprint $table) {
                $table->id();
                $table->string('principal_type', 100);
                $table->string('principal_id', 100);
                $table->string('site_key', 50);
                $table->string('operation_key', 100);
                $table->uuid('idempotency_key');
                $table->char('request_hash', 64);
                $table->unsignedSmallInteger('response_status');
                $table->json('response_body');
                $table->timestamp('expires_at')->index();
                $table->timestamps();

                $table->unique(
                    ['principal_type', 'principal_id', 'site_key', 'operation_key', 'idempotency_key'],
                    'api_idempotency_scope_unique',
                );
            });
    }

    public function down(): void
    {
        Schema::connection(config('hydrobox.core_connection'))
            ->dropIfExists('api_idempotency_records');
    }
};
