<?php

use Illuminate\Support\Facades\DB;

test('personal profile upgrade preserves old full name UUID password and status without inferred components', function () {
    // Entirely within the Feature suite's isolated SQLite database.
    $migration = require database_path('migrations/2026_10_21_000000_add_personal_profile_to_users_table.php');
    $migration->down();
    $id = DB::table('users')->insertGetId([
        'name' => str_repeat('á', 255), 'email' => 'legacy-profile@example.test', 'password' => 'synthetic-old-hash',
        'api_uuid' => '11111111-1111-4111-8111-111111111111', 'role' => 'admin', 'estado' => 'Activo',
    ]);
    $before = (array) DB::table('users')->where('id', $id)->first();
    $migration->up();
    $after = (array) DB::table('users')->where('id', $id)->first();
    foreach ($before as $field => $value) {
        expect($after[$field])->toBe($value);
    }
    foreach (['first_name', 'paternal_last_name', 'maternal_last_name', 'phone'] as $field) {
        expect($after[$field])->toBeNull();
    }
    expect((int) $after['account_version'])->toBe(1);
});
