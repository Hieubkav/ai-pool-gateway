<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WidgetClient;
use App\Services\Cloudflare\CfGatewayService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;

class WidgetController extends Controller
{
    public function config(Request $request): JsonResponse
    {
        $resolved = $this->resolveAndAuthorizeWidget($request);
        if ($resolved instanceof JsonResponse) {
            return $resolved;
        }

        return response()->json([
            'bot_name' => $resolved->bot_name,
            'welcome_message' => $resolved->welcome_message,
            'placeholder_text' => $resolved->placeholder_text,
            'primary_color' => $resolved->primary_color,
            'position' => $resolved->position,
        ]);
    }

    public function chat(Request $request, CfGatewayService $gateway): JsonResponse
    {
        $widget = $this->resolveAndAuthorizeWidget($request);
        if ($widget instanceof JsonResponse) {
            return $widget;
        }

        $validator = Validator::make($request->all(), [
            'messages' => ['required', 'array', 'min:1', 'max:24'],
            'messages.*.role' => ['required', 'string', 'in:user,assistant'],
            'messages.*.content' => ['required', 'string', 'min:1', 'max:4000'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'error' => $validator->errors()->first(),
            ], 422);
        }

        $cache = $this->cache();
        $now = CarbonImmutable::now('UTC');
        $dailyKey = "cf_widget:daily:{$widget->id}:{$now->toDateString()}";

        if ($widget->daily_limit > 0) {
            $usedToday = (int) $cache->get($dailyKey, 0);
            if ($usedToday >= $widget->daily_limit) {
                return response()->json([
                    'error' => 'Website này đã đạt giới hạn lượt chat trong ngày.',
                ], 429);
            }
        }

        $messages = [];
        if (is_string($widget->system_prompt) && trim($widget->system_prompt) !== '') {
            $messages[] = [
                'role' => 'system',
                'content' => trim($widget->system_prompt),
            ];
        }

        foreach ($validator->validated()['messages'] as $msg) {
            $messages[] = [
                'role' => $msg['role'],
                'content' => $msg['content'],
            ];
        }

        $result = $gateway->chatCompletions(
            payload: [
                'model' => config('cloudflare.default_model'),
                'messages' => $messages,
                'reasoning_effort' => $widget->reasoning_effort ?: config('cloudflare.default_reasoning_effort', 'low'),
            ],
            widgetClient: $widget,
        );

        if (! $result['ok']) {
            $message = $result['data']['error']['message'] ?? 'Không thể kết nối AI lúc này.';

            return response()->json(['error' => $message], $result['status']);
        }

        $cache->add($dailyKey, 0, $now->addDay()->startOfDay());
        $cache->increment($dailyKey);

        $widget->forceFill([
            'request_count' => $widget->request_count + 1,
            'last_used_at' => $now,
        ])->save();

        $reply = (string) ($result['data']['choices'][0]['message']['content'] ?? '');

        return response()->json([
            'reply' => $reply,
            'model' => $result['data']['model'] ?? config('cloudflare.default_model'),
            'pool_key' => $result['key_name'] ?? null,
            'usage' => $result['data']['usage'] ?? null,
        ]);
    }

    private function resolveAndAuthorizeWidget(Request $request): WidgetClient|JsonResponse
    {
        $code = trim((string) ($request->header('X-Widget-Code')
            ?: $request->input('code')
            ?: $request->query('code')));

        if ($code === '') {
            return response()->json(['error' => 'Thiếu mã widget (code).'], 401);
        }

        $widget = WidgetClient::query()->where('site_code', $code)->first();
        if (! $widget || ! $widget->is_active) {
            return response()->json(['error' => 'Mã widget không hợp lệ hoặc đã bị tạm tắt.'], 403);
        }

        $origin = $request->header('Origin');
        $referer = $request->header('Referer');

        $isLoopbackWithoutHeaders = $origin === null
            && $referer === null
            && $widget->allow_localhost
            && in_array($request->ip(), ['127.0.0.1', '::1'], true);

        if (! $isLoopbackWithoutHeaders && ! $widget->isOriginAllowed($origin, $referer)) {
            return response()->json(['error' => 'Domain này chưa được cấp phép sử dụng mã widget.'], 403);
        }

        return $widget;
    }

    private function cache(): CacheRepository
    {
        $store = config('cloudflare.cache_store');

        return $store ? Cache::store($store) : Cache::store();
    }
}
