<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // Existing full names are preserved; components are never inferred.
            $table->string('first_name', 80)->nullable();
            $table->string('paternal_last_name', 80)->nullable();
            $table->string('maternal_last_name', 80)->nullable();
            $table->string('phone', 20)->nullable();
            $table->unsignedInteger('account_version')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn([
            'first_name', 'paternal_last_name', 'maternal_last_name', 'phone', 'account_version',
        ]));
    }
};
