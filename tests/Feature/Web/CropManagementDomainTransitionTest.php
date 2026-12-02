<?php

use App\Contracts\CropManagementDataSource;
use App\Models\User;
use App\Services\Crops\CoreCropManagementDataSource;
use App\Services\Crops\LegacyCropManagementDataSource;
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
        [
            'crop_id' => 3,
            'crop_key' => 'retired_crop',
            'name' => 'Retirada',
            'description' => null,
            'default_cycle_days' => 30,
            'is_active' => false,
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
    DB::table('sensors')->insert([
        'sensor_id' => 1,
        'sensor_key' => 'ph',
        'name' => 'pH del agua',
        'unit_symbol' => 'pH',
        'description' => null,
        'display_order' => 1,
        'is_active' => true,
    ]);
    DB::table('crop_sensor_ranges')->insert([
        ['crop_id' => 1, 'sensor_id' => 1, 'min_value' => 5.5, 'max_value' => 6.5],
        ['crop_id' => 2, 'sensor_id' => 1, 'min_value' => 5.8, 'max_value' => 6.8],
    ]);
});

test('landing and crop management render Core catalog ranges and logical identities', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('Lechuga')
        ->assertSee('5.5–6.5');

    $admin = User::factory()->create(['role' => 'admin']);
    DB::table('api_site_memberships')->insert([
        'user_id' => $admin->id, 'site_key' => config('hydrobox.core_site_key'),
        'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->actingAs($admin)
        ->get('/hortalizas')
        ->assertOk()
        ->assertSee('Lechuga')
        ->assertSee('Albahaca')
        ->assertDontSee('Retirada')
        ->assertSee('value="basil"', false)
        ->assertSee('5.5');

    $this->actingAs($admin)
        ->get('/gestionusuarios')
        ->assertOk()
        ->assertSee('Hortaliza seleccionada:')
        ->assertSee('Lechuga');

    $this->actingAs($admin)
        ->getJson('/hortalizas/seleccion-actual')
        ->assertOk()
        ->assertJsonPath('value', 'lettuce')
        ->assertJsonPath('cycle_uuid', '11111111-1111-4111-8111-111111111111')
        ->assertJsonMissingPath('id_hortaliza');

    expect(app(CropManagementDataSource::class))
        ->toBeInstanceOf(CoreCropManagementDataSource::class);
});

test('selecting the active Core crop is idempotent', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)
        ->post('/hortalizas/cambiar', ['crop' => 'lettuce'])
        ->assertRedirect()
        ->assertSessionHas('success');

    expect(DB::table('crop_cycles')->count())->toBe(1)
        ->and((bool) DB::table('crop_cycles')->value('is_active'))->toBeTrue()
        ->and(DB::table('crop_cycles')->value('ended_at'))->toBeNull();
});

test('changing the Core crop closes the prior cycle and starts one atomically', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)
        ->post('/hortalizas/cambiar', ['crop' => 'basil'])
        ->assertRedirect()
        ->assertSessionHas('success');

    $old = DB::table('crop_cycles')->where('crop_cycle_id', 1)->first();
    $active = DB::table('crop_cycles')->where('is_active', true)->first();
    expect(DB::table('crop_cycles')->count())->toBe(2)
        ->and((bool) $old->is_active)->toBeFalse()
        ->and($old->ended_at)->not->toBeNull()
        ->and((int) $active->crop_id)->toBe(2)
        ->and((int) $active->planned_duration_days)->toBe(60)
        ->and($active->source)->toBe('web')
        ->and($active->started_at)->toBe($old->ended_at);

    $this->actingAs($admin)
        ->getJson('/hortalizas/seleccion-actual')
        ->assertOk()
        ->assertJsonPath('value', 'basil');
});

test('crop changes require administrator role and an enabled logical key', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/hortalizas/cambiar', ['crop' => 'basil'])
        ->assertForbidden();
    expect(DB::table('crop_cycles')->count())->toBe(1);

    $admin = User::factory()->create(['role' => 'admin']);
    $this->actingAs($admin)
        ->post('/hortalizas/cambiar', ['crop' => 'retired_crop'])
        ->assertSessionHasErrors('crop');
    expect(DB::table('crop_cycles')->count())->toBe(1);
});

test('current crop polling is authenticated and source selection fails closed', function () {
    $this->get('/hortalizas/seleccion-actual')->assertRedirect('/login');

    config()->set('hydrobox.web_domain_source', 'legacy');
    expect(app(CropManagementDataSource::class))
        ->toBeInstanceOf(LegacyCropManagementDataSource::class);

    config()->set('hydrobox.web_domain_source', 'unexpected');
    expect(fn () => app(CropManagementDataSource::class))
        ->toThrow(InvalidArgumentException::class);
});
