<?php

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\PoolAdminController;
use App\Http\Controllers\Admin\RagLabAdminController;
use App\Http\Controllers\Admin\RulesAdminController;
use App\Http\Controllers\Admin\SettingsAdminController;
use App\Http\Controllers\Admin\SimulatorAdminController;
use App\Http\Controllers\Admin\TokenAdminController;
use App\Http\Controllers\Admin\WidgetAdminController;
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

        Route::post('/pool/reset', [PoolAdminController::class, 'reset'])->name('pool.reset');
        Route::post('/pool/strategy', [PoolAdminController::class, 'updateStrategy'])->name('pool.strategy');

        Route::post('/widgets', [WidgetAdminController::class, 'store'])->name('widgets.store');
        Route::put('/widgets/{widget}', [WidgetAdminController::class, 'update'])->name('widgets.update');
        Route::post('/widgets/{widget}/toggle', [WidgetAdminController::class, 'toggle'])->name('widgets.toggle');
        Route::post('/widgets/{widget}/rotate', [WidgetAdminController::class, 'rotate'])->name('widgets.rotate');
        Route::delete('/widgets/{widget}', [WidgetAdminController::class, 'destroy'])->name('widgets.delete');

        Route::post('/tokens', [TokenAdminController::class, 'store'])->name('tokens.store');
        Route::delete('/tokens/{id}', [TokenAdminController::class, 'destroy'])->name('tokens.delete');

        Route::post('/simulator/profiles', [SimulatorAdminController::class, 'storeProfile'])->name('simulator.profiles.store');
        Route::put('/simulator/profiles/{profile}', [SimulatorAdminController::class, 'updateProfile'])->name('simulator.profiles.update');
        Route::post('/simulator/profiles/{profile}/duplicate', [SimulatorAdminController::class, 'duplicateProfile'])->name('simulator.profiles.duplicate');
        Route::delete('/simulator/profiles/{profile}', [SimulatorAdminController::class, 'destroyProfile'])->name('simulator.profiles.delete');
        Route::post('/simulator/profiles/{profile}/kb-files', [SimulatorAdminController::class, 'uploadKbFiles'])->name('simulator.profiles.kb.upload');
        Route::delete('/simulator/profiles/{profile}/kb-files/{fileId}', [SimulatorAdminController::class, 'deleteKbFile'])->name('simulator.profiles.kb.delete');
        Route::post('/simulator/profiles/{profile}/import', [SimulatorAdminController::class, 'importKnowledge'])->name('simulator.profiles.import');
        Route::get('/simulator/profiles/{profile}/export/qna', [SimulatorAdminController::class, 'exportQnaTxt'])->name('simulator.profiles.export.qna');
        Route::get('/simulator/profiles/{profile}/export/kb', [SimulatorAdminController::class, 'exportKbZip'])->name('simulator.profiles.export.kb');
        Route::get('/simulator/profiles/{profile}/export/bundle', [SimulatorAdminController::class, 'exportBundleJson'])->name('simulator.profiles.export.bundle');
        Route::post('/simulator/chat', [SimulatorAdminController::class, 'chat'])->name('simulator.chat');
        Route::post('/rules/test', [RulesAdminController::class, 'test'])->name('rules.test');
        Route::post('/rag/test', [RagLabAdminController::class, 'test'])->name('rag.test');
        Route::post('/rag/benchmark', [RagLabAdminController::class, 'benchmark'])->name('rag.benchmark');
        Route::post('/settings/luna-billing', [SettingsAdminController::class, 'updateLunaBilling'])->name('settings.luna');
        Route::post('/settings/tone-warmth', [SettingsAdminController::class, 'updateToneWarmth'])->name('settings.tone_warmth');
        Route::post('/settings/tone-warmth/compare', [SettingsAdminController::class, 'compareToneWarmth'])->name('settings.tone_warmth.compare');
    });
});
