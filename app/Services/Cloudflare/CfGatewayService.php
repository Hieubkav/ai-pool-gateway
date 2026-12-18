<?php

namespace App\Services\Cloudflare;

use App\Models\User;
use App\Models\WidgetClient;
use App\Services\Gateway\GatewayContext;
use App\Services\Gateway\Stages\AbuseBurstStage;
use App\Services\Gateway\Stages\FaqCacheStage;
use App\Services\Gateway\Stages\FastRouterStage;
use App\Services\Gateway\Stages\QueryNormalizationStage;
use App\Services\Gateway\Stages\SecurityAndMediaStage;
use App\Services\Gateway\Stages\UpstreamExecutionStage;
use App\Services\Satek\SatekChatGuardService;

class CfGatewayService
{
    private readonly QueryNormalizationStage $queryNormalizationStage;

    public function __construct(
        private readonly CloudflareAiClient $client,
        private readonly SatekChatGuardService $satekGuard,
        private readonly SecurityAndMediaStage $securityAndMediaStage,
        private readonly FaqCacheStage $faqCacheStage,
        private readonly AbuseBurstStage $abuseBurstStage,
        private readonly FastRouterStage $fastRouterStage,
        private readonly UpstreamExecutionStage $upstreamStage,
        ?QueryNormalizationStage $queryNormalizationStage = null,
    ) {
        $this->queryNormalizationStage = $queryNormalizationStage ?? app(QueryNormalizationStage::class);
    }

    /**
     * Execute a chat completion request through the ordered F0 -> F8 Gateway pipeline:
     *  - F0: SatekChatGuardService::analyze() (FE headers, lead, security, length, kb_hash)
     *  - F1: SecurityAndMediaStage (Guardrail + Length + Session Dual RateLimit + Media-Only)
     *  - F2: FaqCacheStage (0ms Fast-Path + Exact Hash / Alias Pointer / Local Token Cache BEFORE 20B)
     *  - Burst: AbuseBurstStage (Uncached duplicate spam burst shield BEFORE 20B & Reranker)
     *  - F3: QueryNormalizationStage (Selective 20B full-sentence VI normalization + re-lint + re-check)
     *  - F4: FastRouterStage (Unified 1-call Batch Reranker <= 48 slots: Q&A + Semantic Cache + Files/Scope)
     *  - F5-F8: UpstreamExecutionStage (Scope-based Context & Tier Routing + Unified Audit + Post-Processors + defer)
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $options
     * @return array{ok: bool, status: int, data: array<string, mixed>, key_name?: string}
     */
    public function chatCompletions(
        array $payload,
        ?User $user = null,
        ?string $tokenName = null,
        ?WidgetClient $widgetClient = null,
        ?string $sessionKey = null,
        bool $withTrace = false,
        array $options = [],
    ): array {
        $f0Start = hrtime(true);
        $satekCtx = $this->satekGuard->analyze($payload, $options);
        if (! empty($options['bypass_faq_cache'])) {
            $satekCtx['bypass_faq_cache'] = true;
        }
        if (! empty($options['force_llm'])) {
            $satekCtx['force_llm'] = true;
        }
        $collectTrace = $withTrace || (bool) config('cloudflare.log_requests', true);

        $context = new GatewayContext(
            payload: $payload,
            resolvedModel: $this->client->resolveModel($payload['model'] ?? null),
            satekCtx: $satekCtx,
            user: $user,
            tokenName: $tokenName,
            widgetClient: $widgetClient,
            sessionKey: $sessionKey,
            traceEnabled: $collectTrace,
        );

        if ($collectTrace) {
            $kbHashShort = substr((string) ($satekCtx['kb_hash'] ?? ''), 0, 8) ?: 'none';
            $latestMsg = (string) ($satekCtx['latest_user_message'] ?? '');
            $leadParts = array_filter([
                ! empty($satekCtx['effective_name']) ? 'Tên: '.$satekCtx['effective_name'] : null,
                ! empty($satekCtx['effective_phone']) ? 'SĐT: '.$satekCtx['effective_phone'] : null,
            ]);
            $context->addTrace('F0', 'Tầng 1', 'Input & Lazy Header FE (kb_hash)', 'passed', GatewayContext::elapsedMs($f0Start), 0, 0.0, 'Lazy Tier 1 (0ms)', sprintf('Ngôn ngữ: %s · %d ký tự · Hash #%s%s', strtoupper((string) ($satekCtx['language'] ?? 'vi')), mb_strlen($latestMsg, 'UTF-8'), $kbHashShort, $leadParts !== [] ? ' · '.implode(', ', $leadParts) : ''), [
                'language' => (string) ($satekCtx['language'] ?? 'vi'),
                'chars' => mb_strlen($latestMsg, 'UTF-8'),
                'kb_hash_short' => $kbHashShort,
                'style' => (string) ($satekCtx['parsed']['response_style'] ?? 'friendly'),
                'register' => (string) ($satekCtx['parsed']['pronoun_register'] ?? 'warm'),
            ]);
        }

        $stages = [
            $this->securityAndMediaStage,
            $this->faqCacheStage,
            $this->abuseBurstStage,
            $this->queryNormalizationStage,
            $this->fastRouterStage,
        ];

        foreach ($stages as $stage) {
            $shortCircuit = $stage->handle($context);
            if ($shortCircuit !== null) {
                if ($withTrace) {
                    $shortCircuit['trace'] = $context->finalizeTrace((string) ($shortCircuit['key_name'] ?? 'none'));
                }

                return $shortCircuit;
            }
        }

        $outcome = $this->upstreamStage->handle($context);
        if ($withTrace) {
            $outcome['trace'] = $context->finalizeTrace((string) ($outcome['key_name'] ?? 'none'));
        }

        return $outcome;
    }
}
