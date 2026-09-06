<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_site_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('site_key', 50);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['user_id', 'site_key']);
            $table->index(['site_key', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_site_memberships');
    }
};
