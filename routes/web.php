<?php

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Models\WidgetClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('demo');
});

Route::get('/demo', function (Request $request) {
    $requestedCode = trim((string) $request->query('code', ''));
    $isSatekMode = $request->query('mode') === 'satek';

    $widget = $requestedCode !== ''
        ? WidgetClient::where('site_code', $requestedCode)->first()
        : WidgetClient::where('is_active', true)->orderBy('id')->first();

    if (! $widget && $isSatekMode && $requestedCode !== '') {
        $widget = new WidgetClient([
            'name' => 'Satek CRM Live',
            'site_code' => $requestedCode,
            'is_active' => true,
        ]);
    }

    return view('demo', [
        'widget' => $widget,
        'isSatekMode' => $isSatekMode,
    ]);
})->name('demo');

Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.submit');

    Route::middleware('admin')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

        Route::post('/pool/reset', [DashboardController::class, 'resetPool'])->name('pool.reset');
        Route::post('/pool/strategy', [DashboardController::class, 'updateStrategy'])->name('pool.strategy');

        Route::post('/local-ai', [DashboardController::class, 'updateLocalAi'])->name('local.update');
        Route::post('/local-ai/test', [DashboardController::class, 'testLocalAi'])->name('local.test');

        Route::post('/widgets', [DashboardController::class, 'storeWidget'])->name('widgets.store');
        Route::put('/widgets/{widget}', [DashboardController::class, 'updateWidget'])->name('widgets.update');
        Route::post('/widgets/{widget}/toggle', [DashboardController::class, 'toggleWidget'])->name('widgets.toggle');
        Route::post('/widgets/{widget}/rotate', [DashboardController::class, 'rotateWidgetCode'])->name('widgets.rotate');
        Route::delete('/widgets/{widget}', [DashboardController::class, 'deleteWidget'])->name('widgets.delete');

        Route::post('/tokens', [DashboardController::class, 'storeApiToken'])->name('tokens.store');
        Route::delete('/tokens/{id}', [DashboardController::class, 'deleteApiToken'])->name('tokens.delete');
    });
});
