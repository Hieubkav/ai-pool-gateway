<?php

use App\Http\Controllers\Api\ChatCompletionController;
use App\Http\Controllers\Api\PoolController;
use App\Http\Controllers\Api\WidgetController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    $dbOk = true;
    try {
        DB::connection()->getPdo();
    } catch (Throwable) {
        $dbOk = false;
    }

    return response()->json([
        'status' => $dbOk ? 'ok' : 'degraded',
        'default_model' => config('cloudflare.default_model'),
        'database' => $dbOk ? 'connected' : 'error',
        'cache_store' => config('cloudflare.cache_store') ?: config('cache.default'),
    ], $dbOk ? 200 : 503);
});

Route::prefix('widget')->group(function () {
    Route::get('/config', [WidgetController::class, 'config']);
    Route::post('/chat', [WidgetController::class, 'chat']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', fn (Request $request) => $request->user());

    Route::post('/chat/completions', [ChatCompletionController::class, 'store']);
    Route::post('/v1/chat/completions', [ChatCompletionController::class, 'store']);

    Route::get('/models', [PoolController::class, 'models']);
    Route::get('/v1/models', [PoolController::class, 'models']);

    Route::get('/pool/status', [PoolController::class, 'status']);
});

Route::prefix('v1')->group(base_path('routes/v1.php'));
Route::prefix('v1beta')->group(base_path('routes/v1beta.php'));
