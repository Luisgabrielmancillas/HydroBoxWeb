<?php

use App\Http\Controllers\ChatBadgeController;
use App\Http\Controllers\ComparacionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GestionController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\HortalizasController;
use App\Http\Controllers\NotificacionController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ScadaController;
use App\Http\Controllers\TranslateController;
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

    Route::post('/traducir', [TranslateController::class, 'traducir'])
        ->middleware('throttle:web-utility')
        ->name('traducir');
    Route::get('/notificaciones', [NotificacionController::class, 'obtenerNotificaciones'])
        ->middleware('throttle:web-utility')
        ->name('notificaciones.obtener');

    Route::prefix('gestionusuarios')->name('gestion.')->middleware(['admin'])->group(function () {
        Route::get('/', [GestionController::class, 'index'])->name('index');
        Route::get('/table', [GestionController::class, 'table'])->name('table');
        Route::put('/{user}/accept', [GestionController::class, 'accept'])->name('accept');
        Route::put('/{user}/activate', [GestionController::class, 'activate'])->name('activate');
        Route::put('/{user}/suspend', [GestionController::class, 'suspend'])->name('suspend');
        Route::delete('/{user}', [GestionController::class, 'reject'])->name('reject');
    });

    Route::prefix('scada')->group(function () {
        Route::get('/', [ScadaController::class, 'index'])->name('scada.index');
        Route::get('/block', [ScadaController::class, 'block'])->name('scada.block');
        Route::get('/actuators/states', [ScadaController::class, 'actuatorStates'])->name('scada.states');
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
