<?php

use App\Http\Controllers\Api\SharedChatController;
use Illuminate\Support\Facades\Route;

Route::prefix('shared/chats')->group(function () {
    Route::get('/config', [SharedChatController::class, 'config']);
    Route::get('/{chatId}/messages', [SharedChatController::class, 'messages'])
        ->whereNumber('chatId');
    Route::post('/{chatId}/messages', [SharedChatController::class, 'storeMessage'])
        ->whereNumber('chatId');
});

Route::post('/media', [SharedChatController::class, 'uploadMedia']);
