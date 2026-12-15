<?php

use App\Services\Gateway\GatewayMaintenanceService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('gateway:prune', function (GatewayMaintenanceService $maintenance) {
    $summary = $maintenance->runNow();
    $this->info(sprintf(
        'Pruned: faq_cache=%d, embeddings=%d, request_logs=%d, db_cache=%d',
        $summary['faq_cache'],
        $summary['embeddings'],
        $summary['request_logs'],
        $summary['db_cache'],
    ));
})->purpose('Prune expired FAQ cache, orphan chunk embeddings, old request logs, and stale DB cache rows');
