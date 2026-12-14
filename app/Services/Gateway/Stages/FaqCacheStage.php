<?php

namespace App\Services\Gateway\Stages;

use App\Services\Gateway\GatewayContext;
use App\Services\Gateway\GatewayLogger;
use App\Services\Satek\SatekFaqCacheService;

class FaqCacheStage
{
    public function __construct(
        private readonly SatekFaqCacheService $faqCache,
        private readonly GatewayLogger $logger,
    ) {}

    /**
     * @return array{ok: bool, status: int, data: array<string, mixed>, key_name: string}|null
     */
    public function handle(GatewayContext $context): ?array
    {
        if (! $context->isSatek()) {
            return null;
        }

        $startedAt = hrtime(true);
        $cached = $this->faqCache->lookup($context->satekCtx, $context->payload);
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
            reasoningText: "FAQ cache hit ({$matchType}) #{$cached['cache_id']} (similarity: {$cached['similarity']})",
        );

        return [
            'ok' => true,
            'status' => 200,
            'data' => $body,
            'key_name' => $keyLabel,
        ];
    }
}
