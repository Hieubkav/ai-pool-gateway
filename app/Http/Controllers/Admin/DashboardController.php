<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CfRequestLog;
use App\Models\User;
use App\Models\WidgetClient;
use App\Services\Cloudflare\CfKeyPoolService;
use App\Services\Cloudflare\PoolKey;
use App\Services\LocalAi\LocalAiSettingsService;
use App\Services\LocalAi\LocalGatewayService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Laravel\Sanctum\PersonalAccessToken;

class DashboardController extends Controller
{
    public function index(Request $request, CfKeyPoolService $pool, LocalAiSettingsService $localSettings): View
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
        $logPerPage = (string) $request->query('per_page', 'all');

        $logsQuery = CfRequestLog::query()
            ->with('widgetClient')
            ->latest('id');

        if ($logStatus === '200') {
            $logsQuery->where('status_code', 200);
        } elseif ($logStatus === 'error') {
            $logsQuery->where('status_code', '!=', 200);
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

        $totalMatchingLogs = (clone $logsQuery)->count();
        $pageSize = match ($logPerPage) {
            '25' => 25,
            '50' => 50,
            '100' => 100,
            default => min(max($totalMatchingLogs, 1), 500),
        };

        $recentLogs = $logsQuery->paginate($pageSize)->withQueryString();

        $baseUrl = rtrim($request->getSchemeAndHttpHost(), '/');

        return view('admin.dashboard', [
            'poolKeys' => $poolKeys,
            'poolUsage' => $poolUsage,
            'widgets' => $widgets,
            'apiTokens' => $apiTokens,
            'recentLogs' => $recentLogs,
            'logSearch' => $logSearch,
            'logStatus' => $logStatus,
            'logPerPage' => $logPerPage,
            'baseUrl' => $baseUrl,
            'defaultModel' => config('cloudflare.default_model'),
            'poolStrategy' => $pool->activeStrategy(),
            'localAi' => [
                'model_id' => config('cloudflare.local_model_id', 'vitrasau-local'),
                'engine' => $localSettings->activeEngine(),
                'default_knowledge' => $localSettings->defaultKnowledge(),
                'diagnostics' => $localSettings->diagnostics(),
            ],
        ]);
    }

    public function storeWidget(Request $request): RedirectResponse
    {
        $data = $this->validateWidget($request);

        $widget = WidgetClient::create([
            ...$data,
            'site_code' => WidgetClient::generateSiteCode(),
            'is_active' => true,
        ]);

        return redirect()
            ->route('admin.dashboard')
            ->with('success', "Đã tạo key CDN cho [{$widget->name}]: {$widget->site_code}");
    }

    public function updateWidget(Request $request, WidgetClient $widget): RedirectResponse
    {
        $data = $this->validateWidget($request, $widget);
        $data['is_active'] = $request->boolean('is_active');

        $widget->update($data);

        return redirect()
            ->route('admin.dashboard')
            ->with('success', "Đã cập nhật cấu hình CDN [{$widget->name}].");
    }

    public function toggleWidget(WidgetClient $widget): RedirectResponse
    {
        $widget->update(['is_active' => ! $widget->is_active]);

        $state = $widget->is_active ? 'bật' : 'tạm tắt';

        return redirect()
            ->route('admin.dashboard')
            ->with('success', "Đã {$state} key CDN [{$widget->name}].");
    }

    public function rotateWidgetCode(WidgetClient $widget): RedirectResponse
    {
        $widget->update(['site_code' => WidgetClient::generateSiteCode()]);

        return redirect()
            ->route('admin.dashboard')
            ->with('success', "Đã xoay mã nhúng mới cho [{$widget->name}]: {$widget->site_code}");
    }

    public function deleteWidget(WidgetClient $widget): RedirectResponse
    {
        $name = $widget->name;
        $widget->delete();

        return redirect()
            ->route('admin.dashboard')
            ->with('success', "Đã xóa key CDN [{$name}].");
    }

    public function storeApiToken(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token_name' => ['required', 'string', 'max:80'],
        ]);

        $user = User::firstOrCreate(
            ['email' => 'api@local.test'],
            [
                'name' => 'API Client',
                'password' => Str::random(32),
            ]
        );

        $token = $user->createToken($validated['token_name']);

        return redirect()
            ->route('admin.dashboard')
            ->with('new_api_token', $token->plainTextToken)
            ->with('success', "Đã tạo API Token [{$validated['token_name']}]. Hãy copy ngay, hệ thống chỉ hiển thị 1 lần.");
    }

    public function deleteApiToken(int $id): RedirectResponse
    {
        PersonalAccessToken::query()->whereKey($id)->delete();

        return redirect()
            ->route('admin.dashboard')
            ->with('success', 'Đã thu hồi API Token.');
    }

    public function resetPool(CfKeyPoolService $pool): RedirectResponse
    {
        $count = $pool->resetAll();

        return redirect()
            ->route('admin.dashboard')
            ->with('success', "Đã reset trạng thái cooldown/exhausted cho {$count} key trong pool.");
    }

    public function updateStrategy(Request $request, CfKeyPoolService $pool): RedirectResponse
    {
        $validated = $request->validate([
            'strategy' => ['required', 'string', Rule::in(CfKeyPoolService::STRATEGIES)],
        ]);

        $pool->setStrategy($validated['strategy']);

        return redirect()
            ->route('admin.dashboard')
            ->with('success', "Đã chuyển chiến lược chia tải pool sang [{$validated['strategy']}].");
    }

    public function updateLocalAi(
        Request $request,
        CfKeyPoolService $pool,
        LocalAiSettingsService $localSettings,
    ): RedirectResponse {
        $validated = $request->validate([
            'strategy' => ['nullable', 'string', Rule::in(CfKeyPoolService::STRATEGIES)],
            'engine' => ['required', 'string', Rule::in(LocalAiSettingsService::ENGINES)],
            'default_knowledge' => ['nullable', 'string', 'max:20000'],
            'llama_bin' => ['nullable', 'string', 'max:500'],
            'llama_model' => ['nullable', 'string', 'max:500'],
        ]);

        if (! empty($validated['strategy'])) {
            $pool->setStrategy($validated['strategy']);
        }

        $localSettings->setEngine($validated['engine']);
        $localSettings->setDefaultKnowledge((string) ($validated['default_knowledge'] ?? ''));

        if ($request->hasAny(['llama_bin', 'llama_model'])) {
            $localSettings->setLlamaPaths(
                $validated['llama_bin'] ?? null,
                $validated['llama_model'] ?? null,
            );
        }

        return redirect()
            ->route('admin.dashboard')
            ->with('success', 'Đã lưu cấu hình điều phối chủ động & Model Nhà Làm.');
    }

    public function testLocalAi(
        Request $request,
        LocalGatewayService $localGateway,
    ): JsonResponse {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
            'engine' => ['nullable', 'string', Rule::in(LocalAiSettingsService::ENGINES)],
            'system_prompt' => ['nullable', 'string', 'max:20000'],
            'simulate_satek' => ['nullable', 'boolean'],
        ]);

        $messages = [];
        $systemPrompt = trim((string) ($validated['system_prompt'] ?? ''));
        if ($systemPrompt !== '') {
            $messages[] = ['role' => 'system', 'content' => $systemPrompt];
        }
        $messages[] = ['role' => 'user', 'content' => $validated['message']];

        $payload = [
            'model' => 'default',
            'messages' => $messages,
        ];

        $simulateSatek = $request->boolean('simulate_satek', true);
        if ($simulateSatek) {
            $payload['response_format'] = [
                'type' => 'json_schema',
                'json_schema' => [
                    'name' => 'chat_response',
                    'strict' => true,
                    'schema' => [
                        'type' => 'object',
                        'properties' => [
                            'reply' => ['type' => 'string'],
                            'name' => ['type' => ['string', 'null']],
                            'phone' => ['type' => ['string', 'null']],
                            'summary' => ['type' => ['string', 'null']],
                        ],
                        'required' => ['reply', 'name', 'phone', 'summary'],
                        'additionalProperties' => false,
                    ],
                ],
            ];
        }

        $result = $localGateway->chatCompletions(
            payload: $payload,
            tokenName: 'admin-local-test',
            forcedEngine: $validated['engine'] ?? null,
        );

        $rawContent = (string) ($result['data']['choices'][0]['message']['content'] ?? '');
        $parsedJson = $simulateSatek ? json_decode($rawContent, true) : null;

        return response()->json([
            'ok' => $result['ok'],
            'key_name' => $result['key_name'],
            'model' => $result['data']['model'] ?? null,
            'raw_content' => $rawContent,
            'parsed' => is_array($parsedJson) ? $parsedJson : null,
            'usage' => $result['data']['usage'] ?? null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateWidget(Request $request, ?WidgetClient $existing = null): array
    {
        $positionInput = (string) $request->input('position', 'bottom-right');
        if ($positionInput === 'bottom_right') {
            $positionInput = 'bottom-right';
        } elseif ($positionInput === 'bottom_left') {
            $positionInput = 'bottom-left';
        }
        $request->merge(['position' => $positionInput]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'allowed_domains' => ['nullable', 'string', 'max:2000'],
            'bot_name' => ['nullable', 'string', 'max:80'],
            'welcome_message' => ['nullable', 'string', 'max:500'],
            'placeholder_text' => ['nullable', 'string', 'max:150'],
            'primary_color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'position' => ['nullable', 'string', 'in:bottom-right,bottom-left'],
            'system_prompt' => ['nullable', 'string', 'max:4000'],
            'reasoning_effort' => ['required', 'string', 'in:low,medium,high'],
            'daily_limit' => ['required', 'integer', 'min:0', 'max:1000000'],
        ]);

        $botName = trim((string) ($validated['bot_name'] ?? '')) ?: ($existing?->bot_name ?: 'Trợ lý AI');
        $welcomeMessage = trim((string) ($validated['welcome_message'] ?? '')) ?: ($existing?->welcome_message ?: 'Xin chào! Tôi có thể giúp gì cho bạn hôm nay?');
        $placeholder = trim((string) ($validated['placeholder_text'] ?? '')) ?: ($existing?->placeholder_text ?: 'Nhập câu hỏi của bạn...');
        $primaryColor = ($validated['primary_color'] ?? null) ?: ($existing?->primary_color ?: '#2563eb');
        $position = ($validated['position'] ?? null) ?: ($existing?->position ?: 'bottom-right');

        $baseChatbox = $existing?->resolvedChatboxConfig() ?? WidgetClient::defaultChatboxConfig();
        $baseChatbox['brandColor'] = $primaryColor;
        $baseChatbox['position'] = $position === 'bottom-left' ? 'bottom_left' : 'bottom_right';
        $baseChatbox['assistantName'] = $botName;
        $baseChatbox['welcomeMessage'] = $welcomeMessage;
        $baseChatbox['inputPlaceholder'] = $placeholder;

        return [
            'name' => $validated['name'],
            'widget_id' => $existing?->widget_id ?: (Str::slug($validated['name']) ?: null),
            'allowed_domains' => $validated['allowed_domains'] ?? null,
            'allow_localhost' => $request->boolean('allow_localhost'),
            'bot_name' => $botName,
            'welcome_message' => $welcomeMessage,
            'placeholder_text' => $placeholder,
            'primary_color' => $primaryColor,
            'position' => $position,
            'chatbox_config' => $baseChatbox,
            'system_prompt' => $validated['system_prompt'] ?? null,
            'reasoning_effort' => $validated['reasoning_effort'],
            'daily_limit' => (int) $validated['daily_limit'],
        ];
    }
}
