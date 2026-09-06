<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\DataApiController;
use App\Http\Controllers\Api\UserApiController;
use App\Http\Controllers\Api\SeleccionHortalizaApiController;
use App\Http\Controllers\Api\RegistroActuadorApiController;
use App\Http\Controllers\Api\V1\CatalogController;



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

Route::prefix('v1/sites/{site_key}')
    ->middleware(['api.v1.request-id', 'auth:sanctum'])
    ->group(function (): void {
        Route::prefix('catalogs')
            ->middleware('api.v1.access:catalog:read')
            ->group(function (): void {
                Route::get('/crops', [CatalogController::class, 'crops']);
                Route::get('/sensors', [CatalogController::class, 'sensors']);
                Route::get('/actuators', [CatalogController::class, 'actuators']);
                Route::get('/nutrients', [CatalogController::class, 'nutrients']);
                Route::get('/crops/{crop_key}/sensor-ranges', [CatalogController::class, 'sensorRanges']);
            });
    });
