<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CfRequestLog;
use App\Models\SimulatorProfile;
use App\Models\WidgetClient;
use App\Services\Cloudflare\CfKeyPoolService;
use App\Services\Cloudflare\LunaBillingSettingsService;
use App\Services\Cloudflare\PoolKey;
use App\Services\Gateway\GatewayConstantsInspectorService;
use App\Services\Gateway\GatewayRulesInspectorService;
use App\Services\Satek\ReplyPostProcessors\ToneWarmthGuardProcessor;
use App\Services\Satek\ToneWarmthSettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Laravel\Sanctum\PersonalAccessToken;

class DashboardController extends Controller
{
    public function index(
        Request $request,
        CfKeyPoolService $pool,
        GatewayRulesInspectorService $rulesInspector,
        GatewayConstantsInspectorService $constantsInspector,
        LunaBillingSettingsService $lunaBilling,
        ToneWarmthSettingsService $toneWarmthSettings,
    ): View
    {
        $poolKeys = $pool->allKeys()->map(function (PoolKey $key) use ($pool): array {
            $stats = $pool->statsOf($key);
            $usage = $pool->usageOf($key);

            return [
                'provider' => $key->provider,
                'provider_label' => $key->providerLabel(),
                'source' => $key->source,
                'name' => $key->name,
                'account_id_masked' => $key->maskedAccountId(),
                'token_masked' => $key->maskedToken(),
                'status' => $pool->statusOf($key),
                'success_count' => $stats['success_count'],
                'failure_count' => $stats['failure_count'],
                'unit' => $usage['unit'],
                'used' => $usage['used'],
                'limit' => $usage['limit'],
                'tokens_used' => $usage['tokens_used'],
                'tokens_limit' => $usage['tokens_limit'],
                'neurons_used' => $usage['neurons_used'],
                'neurons_limit' => $usage['neurons_limit'],
                'cost_usd' => $usage['cost_usd'] ?? 0.0,
                'cost_vnd' => $usage['cost_vnd'] ?? 0,
                'budget_usd' => $usage['budget_usd'] ?? 0.0,
                'budget_vnd' => $usage['budget_vnd'] ?? 0,
                'remaining_vnd' => $usage['remaining_vnd'] ?? 0,
                'usage_percent' => $usage['percent'],
                'usage_state' => $usage['state'],
                'last_used_at' => $stats['last_used_at'],
                'last_error_code' => $stats['last_error_code'],
            ];
        });

        $poolUsage = $pool->poolUsageSummary();

        $today = CarbonImmutable::now('UTC')->toDateString();
        $cache = config('cloudflare.cache_store') ? Cache::store(config('cloudflare.cache_store')) : Cache::store();

        $widgets = WidgetClient::query()->latest('id')->get()->map(function (WidgetClient $widget) use ($cache, $today): WidgetClient {
            $widget->setAttribute('today_requests', (int) $cache->get("cf_widget:daily:{$widget->id}:{$today}", 0));

            return $widget;
        });

        $apiTokens = PersonalAccessToken::query()
            ->with('tokenable')
            ->latest('id')
            ->get();

        $logSearch = trim((string) $request->query('q', ''));
        $logStatus = (string) $request->query('status', 'all');
        $logPerPage = (string) $request->query('per_page', '25');
        $allowedRanges = ['1h', '1d', '7d', '30d', '1y', 'all'];
        $rawRange = (string) $request->query('range', 'all');
        $logRange = in_array($rawRange, $allowedRanges, true) ? $rawRange : 'all';

        $rawDateFrom = trim((string) $request->query('date_from', ''));
        $rawDateTo = trim((string) $request->query('date_to', ''));
        $logDateFrom = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDateFrom) === 1 ? $rawDateFrom : '';
        $logDateTo = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDateTo) === 1 ? $rawDateTo : '';

        if ($logDateFrom !== '' && $logDateTo !== '' && $logDateFrom > $logDateTo) {
            [$logDateFrom, $logDateTo] = [$logDateTo, $logDateFrom];
        }

        $logsQuery = CfRequestLog::query()
            ->with('widgetClient')
            ->latest('id');

        if ($logStatus === '200') {
            $logsQuery->where('status_code', 200);
        } elseif ($logStatus === 'error') {
            $logsQuery->where('status_code', '!=', 200);
        }

        $appTz = (string) config('app.timezone', 'UTC');
        $vnTz = 'Asia/Ho_Chi_Minh';

        if ($logDateFrom !== '' || $logDateTo !== '') {
            $logRange = 'custom';
            if ($logDateFrom !== '') {
                $fromBound = CarbonImmutable::createFromFormat('Y-m-d', $logDateFrom, $vnTz)
                    ->startOfDay()
                    ->setTimezone($appTz);
                $logsQuery->where('created_at', '>=', $fromBound);
            }
            if ($logDateTo !== '') {
                $toBound = CarbonImmutable::createFromFormat('Y-m-d', $logDateTo, $vnTz)
                    ->endOfDay()
                    ->setTimezone($appTz);
                $logsQuery->where('created_at', '<=', $toBound);
            }
        } elseif ($logRange !== 'all') {
            $now = CarbonImmutable::now($appTz);
            $since = match ($logRange) {
                '1h' => $now->subHour(),
                '1d' => $now->subDay(),
                '7d' => $now->subWeek(),
                '30d' => $now->subMonth(),
                '1y' => $now->subYear(),
                default => null,
            };
            if ($since !== null) {
                $logsQuery->where('created_at', '>=', $since);
            }
        }

        if ($logSearch !== '') {
            $like = '%'.$logSearch.'%';
            $logsQuery->where(function ($query) use ($like): void {
                $query->where('response_text', 'like', $like)
                    ->orWhere('request_messages', 'like', $like)
                    ->orWhere('cf_key_label', 'like', $like)
                    ->orWhere('token_name', 'like', $like)
                    ->orWhere('error_message', 'like', $like)
                    ->orWhereHas('widgetClient', fn ($q) => $q->where('name', 'like', $like));
            });
        }

        $pageSize = match ($logPerPage) {
            '50' => 50,
            '100' => 100,
            'all' => min(max((clone $logsQuery)->count(), 1), 500),
            default => 25,
        };

        $totalLogsCount = CfRequestLog::query()->count();
        $recentLogs = $logsQuery->paginate($pageSize)->withQueryString();

        $allowedTabs = ['pool', 'logs', 'widgets', 'tokens', 'simulator', 'rules', 'constants', 'rag', 'settings'];
        $requestedTab = (string) ($request->query('tab') ?: session('active_tab', ''));
        if (! in_array($requestedTab, $allowedTabs, true)) {
            $hasLogQuery = $request->hasAny(['q', 'status', 'per_page', 'page', 'range', 'date_from', 'date_to']);
            $requestedTab = $hasLogQuery ? 'logs' : 'pool';
        }

        $simulatorProfiles = collect();
        $activeSimulatorProfile = null;
        if (Schema::hasTable('simulator_profiles')) {
            SimulatorProfile::ensureStarterProfile();
            $simulatorProfiles = SimulatorProfile::query()->latest('updated_at')->latest('id')->get();
            $requestedProfileId = $request->query('profile');
            if (is_numeric($requestedProfileId)) {
                $activeSimulatorProfile = $simulatorProfiles->firstWhere('id', (int) $requestedProfileId);
            }
        }

        return view('admin.dashboard', [
            'activeTab' => $requestedTab,
            'poolKeys' => $poolKeys,
            'poolUsage' => $poolUsage,
            'widgets' => $widgets,
            'apiTokens' => $apiTokens,
            'recentLogs' => $recentLogs,
            'totalLogsCount' => $totalLogsCount,
            'simulatorProfiles' => $simulatorProfiles,
            'activeSimulatorProfile' => $activeSimulatorProfile,
            'logSearch' => $logSearch,
            'logStatus' => $logStatus,
            'logPerPage' => in_array($logPerPage, ['25', '50', '100', 'all'], true) ? $logPerPage : '25',
            'logRange' => $logRange,
            'logDateFrom' => $logDateFrom,
            'logDateTo' => $logDateTo,
            'baseUrl' => rtrim($request->getSchemeAndHttpHost(), '/'),
            'defaultModel' => config('cloudflare.default_model'),
            'poolStrategy' => $pool->activeStrategy(),
            'rulesSnapshot' => $rulesInspector->snapshot($pool),
            'constantsSnapshot' => $constantsInspector->snapshot(),
            'lunaSettings' => $lunaBilling->get(),
            'toneWarmthSettings' => $toneWarmthSettings->get(),
            'toneWarmthRules' => ToneWarmthGuardProcessor::describeRules(),
            'toneWarmthSamples' => ToneWarmthGuardProcessor::sampleComparisons(),
        ]);
    }
}
