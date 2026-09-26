<?php

use App\Http\Controllers\Api\DataApiController;
use App\Http\Controllers\Api\RegistroActuadorApiController;
use App\Http\Controllers\Api\SeleccionHortalizaApiController;
use App\Http\Controllers\Api\UserApiController;
use App\Http\Controllers\Api\V1\AlertController;
use App\Http\Controllers\Api\V1\AuthTokenController;
use App\Http\Controllers\Api\V1\AutomationController;
use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\ControlController;
use App\Http\Controllers\Api\V1\CycleController;
use App\Http\Controllers\Api\V1\SyncController;
use App\Http\Controllers\Api\V1\TelemetryController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [UserApiController::class, 'login']);
Route::get('/actuadores', [DataApiController::class, 'actuadores']);
Route::get('/config-sensores', [DataApiController::class, 'configSensores']);
Route::get('/nutrientes', [DataApiController::class, 'nutrientes']);
Route::get('/registro-mediciones', [DataApiController::class, 'registroMediciones']);
Route::get('/seleccion-hortalizas', [DataApiController::class, 'seleccionHortalizas']);
Route::get('/sensores', [DataApiController::class, 'sensores']);
Route::get('/hortaliza/actual', [SeleccionHortalizaApiController::class, 'get']);
Route::post('/hortaliza/cambiar', [SeleccionHortalizaApiController::class, 'set']);

Route::post('/actuador/estado', [RegistroActuadorApiController::class, 'estado']);
Route::post('/actuador/cambiar-estado', [RegistroActuadorApiController::class, 'cambiarEstado']);

Route::prefix('v1/auth')
    ->middleware('api.v1.request-id')
    ->group(function (): void {
        Route::post('/token', [AuthTokenController::class, 'issue'])->middleware('throttle:api-auth');
        Route::post('/refresh', [AuthTokenController::class, 'refresh'])->middleware('throttle:api-auth');
        Route::post('/logout', [AuthTokenController::class, 'logout'])->middleware('auth:sanctum');
    });

Route::get('/v1/me', [AuthTokenController::class, 'me'])
    ->middleware(['api.v1.request-id', 'auth:sanctum']);

Route::prefix('v1/sites/{site_key}')
    ->middleware(['api.v1.request-id', 'auth:sanctum', 'api.v1.core-site'])
    ->group(function (): void {
        Route::prefix('catalogs')
            ->middleware(['throttle:api-read', 'api.v1.access:catalog:read'])
            ->group(function (): void {
                Route::get('/crops', [CatalogController::class, 'crops']);
                Route::get('/sensors', [CatalogController::class, 'sensors']);
                Route::get('/actuators', [CatalogController::class, 'actuators']);
                Route::get('/nutrients', [CatalogController::class, 'nutrients']);
                Route::get('/crops/{crop_key}/sensor-ranges', [CatalogController::class, 'sensorRanges']);
            });

        Route::get('/cycles', [CycleController::class, 'index'])
            ->middleware(['throttle:api-read', 'api.v1.access:cycle:read']);
        Route::post('/cycles', [CycleController::class, 'store'])
            ->middleware(['throttle:api-write', 'api.v1.access:cycle:write']);
        Route::get('/cycles/{cycle_uuid}', [CycleController::class, 'show'])
            ->middleware(['throttle:api-read', 'api.v1.access:cycle:read']);
        Route::patch('/cycles/{cycle_uuid}', [CycleController::class, 'update'])
            ->middleware(['throttle:api-write', 'api.v1.access:cycle:write']);

        Route::get('/telemetry/measurements', [TelemetryController::class, 'index'])
            ->middleware(['throttle:api-read', 'api.v1.access:telemetry:read']);
        Route::post('/telemetry/batches', [TelemetryController::class, 'store'])
            ->middleware(['throttle:api-edge', 'api.v1.edge:telemetry:write']);

        Route::post('/sync/events', [SyncController::class, 'store'])
            ->middleware(['throttle:api-edge', 'api.v1.edge:sync:write']);
        Route::get('/sync/commands', [SyncController::class, 'commands'])
            ->middleware(['throttle:api-edge', 'api.v1.edge:sync:read', 'api.v1.core-device']);

        Route::get('/commands', [ControlController::class, 'commands'])
            ->middleware(['throttle:api-read', 'api.v1.access:command:read']);
        Route::post('/commands', [ControlController::class, 'storeCommand'])
            ->middleware(['throttle:api-physical', 'api.v1.access:command:write']);
        Route::get('/commands/{command_uuid}', [ControlController::class, 'showCommand'])
            ->middleware(['throttle:api-read', 'api.v1.access:command:read']);

        Route::post('/dosing-requests', [ControlController::class, 'storeDosing'])
            ->middleware(['throttle:api-physical', 'api.v1.access:dosing:write']);
        Route::get('/dosing-requests/{request_uuid}', [ControlController::class, 'showDosing'])
            ->middleware(['throttle:api-read', 'api.v1.access:dosing:read']);
        Route::get('/nutrient-applications', [ControlController::class, 'nutrientApplications'])
            ->middleware(['throttle:api-read', 'api.v1.access:dosing:read']);

        Route::get('/automations', [AutomationController::class, 'index'])
            ->middleware(['throttle:api-read', 'api.v1.access:automation:read']);
        Route::post('/automations', [AutomationController::class, 'store'])
            ->middleware(['throttle:api-write', 'api.v1.access:automation:write']);
        Route::get('/automations/{rule_uuid}', [AutomationController::class, 'show'])
            ->middleware(['throttle:api-read', 'api.v1.access:automation:read']);
        Route::patch('/automations/{rule_uuid}', [AutomationController::class, 'update'])
            ->middleware(['throttle:api-write', 'api.v1.access:automation:write']);
        Route::delete('/automations/{rule_uuid}', [AutomationController::class, 'destroy'])
            ->middleware(['throttle:api-write', 'api.v1.access:automation:write']);
        Route::get('/automation-executions', [AutomationController::class, 'executions'])
            ->middleware(['throttle:api-read', 'api.v1.access:automation:read']);

        Route::get('/alerts', [AlertController::class, 'index'])
            ->middleware(['throttle:api-read', 'api.v1.access:alert:read']);
        Route::post('/alerts/{alert_uuid}/acknowledgements', [AlertController::class, 'acknowledge'])
            ->middleware(['throttle:api-write', 'api.v1.access:alert:acknowledge']);
    });
