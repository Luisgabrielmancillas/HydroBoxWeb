<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_camera_sessions', function (Blueprint $table): void {
            // NULL remains a browser/old unbound grant, never inferred from user/device name.
            $table->uuid('auth_family_uuid')->nullable();
            $table->index('auth_family_uuid', 'camera_session_auth_family_index');
        });
    }

    public function down(): void
    {
        Schema::table('api_camera_sessions', function (Blueprint $table): void {
            $table->dropIndex('camera_session_auth_family_index');
            $table->dropColumn('auth_family_uuid');
        });
    }
};
