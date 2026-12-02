<?php

use App\Http\Controllers\AlertViewController;
use App\Http\Controllers\AutomationViewController;
use App\Http\Controllers\ChatBadgeController;
use App\Http\Controllers\ComparacionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GestionController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\HortalizasController;
use App\Http\Controllers\NotificacionController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ScadaController;
use App\Http\Controllers\SmartRuleViewController;
use App\Http\Controllers\WelcomeController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    // Landing
    Route::get('/', [WelcomeController::class, 'index'])->name('landing');

    // Si alguien intenta /logout sin sesión
    Route::get('/logout', function () {
        return redirect()->route('login')->with('error', 'No tienes una sesión activa.');
    })->name('logout.get');
});

Route::middleware(['auth', 'active', 'verified'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/latest', [DashboardController::class, 'getLatestData'])->name('dashboard.latest');
    Route::get('/dashboard/chart-data', [DashboardController::class, 'getChartData'])->name('dashboard.chart');

    Route::get('/history', [HistoryController::class, 'index'])->name('history');
    Route::get('/history/data', [HistoryController::class, 'data'])->name('history.data');
    Route::get('/history/table', [HistoryController::class, 'table'])->name('history.table');
    Route::post('/history/export-pdf', [HistoryController::class, 'exportPdf'])
        ->middleware('chat.desktop')
        ->name('history.exportPdf');

    Route::get('/hortalizas', [HortalizasController::class, 'index'])->name('hortalizas');
    Route::post('/hortalizas/cambiar', [HortalizasController::class, 'cambiar'])
        ->middleware('admin')
        ->name('hortalizas.cambiar');
    Route::get('/hortalizas/seleccion-actual', [HortalizasController::class, 'current'])
        ->name('hortalizas.current');

    Route::get('/comparacion', [ComparacionController::class, 'index'])->name('comparacion');
    Route::get('/comparacion/block', [ComparacionController::class, 'block'])->name('comparacion.block');

    Route::get('/notificaciones', [NotificacionController::class, 'obtenerNotificaciones'])
        ->middleware('throttle:web-utility')
        ->name('notificaciones.obtener');

    Route::prefix('alertas')->name('alerts.')->group(function () {
        Route::get('/', [AlertViewController::class, 'index'])->middleware('can:view-alerts')->name('index');
        Route::get('/abiertas', [AlertViewController::class, 'openCount'])
            ->middleware(['can:view-alerts', 'throttle:web-utility'])->name('open-count');
        Route::post('/confirmar', [AlertViewController::class, 'acknowledgeOpen'])
            ->middleware(['can:acknowledge-alerts', 'throttle:api-write'])->name('acknowledge-open');
        Route::post('/{uuid}/confirmar', [AlertViewController::class, 'acknowledge'])->whereUuid('uuid')
            ->middleware(['can:acknowledge-alerts', 'throttle:api-write'])->name('acknowledge');
    });

    Route::prefix('gestionusuarios')->name('gestion.')->middleware(['admin'])->group(function () {
        Route::get('/', [GestionController::class, 'index'])->name('index');
        Route::get('/table', [GestionController::class, 'table'])->name('table');
        Route::put('/{user}/accept', [GestionController::class, 'accept'])->name('accept');
        Route::put('/{user}/activate', [GestionController::class, 'activate'])->name('activate');
        Route::put('/{user}/suspend', [GestionController::class, 'suspend'])->name('suspend');
        Route::delete('/{user}', [GestionController::class, 'reject'])->name('reject');
    });

    $definitionRoutes = function () {
        Route::get('/reglas-inteligentes', [SmartRuleViewController::class, 'index'])
            ->middleware('can:view-smart-rules')
            ->name('scada.smart-rules');
        Route::get('/automatizaciones', [AutomationViewController::class, 'index'])
            ->middleware('can:view-smart-rules')->name('scada.automations.index');
        Route::middleware(['can:manage-automation-definitions', 'throttle:api-write'])->group(function () {
            Route::get('/automatizaciones/nueva', [AutomationViewController::class, 'form'])->name('scada.automations.create');
            Route::post('/automatizaciones', [AutomationViewController::class, 'store'])->name('scada.automations.store');
            Route::get('/automatizaciones/{uuid}/editar', [AutomationViewController::class, 'form'])->whereUuid('uuid')->name('scada.automations.edit');
            Route::patch('/automatizaciones/{uuid}', [AutomationViewController::class, 'update'])->whereUuid('uuid')->name('scada.automations.update');
            Route::patch('/automatizaciones/{uuid}/estado', [AutomationViewController::class, 'state'])->whereUuid('uuid')->name('scada.automations.state');
            Route::delete('/automatizaciones/{uuid}', [AutomationViewController::class, 'destroy'])->whereUuid('uuid')->name('scada.automations.destroy');
            Route::get('/reglas-inteligentes/nueva', [SmartRuleViewController::class, 'form'])->name('scada.smart-rules.create');
            Route::post('/reglas-inteligentes', [SmartRuleViewController::class, 'store'])->name('scada.smart-rules.store');
            Route::get('/reglas-inteligentes/{uuid}/editar', [SmartRuleViewController::class, 'form'])->whereUuid('uuid')->name('scada.smart-rules.edit');
            Route::patch('/reglas-inteligentes/{uuid}', [SmartRuleViewController::class, 'update'])->whereUuid('uuid')->name('scada.smart-rules.update');
            Route::delete('/reglas-inteligentes/{uuid}', [SmartRuleViewController::class, 'destroy'])->whereUuid('uuid')->name('scada.smart-rules.destroy');
        });
    };
    Route::group([], $definitionRoutes);
    Route::prefix('scada')->name('legacy.')->group($definitionRoutes);

    Route::prefix('scada')->group(function () {
        Route::get('/', [ScadaController::class, 'index'])->name('scada.index');
        Route::get('/block', [ScadaController::class, 'block'])->name('scada.block');
        Route::get('/actuators/states', [ScadaController::class, 'actuatorStates'])->name('scada.states');
        Route::get('/dose/requests/{uuid}', [ScadaController::class, 'dosingRequest'])
            ->middleware('can:view-smart-rules')->whereUuid('uuid')->name('scada.dose.show');
        Route::post('/camera-sessions', [ScadaController::class, 'createCameraSession'])
            ->middleware('throttle:api-physical')
            ->name('scada.camera.store');
        Route::delete('/camera-sessions/{session_uuid}', [ScadaController::class, 'closeCameraSession'])
            ->middleware('throttle:api-physical')
            ->name('scada.camera.destroy');
    });

    Route::prefix('scada')->middleware(['admin'])->group(function () {
        Route::post('/dose/manual/start', [ScadaController::class, 'manualDoseStart'])->name('scada.dose.manual.start');
        Route::post('/dose/manual/stop', [ScadaController::class, 'manualDoseStop'])->name('scada.dose.manual.stop');
        Route::post('/actuators/toggle', [ScadaController::class, 'toggleActuator'])->name('scada.toggle');
    });

});

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::get('/chat/unread-count', [ChatBadgeController::class, 'count'])->name('chat.unread');
});

Route::fallback(function () {
    $msg = 'La ruta solicitada no está disponible.';

    return redirect()
        ->route(Auth::check() ? 'dashboard' : 'landing')
        ->with('error', $msg);
});

require __DIR__.'/auth.php';
