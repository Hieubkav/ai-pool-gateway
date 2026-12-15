<?php

namespace App\Services\Gateway\Stages;

use App\Services\Gateway\GatewayContext;
use App\Services\Satek\SatekQueryNormalizerService;

/**
 * Selective System-1 LLM Query Normalization Stage:
 * Runs ONLY when Vietnamese phonotactics detects a suspected typo/Telex glitch outside tenant KB vocab.
 * Enriches `$context->satekCtx` with `normalized_user_message` so FAQ Cache, FastRouter, CloudRAG,
 * and the Main LLM all operate on the clean intended meaning while keeping raw logs intact.
 */
class QueryNormalizationStage
{
    public function __construct(
        private readonly SatekQueryNormalizerService $normalizer,
    ) {}

    /**
     * @return array<string, mixed>|null Always returns null (enrichment stage, never short-circuits)
     */
    public function handle(GatewayContext $context): ?array
    {
        if (! $context->isSatek()) {
            return null;
        }

        $result = $this->normalizer->normalizeIfNeeded($context->satekCtx);
        if (! $result['suspected_typo']) {
            return null;
        }

        $context->satekCtx['suspected_typo'] = true;
        $context->satekCtx['typo_repaired'] = $result['repaired'];
        $context->satekCtx['typo_normalizer_key'] = $result['key_name'];

        if ($result['repaired'] && $result['normalized'] !== '') {
            $context->satekCtx['normalized_user_message'] = $result['normalized'];
        }

        return null;
    }
}
