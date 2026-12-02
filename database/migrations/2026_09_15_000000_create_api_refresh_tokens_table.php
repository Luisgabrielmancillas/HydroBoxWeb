<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->uuid('api_uuid')->nullable()->after('id');
        });

        DB::table('users')
            ->select('id')
            ->orderBy('id')
            ->eachById(function (object $user): void {
                DB::table('users')
                    ->where('id', $user->id)
                    ->update(['api_uuid' => (string) Str::uuid()]);
            });

        Schema::table('users', function (Blueprint $table): void {
            $table->unique('api_uuid');
        });

        Schema::create('api_refresh_tokens', function (Blueprint $table): void {
            $table->id();
            $table->uuid('family_uuid');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('access_token_id')
                ->nullable()
                ->constrained('personal_access_tokens')
                ->nullOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->string('device_name', 100);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['family_uuid', 'revoked_at']);
            $table->index(['user_id', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_refresh_tokens');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['api_uuid']);
            $table->dropColumn('api_uuid');
        });
    }
};
