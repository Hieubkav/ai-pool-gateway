<?php

namespace App\Services\Gateway\Stages;

use App\Services\Gateway\GatewayContext;
use App\Services\Gateway\GatewayLogger;
use App\Services\Satek\SatekFaqCacheService;
use App\Services\Satek\SatekFastRouterService;

/**
 * F2 — 0ms Fast-Path (Greeting/Thanks/Handoff/Lead) + Exact Hash & Alias Cache Stage (BEFORE 20B Normalization).
 * Handles clean hits in ~1ms with 0 LLM tokens and 0 external HTTP calls.
 */
class FaqCacheStage
{
    private readonly SatekFastRouterService $fastRouter;

    public function __construct(
        private readonly SatekFaqCacheService $faqCache,
        private readonly GatewayLogger $logger,
        ?SatekFastRouterService $fastRouter = null,
    ) {
        $this->fastRouter = $fastRouter ?? app(SatekFastRouterService::class);
    }

    /**
     * @return array{ok: bool, status: int, data: array<string, mixed>, key_name: string}|null
     */
    public function handle(GatewayContext $context): ?array
    {
        $startedAt = hrtime(true);

        // 1. 0ms Deterministic Fast-Path (greeting / thanks / handoff / lead-only) BEFORE 20B normalization
        if ($context->isSatek() && empty($context->satekCtx['force_llm'])) {
            $det = $this->fastRouter->evaluateDeterministic($context->payload, $context->satekCtx);
            if ($det !== null && ! empty($det['handled']) && is_array($det['body'] ?? null)) {
                $durationMs = max(1, GatewayContext::elapsedMs($startedAt));
                $keyLabel = (string) ($det['route_key'] ?? 'router:fast');
                $body = $det['body'];
                $content = is_string($body['choices'][0]['message']['content'] ?? null)
                    ? $body['choices'][0]['message']['content']
                    : null;

                $context->addTrace('F2', 'Tầng 1', 'Chào·SĐT & Exact/Alias Hash (trước 20B)', 'hit', $durationMs, 0, 0.0, $keyLabel, "Trúng Fast-Path 0ms ({$keyLabel}) → trả ngay 0 tok", [
                    'route_key' => $keyLabel,
                    'source' => 'Deterministic PHP Wrapper',
                ]);

                $this->logger->record(
                    context: $context,
                    keyLabel: $keyLabel,
                    model: $context->resolvedModel,
                    statusCode: 200,
                    usage: is_array($body['usage'] ?? null) ? $body['usage'] : null,
                    durationMs: $durationMs,
                    errorMessage: null,
                    responseText: $content,
                    reasoningText: is_string($det['reason'] ?? null) ? $det['reason'] : null,
                );

                return [
                    'ok' => true,
                    'status' => 200,
                    'data' => $body,
                    'key_name' => $keyLabel,
                ];
            }
        }

        // 2. 0ms Local FAQ Cache (Exact Hash + Alias Pointer + Strict Token Match; supports both Satek & CDN Widgets)
        // If FastRouter (F4) is explicitly disabled, allow standalone semantic reranker fallback here.
        if (! empty($context->satekCtx['bypass_faq_cache'])) {
            $context->addTrace('F2', 'Tầng 1', 'Chào·SĐT & Exact/Alias Hash (trước 20B)', 'skipped', GatewayContext::elapsedMs($startedAt), 0, 0.0, 'Bypass Cache (A/B Test)', 'Bỏ qua Cache để so sánh trực tiếp bằng token thật', [
                'cache_checked' => false,
                'bypass_faq_cache' => true,
            ]);

            return null;
        }

        $allowStandaloneRerank = ! config('cloudflare.fast_router_enabled', true);
        $cached = $allowStandaloneRerank
            ? $this->faqCache->lookup($context->satekCtx, $context->payload, allowSemanticRerank: true)
            : $this->faqCache->lookupLocalOnly($context->satekCtx, $context->payload);

        if ($cached === null) {
            $context->addTrace('F2', 'Tầng 1', 'Chào·SĐT & Exact/Alias Hash (trước 20B)', 'passed', GatewayContext::elapsedMs($startedAt), 0, 0.0, 'FAQ 7d + Alias', 'Trượt Fast-Path & Exact Hash → đi tiếp sang F3', [
                'cache_checked' => true,
                'result' => 'miss',
            ]);

            return null;
        }

        $durationMs = max(1, GatewayContext::elapsedMs($startedAt));
        $body = $cached['body'];
        $content = is_string($body['choices'][0]['message']['content'] ?? null)
            ? $body['choices'][0]['message']['content']
            : null;
        $matchType = (string) ($cached['match_type'] ?? 'exact');
        $keyLabel = $matchType === 'semantic' ? 'cache:faq_semantic' : 'cache:faq';

        $context->addTrace('F2', 'Tầng 1', 'Chào·SĐT & Exact/Alias Hash (trước 20B)', 'hit', $durationMs, 0, (float) ($body['usage']['neurons'] ?? 0.0), $keyLabel, "Trúng Cache DB #{$cached['cache_id']} ({$matchType}, sim={$cached['similarity']}) → trả ngay 0 LLM tok", [
            'cache_id' => $cached['cache_id'],
            'match_type' => $matchType,
            'similarity' => $cached['similarity'],
        ]);

        $this->logger->record(
            context: $context,
            keyLabel: $keyLabel,
            model: $context->resolvedModel,
            statusCode: 200,
            usage: is_array($body['usage'] ?? null) ? $body['usage'] : null,
            durationMs: $durationMs,
            errorMessage: null,
            responseText: $content,
            reasoningText: "F2 FAQ cache hit ({$matchType}) #{$cached['cache_id']} (similarity: {$cached['similarity']})",
        );

        return [
            'ok' => true,
            'status' => 200,
            'data' => $body,
            'key_name' => $keyLabel,
        ];
    }
}
