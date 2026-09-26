<?php

use App\Http\Controllers\ChatifyPatchController;
use Chatify\Http\Controllers\MessagesController as ChatifyMessagesController;
use Illuminate\Support\Facades\Route;

// The package applies the configured prefix and authenticated middleware.
Route::get('/', [ChatifyMessagesController::class, 'index'])
    ->name(config('chatify.routes.prefix'));

Route::post('/idInfo', [ChatifyMessagesController::class, 'idFetchData']);

Route::post('/sendMessage', [ChatifyMessagesController::class, 'send'])->name('send.message');
Route::post('/fetchMessages', [ChatifyMessagesController::class, 'fetch'])->name('fetch.messages');

Route::get('/download/{fileName}', [ChatifyMessagesController::class, 'download'])
    ->name(config('chatify.attachments.download_route_name'));

Route::post('/chat/auth', [ChatifyMessagesController::class, 'pusherAuth'])->name('pusher.auth');

Route::post('/makeSeen', [ChatifyMessagesController::class, 'seen'])->name('messages.seen');
Route::get('/getContacts', [ChatifyMessagesController::class, 'getContacts'])->name('contacts.get');
Route::post('/updateContacts', [ChatifyMessagesController::class, 'updateContactItem'])->name('contacts.update');
Route::post('/star', [ChatifyMessagesController::class, 'favorite'])->name('star');
Route::post('/favorites', [ChatifyMessagesController::class, 'getFavorites'])->name('favorites');

Route::get('/search', [ChatifyMessagesController::class, 'search'])->name('search');
Route::post('/shared', [ChatifyMessagesController::class, 'sharedPhotos'])->name('shared');

Route::post('/deleteConversation', [ChatifyMessagesController::class, 'deleteConversation'])
    ->name('conversation.delete');

Route::post('/deleteMessage', [ChatifyPatchController::class, 'deleteMessage'])
    ->name('message.delete');

Route::post('/updateSettings', [ChatifyMessagesController::class, 'updateSettings'])->name('avatar.update');
Route::post('/setActiveStatus', [ChatifyMessagesController::class, 'setActiveStatus'])->name('activeStatus.set');

Route::get('/group/{id}', [ChatifyMessagesController::class, 'index'])->name('group');
Route::get('/{id}', [ChatifyMessagesController::class, 'index'])->name('user');
