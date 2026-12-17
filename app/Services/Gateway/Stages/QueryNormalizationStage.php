<?php

namespace App\Services\Gateway\Stages;

use App\Services\Gateway\GatewayContext;
use App\Services\Gateway\GatewayLogger;
use App\Services\Satek\SatekChatGuardService;
use App\Services\Satek\SatekFaqCacheService;
use App\Services\Satek\SatekFastRouterService;
use App\Services\Satek\SatekQueryNormalizerService;

/**
 * F3 — Selective System-1 LLM (20B / Luna không thinking) Full-Sentence Vietnamese Normalization Stage:
 *  - Skips clean accented Vietnamese & English at 0ms.
 *  - Normalizes accentless / Telex / teencode messages into standard Vietnamese.
 *  - Immediately runs a 0.05ms Security Guardrail re-lint + 1ms Exact Cache / Deterministic re-check
 *    (and writes a `faq_alias` pointer so future identical typos hit F2 in 0ms without calling 20B).
 */
class QueryNormalizationStage
{
    private readonly SatekChatGuardService $satekGuard;

    private readonly SatekFaqCacheService $faqCache;

    private readonly SatekFastRouterService $fastRouter;

    private readonly GatewayLogger $logger;

    public function __construct(
        private readonly SatekQueryNormalizerService $normalizer,
        ?SatekChatGuardService $satekGuard = null,
        ?SatekFaqCacheService $faqCache = null,
        ?SatekFastRouterService $fastRouter = null,
        ?GatewayLogger $logger = null,
    ) {
        $this->satekGuard = $satekGuard ?? app(SatekChatGuardService::class);
        $this->faqCache = $faqCache ?? app(SatekFaqCacheService::class);
        $this->fastRouter = $fastRouter ?? app(SatekFastRouterService::class);
        $this->logger = $logger ?? app(GatewayLogger::class);
    }

    /**
     * @return array{ok: bool, status: int, data: array<string, mixed>, key_name: string}|null
     */
    public function handle(GatewayContext $context): ?array
    {
        if (! $context->isSatek()) {
            return null;
        }

        $startedAt = hrtime(true);
        $result = $this->normalizer->normalizeIfNeeded($context->satekCtx);
        if (! $result['suspected_typo']) {
            $context->addTrace('F3', 'Tầng 1', 'Chuẩn hóa tiếng Việt chọn lọc (20B / Luna fast)', 'skipped', GatewayContext::elapsedMs($startedAt), 0, 0.0, 'Gate 0ms', 'Bỏ qua 0ms — câu hỏi đã chuẩn tiếng Việt có dấu / tiếng Anh', [
                'suspected_typo' => false,
            ]);

            return null;
        }

        $context->satekCtx['suspected_typo'] = true;
        $context->satekCtx['typo_repaired'] = $result['repaired'];
        $context->satekCtx['typo_normalizer_key'] = $result['key_name'];
        $normTokens = (int) ($result['tokens'] ?? 0);
        $normKey = (string) ($result['key_name'] ?? 'gpt-oss-20b');

        if (! $result['repaired'] || $result['normalized'] === '') {
            $context->addTrace('F3', 'Tầng 1', 'Chuẩn hóa tiếng Việt chọn lọc (20B / Luna fast)', 'passed', GatewayContext::elapsedMs($startedAt), $normTokens, 0.0, $normKey, 'Đã kiểm tra lỗi gõ nhưng giữ nguyên câu gốc (fail-open)', [
                'raw' => (string) ($context->satekCtx['latest_user_message'] ?? ''),
                'from_cache' => ! empty($result['from_cache']),
            ]);

            return null;
        }

        $normalized = $result['normalized'];
        $rawOriginal = (string) ($context->satekCtx['latest_user_message'] ?? '');
        $context->satekCtx['normalized_user_message'] = $normalized;

        // 1. 0.05ms Post-Normalization Security Guardrail Re-lint (catches obfuscated/typo prompt injections)
        if (config('cloudflare.fast_path_injection_shield', true) && $this->satekGuard->isHardSecurityAttack($normalized)) {
            $context->satekCtx['is_prompt_injection'] = true;
            $context->satekCtx['is_hard_security_attack'] = true;

            $body = $this->satekGuard->buildFastPathRefusalBody($context->satekCtx, $context->payload, 'security');
            $content = is_string($body['choices'][0]['message']['content'] ?? null)
                ? $body['choices'][0]['message']['content']
                : null;
            $elapsed = max(1, GatewayContext::elapsedMs($startedAt));

            $context->addTrace('F3', 'Tầng 1', 'Chuẩn hóa tiếng Việt chọn lọc (20B / Luna fast)', 'blocked', $elapsed, $normTokens, 0.0, $normKey, "Dịch xong phát hiện Injection ẩn → chặn ngay sau Re-lint", [
                'raw' => $rawOriginal,
                'normalized' => $normalized,
            ]);

            $this->logger->record(
                context: $context,
                keyLabel: 'shield:injection',
                model: $context->resolvedModel,
                statusCode: 200,
                usage: is_array($body['usage'] ?? null) ? $body['usage'] : null,
                durationMs: $elapsed,
                errorMessage: null,
                responseText: $content,
                reasoningText: "[F3 Post-Norm SecurityShield blocked obfuscated injection after normalizing to: \"{$normalized}\"]",
            );

            return [
                'ok' => true,
                'status' => 200,
                'data' => $body,
                'key_name' => 'shield:injection',
            ];
        }

        // 2. 0ms Deterministic Re-check on normalized Vietnamese (e.g. "cam on shop nhiu" -> "Cảm ơn shop nhiều")
        $det = $this->fastRouter->evaluateDeterministic($context->payload, $context->satekCtx);
        if ($det !== null && ! empty($det['handled']) && is_array($det['body'] ?? null)) {
            $keyLabel = (string) ($det['route_key'] ?? 'router:fast');
            $body = $det['body'];
            $content = is_string($body['choices'][0]['message']['content'] ?? null)
                ? $body['choices'][0]['message']['content']
                : null;
            $elapsed = max(1, GatewayContext::elapsedMs($startedAt));

            $context->addTrace('F3', 'Tầng 1', 'Chuẩn hóa tiếng Việt chọn lọc (20B / Luna fast)', 'hit', $elapsed, $normTokens, 0.0, "{$normKey} → {$keyLabel}", "Chuẩn hóa \"{$rawOriginal}\" → \"{$normalized}\" và khớp Fast-Path {$keyLabel}", [
                'raw' => $rawOriginal,
                'normalized' => $normalized,
                'route_key' => $keyLabel,
            ]);

            $this->logger->record(
                context: $context,
                keyLabel: $keyLabel,
                model: $context->resolvedModel,
                statusCode: 200,
                usage: is_array($body['usage'] ?? null) ? $body['usage'] : null,
                durationMs: $elapsed,
                errorMessage: null,
                responseText: $content,
                reasoningText: "[F3 Post-Norm {$keyLabel}: \"{$normalized}\"]",
            );

            return [
                'ok' => true,
                'status' => 200,
                'data' => $body,
                'key_name' => $keyLabel,
            ];
        }

        // 3. ~1ms Local Exact FAQ Cache Re-check (automatically writes `faq_alias` pointer on hit!)
        $cached = $this->faqCache->lookupLocalOnly($context->satekCtx, $context->payload);
        if ($cached !== null) {
            $body = $cached['body'];
            $content = is_string($body['choices'][0]['message']['content'] ?? null)
                ? $body['choices'][0]['message']['content']
                : null;
            $matchType = (string) ($cached['match_type'] ?? 'exact');
            $keyLabel = $matchType === 'semantic' ? 'cache:faq_semantic' : 'cache:faq';
            $elapsed = max(1, GatewayContext::elapsedMs($startedAt));

            $context->addTrace('F3', 'Tầng 1', 'Chuẩn hóa tiếng Việt chọn lọc (20B / Luna fast)', 'hit', $elapsed, $normTokens, 0.0, "{$normKey} → {$keyLabel}", "Chuẩn hóa \"{$rawOriginal}\" → \"{$normalized}\" → trúng Cache #{$cached['cache_id']} (+lưu Alias)", [
                'raw' => $rawOriginal,
                'normalized' => $normalized,
                'cache_id' => $cached['cache_id'],
            ]);

            $this->logger->record(
                context: $context,
                keyLabel: $keyLabel,
                model: $context->resolvedModel,
                statusCode: 200,
                usage: is_array($body['usage'] ?? null) ? $body['usage'] : null,
                durationMs: $elapsed,
                errorMessage: null,
                responseText: $content,
                reasoningText: "F3 Post-Norm FAQ cache hit ({$matchType}) #{$cached['cache_id']} (similarity: {$cached['similarity']}) · normalized: \"{$normalized}\"",
            );

            return [
                'ok' => true,
                'status' => 200,
                'data' => $body,
                'key_name' => $keyLabel,
            ];
        }

        $normEngine = ! empty($result['from_cache'])
            ? 'cache:norm (10p)'
            : (! empty($result['is_luna'])
                ? "GPT-6 Luna (none · {$normKey})"
                : "Model nhẹ 20B ({$normKey})");

        $context->addTrace('F3', 'Tầng 1', 'Chuẩn hóa tiếng Việt chọn lọc (20B / Luna fast)', 'executed', max(1, GatewayContext::elapsedMs($startedAt)), $normTokens, 0.0, $normEngine, "Đã sửa: \"{$rawOriginal}\" → \"{$normalized}\"", [
            'raw' => $rawOriginal,
            'normalized' => $normalized,
            'from_cache' => ! empty($result['from_cache']),
            'model' => (string) ($result['model'] ?? ''),
        ]);

        return null;
    }
}
