<?php

use App\Http\Controllers\Api\V1\AdminAccountController;
use App\Http\Controllers\Api\V1\AlertController;
use App\Http\Controllers\Api\V1\AuthTokenController;
use App\Http\Controllers\Api\V1\AutomationController;
use App\Http\Controllers\Api\V1\CameraSessionController;
use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\ControlAuthorityController;
use App\Http\Controllers\Api\V1\ControlController;
use App\Http\Controllers\Api\V1\CycleController;
use App\Http\Controllers\Api\V1\LocalCameraGrantController;
use App\Http\Controllers\Api\V1\LocalCommandRegistrationController;
use App\Http\Controllers\Api\V1\OwnProfileController;
use App\Http\Controllers\Api\V1\SmartRuleController;
use App\Http\Controllers\Api\V1\SyncController;
use App\Http\Controllers\Api\V1\TelemetryController;
use Illuminate\Support\Facades\Route;

if (config('hydrobox.legacy_api_enabled', false)) {
    require __DIR__.'/legacy_api.php';
}

Route::prefix('v1/auth')
    ->middleware('api.v1.request-id')
    ->group(function (): void {
        Route::post('/token', [AuthTokenController::class, 'issue'])->middleware('throttle:api-auth');
        Route::post('/refresh', [AuthTokenController::class, 'refresh'])->middleware('throttle:api-auth');
        Route::post('/logout', [AuthTokenController::class, 'logout'])->middleware('auth:sanctum');
    });

Route::get('/v1/me', [AuthTokenController::class, 'me'])
    ->middleware(['api.v1.request-id', 'auth:sanctum']);

// Authenticated by a channel-bound encrypted proof, never by a GUI boolean.
Route::post('/v1/sites/{site_key}/camera-local/verify', [LocalCameraGrantController::class, 'verify'])
    ->middleware(['api.v1.request-id', 'api.v1.core-site', 'throttle:api-camera-local-verify']);

Route::prefix('v1/sites/{site_key}')
    ->middleware(['api.v1.request-id', 'auth:sanctum', 'api.v1.core-site'])
    ->group(function (): void {
        Route::post('/camera-local/grants', [LocalCameraGrantController::class, 'issue'])
            ->middleware(['throttle:api-read', 'api.v1.access:camera:read']);
        Route::get('/users', [AdminAccountController::class, 'index'])
            ->middleware(['throttle:api-read', 'api.v1.access:user:read']);
        Route::get('/users/{user_uuid}', [AdminAccountController::class, 'show'])
            ->middleware(['throttle:api-read', 'api.v1.access:user:read']);
        Route::post('/users', [AdminAccountController::class, 'store'])
            ->middleware(['throttle:api-write', 'api.v1.access:user:write']);
        Route::patch('/users/{user_uuid}', [AdminAccountController::class, 'update'])
            ->middleware(['throttle:api-write', 'api.v1.access:user:write']);
        Route::delete('/users/{user_uuid}', [AdminAccountController::class, 'destroy'])
            ->middleware(['throttle:api-write', 'api.v1.access:user:write']);
        Route::put('/users/{user_uuid}/password', [AdminAccountController::class, 'password'])
            ->middleware(['throttle:api-auth', 'api.v1.access:user:write']);
        Route::get('/profile', [OwnProfileController::class, 'show'])
            ->middleware(['throttle:api-read', 'api.v1.access:profile:read']);
        Route::patch('/profile', [OwnProfileController::class, 'update'])
            ->middleware(['throttle:api-write', 'api.v1.access:profile:write']);
        Route::put('/profile/password', [OwnProfileController::class, 'password'])
            ->middleware(['throttle:api-auth', 'api.v1.access:profile:write']);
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
        Route::post('/crop-selection', [CycleController::class, 'select'])
            ->middleware(['throttle:api-write', 'api.v1.access:cycle:write']);
        Route::get('/cycles/{cycle_uuid}', [CycleController::class, 'show'])
            ->middleware(['throttle:api-read', 'api.v1.access:cycle:read']);
        Route::patch('/cycles/{cycle_uuid}', [CycleController::class, 'update'])
            ->middleware(['throttle:api-write', 'api.v1.access:cycle:write']);

        Route::get('/telemetry/measurements', [TelemetryController::class, 'index'])
            ->middleware(['throttle:api-read', 'api.v1.access:telemetry:read']);
        Route::get('/telemetry/summary', [TelemetryController::class, 'summary'])
            ->middleware(['throttle:api-read', 'api.v1.access:telemetry:read']);
        Route::post('/telemetry/batches', [TelemetryController::class, 'store'])
            ->middleware(['throttle:api-edge', 'api.v1.edge:telemetry:write']);

        Route::post('/sync/events', [SyncController::class, 'store'])
            ->middleware(['throttle:api-edge', 'api.v1.edge:sync:write']);
        Route::post('/sync/local-commands', [LocalCommandRegistrationController::class, 'store'])
            ->middleware(['throttle:api-edge', 'api.v1.edge:sync:write', 'api.v1.core-device']);
        Route::post('/sync/control-authority', [ControlAuthorityController::class, 'store'])
            ->middleware(['throttle:api-edge', 'api.v1.edge:sync:write', 'api.v1.core-device']);
        Route::get('/sync/commands', [SyncController::class, 'commands'])
            ->middleware(['throttle:api-edge', 'api.v1.edge:sync:read', 'api.v1.core-device']);
        Route::get('/sync/smart-rules', [SyncController::class, 'smartRules'])
            ->middleware(['throttle:api-edge', 'api.v1.edge:sync:read', 'api.v1.core-device']);
        Route::get('/sync/automations', [SyncController::class, 'automations'])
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

        Route::get('/smart-rules', [SmartRuleController::class, 'index'])
            ->middleware(['throttle:api-read', 'api.v1.access:automation:read']);
        Route::post('/smart-rules', [SmartRuleController::class, 'store'])
            ->middleware(['throttle:api-write', 'api.v1.access:automation:write']);
        Route::get('/smart-rules/{rule_uuid}', [SmartRuleController::class, 'show'])
            ->middleware(['throttle:api-read', 'api.v1.access:automation:read']);
        Route::patch('/smart-rules/{rule_uuid}', [SmartRuleController::class, 'update'])
            ->middleware(['throttle:api-write', 'api.v1.access:automation:write']);
        Route::delete('/smart-rules/{rule_uuid}', [SmartRuleController::class, 'destroy'])
            ->middleware(['throttle:api-write', 'api.v1.access:automation:write']);

        Route::get('/alerts', [AlertController::class, 'index'])
            ->middleware(['throttle:api-read', 'api.v1.access:alert:read']);
        Route::post('/alerts/acknowledgements', [AlertController::class, 'acknowledgeOpen'])
            ->middleware(['throttle:api-write', 'api.v1.access:alert:acknowledge']);
        Route::post('/alerts/{alert_uuid}/acknowledgements', [AlertController::class, 'acknowledge'])
            ->middleware(['throttle:api-write', 'api.v1.access:alert:acknowledge']);

        Route::post('/camera-sessions', [CameraSessionController::class, 'store'])
            ->middleware(['throttle:api-physical', 'api.v1.access:camera:read']);
        Route::delete('/camera-sessions/{session_uuid}', [CameraSessionController::class, 'destroy'])
            ->middleware(['throttle:api-physical', 'api.v1.access:camera:read']);
        Route::get('/camera/demand', [CameraSessionController::class, 'demand'])
            ->middleware(['throttle:api-edge', 'api.v1.edge:camera:publish', 'api.v1.core-device']);
    });
