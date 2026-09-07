<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_edge_principals', function (Blueprint $table) {
            $table->id();
            $table->uuid('principal_uuid')->unique();
            $table->string('site_key', 50);
            $table->string('device_key', 50);
            $table->string('name', 100);
            $table->boolean('is_active')->default(false);
            $table->timestamps();

            $table->unique(['site_key', 'device_key']);
            $table->index(['site_key', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_edge_principals');
    }
};
