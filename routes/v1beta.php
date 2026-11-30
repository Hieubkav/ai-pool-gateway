<?php

use App\Http\Controllers\Api\GeminiController;
use Illuminate\Support\Facades\Route;

Route::post('/models/{model}:generateContent', [GeminiController::class, 'generateContent'])
    ->where('model', '[A-Za-z0-9._-]+');
