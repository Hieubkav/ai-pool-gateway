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
     * @return array{ok: bool, status: int, data: array<string, mixed>, key_name?: string}
     */
    public function chatCompletions(
        array $payload,
        ?User $user = null,
        ?string $tokenName = null,
        ?WidgetClient $widgetClient = null,
        ?string $sessionKey = null,
        bool $withTrace = false,
    ): array {
        $f0Start = hrtime(true);
        $satekCtx = $this->satekGuard->analyze($payload);

        $context = new GatewayContext(
            payload: $payload,
            resolvedModel: $this->client->resolveModel($payload['model'] ?? null),
            satekCtx: $satekCtx,
            user: $user,
            tokenName: $tokenName,
            widgetClient: $widgetClient,
            sessionKey: $sessionKey,
            traceEnabled: $withTrace,
        );

        if ($withTrace) {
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
                    $shortCircuit['trace'] = $this->finalizeTrace($context, $shortCircuit);
                }

                return $shortCircuit;
            }
        }

        $outcome = $this->upstreamStage->handle($context);
        if ($withTrace) {
            $outcome['trace'] = $this->finalizeTrace($context, $outcome);
        }

        return $outcome;
    }

    /**
     * Pad remaining unexecuted F0->F8 steps as `skipped` and compute real aggregate token/time/savings summary.
     *
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function finalizeTrace(GatewayContext $context, array $result): array
    {
        $catalog = [
            'F0' => ['Tầng 1', 'Input & Lazy Header FE (kb_hash)'],
            'F1' => ['Tầng 1', 'Chặn 0ms (Hack / Quá dài / Spam / Chỉ ảnh)'],
            'F2' => ['Tầng 1', 'Chào·SĐT & Exact/Alias Hash (trước 20B)'],
            'F3' => ['Tầng 1', 'Chuẩn hóa tiếng Việt chọn lọc (20B / Luna fast)'],
            'F4' => ['Tầng 2', '1-Call Batch Reranker (Q&A · Semantic Cache · File)'],
            'F5' => ['Tầng 2', 'Xây ngữ cảnh AI theo Scope (RAG + Q&A + Summary)'],
            'F6' => ['Tầng 3', 'Định tuyến & Gọi não AI theo Scope'],
            'F7' => ['Tầng 3', 'Hậu kiểm gộp (F7a Audit + F7b 4 Post-Processors)'],
            'F8' => ['Tầng 3', 'Chạy ngầm defer() sau HTTP 200 (0 Worker · 0 Cron)'],
        ];

        $byId = [];
        $exitStep = 'F8';
        foreach ($context->traceSteps as $step) {
            $byId[$step['id']] = $step;
            if (in_array($step['status'], ['blocked', 'hit'], true)) {
                $exitStep = $step['id'];
            }
        }

        $ordered = [];
        $totalTokens = 0;
        $totalNeurons = 0.0;
        $totalMs = 0;

        foreach ($catalog as $id => [$tier, $title]) {
            if (isset($byId[$id])) {
                $step = $byId[$id];
                $ordered[] = $step;
                $totalTokens += (int) ($step['tokens'] ?? 0);
                $totalNeurons += (float) ($step['neurons'] ?? 0.0);
                $totalMs += (int) ($step['duration_ms'] ?? 0);
            } elseif ($id === 'F8' && in_array($exitStep, ['F1', 'F2', 'F3', 'F4'], true)) {
                $ordered[] = [
                    'id' => 'F8',
                    'tier' => $tier,
                    'title' => $title,
                    'status' => 'deferred',
                    'duration_ms' => 0,
                    'tokens' => 0,
                    'neurons' => 0.0,
                    'engine' => 'Laravel defer()',
                    'summary' => "Ghi Log cho {$exitStep} · Lock 6h dọn DB ngầm (0 Worker · 0 Cron)",
                    'details' => ['cache_scheduled' => false],
                ];
            } else {
                $ordered[] = [
                    'id' => $id,
                    'tier' => $tier,
                    'title' => $title,
                    'status' => 'skipped',
                    'duration_ms' => 0,
                    'tokens' => 0,
                    'neurons' => 0.0,
                    'engine' => 'Bỏ qua',
                    'summary' => "Không cần chạy (đã kết thúc sớm ở {$exitStep} · 0 tok)",
                    'details' => [],
                ];
            }
        }

        $origSysTok = (int) ($context->ragMeta['original_tokens'] ?? 0);
        $compSysTok = (int) ($context->ragMeta['compressed_tokens'] ?? 0);
        $savedTokens = $origSysTok > $compSysTok ? ($origSysTok - $compSysTok) : 0;
        $savedPercent = $origSysTok > 0 && $savedTokens > 0
            ? (int) round(($savedTokens / $origSysTok) * 100)
            : ($totalTokens === 0 ? 100 : 0);

        return [
            'exit_step' => $exitStep,
            'key_name' => (string) ($result['key_name'] ?? 'none'),
            'total_tokens' => $totalTokens,
            'total_neurons' => round($totalNeurons, 4),
            'total_ms' => $totalMs,
            'saved_tokens' => $savedTokens,
            'saved_percent' => $savedPercent,
            'original_context_tokens' => $origSysTok,
            'compressed_context_tokens' => $compSysTok,
            'steps' => $ordered,
        ];
    }
}
