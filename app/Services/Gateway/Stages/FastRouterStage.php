<?php

namespace App\Services\Gateway\Stages;

use App\Services\Gateway\GatewayContext;
use App\Services\Gateway\GatewayLogger;
use App\Services\Satek\SatekFastRouterService;

class FastRouterStage
{
    public function __construct(
        private readonly SatekFastRouterService $fastRouter,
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
        // Deterministic fast-paths already ran in F2 (and re-ran after F3 normalization), so F4 runs the unified 1-call Batch Reranker directly.
        $hints = $this->fastRouter->evaluate($context->payload, $context->satekCtx, runDeterministic: false);
        $context->gatekeeperHints = $hints;
        $durationMs = max(1, GatewayContext::elapsedMs($startedAt));
        $neurons = (float) ($hints['neurons'] ?? 0.0);
        $rerankerEngine = '@cf/baai/bge-reranker-base'.(! empty($hints['reranker_key']) ? " ({$hints['reranker_key']})" : '');

        if (empty($hints['handled']) || ! is_array($hints['body'] ?? null)) {
            $scopeScore = (float) ($hints['max_scope_score'] ?? 0.0);
            $scopeDetermined = ! empty($hints['scope_determined']);
            $fileCount = count(is_array($hints['file_scores'] ?? null) ? $hints['file_scores'] : []);
            $qnaCount = count(is_array($hints['qna_scores'] ?? null) ? $hints['qna_scores'] : []);
            $summary = $scopeDetermined
                ? sprintf('Trượt Q&A/Cache · Điểm Scope=%.3f (%d file · %d Q&A) → chuyển F5/F6', $scopeScore, $fileCount, $qnaCount)
                : 'Reranker hết quota / fail-open → chuyển F5/F6 (BM25 + Fallback Luna none)';

            $context->addTrace('F4', 'Tầng 2', '1-Call Batch Reranker (Q&A · Semantic Cache · File)', $scopeDetermined ? 'executed' : 'skipped', $durationMs, 0, $neurons, $rerankerEngine, $summary, [
                'max_scope_score' => round($scopeScore, 4),
                'scope_determined' => $scopeDetermined,
                'scored_files' => $fileCount,
                'scored_qna' => $qnaCount,
                'kb_overlap' => ! empty($hints['has_kb_overlap']),
                'business_cue' => ! empty($hints['has_business_cue']),
            ]);

            return null;
        }

        $keyLabel = (string) ($hints['route_key'] ?? 'router:fast');
        $body = $hints['body'];
        $content = is_string($body['choices'][0]['message']['content'] ?? null)
            ? $body['choices'][0]['message']['content']
            : null;

        $context->addTrace('F4', 'Tầng 2', '1-Call Batch Reranker (Q&A · Semantic Cache · File)', 'hit', $durationMs, 0, $neurons, "{$rerankerEngine} → {$keyLabel}", (string) ($hints['reason'] ?? "Trúng {$keyLabel} (0 LLM tok)"), [
            'route_key' => $keyLabel,
            'max_scope_score' => round((float) ($hints['max_scope_score'] ?? 0.0), 4),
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
            reasoningText: is_string($hints['reason'] ?? null) ? $hints['reason'] : null,
        );

        return [
            'ok' => true,
            'status' => 200,
            'data' => $body,
            'key_name' => $keyLabel,
        ];
    }
}
