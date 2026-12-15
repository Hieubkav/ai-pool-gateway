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
use Illuminate\Support\Str;
use Throwable;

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
        if ($context->isSatek()) {
            $context->ragMeta = $this->cloudRag->compressPayload(
                $context->upstreamPayload,
                $context->satekCtx,
                $context->gatekeeperHints,
            );
            $context->upstreamPayload = $this->satekGuard->preProcessPayload(
                $context->ragMeta['payload'],
                $context->satekCtx,
            );
        }

        $pipelineStartedAt = hrtime(true);
        $originalEffort = $context->payload['reasoning_effort'] ?? null;
        $routing = $this->resolveAdaptiveTier($context);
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
        $targetModel = $routing['model'];
        if ($routing['tier'] !== 'custom' && $targetModel !== '') {
            $context->upstreamPayload['model'] = $targetModel;
            if ($routing['tier'] === 'system1') {
                // System-1 always executes at low reasoning effort for minimal latency/tokens
                $context->upstreamPayload['reasoning_effort'] = 'low';
            } elseif ($originalEffort !== null && $originalEffort !== '') {
                $context->upstreamPayload['reasoning_effort'] = $originalEffort;
            } else {
                unset($context->upstreamPayload['reasoning_effort']);
            }
        }

        $isEscalation = ($routing['reason'] ?? null) === 'fallback_system2';
        // N6: Keep up to 5 failover candidates for Satek so burst 429s fail over smoothly within the 24s SLA cap
        $effectiveLimit = $context->isSatek() ? max($maxAttempts, 5) : $maxAttempts;
        $fetchLimit = ($isEscalation || $context->isSatek()) ? max($effectiveLimit * 2, 10) : $maxAttempts;
        $candidates = $this->pool->pickCandidates($fetchLimit, $context->upstreamPayload, $targetModel);

        if ($candidates->isNotEmpty()) {
            if ($isEscalation) {
                // When escalating after a System-1 stumble, prefer fast Groq (~2s) ahead of slower Cloudflare (~15-25s) to stay well inside CRM's 30s timeout
                $candidates = $candidates
                    ->sortByDesc(static fn (PoolKey $candidate): int => $candidate->isGroq() ? 1 : 0)
                    ->values()
                    ->take($effectiveLimit);
            } elseif ($context->isSatek() && $candidates->count() > 1 && ! $candidates->first()->isGroq()) {
                // Keep Attempt #0 fair to smart_balance, then immediately place fast Groq keys ahead of secondary slow CF keys so a single 15s CF timeout never cascades into a 24s SLA 504->417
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
            $this->logger->record(
                context: $context,
                keyLabel: null,
                model: $targetModel !== '' ? $targetModel : $context->resolvedModel,
                statusCode: 503,
                usage: null,
                durationMs: 0,
                errorMessage: 'No active AI pool keys available',
            );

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

            // Enforce remaining SLA budget so cumulative wait stays inside Satek CRM's 30s client timeout.
            // If Cloudflare is attempt #0 and another backup key (e.g. fast Groq) still waits in line, cap CF at 15s so failover has time to finish!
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

                $hallucinationNote = null;
                if ($context->isSatek()) {
                    [$body, $hallucinationNote] = $this->applySatekPostGuards($context, $key, $body, $routing);
                }

                $assistantMsg = is_array($body['choices'][0]['message'] ?? null) ? $body['choices'][0]['message'] : [];
                $responseText = is_string($assistantMsg['content'] ?? null) ? $assistantMsg['content'] : null;
                $reasoningText = $this->buildReasoningText($context, $assistantMsg, $hallucinationNote, $routing);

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

            // When small System-1 stumbles on model_error (e.g. Groq tool_use_failed / json_validate_failed), escalate immediately to System-2 (120b)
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
     * Route simple single-topic Satek turns to fast/cheap System-1 (`gpt-oss-20b`),
     * reserving System-2 (`gpt-oss-120b`) for multi-topic, comparative, or calculation-heavy queries.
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
        // Global FE bot configs often set reasoning_effort='medium'; reserve adaptive bypass for explicit 'high' or model suffixes (:medium/:high)
        $wantsHeavyReasoning = strtolower($explicitEffort) === 'high'
            || ($suffixEffort !== null && in_array(strtolower($suffixEffort), ['medium', 'high'], true));

        if (! $isDefaultModel || $wantsHeavyReasoning) {
            return ['tier' => 'custom', 'model' => $context->resolvedModel, 'reason' => null];
        }

        $system2Model = (string) config('cloudflare.default_model', '@cf/openai/gpt-oss-120b');
        $system1Model = (string) config('cloudflare.system1_model', '@cf/openai/gpt-oss-20b');

        $latest = trim((string) ($context->satekCtx['normalized_user_message'] ?? $context->satekCtx['latest_user_message'] ?? ''));
        if (! empty($context->satekCtx['is_prompt_injection'])) {
            return ['tier' => 'system2', 'model' => $system2Model, 'reason' => 'security'];
        }

        // Fail-open safety: if phonotactics flagged a typo and the lightweight pre-normalizer could not repair it,
        // escalate to System-2 (120B) so 20B never panics and treats a typo as an unknown product.
        if (! empty($context->satekCtx['suspected_typo']) && empty($context->satekCtx['typo_repaired'])) {
            return ['tier' => 'system2', 'model' => $system2Model, 'reason' => 'typo-ambiguous'];
        }

        if ($latest !== '' && $this->isMemoryRecallQuery($latest)) {
            return ['tier' => 'system2', 'model' => $system2Model, 'reason' => 'memory-recall'];
        }

        if ($latest !== '' && ($this->countDistinctProductDomains($latest) >= 2 || count($this->cloudRag->decomposeQuery($latest)) >= 3)) {
            return ['tier' => 'system2', 'model' => $system2Model, 'reason' => 'multi-topic'];
        }

        if ($latest !== '' && mb_strlen($latest, 'UTF-8') > 180) {
            return ['tier' => 'system2', 'model' => $system2Model, 'reason' => 'long-query'];
        }

        if ($latest !== '' && preg_match('/(?:so\s+sánh|khác\s+(?:gì|nhau)|ưu\s+nhược\s+điểm|nên\s+chọn|lợi\s+hơn|tổng\s+cộng|tổng\s+chi\s+phí|cộng\s+lại|tính\s+tổng|hết\s+bao\s+nhiêu|compare|difference|versus|\bvs\b|total\s+(?:cost|price))/ui', $latest)) {
            return ['tier' => 'system2', 'model' => $system2Model, 'reason' => 'compare-or-math'];
        }

        $rawSysLen = mb_strlen((string) ($context->satekCtx['parsed']['system_prompt'] ?? ''), 'UTF-8');
        if (empty($context->ragMeta['compressed']) && $rawSysLen > 9000) {
            return ['tier' => 'system2', 'model' => $system2Model, 'reason' => 'large-uncompressed-kb'];
        }

        return ['tier' => 'system1', 'model' => $system1Model, 'reason' => 'fast-lookup'];
    }

    /**
     * Count distinct Satek service families mentioned so single-product questions stay fast on System-1.
     */
    private function countDistinctProductDomains(string $query): int
    {
        $ascii = mb_strtolower(Str::ascii($query), 'UTF-8');
        $hits = 0;

        if (preg_match('/(?:(?<!theo\s)ten mien|\.(?:vn|com|net|org|io|info)\b)/', $ascii) === 1) {
            $hits++;
        }
        if (preg_match('/(?:hosting|shared host|cloud host|nvme business|business \d)/', $ascii) === 1) {
            $hits++;
        }
        if (preg_match('/\bvps\b/', $ascii) === 1) {
            $hits++;
        }
        if (preg_match('/(?:\bemail\b|mail doanh nghiep|email start)/', $ascii) === 1) {
            $hits++;
        }
        if (preg_match('/(?:website|thue web|web\s*tang|landing page|web\s*app|web[0-3]|thiet ke web)/', $ascii) === 1) {
            $hits++;
        }
        if (preg_match('/(?:\bssl\b|chung chi bao mat)/', $ascii) === 1) {
            $hits++;
        }

        return $hits;
    }

    /**
     * Identify conversational memory-recall questions ("tôi thích màu gì?", "tên gì?", "ngân sách nhiêu?")
     * so System-2 reads long rolling summaries carefully rather than letting 20B reject them as off-topic.
     */
    private function isMemoryRecallQuery(string $query): bool
    {
        return (bool) preg_match(
            '/(?:(?:tôi|mình|em|anh|chị)\s+(?:đã\s+|vừa\s+|nãy\s+|lúc\s+nãy\s+|hôm\s+trước\s+)?(?:(?:nói|bảo|nhắn)\s+(?:là\s+|rằng\s+)?(?:mình\s+|tôi\s+|em\s+)?)?(?:thích|nói|bảo|chọn|chốt|bán|kinh\s+doanh|làm|hỏi|cần|tên(?!\s+miền)|muốn|dùng|để\s+lại)\s+(?:màu|cái|gói|ngành|lĩnh\s+vực|mấy|nhiêu|gì|nào|sao|bao\s+nhiêu|đâu)|(?:tôi|mình|em)\s+(?:đang\s+)?(?:có|dùng|xài)\s+(?:tên(?!\s+miền)|sđt|số\s+(?:điện\s+thoại|đt|dt)|màu|ngân\s+sách|gói|ngành)\s+(?:là\s+)?(?:gì|nào|(?:bao\s+)?nhiêu|mấy)|(?:màu|ngân\s+sách|tên(?!\s+miền)|sđt|số\s+(?:điện\s+thoại|đt|dt)|ngành(?:\s+hàng)?|lĩnh\s+vực)(?:\s+(?:web(?:site)?|hiện\s+tại|của|mà))*?\s+(?:tôi|mình|em)(?:\s+(?:thích|chốt|chọn|đổi|nói|dùng|có))*\s+(?:là\s+|sang\s+|thành\s+)?(?:gì|nào|(?:bao\s+)?nhiêu|mấy)|(?:mấy|bao\s+nhiêu)\s+(?:trang|nhân\s+viên|triệu)|(?:có\s+(?:cần|xuất)\s+(?:hóa\s+đơn\s+)?VAT|đa\s+ngôn\s+ngữ)\s+(?:không|ko|k)\b|(?:nhắc\s+lại|kiểm\s+tra\s+lại|tóm\s+tắt\s+(?:lại|giúp\s+(?:mình|tôi|em)|toàn\s+bộ))(?:\s+(?:thông\s+tin\s+cá\s+nhân|yêu\s+cầu\s+cuối\s+cùng|những\s+gì))?|what\s+(?:color|colour|budget|did\s+i|is\s+my\s+(?:name|phone|favorite)))/ui',
            $query
        );
    }

    /**
     * Run hallucination audit + optional cross-tier auto-repair + Satek post-processing + deferred FAQ cache store.
     *
     * @param  array<string, mixed>  $body
     * @param  array{tier: string, model: string, reason: ?string}  $routing
     * @return array{0: array<string, mixed>, 1: ?string}
     */
    private function applySatekPostGuards(GatewayContext $context, PoolKey $key, array $body, array $routing): array
    {
        $hallucinationNote = null;

        if ($this->hallucinationGuard->isEnabled()) {
            $audit = $this->hallucinationGuard->auditResponseBody($body, $context->satekCtx);
            if (! $audit['ok']) {
                $flagged = array_merge(
                    $audit['ungrounded_prices'] ?? [],
                    $audit['ungrounded_urls'] ?? [],
                    $audit['ungrounded_contacts'] ?? [],
                    $audit['ungrounded_discounts'] ?? [],
                    ! empty($audit['language_mismatch']) ? ['language_mismatch'] : [],
                );
                $repaired = false;

                if ($this->hallucinationGuard->isAutoRepairEnabled()) {
                    $repairPayload = $this->hallucinationGuard->buildRepairPayload(
                        $context->upstreamPayload,
                        $audit['reply'],
                        $audit,
                        $context->satekCtx,
                    );

                    $system1Model = (string) config('cloudflare.system1_model', '@cf/openai/gpt-oss-20b');
                    $system2Model = (string) config('cloudflare.default_model', '@cf/openai/gpt-oss-120b');

                    // Escalate System-1 failures to System-2; offload System-2 formatting/guard repairs to fast System-1
                    if ($routing['tier'] === 'system1') {
                        $repairTargetModel = $system2Model;
                        $repairLabel = 'escalated System-2';
                    } elseif (config('cloudflare.repair_use_system1', true)) {
                        $repairTargetModel = $system1Model;
                        $repairLabel = 'System-1';
                    } else {
                        $repairTargetModel = $routing['model'];
                        $repairLabel = 'same-tier';
                    }

                    $repairPayload['model'] = $repairTargetModel;
                    $repairPayload['reasoning_effort'] = 'low';
                    $repairKey = $this->pool->pickCandidates(2, $repairPayload, $repairTargetModel)->first() ?? $key;
                    $repairKeyModel = $this->client->resolveModelForKey($repairKey, $repairTargetModel);

                    try {
                        $repairRes = $this->client->chatCompletions($repairKey, $repairPayload);
                        if ($repairRes->successful()) {
                            $repairBody = $repairRes->json();
                            if (is_array($repairBody) && isset($repairBody['choices'])) {
                                $repairUsage = is_array($repairBody['usage'] ?? null) ? $repairBody['usage'] : null;
                                $this->pool->recordProviderUsage($repairKey, $repairRes, $repairUsage, $repairKeyModel);
                                $secondAudit = $this->hallucinationGuard->auditResponseBody($repairBody, $context->satekCtx);
                                $body = $repairBody;
                                if ($secondAudit['ok']) {
                                    $repaired = true;
                                    $hallucinationNote = '[HallucinationGuard auto-repaired: '.implode(', ', $flagged)." · {$repairLabel}]";
                                } else {
                                    $audit = $secondAudit;
                                }
                            }
                        }
                    } catch (Throwable) {
                        // Fall through to deterministic safe abstention below
                    }
                }

                if (! $repaired) {
                    $stillUngrounded = array_merge(
                        $audit['ungrounded_prices'] ?? [],
                        $audit['ungrounded_urls'] ?? [],
                        $audit['ungrounded_contacts'] ?? [],
                        $audit['ungrounded_discounts'] ?? [],
                    );
                    if ($stillUngrounded !== []) {
                        $body = $this->hallucinationGuard->applySafeAbstentionToBody(
                            $body,
                            $audit,
                            (string) ($context->satekCtx['language'] ?? 'vi'),
                        );
                        $hallucinationNote = '[HallucinationGuard abstained: '.implode(', ', $stillUngrounded).']';
                    } elseif (! empty($audit['language_mismatch'])) {
                        $hallucinationNote = '[LanguageGuard repair attempted]';
                    }
                }
            }
        }

        // Output Quality Auto-Repair Gate (anti-deflection, anti-cliffhanger, false-abstention & missed-URL self-healing)
        if ($hallucinationNote === null) {
            $selectedSysPrompt = is_string($context->upstreamPayload['messages'][0]['content'] ?? null)
                ? (string) $context->upstreamPayload['messages'][0]['content']
                : '';
            $qualityAudit = $this->outputQualityGuard->auditResponseBody($body, $context->satekCtx, $selectedSysPrompt);

            if (! $qualityAudit['ok']) {
                $system1Model = (string) config('cloudflare.system1_model', '@cf/openai/gpt-oss-20b');
                $system2Model = (string) config('cloudflare.default_model', '@cf/openai/gpt-oss-120b');
                $qRepairModel = $routing['tier'] === 'system1' ? $system2Model : $system1Model;
                $qRepairLabel = $routing['tier'] === 'system1' ? 'escalated System-2' : 'System-1';

                $qPayload = $context->upstreamPayload;
                $qMessages = is_array($qPayload['messages'] ?? null) ? $qPayload['messages'] : [];
                $origContent = is_string($body['choices'][0]['message']['content'] ?? null)
                    ? (string) $body['choices'][0]['message']['content']
                    : '';
                if ($origContent !== '') {
                    $qMessages[] = ['role' => 'assistant', 'content' => $origContent];
                }
                $qMessages[] = ['role' => 'user', 'content' => $qualityAudit['directive']];
                $qPayload['messages'] = $qMessages;
                $qPayload['model'] = $qRepairModel;
                $qPayload['reasoning_effort'] = 'low';

                // Prefer fast Groq key for minimal self-healing latency
                $qCandidates = $this->pool->pickCandidates(4, $qPayload, $qRepairModel);
                $qKey = $qCandidates->sortByDesc(static fn (PoolKey $k): int => $k->isGroq() ? 1 : 0)->first() ?? $key;
                $qKeyModel = $this->client->resolveModelForKey($qKey, $qRepairModel);

                try {
                    $qRes = $this->client->chatCompletions($qKey, $qPayload);
                    if ($qRes->successful()) {
                        $qBody = $qRes->json();
                        if (is_array($qBody) && isset($qBody['choices'])) {
                            $qUsage = is_array($qBody['usage'] ?? null) ? $qBody['usage'] : null;
                            $this->pool->recordProviderUsage($qKey, $qRes, $qUsage, $qKeyModel);

                            // Only adopt rewritten reply if it passes HallucinationGuard cleanly
                            $qHallucinationCheck = $this->hallucinationGuard->isEnabled()
                                ? $this->hallucinationGuard->auditResponseBody($qBody, $context->satekCtx)
                                : ['ok' => true];
                            if (! empty($qHallucinationCheck['ok'])) {
                                $body = $qBody;
                                $hallucinationNote = '[OutputQualityGuard auto-repaired: '.implode(', ', $qualityAudit['defects'])." · {$qRepairLabel}]";
                            }
                        }
                    }
                } catch (Throwable) {
                    // Fail-open: keep original reply
                }
            }
        }

        $body = $this->satekGuard->postProcessResponseBody($body, $context->satekCtx);

        if ($hallucinationNote === null) {
            $satekCtx = $context->satekCtx;
            $payload = $context->payload;
            $faqCache = $this->faqCache;
            $this->logger->defer(static function () use ($faqCache, $satekCtx, $payload, $body): void {
                $faqCache->storeFromResponseBody($satekCtx, $payload, $body);
            });
        }

        return [$body, $hallucinationNote];
    }

    /**
     * @param  array<string, mixed>  $assistantMsg
     * @param  array{tier: string, model: string, reason: ?string}  $routing
     */
    private function buildReasoningText(GatewayContext $context, array $assistantMsg, ?string $hallucinationNote, array $routing): ?string
    {
        $reasoningText = is_string($assistantMsg['reasoning_content'] ?? null)
            ? $assistantMsg['reasoning_content']
            : (is_string($assistantMsg['reasoning'] ?? null) ? $assistantMsg['reasoning'] : null);

        $diagNotes = [];
        if ($routing['tier'] === 'system1') {
            $diagNotes[] = '[Router: System-1 gpt-oss-20b'.($routing['reason'] ? " · {$routing['reason']}" : '').']';
        } elseif ($routing['tier'] === 'system2') {
            $diagNotes[] = '[Router: System-2 gpt-oss-120b'.($routing['reason'] ? " · {$routing['reason']}" : '').']';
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
