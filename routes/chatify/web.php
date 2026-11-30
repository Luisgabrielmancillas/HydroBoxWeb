<?php

use App\Http\Controllers\ChatController;
use Illuminate\Support\Facades\Route;

// Chatify owns the prefix and the authenticated middleware. These routes use
// its message and favorite records with HydroBox's conversation policy.
Route::get('/', [ChatController::class, 'index'])->name(config('chatify.routes.prefix'));
Route::get('/download/{fileName}', [ChatController::class, 'download'])
    ->where('fileName', '[A-Za-z0-9][A-Za-z0-9._-]*')->name(config('chatify.attachments.download_route_name'));
Route::get('/{id}', [ChatController::class, 'index'])->whereNumber('id')->name('user');
Route::get('/{id}/mensajes', [ChatController::class, 'messages'])->whereNumber('id')->name('chat.messages');
Route::post('/{id}/mensajes', [ChatController::class, 'send'])->whereNumber('id')->name('chat.send');
Route::delete('/{id}/mensajes/{message}', [ChatController::class, 'destroy'])
    ->whereNumber('id')->whereUuid('message')->name('chat.delete');
Route::post('/{id}/favorito', [ChatController::class, 'favorite'])->whereNumber('id')->name('chat.favorite');
