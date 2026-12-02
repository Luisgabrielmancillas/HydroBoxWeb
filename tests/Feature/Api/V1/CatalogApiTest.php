<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config()->set('hydrobox.core_connection', 'sqlite');

    Schema::create('crops', function (Blueprint $table) {
        $table->increments('crop_id');
        $table->string('crop_key')->unique();
        $table->string('name');
        $table->string('description')->nullable();
        $table->unsignedSmallInteger('default_cycle_days')->nullable();
        $table->boolean('is_active')->default(true);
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
    Schema::create('actuators', function (Blueprint $table) {
        $table->increments('actuator_id');
        $table->string('actuator_key')->unique();
        $table->string('name');
        $table->string('actuator_type');
        $table->boolean('safe_state')->default(false);
        $table->unsignedSmallInteger('display_order');
        $table->boolean('is_active')->default(true);
    });
    Schema::create('actuator_states', function (Blueprint $table) {
        $table->unsignedInteger('actuator_id')->primary();
        $table->boolean('desired_state')->default(false);
        $table->boolean('reported_state')->nullable();
        $table->string('availability_key')->default('unknown');
        $table->dateTime('desired_changed_at')->nullable();
        $table->dateTime('reported_at')->nullable();
        $table->dateTime('last_seen_at')->nullable();
    });
    Schema::create('nutrients', function (Blueprint $table) {
        $table->increments('nutrient_id');
        $table->string('nutrient_key')->unique();
        $table->string('name');
        $table->unsignedInteger('dosing_actuator_id');
        $table->string('description')->nullable();
        $table->unsignedSmallInteger('display_order');
        $table->boolean('is_active')->default(true);
    });

    DB::table('crops')->insert([
        'crop_id' => 1,
        'crop_key' => 'lettuce',
        'name' => 'Lechuga',
        'description' => 'Cultivo de prueba',
        'default_cycle_days' => 45,
        'is_active' => true,
    ]);
    DB::table('sensors')->insert([
        [
            'sensor_id' => 1,
            'sensor_key' => 'ph',
            'name' => 'pH',
            'unit_symbol' => 'pH',
            'description' => null,
            'display_order' => 1,
            'is_active' => true,
        ],
        [
            'sensor_id' => 2,
            'sensor_key' => 'water_temperature',
            'name' => 'Temperatura del agua',
            'unit_symbol' => '°C',
            'description' => null,
            'display_order' => 2,
            'is_active' => true,
        ],
    ]);
    DB::table('crop_sensor_ranges')->insert([
        'crop_id' => 1,
        'sensor_id' => 1,
        'min_value' => 5.5,
        'max_value' => 6.5,
    ]);
    DB::table('actuators')->insert([
        'actuator_id' => 1,
        'actuator_key' => 'water_pump',
        'name' => 'Bomba de agua',
        'actuator_type' => 'pump',
        'safe_state' => 0,
        'display_order' => 1,
        'is_active' => true,
    ]);
    DB::table('actuator_states')->insert([
        'actuator_id' => 1,
        'desired_state' => 1,
        'reported_state' => null,
        'availability_key' => 'unknown',
        'desired_changed_at' => '2026-09-06 12:00:00.000000',
        'reported_at' => null,
        'last_seen_at' => null,
    ]);
    DB::table('nutrients')->insert([
        'nutrient_id' => 1,
        'nutrient_key' => 'flora_grow',
        'name' => 'Flora Grow',
        'dosing_actuator_id' => 1,
        'description' => null,
        'display_order' => 1,
        'is_active' => true,
    ]);
});

function authorizeCatalogForSite(string $siteKey = 'university-lab'): User
{
    $user = User::factory()->create();
    DB::table('api_site_memberships')->insert([
        'user_id' => $user->id,
        'site_key' => $siteKey,
        'is_active' => true,
    ]);
    Sanctum::actingAs($user, ['catalog:read']);

    return $user;
}

it('returns Problem Details and a request id when unauthenticated', function () {
    $response = $this->getJson('/api/v1/sites/university-lab/catalogs/crops');

    $response->assertUnauthorized()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertHeader('X-Request-Id')
        ->assertJsonPath('code', 'auth.token_revoked')
        ->assertJsonStructure(['type', 'title', 'status', 'code', 'detail', 'request_id']);
});

it('fails closed when the Core site binding is absent or different', function (?string $configuredSite, int $status) {
    authorizeCatalogForSite('another-site');
    config()->set('hydrobox.core_site_key', $configuredSite);

    $this->getJson('/api/v1/sites/another-site/catalogs/crops')
        ->assertStatus($status)
        ->assertJsonPath('code', $status === 503 ? 'service.unavailable' : 'resource.not_found');
})->with([
    [null, 503],
    ['university-lab', 404],
]);

it('denies a valid principal without catalog scope', function () {
    $user = User::factory()->create();
    DB::table('api_site_memberships')->insert([
        'user_id' => $user->id,
        'site_key' => 'university-lab',
        'is_active' => true,
    ]);
    Sanctum::actingAs($user, ['telemetry:read']);

    $this->getJson('/api/v1/sites/university-lab/catalogs/crops')
        ->assertForbidden()
        ->assertJsonPath('code', 'authorization.scope_denied');
});

it('hides a site outside the authenticated membership', function () {
    authorizeCatalogForSite('another-site');

    $this->getJson('/api/v1/sites/university-lab/catalogs/crops')
        ->assertNotFound()
        ->assertJsonPath('code', 'resource.not_found');
});

it('returns canonical catalogs without numeric identities', function (string $resource, string $key, string $value) {
    authorizeCatalogForSite();

    $response = $this->getJson("/api/v1/sites/university-lab/catalogs/{$resource}")
        ->assertOk()
        ->assertJsonPath("data.0.{$key}", $value)
        ->assertJsonPath('meta.api_version', '1')
        ->assertJsonStructure(['data', 'meta' => ['api_version', 'request_id']]);

    expect($response->json('data.0'))->not->toHaveKeys([
        'crop_id', 'sensor_id', 'actuator_id', 'nutrient_id',
    ]);
})->with([
    ['crops', 'crop_key', 'lettuce'],
    ['sensors', 'sensor_key', 'ph'],
    ['actuators', 'actuator_key', 'water_pump'],
    ['nutrients', 'nutrient_key', 'flora_grow'],
]);

it('keeps desired and reported actuator state distinct', function () {
    authorizeCatalogForSite();

    $this->getJson('/api/v1/sites/university-lab/catalogs/actuators')
        ->assertOk()
        ->assertJsonPath('data.0.state.desired_state', 1)
        ->assertJsonPath('data.0.state.reported_state', null)
        ->assertJsonPath('data.0.state.availability_key', 'unknown')
        ->assertJsonPath('data.0.state.desired_changed_at', '2026-09-06T12:00:00.000000Z');
});

it('returns ranges by logical crop key and not found for an unknown crop', function () {
    authorizeCatalogForSite();

    $this->getJson('/api/v1/sites/university-lab/catalogs/crops/lettuce/sensor-ranges')
        ->assertOk()
        ->assertJsonPath('data.0.sensor_key', 'ph')
        ->assertJsonPath('data.0.min_value', 5.5)
        ->assertJsonPath('data.0.max_value', 6.5);

    $this->getJson('/api/v1/sites/university-lab/catalogs/crops/unknown/sensor-ranges')
        ->assertNotFound()
        ->assertJsonPath('code', 'resource.not_found');
});
