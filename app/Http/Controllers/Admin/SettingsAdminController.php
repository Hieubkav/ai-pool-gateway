<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SimulatorProfile;
use App\Services\Cloudflare\CfGatewayService;
use App\Services\Cloudflare\CfKeyPoolService;
use App\Services\Cloudflare\LunaBillingSettingsService;
use App\Services\Cloudflare\PoolCacheKeys;
use App\Services\Satek\ToneWarmthSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SettingsAdminController extends Controller
{
    public function updateLunaBilling(
        Request $request,
        LunaBillingSettingsService $billing,
        CfKeyPoolService $pool,
        PoolCacheKeys $cacheKeys,
    ): RedirectResponse {
        if ($request->boolean('reset_defaults')) {
            $billing->resetToEnvDefaults($pool->allKeys(), $cacheKeys);

            return redirect()
                ->route('admin.dashboard', ['tab' => 'settings'])
                ->with('success', 'Đã khôi phục cài đặt ngân sách & đơn giá Luna về giá trị mặc định trong .env.');
        }

        $validated = $request->validate([
            'budget_usd' => ['required', 'numeric', 'min:0.01', 'max:100000'],
            'usd_to_vnd' => ['required', 'integer', 'min:1000', 'max:100000'],
            'budget_since' => ['nullable', 'date_format:Y-m-d'],
            'price_input_per_1m' => ['required', 'numeric', 'min:0', 'max:1000'],
            'price_cached_input_per_1m' => ['required', 'numeric', 'min:0', 'max:1000'],
            'price_output_per_1m' => ['required', 'numeric', 'min:0', 'max:1000'],
        ]);

        $billing->save($validated, $pool->allKeys(), $cacheKeys);

        $budgetUsd = number_format((float) $validated['budget_usd'], 2);
        $budgetVnd = number_format((int) round((float) $validated['budget_usd'] * (int) $validated['usd_to_vnd']), 0, ',', '.');

        return redirect()
            ->route('admin.dashboard', ['tab' => 'settings'])
            ->with('success', "Đã lưu cài đặt ngân sách Luna (\${$budgetUsd} ≈ {$budgetVnd}đ) vào cơ sở dữ liệu.");
    }

    public function updateToneWarmth(
        Request $request,
        ToneWarmthSettingsService $toneWarmth,
    ): RedirectResponse|JsonResponse {
        if ($request->boolean('reset_defaults')) {
            $toneWarmth->resetToDefaults();
            $fresh = $toneWarmth->get();

            if ($request->expectsJson()) {
                return response()->json(['ok' => true, 'settings' => $fresh, 'message' => 'Đã khôi phục cấu hình sự "Ngoan" về mặc định.']);
            }

            return redirect()
                ->route('admin.dashboard', ['tab' => 'settings'])
                ->with('success', 'Đã khôi phục cấu hình hiệu đính sự "Ngoan" (F6 + F7b) về mặc định.');
        }

        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'mode' => ['nullable', 'string', 'in:balanced,gentle'],
        ]);

        $toneWarmth->save([
            'enabled' => (bool) $validated['enabled'],
            'mode' => (string) ($validated['mode'] ?? $toneWarmth->mode()),
        ]);

        $fresh = $toneWarmth->get();
        $stateText = $fresh['enabled'] ? 'ĐÃ BẬT' : 'ĐÃ TẮT';
        $modeLabel = $fresh['mode'] === ToneWarmthSettingsService::MODE_GENTLE ? 'Ấm áp CSKH' : 'Cân bằng';
        $msg = "Hiệu đính sự \"Ngoan\" (F6 + F7b): {$stateText} ({$modeLabel}).";

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'settings' => $fresh, 'message' => $msg]);
        }

        return redirect()
            ->route('admin.dashboard', ['tab' => 'settings'])
            ->with('success', $msg);
    }

    /**
     * Real-token A/B live comparison: executes the exact F0->F8 gateway pipeline TWICE with real upstream LLM tokens
     * (Run A: Tone Warmth OFF vs Run B: Tone Warmth ON), bypassing FAQ cache so both sides reflect authentic model output.
     */
    public function compareToneWarmth(
        Request $request,
        CfGatewayService $gateway,
        CfKeyPoolService $pool,
        LunaBillingSettingsService $billing,
        SimulatorAdminController $simulatorController,
        ToneWarmthSettingsService $toneWarmth,
    ): JsonResponse {
        $validated = $request->validate([
            'message' => ['required', 'string', 'min:2', 'max:600'],
            'profile_id' => ['nullable', 'integer'],
            'pronoun_override' => ['nullable', 'string', 'in:keep,formal_peer,warm,formal_corp,casual'],
            'mode' => ['nullable', 'string', 'in:balanced,gentle'],
        ]);

        $profile = ! empty($validated['profile_id'])
            ? SimulatorProfile::query()->find((int) $validated['profile_id'])
            : SimulatorProfile::query()->latest('updated_at')->latest('id')->first();

        $cfg = $profile !== null
            ? $profile->toEditorArray()
            : [
                'role' => 'Trợ lý tư vấn khách hàng',
                'pronoun' => 'Tôi/ Bạn (Trang Trọng, tiêu chuẩn)',
                'tone' => 'friendly',
                'responseLength' => '2',
                'temperature' => 0.3,
                'reasoningEffort' => 'low',
                'fallbackAction' => 'staff',
                'businessGuidance' => '0% bịa đặt. Chỉ tư vấn đúng tài liệu doanh nghiệp.',
                'useKnowledge' => true,
                'useQa' => true,
                'qnaItems' => [],
                'kbFiles' => [],
            ];

        $pronounOverride = (string) ($validated['pronoun_override'] ?? 'keep');
        if ($pronounOverride !== 'keep') {
            $cfg['pronoun'] = match ($pronounOverride) {
                'warm' => 'Em/ Anh-Chị (Thân mật, CSKH)',
                'formal_corp' => 'Chúng tôi/ Quý khách (Doanh nghiệp)',
                'casual' => 'Mình/ Bạn (Thân thiện, trẻ trung)',
                default => 'Tôi/ Bạn (Trang Trọng, tiêu chuẩn)',
            };
        }

        $systemPrompt = $simulatorController->buildSatekSystemPrompt($cfg);
        $userMessage = trim((string) $validated['message']);
        $mode = (string) ($validated['mode'] ?? $toneWarmth->mode());

        $basePayload = [
            'model' => (string) config('cloudflare.default_model'),
            'temperature' => (float) ($cfg['temperature'] ?? 0.3),
            'reasoning_effort' => (string) ($cfg['reasoningEffort'] ?? 'low'),
            'response_format' => [
                'type' => 'json_schema',
                'json_schema' => [
                    'name' => 'satek_structured_reply',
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
            ],
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userMessage],
            ],
        ];

        $runOff = $this->executeVariant($gateway, $billing, $basePayload, false, $mode, 'admin-warmth-ab:off');
        $runOn = $this->executeVariant($gateway, $billing, $basePayload, true, $mode, 'admin-warmth-ab:on');

        return response()->json([
            'ok' => $runOff['ok'] && $runOn['ok'],
            'message' => $userMessage,
            'profile_name' => $profile?->name ?? 'Hồ sơ mặc định',
            'pronoun_used' => (string) ($cfg['pronoun'] ?? ''),
            'mode' => $mode,
            'off' => $runOff,
            'on' => $runOn,
            'pool_usage' => $pool->poolUsageSummary(),
        ], ($runOff['ok'] || $runOn['ok']) ? 200 : 502);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function executeVariant(
        CfGatewayService $gateway,
        LunaBillingSettingsService $billing,
        array $payload,
        bool $enabled,
        string $mode,
        string $tokenName,
    ): array {
        $startedAt = hrtime(true);
        $res = $gateway->chatCompletions(
            payload: $payload,
            user: null,
            tokenName: $tokenName,
            widgetClient: null,
            sessionKey: 'ab_'.($enabled ? 'on' : 'off').'_'.bin2hex(random_bytes(4)),
            withTrace: true,
            options: [
                'tone_warmth_enabled' => $enabled,
                'tone_warmth_mode' => $mode,
                'bypass_faq_cache' => true,
                'force_llm' => true,
            ],
        );
        $durationMs = (int) max(1, round((hrtime(true) - $startedAt) / 1_000_000));

        if (! ($res['ok'] ?? false)) {
            $errMsg = (string) ($res['data']['error']['message'] ?? 'Không thể gọi AI upstream.');

            return [
                'ok' => false,
                'error' => $errMsg,
                'reply' => '',
                'duration_ms' => $durationMs,
                'usage' => null,
                'cost_vnd' => 0.0,
                'f7b_changes' => [],
            ];
        }

        $rawContent = (string) ($res['data']['choices'][0]['message']['content'] ?? '');
        $decoded = json_decode($rawContent, true);
        $reply = is_array($decoded) && is_string($decoded['reply'] ?? null)
            ? trim($decoded['reply'])
            : trim($rawContent);

        $usage = is_array($res['data']['usage'] ?? null) ? $res['data']['usage'] : [];
        $promptTok = (int) ($usage['prompt_tokens'] ?? 0);
        $completionTok = (int) ($usage['completion_tokens'] ?? 0);
        $totalTok = (int) ($usage['total_tokens'] ?? ($promptTok + $completionTok));
        $cachedTok = (int) ($usage['prompt_tokens_details']['cached_tokens'] ?? 0);
        $cacheWriteTok = (int) ($usage['prompt_tokens_details']['cache_write_tokens'] ?? 0);

        $modelUsed = (string) ($res['data']['model'] ?? config('cloudflare.default_model'));
        $isLuna = str_contains(strtolower($modelUsed), 'luna') || str_starts_with(strtoupper((string) ($res['key_name'] ?? '')), 'LUNA');

        $costVnd = 0.0;
        if ($isLuna && $totalTok > 0) {
            $ls = $billing->get();
            $uncachedPrompt = max(0, $promptTok - $cachedTok - $cacheWriteTok);
            $usd = ($uncachedPrompt * (float) $ls['price_input_per_1m'] / 1_000_000)
                + ($cachedTok * (float) $ls['price_cached_input_per_1m'] / 1_000_000)
                + ($cacheWriteTok * (float) $ls['price_input_per_1m'] * 1.25 / 1_000_000)
                + ($completionTok * (float) $ls['price_output_per_1m'] / 1_000_000);
            $costVnd = round($usd * (int) $ls['usd_to_vnd'], 2);
        }

        $f7bChanges = [];
        foreach ((array) ($res['trace']['steps'] ?? []) as $step) {
            if (($step['id'] ?? '') === 'F7' && is_array($step['details']['tone_warmth_changes'] ?? null)) {
                $f7bChanges = array_values(array_map('strval', $step['details']['tone_warmth_changes']));
                break;
            }
        }

        return [
            'ok' => true,
            'reply' => $reply,
            'model' => $modelUsed,
            'key_name' => (string) ($res['key_name'] ?? 'none'),
            'duration_ms' => $durationMs,
            'prompt_tokens' => $promptTok,
            'cached_tokens' => $cachedTok,
            'completion_tokens' => $completionTok,
            'total_tokens' => $totalTok,
            'is_luna' => $isLuna,
            'cost_vnd' => $costVnd,
            'f7b_changes' => $f7bChanges,
        ];
    }
}
