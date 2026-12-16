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
        if ($context->isSatek()) {
            $det = $this->fastRouter->evaluateDeterministic($context->payload, $context->satekCtx);
            if ($det !== null && ! empty($det['handled']) && is_array($det['body'] ?? null)) {
                $durationMs = max(1, GatewayContext::elapsedMs($startedAt));
                $keyLabel = (string) ($det['route_key'] ?? 'router:fast');
                $body = $det['body'];
                $content = is_string($body['choices'][0]['message']['content'] ?? null)
                    ? $body['choices'][0]['message']['content']
                    : null;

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
        $allowStandaloneRerank = ! config('cloudflare.fast_router_enabled', true);
        $cached = $allowStandaloneRerank
            ? $this->faqCache->lookup($context->satekCtx, $context->payload, allowSemanticRerank: true)
            : $this->faqCache->lookupLocalOnly($context->satekCtx, $context->payload);

        if ($cached === null) {
            return null;
        }

        $durationMs = max(1, GatewayContext::elapsedMs($startedAt));
        $body = $cached['body'];
        $content = is_string($body['choices'][0]['message']['content'] ?? null)
            ? $body['choices'][0]['message']['content']
            : null;
        $matchType = (string) ($cached['match_type'] ?? 'exact');
        $keyLabel = $matchType === 'semantic' ? 'cache:faq_semantic' : 'cache:faq';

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
