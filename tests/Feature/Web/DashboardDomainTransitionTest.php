<?php

use App\Contracts\DashboardDataSource;
use App\Models\User;
use App\Services\Dashboard\CoreDashboardDataSource;
use App\Services\Dashboard\LegacyDashboardDataSource;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    config()->set('hydrobox.core_connection', 'sqlite');
    config()->set('hydrobox.web_domain_source', 'core');

    Schema::create('crops', function (Blueprint $table) {
        $table->increments('crop_id');
        $table->string('crop_key')->unique();
        $table->string('name');
        $table->string('description')->nullable();
        $table->unsignedSmallInteger('default_cycle_days')->nullable();
        $table->boolean('is_active')->default(true);
    });
    Schema::create('crop_cycles', function (Blueprint $table) {
        $table->increments('crop_cycle_id');
        $table->uuid('cycle_uuid')->unique();
        $table->unsignedInteger('crop_id');
        $table->dateTime('started_at')->nullable();
        $table->dateTime('ended_at')->nullable();
        $table->unsignedSmallInteger('planned_duration_days')->nullable();
        $table->boolean('is_active')->default(false);
        $table->string('source');
        $table->text('notes')->nullable();
        $table->dateTime('created_at');
        $table->dateTime('updated_at')->nullable();
    });
    Schema::create('sensors', function (Blueprint $table) {
        $table->increments('sensor_id');
        $table->string('sensor_key')->unique();
        $table->string('name');
        $table->string('unit_symbol');
        $table->string('description')->nullable();
        $table->unsignedSmallInteger('display_order');
        $table->boolean('is_active')->default(true);
    });
    Schema::create('crop_sensor_ranges', function (Blueprint $table) {
        $table->unsignedInteger('crop_id');
        $table->unsignedInteger('sensor_id');
        $table->decimal('min_value', 12, 4);
        $table->decimal('max_value', 12, 4);
    });
    Schema::create('measurement_batches', function (Blueprint $table) {
        $table->increments('measurement_batch_id');
        $table->uuid('event_uuid')->unique();
        $table->unsignedInteger('crop_id')->nullable();
        $table->unsignedInteger('crop_cycle_id')->nullable();
        $table->string('source_key');
        $table->string('source_record_key')->nullable();
        $table->dateTime('captured_at');
        $table->dateTime('ingested_at');
    });
    Schema::create('measurement_values', function (Blueprint $table) {
        $table->unsignedInteger('measurement_batch_id');
        $table->unsignedInteger('sensor_id');
        $table->decimal('value', 12, 4);
        $table->primary(['measurement_batch_id', 'sensor_id']);
    });

    DB::table('crops')->insert([
        [
            'crop_id' => 1,
            'crop_key' => 'lettuce',
            'name' => 'Lechuga',
            'description' => null,
            'default_cycle_days' => 45,
            'is_active' => true,
        ],
        [
            'crop_id' => 2,
            'crop_key' => 'basil',
            'name' => 'Albahaca',
            'description' => null,
            'default_cycle_days' => 60,
            'is_active' => true,
        ],
    ]);
    DB::table('crop_cycles')->insert([
        'crop_cycle_id' => 1,
        'cycle_uuid' => '11111111-1111-4111-8111-111111111111',
        'crop_id' => 1,
        'started_at' => '2026-09-07 10:00:00',
        'ended_at' => null,
        'planned_duration_days' => 45,
        'is_active' => true,
        'source' => 'api_v1',
        'notes' => null,
        'created_at' => '2026-09-07 10:00:00',
        'updated_at' => null,
    ]);

    $sensors = [
        [1, 'ph', 'pH', 'pH'],
        [2, 'water_temperature', 'Temperatura del agua', '°C'],
        [3, 'orp', 'ORP', 'mV'],
        [4, 'water_level', 'Nivel del agua', '%'],
        [5, 'air_temperature', 'Temperatura del aire', '°C'],
        [6, 'air_humidity', 'Humedad del aire', '%'],
    ];
    foreach ($sensors as [$id, $key, $name, $unit]) {
        DB::table('sensors')->insert([
            'sensor_id' => $id,
            'sensor_key' => $key,
            'name' => $name,
            'unit_symbol' => $unit,
            'description' => null,
            'display_order' => $id,
            'is_active' => true,
        ]);
    }
    DB::table('crop_sensor_ranges')->insert([
        ['crop_id' => 1, 'sensor_id' => 1, 'min_value' => 5.5, 'max_value' => 6.5],
        ['crop_id' => 1, 'sensor_id' => 5, 'min_value' => 18, 'max_value' => 26],
    ]);
});

function dashboardMeasurement(
    int $id,
    int $cropId,
    string $capturedAt,
    array $readings,
): void {
    DB::table('measurement_batches')->insert([
        'measurement_batch_id' => $id,
        'event_uuid' => sprintf('00000000-0000-4000-8000-%012d', $id),
        'crop_id' => $cropId,
        'crop_cycle_id' => $cropId === 1 ? 1 : null,
        'source_key' => 'edge_primary',
        'source_record_key' => "record-{$id}",
        'captured_at' => $capturedAt,
        'ingested_at' => $capturedAt,
    ]);

    foreach ($readings as $sensorId => $value) {
        DB::table('measurement_values')->insert([
            'measurement_batch_id' => $id,
            'sensor_id' => $sensorId,
            'value' => $value,
        ]);
    }
}

test('dashboard renders the active Core crop through the transition port', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('Lechuga');

    expect($this->app->make(DashboardDataSource::class))
        ->toBeInstanceOf(CoreDashboardDataSource::class);
});

test('latest dashboard data uses logical keys and preserves zero versus missing', function () {
    dashboardMeasurement(1, 1, '2026-09-07 11:00:00', [1 => 0, 5 => 24.5]);
    dashboardMeasurement(2, 2, '2026-09-07 12:00:00', [1 => 9.9]);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->getJson('/dashboard/latest')
        ->assertOk()
        ->assertJsonPath('ph', 0)
        ->assertJsonPath('tempAire', 24.5)
        ->assertJsonPath('humAire', null)
        ->assertJsonPath('ranges.ph.min', 5.5)
        ->assertJsonPath('ranges.ph.max', 6.5);
});

test('chart orders and averages only the active crop readings', function () {
    dashboardMeasurement(1, 1, '2026-09-07 11:00:00', [1 => 0, 5 => 20]);
    dashboardMeasurement(2, 1, '2026-09-07 12:00:00', [1 => 6, 5 => 24]);
    dashboardMeasurement(3, 2, '2026-09-07 13:00:00', [1 => 99]);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->getJson('/dashboard/chart-data')
        ->assertOk()
        ->assertJsonPath('empty', false)
        ->assertJsonPath('datasets.ph', [0, 6])
        ->assertJsonPath('averages.ph', 3)
        ->assertJsonPath('averages.tempAire', 22)
        ->assertJsonPath('datasets.humAire', [null, null]);
});

test('dashboard keeps empty states when Core has no active cycle', function () {
    DB::table('crop_cycles')->update(['is_active' => false]);
    $user = User::factory()->create();

    $this->actingAs($user)->getJson('/dashboard/latest')->assertNotFound();
    $this->actingAs($user)
        ->getJson('/dashboard/chart-data')
        ->assertOk()
        ->assertExactJson(['empty' => true]);
});

test('legacy rollback is explicit and invalid sources fail closed', function () {
    config()->set('hydrobox.web_domain_source', 'legacy');
    expect($this->app->make(DashboardDataSource::class))
        ->toBeInstanceOf(LegacyDashboardDataSource::class);

    config()->set('hydrobox.web_domain_source', 'unexpected');
    expect(fn () => $this->app->make(DashboardDataSource::class))
        ->toThrow(InvalidArgumentException::class);
});
