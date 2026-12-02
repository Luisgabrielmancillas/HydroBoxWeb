<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    config(['hydrobox.legacy_api_enabled' => true]);

    Route::prefix('api')
        ->middleware('api')
        ->group(base_path('routes/legacy_api.php'));
});

test('legacy API route surface remains explicit', function () {
    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with($route->uri(), 'api/')
            && ! str_starts_with($route->uri(), 'api/v1/'))
        ->flatMap(fn ($route) => collect($route->methods())
            ->reject(fn (string $method) => $method === 'HEAD')
            ->map(fn (string $method) => "$method {$route->uri()}"))
        ->sort()
        ->values()
        ->all();

    expect($routes)->toBe([
        'GET api/actuadores',
        'GET api/config-sensores',
        'GET api/hortaliza/actual',
        'GET api/nutrientes',
        'GET api/registro-mediciones',
        'GET api/seleccion-hortalizas',
        'GET api/sensores',
        'POST api/actuador/cambiar-estado',
        'POST api/actuador/estado',
        'POST api/hortaliza/cambiar',
        'POST api/login',
    ]);
});

test('legacy mobile login returns the current unversioned payload', function () {
    $user = User::factory()->create([
        'name' => 'Hydro Operator',
        'email' => 'operator@example.test',
    ]);

    $this->postJson('/api/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertOk()->assertExactJson([
        'success' => true,
        'message' => 'Usuario válido',
        'user' => [
            'id' => $user->id,
            'name' => 'Hydro Operator',
            'email' => 'operator@example.test',
        ],
    ]);
});

test('legacy mobile login errors remain distinguishable', function () {
    $user = User::factory()->create(['email' => 'operator@example.test']);

    $this->postJson('/api/login', [
        'email' => $user->email,
        'password' => 'wrong-password',
    ])->assertUnauthorized()->assertExactJson([
        'success' => false,
        'message' => 'Contraseña incorrecta',
    ]);

    $this->postJson('/api/login', [
        'email' => 'missing@example.test',
        'password' => 'password',
    ])->assertNotFound()->assertExactJson([
        'success' => false,
        'message' => 'Usuario no encontrado',
    ]);
});

test('legacy mobile sensor payload exposes the consumed fields', function () {
    DB::table('sensores')->insert([
        'nombre' => 'pH',
        'bus' => 'legacy',
        'address' => '1',
        'tasa_flujo' => '1s',
        'modo_salida' => 'json',
    ]);

    $this->getJson('/api/sensores')
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.id_sensor', 1)
        ->assertJsonPath('0.nombre', 'pH')
        ->assertJsonStructure([[
            'id_sensor',
            'nombre',
            'bus',
            'address',
            'tasa_flujo',
            'modo_salida',
        ]]);
});

test('legacy mobile measurement payload preserves zero and timestamp fields', function () {
    DB::table('registro_mediciones')->insert([
        'ph_value' => 0,
        'ce_value' => 650,
        'tagua_value' => 20.5,
        'us_value' => 55.25,
        'tam_value' => 24.75,
        'hum_value' => 70,
        'fecha' => '2026-09-06 12:30:00',
    ]);

    $this->getJson('/api/registro-mediciones')
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.ph_value', 0)
        ->assertJsonPath('0.ce_value', 650)
        ->assertJsonPath('0.fecha', '2026-09-06T12:30:00.000000Z');
});

test('legacy mobile current crop payload and procedure boundary are explicit', function () {
    DB::table('seleccion_hortalizas')->insert([
        'nombre' => 'Lechuga',
        'seleccion' => true,
        'fecha' => '2026-09-06 12:30:00',
    ]);

    $this->getJson('/api/hortaliza/actual')
        ->assertOk()
        ->assertJsonPath('id_hortaliza', 1)
        ->assertJsonPath('nombre', 'Lechuga')
        ->assertJsonPath('seleccion', true);

    $this->postJson('/api/hortaliza/cambiar', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('id_hortaliza');
});
