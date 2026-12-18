<?php

namespace App\Services\Gateway\Stages;

use App\Services\Cloudflare\CfKeyPoolService;
use App\Services\Cloudflare\CloudflareAiClient;
use App\Services\Cloudflare\PoolKey;
use App\Services\Gateway\GatewayContext;
use App\Services\Gateway\GatewayLogger;
use App\Services\Satek\SatekChatGuardService;
use App\Services\Satek\SatekCloudRagService;
use App\Services\Satek\SatekFaqCacheService;
use App\Services\Satek\SatekHallucinationGuardService;
use App\Services\Satek\SatekOutputQualityGuardService;
use Illuminate\Http\Client\ConnectionException;
use Throwable;

/**
 * F5-F8 — Context Assembly, Scope-Based Tier Routing, Unified Output Audit, Post-Processors & Deferred Cache/Maintenance:
 *  - F5/F6: Uses F4 Reranker `max_scope_score` (>= 0.35 = In-Scope -> Full Context + Model chính 120B/Luna medium;
 *           < 0.35 = Out-of-Scope -> Lite Context ~900 tok + Model nhẹ 20B/Luna không thinking).
 *  - F7a: Unified Hallucination + OutputQuality audit with MAX 1 repair pass honoring remaining 24s SLA timeout.
 *  - F7b: 4 ReplyPostProcessors + Lead/Phone/Summary reconciliation.
 *  - F8: Deferred FAQ Cache store (including cleanly repaired In-Scope replies & CDN Widgets) + 6h zero-cron maintenance.
 */
class UpstreamExecutionStage
{
    private readonly SatekOutputQualityGuardService $outputQualityGuard;

    public function __construct(
        private readonly CfKeyPoolService $pool,
        private readonly CloudflareAiClient $client,
        private readonly SatekChatGuardService $satekGuard,
        private readonly SatekCloudRagService $cloudRag,
        private readonly SatekFaqCacheService $faqCache,
        private readonly SatekHallucinationGuardService $hallucinationGuard,
        private readonly GatewayLogger $logger,
        ?SatekOutputQualityGuardService $outputQualityGuard = null,
    ) {
        $this->outputQualityGuard = $outputQualityGuard ?? app(SatekOutputQualityGuardService::class);
    }

    /**
     * @return array{ok: bool, status: int, data: array<string, mixed>, key_name?: string}
     */
    public function handle(GatewayContext $context): array
    {
        $pipelineStartedAt = hrtime(true);
        $originalEffort = $context->payload['reasoning_effort'] ?? null;

        // F6 Decision FIRST so Out-of-Scope turns build Lite Context (F5b) and skip bge-m3 & heavy KB chunks!
        $routing = $this->resolveAdaptiveTier($context);
        $isOutOfScope = str_starts_with((string) ($routing['reason'] ?? ''), 'out-of-scope');
        if ($isOutOfScope) {
            $context->satekCtx['is_out_of_scope'] = true;
        }

        // F5 Context Builder (F5a Full Hybrid RAG + Top Q&A vs F5b Lite Out-of-Scope Context)
        if ($context->isSatek()) {
            $f5Start = hrtime(true);
            $context->ragMeta = $isOutOfScope
                ? $this->cloudRag->buildOutOfScopeLitePayload($context->upstreamPayload, $context->satekCtx)
                : $this->cloudRag->compressPayload($context->upstreamPayload, $context->satekCtx, $context->gatekeeperHints);

            $context->upstreamPayload = $this->satekGuard->preProcessPayload(
                $context->ragMeta['payload'],
                $context->satekCtx,
            );

            $origTok = (int) ($context->ragMeta['original_tokens'] ?? 0);
            $compTok = (int) ($context->ragMeta['compressed_tokens'] ?? 0);
            $savedPct = $origTok > 0 && $compTok > 0 ? max(0, (int) round((1 - ($compTok / $origTok)) * 100)) : 0;
            $f5Summary = ! empty($context->ragMeta['compressed'])
                ? ($isOutOfScope
                    ? "Lite Context ngoài Scope: nén {$origTok} → {$compTok} tok (-{$savedPct}%) · bỏ qua bge-m3"
                    : "Full Hybrid RAG ({$context->ragMeta['mode']}): nén {$origTok} → {$compTok} tok (-{$savedPct}%) · {$context->ragMeta['selected_chunks']} chunks · {$context->ragMeta['selected_qna']} Q&A")
                : 'KB nhỏ gọn — nạp trực tiếp nguyên văn vào ngữ cảnh AI';

            $f5Neurons = (float) ($context->ragMeta['neurons'] ?? 0.0);
            $llmSysPrompt = '';
            foreach ((array) ($context->upstreamPayload['messages'] ?? []) as $uMsg) {
                if (is_array($uMsg) && strtolower((string) ($uMsg['role'] ?? '')) === 'system' && is_string($uMsg['content'] ?? null)) {
                    $llmSysPrompt = mb_substr($uMsg['content'], 0, 12000, 'UTF-8');
                    break;
                }
            }
            $context->addTrace('F5', 'Tầng 2', 'Xây ngữ cảnh AI theo Scope (RAG + Q&A + Summary)', 'executed', GatewayContext::elapsedMs($f5Start), 0, $f5Neurons, $isOutOfScope ? 'Lite Context (0 embed)' : 'Hybrid RAG (BM25 + bge-m3)', $f5Summary, [
                'mode' => (string) ($context->ragMeta['mode'] ?? 'none'),
                'original_tokens' => $origTok,
                'compressed_tokens' => $compTok,
                'saved_percent' => $savedPct,
                'selected_chunks' => (int) ($context->ragMeta['selected_chunks'] ?? 0),
                'selected_qna' => (int) ($context->ragMeta['selected_qna'] ?? 0),
                'pruned_files' => $context->ragMeta['pruned_files'] ?? null,
                'neurons' => $f5Neurons,
                'is_out_of_scope' => $isOutOfScope,
                'llm_tier' => (string) ($routing['tier'] ?? ''),
                'llm_routing_reason' => (string) ($routing['reason'] ?? ''),
                'llm_system_prompt' => $llmSysPrompt,
                'context_debug' => $context->ragMeta['context_debug'] ?? null,
            ]);
        }

        $maxAttempts = max((int) config('cloudflare.max_retries', 3), 1);

        $outcome = $this->executeTierAttempts($context, $routing, $maxAttempts, $originalEffort, $pipelineStartedAt);
        if (! $outcome['ok'] && $routing['tier'] === 'system1' && ! empty($outcome['escalate_system2'])) {
            $system2Model = (string) config('cloudflare.default_model', '@cf/openai/gpt-oss-120b');
            $escalatedRouting = ['tier' => 'system2', 'model' => $system2Model, 'reason' => 'fallback_system2'];
            $outcome = $this->executeTierAttempts($context, $escalatedRouting, $maxAttempts, $originalEffort, $pipelineStartedAt);
        }

        return [
            'ok' => $outcome['ok'],
            'status' => $outcome['status'],
            'data' => $outcome['data'],
            ...(! empty($outcome['key_name']) ? ['key_name' => $outcome['key_name']] : []),
        ];
    }

    /**
     * Execute upstream candidate attempts for a single resolved routing tier (`system1`, `system2`, or `custom`).
     *
     * @param  array{tier: string, model: string, reason: ?string}  $routing
     * @return array{ok: bool, status: int, data: array<string, mixed>, key_name?: ?string, escalate_system2?: bool}
     */
    private function executeTierAttempts(GatewayContext $context, array $routing, int $maxAttempts, mixed $originalEffort, int $pipelineStartedAt): array
    {
        $isProdLuna = $this->pool->isProdLunaMode();
        $targetModel = $routing['model'];
        if ($routing['tier'] !== 'custom' && $targetModel !== '') {
            $context->upstreamPayload['model'] = $isProdLuna ? (string) config('cloudflare.luna_default_model', 'gpt-6-luna') : $targetModel;

            if ($isProdLuna) {
                $forcedEffort = is_string($routing['force_effort'] ?? null) && $routing['force_effort'] !== '' ? $routing['force_effort'] : null;
                $context->upstreamPayload['reasoning_effort'] = $forcedEffort
                    ?? ($routing['tier'] === 'system1'
                        ? (string) config('cloudflare.luna_fast_reasoning_effort', 'none')
                        : (string) config('cloudflare.luna_main_reasoning_effort', 'low'));
            } elseif ($routing['tier'] === 'system1') {
                $context->upstreamPayload['reasoning_effort'] = 'low';
            } elseif ($originalEffort !== null && $originalEffort !== '') {
                $context->upstreamPayload['reasoning_effort'] = $originalEffort;
            } else {
                unset($context->upstreamPayload['reasoning_effort']);
            }
        }

        $kbHash = $isProdLuna ? trim((string) ($context->satekCtx['kb_hash'] ?? '')) : '';
        if ($kbHash !== '') {
            $context->upstreamPayload['prompt_cache_key'] = 'gw_'.substr($kbHash, 0, 24);
        }

        $isEscalation = ($routing['reason'] ?? null) === 'fallback_system2';
        $effectiveLimit = $context->isSatek() ? max($maxAttempts, 5) : $maxAttempts;
        $fetchLimit = ($isEscalation || $context->isSatek()) ? max($effectiveLimit * 2, 10) : $maxAttempts;
        $candidates = $this->pool->pickCandidates($fetchLimit, $context->upstreamPayload, $targetModel);

        if ($candidates->isNotEmpty()) {
            if ($isEscalation) {
                $candidates = $candidates
                    ->sortByDesc(static fn (PoolKey $candidate): int => $candidate->isGroq() ? 1 : 0)
                    ->values()
                    ->take($effectiveLimit);
            } elseif ($context->isSatek() && $candidates->count() > 1 && ! $candidates->first()->isGroq()) {
                $first = $candidates->first();
                $backups = $candidates
                    ->slice(1)
                    ->sortByDesc(static fn (PoolKey $candidate): int => $candidate->isGroq() ? 1 : 0)
                    ->values();
                $candidates = collect([$first])->merge($backups)->take($effectiveLimit);
            } else {
                $candidates = $candidates->take($effectiveLimit);
            }
        }

        if ($candidates->isEmpty()) {
            $this->logger->record($context, null, $targetModel !== '' ? $targetModel : $context->resolvedModel, 503, null, 0, 'No active AI pool keys available');

            return [
                'ok' => false,
                'status' => 503,
                'data' => GatewayContext::openAiError(
                    'No active AI pool keys are currently available (all keys may be exhausted, in cooldown, or disabled).',
                    'pool_exhausted',
                    'pool_exhausted',
                ),
                'escalate_system2' => $routing['tier'] === 'system1',
            ];
        }

        $lastStatus = 502;
        $lastError = GatewayContext::openAiError('Upstream AI request failed.', 'upstream_error', 'upstream_error');
        $lastKeyName = null;
        $configuredTimeout = max(5, (int) config('cloudflare.timeout', 60));

        foreach ($candidates as $idx => $key) {
            /** @var PoolKey $key */
            $lastKeyName = $key->name;
            $keyModel = $this->client->resolveModelForKey($key, $targetModel !== '' ? $targetModel : ($context->payload['model'] ?? null));
            $startedAt = hrtime(true);

            $timeoutOverride = null;
            if ($context->isSatek()) {
                $elapsedSec = (int) floor((hrtime(true) - $pipelineStartedAt) / 1_000_000_000);
                $remainingBudget = 24 - $elapsedSec;
                if ($idx > 0 && $remainingBudget < 6) {
                    break;
                }
                if ($idx > 0 || $isEscalation) {
                    $timeoutOverride = max(8, min($configuredTimeout, $remainingBudget));
                } elseif (! $key->isGroq() && $candidates->count() > 1) {
                    $timeoutOverride = min($configuredTimeout, 15);
                }
            }

            try {
                $response = $this->client->chatCompletions($key, $context->upstreamPayload, $timeoutOverride);
            } catch (ConnectionException $e) {
                $durationMs = GatewayContext::elapsedMs($startedAt);
                $this->pool->markTransientFailure($key, 'timeout', $e->getMessage());
                $this->logger->record($context, $key->name, $keyModel, 504, null, $durationMs, $e->getMessage());

                $lastStatus = 504;
                $lastError = GatewayContext::openAiError('Upstream AI request timed out.', 'timeout_error', 'upstream_timeout');

                continue;
            } catch (Throwable $e) {
                $durationMs = GatewayContext::elapsedMs($startedAt);
                $this->pool->markTransientFailure($key, 'exception', $e->getMessage());
                $this->logger->record($context, $key->name, $keyModel, 502, null, $durationMs, $e->getMessage());

                $lastStatus = 502;
                $lastError = GatewayContext::openAiError($e->getMessage(), 'upstream_error', 'upstream_error');

                continue;
            }

            $durationMs = GatewayContext::elapsedMs($startedAt);

            if ($response->successful()) {
                $body = $response->json();
                if (! is_array($body) || ! isset($body['choices'])) {
                    $this->pool->markTransientFailure($key, 'invalid_json', 'Unexpected response format from upstream AI');
                    $this->logger->record($context, $key->name, $keyModel, 502, null, $durationMs, 'Unexpected response format from upstream AI');

                    $lastStatus = 502;
                    $lastError = GatewayContext::openAiError('Unexpected response format from upstream AI.', 'upstream_error', 'invalid_response');

                    continue;
                }

                $this->pool->markSuccess($key);

                $usage = is_array($body['usage'] ?? null) ? $body['usage'] : null;
                $this->pool->recordProviderUsage($key, $response, $usage, $keyModel);

                $promptTok = (int) ($usage['prompt_tokens'] ?? 0);
                $compTok = (int) ($usage['completion_tokens'] ?? 0);
                $totalTok = (int) ($usage['total_tokens'] ?? ($promptTok + $compTok));
                $cachedTok = (int) ($usage['prompt_tokens_details']['cached_tokens'] ?? 0);
                $cacheWriteTok = (int) ($usage['prompt_tokens_details']['cache_write_tokens'] ?? 0);
                $usedEffort = (string) ($context->upstreamPayload['reasoning_effort'] ?? '');
                $isRerankerFallback = str_contains((string) ($routing['reason'] ?? ''), 'reranker-fallback-none');
                $tierTitle = $key->isLuna()
                    ? ($isRerankerFallback
                        ? "GPT-6 Luna ({$usedEffort} · Reranker Fallback)"
                        : ($routing['tier'] === 'system1'
                            ? "GPT-6 Luna ({$usedEffort} · Ngoài Scope)"
                            : "GPT-6 Luna ({$usedEffort} · Trong Scope)"))
                    : ($routing['tier'] === 'system1'
                        ? 'Model nhẹ (20B / Luna fast · Ngoài Scope)'
                        : ($routing['tier'] === 'system2' ? 'Model chính (120B / Luna medium · Trong Scope)' : 'Custom Model'));
                $cachedNote = $cachedTok > 0
                    ? " (cached {$cachedTok}".($cacheWriteTok > 0 ? " · write {$cacheWriteTok}" : '').')'
                    : ($cacheWriteTok > 0 ? " (cache_write {$cacheWriteTok})" : '');
                $context->addTrace('F6', 'Tầng 3', 'Định tuyến & Gọi não AI theo Scope', 'executed', $durationMs, $totalTok, 0.0, "{$key->name} · {$keyModel}", "{$tierTitle} · {$promptTok} in{$cachedNote} + {$compTok} out = {$totalTok} tok", [
                    'tier' => $routing['tier'],
                    'reason' => $routing['reason'],
                    'key_name' => $key->name,
                    'model' => $keyModel,
                    'reasoning_effort' => $usedEffort !== '' ? $usedEffort : null,
                    'prompt_tokens' => $promptTok,
                    'cached_tokens' => $cachedTok,
                    'cache_write_tokens' => $cacheWriteTok,
                    'completion_tokens' => $compTok,
                    'total_tokens' => $totalTok,
                ]);

                $hallucinationNote = null;
                if ($context->isSatek()) {
                    [$body, $hallucinationNote] = $this->applySatekPostGuards($context, $key, $body, $routing, $pipelineStartedAt);
                } elseif (! empty($context->satekCtx['kb_hash'])) {
                    // Bug 5c: Also cache clean reusable answers for non-Satek CDN Widgets in F8 defer()
                    $satekCtx = $context->satekCtx;
                    $payload = $context->payload;
                    $faqCache = $this->faqCache;
                    $this->logger->defer(static function () use ($faqCache, $satekCtx, $payload, $body): void {
                        $faqCache->storeFromResponseBody($satekCtx, $payload, $body);
                    });
                    $context->addTrace('F8', 'Tầng 3', 'Chạy ngầm defer() sau HTTP 200 (0 Worker · 0 Cron)', 'deferred', 0, 0, 0.0, 'Laravel defer()', 'Ghi Log · Lưu FAQ Cache Widget · Lock 6h dọn DB <= 2.000 dòng/bảng', [
                        'cache_scheduled' => true,
                    ]);
                }

                $assistantMsg = is_array($body['choices'][0]['message'] ?? null) ? $body['choices'][0]['message'] : [];
                $responseText = is_string($assistantMsg['content'] ?? null) ? $assistantMsg['content'] : null;
                $reasoningText = $this->buildReasoningText($context, $assistantMsg, $hallucinationNote, $routing, $keyModel, $usedEffort, $cachedTok);

                $this->logger->record(
                    context: $context,
                    keyLabel: $key->name,
                    model: $keyModel,
                    statusCode: 200,
                    usage: $usage,
                    durationMs: $durationMs,
                    errorMessage: null,
                    responseText: $responseText,
                    reasoningText: $reasoningText,
                );

                return [
                    'ok' => true,
                    'status' => 200,
                    'data' => $body,
                    'key_name' => $key->name,
                ];
            }

            $classified = $this->client->classifyFailure($response, $key->provider);
            $status = $response->status();

            match ($classified['category']) {
                'exhausted' => $this->pool->markExhausted($key, $classified['code'], $classified['message'], $keyModel),
                'rate_limited' => $this->pool->markRateLimited($key, $classified['message'], $classified['retry_after'] ?? null, $keyModel),
                'unauthorized' => $this->pool->markUnauthorized($key, $classified['code'], $classified['message']),
                'paid_required', 'transient' => $this->pool->markTransientFailure($key, $classified['code'], $classified['message']),
                default => null,
            };

            $this->logger->record($context, $key->name, $keyModel, $status, null, $durationMs, $classified['message']);

            $lastStatus = $status;
            $lastError = GatewayContext::openAiError(
                $classified['message'],
                $classified['category'] === 'client_error' ? 'invalid_request_error' : 'upstream_error',
                $classified['code'],
            );

            if ($classified['category'] === 'model_error' && $routing['tier'] === 'system1') {
                return [
                    'ok' => false,
                    'status' => $status,
                    'data' => $lastError,
                    'key_name' => $key->name,
                    'escalate_system2' => true,
                ];
            }

            if (! $classified['retryable']) {
                return [
                    'ok' => false,
                    'status' => $status,
                    'data' => $lastError,
                    'key_name' => $key->name,
                ];
            }
        }

        return [
            'ok' => false,
            'status' => $lastStatus >= 400 ? $lastStatus : 502,
            'data' => $lastError,
            'key_name' => $lastKeyName,
            'escalate_system2' => $routing['tier'] === 'system1',
        ];
    }

    /**
     * F6 — Scope-Based Model Routing using F4 Batch Reranker `max_scope_score` (100% multi-tenant, zero hardcoded domains):
     *  - In-Scope (`max_scope_score >= 0.35`, OR Reranker fail-open, OR memory-recall, OR security/ambiguous typo)
     *      -> `F6a` Model chính (`gpt-oss-120b` / Luna medium) with Full Hybrid Context (`F5a`)
     *  - Out-of-Scope / Chitchat (`scope_determined === true && max_scope_score < 0.35`, non-memory)
     *      -> `F6b` Model nhẹ (`gpt-oss-20b` / Luna không thinking) with Lite Context (`F5b`, ~900 tok)
     *
     * @return array{tier: string, model: string, reason: ?string}
     */
    private function resolveAdaptiveTier(GatewayContext $context): array
    {
        $requested = trim((string) ($context->payload['model'] ?? ''));
        ['model' => $baseModel, 'effort' => $suffixEffort] = $this->client->splitModelAndEffort($requested);

        if (! $context->isSatek() || ! config('cloudflare.adaptive_model_routing_enabled', true)) {
            return ['tier' => 'custom', 'model' => $context->resolvedModel, 'reason' => null];
        }

        $isDefaultModel = $baseModel === ''
            || in_array($baseModel, ['default', 'gpt-oss-120b', '@cf/openai/gpt-oss-120b', 'openai/gpt-oss-120b'], true);

        $explicitEffort = trim((string) ($context->payload['reasoning_effort'] ?? ($suffixEffort ?? '')));
        $wantsHeavyReasoning = strtolower($explicitEffort) === 'high'
            || ($suffixEffort !== null && in_array(strtolower($suffixEffort), ['medium', 'high'], true));

        if (! $isDefaultModel || $wantsHeavyReasoning) {
            return ['tier' => 'custom', 'model' => $context->resolvedModel, 'reason' => null];
        }

        $system2Model = (string) config('cloudflare.default_model', '@cf/openai/gpt-oss-120b');
        $system1Model = (string) config('cloudflare.system1_model', '@cf/openai/gpt-oss-20b');
        $isProdLuna = $this->pool->isProdLunaMode();
        $scopeDetermined = ! empty($context->gatekeeperHints['scope_determined']);
        $rerankerUnavailableInProd = $isProdLuna && ! $scopeDetermined;
        $fallbackEffort = $rerankerUnavailableInProd
            ? (string) config('cloudflare.luna_fast_reasoning_effort', 'none')
            : null;

        $latest = trim((string) ($context->satekCtx['normalized_user_message'] ?? $context->satekCtx['latest_user_message'] ?? ''));
        if (! empty($context->satekCtx['is_prompt_injection'])) {
            return ['tier' => 'system2', 'model' => $system2Model, 'reason' => 'security', ...($fallbackEffort !== null ? ['force_effort' => $fallbackEffort] : [])];
        }

        if (! empty($context->satekCtx['suspected_typo']) && empty($context->satekCtx['typo_repaired'])) {
            return ['tier' => 'system2', 'model' => $system2Model, 'reason' => 'typo-ambiguous', ...($fallbackEffort !== null ? ['force_effort' => $fallbackEffort] : [])];
        }

        if ($latest !== '' && $this->isMemoryRecallQuery($latest)) {
            return ['tier' => 'system2', 'model' => $system2Model, 'reason' => 'memory-recall', ...($fallbackEffort !== null ? ['force_effort' => $fallbackEffort] : [])];
        }

        // Scope-Based Routing (F6): 3-Signal Safe Out-of-Scope Gate:
        // Only downgrade to Out-of-Scope Lite (20B / Luna none) when Reranker score < 0.35 AND zero KB vocabulary overlap
        // AND zero universal business/catalog inquiry cues (protects broad "shop bán gì?" & UUID-filename KBs!).
        // In Prod Luna mode, if ALL CF Reranker keys are exhausted (! $scopeDetermined), NEVER burn `low` reasoning tokens:
        // fall back directly to `gpt-6-luna` at `none` (keeping Full BM25 RAG if KB/business cues match, or Lite Context otherwise).
        if (config('cloudflare.scope_routing_enabled', true)) {
            $maxScopeScore = (float) ($context->gatekeeperHints['max_scope_score'] ?? 0.0);
            $hasKbOverlap = ! empty($context->gatekeeperHints['has_kb_overlap']);
            $hasBusinessCue = ! empty($context->gatekeeperHints['has_business_cue']);
            $minScopeScore = max(0.05, min(0.95, (float) config('cloudflare.scope_routing_min_score', 0.35)));

            if ($rerankerUnavailableInProd) {
                if (! $hasKbOverlap && ! $hasBusinessCue) {
                    return [
                        'tier' => 'system1',
                        'model' => $system1Model,
                        'reason' => 'out-of-scope:reranker-fallback-none',
                        'force_effort' => $fallbackEffort,
                    ];
                }

                return [
                    'tier' => 'system2',
                    'model' => $system2Model,
                    'reason' => 'in-scope:reranker-fallback-none',
                    'force_effort' => $fallbackEffort,
                ];
            }

            if ($scopeDetermined && $maxScopeScore < $minScopeScore && ! $hasKbOverlap && ! $hasBusinessCue) {
                return ['tier' => 'system1', 'model' => $system1Model, 'reason' => 'out-of-scope'];
            }

            $inScopeReason = match (true) {
                $scopeDetermined && $maxScopeScore >= $minScopeScore => sprintf('in-scope:%.2f', $maxScopeScore),
                $hasKbOverlap => 'in-scope:kb-overlap',
                $hasBusinessCue => 'in-scope:business-cue',
                default => 'in-scope:fail-open',
            };

            return [
                'tier' => 'system2',
                'model' => $system2Model,
                'reason' => $inScopeReason,
            ];
        }

        // Legacy fallback ONLY when CF_AI_SCOPE_ROUTING_ENABLED=false
        return ['tier' => 'system2', 'model' => $system2Model, 'reason' => 'in-scope'];
    }

    /**
     * Identify conversational memory-recall questions ("tôi thích màu gì?", "tên gì?", "ngân sách nhiêu?")
     * so System-2 reads long rolling summaries carefully rather than routing as out-of-scope.
     */
    private function isMemoryRecallQuery(string $query): bool
    {
        return (bool) preg_match(
            '/(?:(?:tôi|mình|em|anh|chị)\s+(?:đã\s+|vừa\s+|nãy\s+|lúc\s+nãy\s+|hôm\s+trước\s+)?(?:(?:nói|bảo|nhắn)\s+(?:là\s+|rằng\s+)?(?:mình\s+|tôi\s+|em\s+)?)?(?:thích|nói|bảo|chọn|chốt|bán|kinh\s+doanh|làm|hỏi|cần|tên(?!\s+miền)|muốn|dùng|để\s+lại)\s+(?:màu|cái|gói|ngành|lĩnh\s+vực|mấy|nhiêu|gì|nào|sao|bao\s+nhiêu|đâu)|(?:tôi|mình|em)\s+(?:đang\s+)?(?:có|dùng|xài)\s+(?:tên(?!\s+miền)|sđt|số\s+(?:điện\s+thoại|đt|dt)|màu|ngân\s+sách|gói|ngành)\s+(?:là\s+)?(?:gì|nào|(?:bao\s+)?nhiêu|mấy)|(?:màu|ngân\s+sách|tên(?!\s+miền)|sđt|số\s+(?:điện\s+thoại|đt|dt)|ngành(?:\s+hàng)?|lĩnh\s+vực)(?:\s+(?:web(?:site)?|hiện\s+tại|của|mà))*?\s+(?:tôi|mình|em)(?:\s+(?:thích|chốt|chọn|đổi|nói|dùng|có))*\s+(?:là\s+|sang\s+|thành\s+)?(?:gì|nào|(?:bao\s+)?nhiêu|mấy)|(?:mấy|bao\s+nhiêu)\s+(?:trang|nhân\s+viên|triệu)|(?:có\s+(?:cần|xuất)\s+(?:hóa\s+đơn\s+)?VAT|đa\s+ngôn\s+ngữ)\s+(?:không|ko|k)\b|(?:nhắc\s+lại|kiểm\s+tra\s+lại|tóm\s+tắt\s+(?:lại|giúp\s+(?:mình|tôi|em)|toàn\s+bộ))(?:\s+(?:thông\s+tin\s+cá\s+nhân|yêu\s+cầu\s+cuối\s+cùng|những\s+gì))?|what\s+(?:color|colour|budget|did\s+i|is\s+my\s+(?:name|phone|favorite)))/ui',
            $query
        );
    }

    /**
     * F7a + F7b + F8:
     *  - Unified Audit (HallucinationGuard + OutputQualityGuard) with MAX 1 repair pass inside remaining 24s SLA.
     *  - Deterministic Post-Processors + Lead/Phone/Summary reconciliation.
     *  - Deferred FAQ Cache store (also caches cleanly repaired In-Scope replies; skips Out-of-Scope & abstained).
     *
     * @param  array<string, mixed>  $body
     * @param  array{tier: string, model: string, reason: ?string}  $routing
     * @return array{0: array<string, mixed>, 1: ?string}
     */
    private function applySatekPostGuards(GatewayContext $context, PoolKey $key, array $body, array $routing, int $pipelineStartedAt): array
    {
        $f7Start = hrtime(true);
        $repairTokensUsed = 0;
        $auditNote = null;
        // Cache clean reusable replies (including helpful timeless Out-of-Scope 20B answers; refusals & real-time queries are filtered in SatekFaqCacheService)
        $safeToCache = true;

        $halEnabled = $this->hallucinationGuard->isEnabled();
        $halAudit = $halEnabled
            ? $this->hallucinationGuard->auditResponseBody($body, $context->satekCtx)
            : ['ok' => true, 'reply' => '', 'ungrounded_prices' => [], 'ungrounded_urls' => [], 'ungrounded_contacts' => [], 'ungrounded_discounts' => [], 'language_mismatch' => false];

        $selectedSysPrompt = is_string($context->upstreamPayload['messages'][0]['content'] ?? null)
            ? (string) $context->upstreamPayload['messages'][0]['content']
            : '';
        $qualityAudit = $this->outputQualityGuard->auditResponseBody($body, $context->satekCtx, $selectedSysPrompt);

        $hasHalDefects = ! $halAudit['ok'];
        $hasQualityDefects = ! $qualityAudit['ok'];

        // Unified F7a Auto-Repair: at most ONE repair LLM call combining both factual & UX/quality defects,
        // strictly bounded by remaining 24s SLA timeout (Bug 5b fix).
        if ($hasHalDefects || $hasQualityDefects) {
            $flaggedHal = $hasHalDefects ? array_merge(
                $halAudit['ungrounded_prices'] ?? [],
                $halAudit['ungrounded_urls'] ?? [],
                $halAudit['ungrounded_contacts'] ?? [],
                $halAudit['ungrounded_discounts'] ?? [],
                ! empty($halAudit['language_mismatch']) ? ['language_mismatch'] : [],
            ) : [];
            $flaggedQuality = $hasQualityDefects ? $qualityAudit['defects'] : [];

            $repairedCleanly = false;
            $allowRepair = ($hasHalDefects && $this->hallucinationGuard->isAutoRepairEnabled())
                || (! $hasHalDefects && $hasQualityDefects);

            $configuredTimeout = max(5, (int) config('cloudflare.timeout', 60));
            $elapsedSec = (int) floor((hrtime(true) - $pipelineStartedAt) / 1_000_000_000);
            $remainingBudget = 24 - $elapsedSec;

            if ($allowRepair && $remainingBudget >= 6) {
                $repairPayload = $this->buildUnifiedRepairPayload(
                    $context->upstreamPayload,
                    $body,
                    $halAudit,
                    $qualityAudit,
                    $context->satekCtx,
                );

                $isProdLuna = $this->pool->isProdLunaMode();
                $system1Model = (string) config('cloudflare.system1_model', '@cf/openai/gpt-oss-20b');
                $system2Model = (string) config('cloudflare.default_model', '@cf/openai/gpt-oss-120b');

                if ($isProdLuna) {
                    $repairTargetModel = (string) config('cloudflare.luna_default_model', 'gpt-6-luna');
                    $repairLabel = 'GPT-6 Luna (none)';
                    $repairPayload['reasoning_effort'] = (string) config('cloudflare.luna_fast_reasoning_effort', 'none');
                } elseif ($routing['tier'] === 'system1') {
                    $repairTargetModel = $system2Model;
                    $repairLabel = 'escalated System-2';
                    $repairPayload['reasoning_effort'] = 'low';
                } elseif (config('cloudflare.repair_use_system1', true)) {
                    $repairTargetModel = $system1Model;
                    $repairLabel = 'System-1';
                    $repairPayload['reasoning_effort'] = 'low';
                } else {
                    $repairTargetModel = $routing['model'];
                    $repairLabel = 'same-tier';
                    $repairPayload['reasoning_effort'] = 'low';
                }

                $repairPayload['model'] = $repairTargetModel;

                $repairCandidates = $this->pool->pickCandidates(4, $repairPayload, $repairTargetModel);
                $repairKey = $isProdLuna
                    ? ($repairCandidates->first() ?? $key)
                    : ($repairCandidates->sortByDesc(static fn (PoolKey $k): int => $k->isGroq() ? 1 : 0)->first() ?? $key);
                $repairKeyModel = $this->client->resolveModelForKey($repairKey, $repairTargetModel);
                $repairTimeout = max(6, min($configuredTimeout, $remainingBudget));

                try {
                    $repairRes = $this->client->chatCompletions($repairKey, $repairPayload, $repairTimeout);
                    if ($repairRes->successful()) {
                        $repairBody = $repairRes->json();
                        if (is_array($repairBody) && isset($repairBody['choices'])) {
                            $repairUsage = is_array($repairBody['usage'] ?? null) ? $repairBody['usage'] : null;
                            $repairTokensUsed += (int) ($repairUsage['total_tokens'] ?? 0);
                            $this->pool->recordProviderUsage($repairKey, $repairRes, $repairUsage, $repairKeyModel);

                            $secondHal = $halEnabled
                                ? $this->hallucinationGuard->auditResponseBody($repairBody, $context->satekCtx)
                                : ['ok' => true];

                            if (! empty($secondHal['ok'])) {
                                $body = $repairBody;
                                $repairedCleanly = true;

                                if ($hasHalDefects && $hasQualityDefects) {
                                    $auditNote = '[UnifiedAudit auto-repaired: '.implode(', ', array_merge($flaggedHal, $flaggedQuality))." · {$repairLabel}]";
                                } elseif ($hasHalDefects) {
                                    $auditNote = '[HallucinationGuard auto-repaired: '.implode(', ', $flaggedHal)." · {$repairLabel}]";
                                } else {
                                    $auditNote = '[OutputQualityGuard auto-repaired: '.implode(', ', $flaggedQuality)." · {$repairLabel}]";
                                }

                                // Bug 5b: Cleanly repaired In-Scope replies ARE safe to cache in F8!
                                $secondQuality = $this->outputQualityGuard->auditResponseBody($body, $context->satekCtx, $selectedSysPrompt);
                                $safeToCache = $safeToCache && ! empty($secondQuality['ok']);
                            } else {
                                if ($hasHalDefects) {
                                    $body = $repairBody;
                                    $halAudit = $secondHal;
                                }
                                $safeToCache = false;
                            }
                        }
                    }
                } catch (Throwable) {
                    $safeToCache = false;
                }
            }

            if (! $repairedCleanly) {
                $safeToCache = false;
                if ($hasHalDefects) {
                    $stillUngrounded = array_merge(
                        $halAudit['ungrounded_prices'] ?? [],
                        $halAudit['ungrounded_urls'] ?? [],
                        $halAudit['ungrounded_contacts'] ?? [],
                        $halAudit['ungrounded_discounts'] ?? [],
                    );
                    if ($stillUngrounded !== []) {
                        $body = $this->hallucinationGuard->applySafeAbstentionToBody(
                            $body,
                            $halAudit,
                            (string) ($context->satekCtx['language'] ?? 'vi'),
                        );
                        $auditNote = '[HallucinationGuard abstained: '.implode(', ', $stillUngrounded).']';
                    } elseif (! empty($halAudit['language_mismatch'])) {
                        $auditNote = '[LanguageGuard repair attempted]';
                    }
                }
            }
        }

        // F7b: 5 ReplyPostProcessors (Format/CTA/Recall/Style/ToneWarmth) + Lead/Phone/Summary reconciliation
        $body = $this->satekGuard->postProcessResponseBody($body, $context->satekCtx);
        $warmthEnabled = ! empty($context->satekCtx['tone_warmth_enabled']);
        $warmthChanges = $this->satekGuard->getLastToneWarmthChanges();
        $warmthLabel = $warmthEnabled ? ($warmthChanges !== [] ? ' · Ngoan: '.implode(', ', $warmthChanges) : ' · Ngoan: Bật') : ' · Ngoan: Tắt';

        $f7Status = $auditNote !== null ? 'repaired' : 'passed';
        $f7Summary = ($auditNote !== null ? $auditNote.' + 5 Post-Processors' : 'Sạch (0 giá/URL bịa · 0 lấp lửng) + 5 Post-Processors + Trí nhớ 7 ô').$warmthLabel;
        $context->addTrace('F7', 'Tầng 3', 'Hậu kiểm gộp (F7a Audit + F7b 5 Post-Processors)', $f7Status, GatewayContext::elapsedMs($f7Start), $repairTokensUsed, 0.0, $repairTokensUsed > 0 ? 'Audit + 1-pass Auto-Repair' : '0ms Deterministic', $f7Summary, [
            'hallucination_ok' => ! $hasHalDefects,
            'quality_defects' => $hasQualityDefects ? $qualityAudit['defects'] : [],
            'repair_tokens' => $repairTokensUsed,
            'tone_warmth_enabled' => $warmthEnabled,
            'tone_warmth_changes' => $warmthChanges,
        ]);

        // F8: Deferred FAQ Cache store (never blocks user HTTP response; skipped on A/B cache bypass)
        $safeToCache = $safeToCache && empty($context->satekCtx['bypass_faq_cache']);
        if ($safeToCache) {
            $satekCtx = $context->satekCtx;
            $payload = $context->payload;
            $faqCache = $this->faqCache;
            $this->logger->defer(static function () use ($faqCache, $satekCtx, $payload, $body): void {
                $faqCache->storeFromResponseBody($satekCtx, $payload, $body);
            });
        }

        $context->addTrace('F8', 'Tầng 3', 'Chạy ngầm defer() sau HTTP 200 (0 Worker · 0 Cron)', 'deferred', 0, 0, 0.0, 'Laravel defer()', $safeToCache
            ? 'Ghi Log · Lưu FAQ Cache sạch (+Alias 24h) · Lock 6h dọn DB <= 2.000 dòng/bảng'
            : 'Ghi Log · Không lưu Cache (Đã chặn/Từ chối) · Lock 6h dọn DB <= 2.000 dòng/bảng', [
                'cache_scheduled' => $safeToCache,
                'maintenance_lock' => '6h (max 2,000 rows/table)',
            ]);

        return [$body, $auditNote];
    }

    /**
     * Build 1 combined repair payload covering HallucinationGuard and/or OutputQualityGuard defects.
     *
     * @param  array<string, mixed>  $upstreamPayload
     * @param  array<string, mixed>  $body
     * @param  array<string, mixed>  $halAudit
     * @param  array{ok: bool, defects: list<string>, directive: string}  $qualityAudit
     * @param  array<string, mixed>  $ctx
     * @return array<string, mixed>
     */
    private function buildUnifiedRepairPayload(
        array $upstreamPayload,
        array $body,
        array $halAudit,
        array $qualityAudit,
        array $ctx,
    ): array {
        if (! $halAudit['ok']) {
            $payload = $this->hallucinationGuard->buildRepairPayload(
                $upstreamPayload,
                (string) ($halAudit['reply'] ?? ''),
                $halAudit,
                $ctx,
            );
            if (! $qualityAudit['ok'] && $qualityAudit['directive'] !== '') {
                $lastIdx = count($payload['messages']) - 1;
                if ($lastIdx >= 0 && is_string($payload['messages'][$lastIdx]['content'] ?? null)) {
                    $payload['messages'][$lastIdx]['content'] .= "\n\n".$qualityAudit['directive'];
                }
            }

            return $payload;
        }

        $qPayload = $upstreamPayload;
        $qMessages = is_array($qPayload['messages'] ?? null) ? $qPayload['messages'] : [];
        $origContent = is_string($body['choices'][0]['message']['content'] ?? null)
            ? (string) $body['choices'][0]['message']['content']
            : '';
        if ($origContent !== '') {
            $qMessages[] = ['role' => 'assistant', 'content' => $origContent];
        }
        $qMessages[] = ['role' => 'user', 'content' => $qualityAudit['directive']];
        $qPayload['messages'] = $qMessages;
        $qPayload['temperature'] = 0.0;

        return $qPayload;
    }

    /**
     * @param  array<string, mixed>  $assistantMsg
     * @param  array{tier: string, model: string, reason: ?string}  $routing
     */
    private function buildReasoningText(
        GatewayContext $context,
        array $assistantMsg,
        ?string $hallucinationNote,
        array $routing,
        string $actualModel = '',
        string $usedEffort = '',
        int $cachedTokens = 0,
    ): ?string {
        $reasoningText = is_string($assistantMsg['reasoning_content'] ?? null)
            ? $assistantMsg['reasoning_content']
            : (is_string($assistantMsg['reasoning'] ?? null) ? $assistantMsg['reasoning'] : null);

        $diagNotes = [];
        $isLunaActual = str_contains(strtolower($actualModel), 'luna');
        if ($routing['tier'] === 'system1') {
            $label = $isLunaActual
                ? trim($actualModel.($usedEffort !== '' ? " ({$usedEffort})" : ''))
                : 'System-1 gpt-oss-20b';
            $diagNotes[] = '[Router: '.$label.($routing['reason'] ? " · {$routing['reason']}" : '').']';
        } elseif ($routing['tier'] === 'system2') {
            $label = $isLunaActual
                ? trim($actualModel.($usedEffort !== '' ? " ({$usedEffort})" : ''))
                : 'System-2 gpt-oss-120b';
            $diagNotes[] = '[Router: '.$label.($routing['reason'] ? " · {$routing['reason']}" : '').']';
        }
        if ($cachedTokens > 0) {
            $diagNotes[] = "[PromptCache: {$cachedTokens} cached input tok (-90%)]";
        }
        if (! empty($context->ragMeta['compressed'])) {
            $fileNote = ! empty($context->ragMeta['pruned_files']) ? " · files {$context->ragMeta['pruned_files']}" : '';
            $diagNotes[] = "[CloudRAG {$context->ragMeta['mode']}{$fileNote} {$context->ragMeta['original_tokens']}→{$context->ragMeta['compressed_tokens']} tok · {$context->ragMeta['selected_chunks']} chunks · {$context->ragMeta['selected_qna']} Q&A]";
        }
        if (! empty($context->satekCtx['typo_repaired']) && ! empty($context->satekCtx['normalized_user_message'])) {
            $rawU = trim((string) ($context->satekCtx['latest_user_message'] ?? ''));
            $normU = trim((string) $context->satekCtx['normalized_user_message']);
            $diagNotes[] = "[QueryNormalizer: \"{$rawU}\" → \"{$normU}\"]";
        }
        if ($hallucinationNote !== null) {
            $diagNotes[] = $hallucinationNote;
        }

        if ($diagNotes === []) {
            return $reasoningText;
        }

        $prefix = implode("\n", $diagNotes);

        return $reasoningText !== null && trim($reasoningText) !== ''
            ? $prefix."\n".$reasoningText
            : $prefix;
    }
}
