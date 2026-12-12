<?php

namespace App\Services\Cloudflare;

use App\Models\CfRequestLog;
use App\Models\User;
use App\Models\WidgetClient;
use App\Services\LocalAi\LocalAiSettingsService;
use App\Services\LocalAi\LocalGatewayService;
use App\Services\Satek\SatekChatGuardService;
use App\Services\Satek\SatekCloudRagService;
use App\Services\Satek\SatekFaqCacheService;
use App\Services\Satek\SatekFastRouterService;
use App\Services\Satek\SatekHallucinationGuardService;
use Illuminate\Http\Client\ConnectionException;
use Throwable;

class CfGatewayService
{
    public function __construct(
        private readonly CfKeyPoolService $pool,
        private readonly CloudflareAiClient $client,
        private readonly LocalAiSettingsService $localSettings,
        private readonly LocalGatewayService $localGateway,
        private readonly SatekChatGuardService $satekGuard,
        private readonly SatekCloudRagService $cloudRag,
        private readonly SatekFaqCacheService $faqCache,
        private readonly SatekHallucinationGuardService $hallucinationGuard,
        private readonly SatekFastRouterService $fastRouter,
    ) {}

    /**
     * Execute a chat completion request across local self-hosted AI or Cloudflare/Groq pool with failover.
     *
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, status: int, data: array<string, mixed>, key_name?: string}
     */
    public function chatCompletions(
        array $payload,
        ?User $user = null,
        ?string $tokenName = null,
        ?WidgetClient $widgetClient = null,
    ): array {
        $strategy = $this->pool->activeStrategy();

        if ($this->localSettings->isExplicitLocalModel($payload['model'] ?? null) || $strategy === 'local_only') {
            return $this->localGateway->chatCompletions($payload, $user, $tokenName, $widgetClient);
        }

        $resolvedModel = $this->client->resolveModel($payload['model'] ?? null);
        $requestMessages = is_array($payload['messages'] ?? null) ? $payload['messages'] : null;

        $satekCtx = $this->satekGuard->analyze($payload);
        if ($satekCtx['is_satek']) {
            // 1. Fast-Path Security Shield (5ms, 0 AI tokens) for indisputable prompt-injection / exploit attacks
            if (config('cloudflare.fast_path_injection_shield', true) && ! empty($satekCtx['is_hard_security_attack'])) {
                $shieldStart = hrtime(true);
                $shieldBody = $this->satekGuard->buildFastPathRefusalBody($satekCtx, $payload, 'security');
                $shieldContent = is_string($shieldBody['choices'][0]['message']['content'] ?? null)
                    ? $shieldBody['choices'][0]['message']['content']
                    : null;
                $durationMs = max(1, $this->elapsedMs($shieldStart));

                $this->recordLog(
                    $user,
                    $widgetClient,
                    $tokenName,
                    null,
                    'shield:injection',
                    $resolvedModel,
                    200,
                    $shieldBody['usage'] ?? null,
                    $durationMs,
                    null,
                    $requestMessages,
                    $shieldContent,
                    '[SecurityShield fast-path blocked prompt injection / exploit attempt (0 tokens)]'
                );

                return [
                    'ok' => true,
                    'status' => 200,
                    'data' => $shieldBody,
                    'key_name' => 'shield:injection',
                ];
            }

            // 1b. Fast-Path Text-Only Media Shield (5ms, 0 AI tokens) when customer uploads image/file only
            if (config('cloudflare.text_only_media_guard', true) && ! empty($satekCtx['is_media_only'])) {
                $mediaStart = hrtime(true);
                $mediaBody = $this->satekGuard->buildFastPathRefusalBody($satekCtx, $payload, 'media');
                $mediaContent = is_string($mediaBody['choices'][0]['message']['content'] ?? null)
                    ? $mediaBody['choices'][0]['message']['content']
                    : null;
                $durationMs = max(1, $this->elapsedMs($mediaStart));

                $this->recordLog(
                    $user,
                    $widgetClient,
                    $tokenName,
                    null,
                    'shield:media',
                    $resolvedModel,
                    200,
                    $mediaBody['usage'] ?? null,
                    $durationMs,
                    null,
                    $requestMessages,
                    $mediaContent,
                    '[MediaShield fast-path redirected image/file upload on text-only channel (0 tokens)]'
                );

                return [
                    'ok' => true,
                    'status' => 200,
                    'data' => $mediaBody,
                    'key_name' => 'shield:media',
                ];
            }

            // 2. Multi-tenant KB-isolated FAQ Cache lookup (0 tokens, never blocked by abuse burst)
            $cacheStart = hrtime(true);
            $cached = $this->faqCache->lookup($satekCtx, $payload);
            if ($cached !== null) {
                $durationMs = max(1, $this->elapsedMs($cacheStart));
                $cachedBody = $cached['body'];
                $cachedContent = is_string($cachedBody['choices'][0]['message']['content'] ?? null)
                    ? $cachedBody['choices'][0]['message']['content']
                    : null;
                $matchType = (string) ($cached['match_type'] ?? 'exact');
                $cacheKeyLabel = $matchType === 'semantic' ? 'cache:faq_semantic' : 'cache:faq';

                $this->recordLog(
                    $user,
                    $widgetClient,
                    $tokenName,
                    null,
                    $cacheKeyLabel,
                    $resolvedModel,
                    200,
                    is_array($cachedBody['usage'] ?? null) ? $cachedBody['usage'] : null,
                    $durationMs,
                    null,
                    $requestMessages,
                    $cachedContent,
                    "FAQ cache hit ({$matchType}) #{$cached['cache_id']} (similarity: {$cached['similarity']})"
                );

                return [
                    'ok' => true,
                    'status' => 200,
                    'data' => $cachedBody,
                    'key_name' => $cacheKeyLabel,
                ];
            }

            // 3. Per-Tenant Abuse Burst Shield (protects shared pool quota from repeated uncached spam floods)
            if ($this->satekGuard->isAbuseBurst($tokenName, $satekCtx)) {
                $abuseStart = hrtime(true);
                $abuseBody = $this->satekGuard->buildFastPathRefusalBody($satekCtx, $payload, 'abuse');
                $abuseContent = is_string($abuseBody['choices'][0]['message']['content'] ?? null)
                    ? $abuseBody['choices'][0]['message']['content']
                    : null;
                $durationMs = max(1, $this->elapsedMs($abuseStart));

                $this->recordLog(
                    $user,
                    $widgetClient,
                    $tokenName,
                    null,
                    'shield:abuse',
                    $resolvedModel,
                    200,
                    $abuseBody['usage'] ?? null,
                    $durationMs,
                    null,
                    $requestMessages,
                    $abuseContent,
                    '[AbuseShield blocked repeated duplicate spam burst (0 tokens)]'
                );

                return [
                    'ok' => true,
                    'status' => 200,
                    'data' => $abuseBody,
                    'key_name' => 'shield:abuse',
                ];
            }
        }

        $gatekeeperHints = [];
        if ($satekCtx['is_satek']) {
            // 4. Unified 1-Call Batch Gatekeeper & Zero-LLM Fast Router (0ms PHP + @cf/baai/bge-reranker-base)
            $routeStart = hrtime(true);
            $gatekeeperHints = $this->fastRouter->evaluate($payload, $satekCtx);

            if (! empty($gatekeeperHints['handled']) && is_array($gatekeeperHints['body'] ?? null)) {
                $routeDurationMs = max(1, $this->elapsedMs($routeStart));
                $routeKey = (string) ($gatekeeperHints['route_key'] ?? 'router:fast');
                $routeBody = $gatekeeperHints['body'];
                $routeContent = is_string($routeBody['choices'][0]['message']['content'] ?? null)
                    ? $routeBody['choices'][0]['message']['content']
                    : null;

                $this->recordLog(
                    $user,
                    $widgetClient,
                    $tokenName,
                    null,
                    $routeKey,
                    $resolvedModel,
                    200,
                    is_array($routeBody['usage'] ?? null) ? $routeBody['usage'] : null,
                    $routeDurationMs,
                    null,
                    $requestMessages,
                    $routeContent,
                    is_string($gatekeeperHints['reason'] ?? null) ? $gatekeeperHints['reason'] : null
                );

                return [
                    'ok' => true,
                    'status' => 200,
                    'data' => $routeBody,
                    'key_name' => $routeKey,
                ];
            }
        }

        $upstreamPayload = $payload;
        $ragMeta = [
            'compressed' => false,
            'mode' => 'none',
            'original_tokens' => 0,
            'compressed_tokens' => 0,
            'selected_chunks' => 0,
            'selected_qna' => 0,
            'pruned_files' => null,
        ];
        if ($satekCtx['is_satek']) {
            $ragMeta = $this->cloudRag->compressPayload($upstreamPayload, $satekCtx, $gatekeeperHints);
            $upstreamPayload = $this->satekGuard->preProcessPayload($ragMeta['payload'], $satekCtx);
        }

        $maxAttempts = max((int) config('cloudflare.max_retries', 3), 1);
        $candidates = $this->pool->pickCandidates($maxAttempts, $upstreamPayload);

        if ($candidates->isEmpty()) {
            if ($strategy === 'smart_balance_fallback') {
                return $this->localGateway->chatCompletions($payload, $user, $tokenName, $widgetClient);
            }

            $this->recordLog($user, $widgetClient, $tokenName, null, null, $resolvedModel, 503, null, 0, 'No active Cloudflare keys available in pool', $requestMessages);

            return [
                'ok' => false,
                'status' => 503,
                'data' => $this->openAiError(
                    'No active Cloudflare API keys are currently available in the pool (all keys may be exhausted, in cooldown, or disabled).',
                    'pool_exhausted',
                    'pool_exhausted'
                ),
            ];
        }

        $lastStatus = 502;
        $lastError = $this->openAiError('Upstream Cloudflare request failed.', 'upstream_error', 'upstream_error');
        $lastKeyName = null;

        foreach ($candidates as $key) {
            /** @var PoolKey $key */
            $lastKeyName = $key->name;
            $keyModel = $this->client->resolveModelForKey($key, $payload['model'] ?? null);
            $startedAt = hrtime(true);

            try {
                $response = $this->client->chatCompletions($key, $upstreamPayload);
            } catch (ConnectionException $e) {
                $durationMs = $this->elapsedMs($startedAt);
                $this->pool->markTransientFailure($key, 'timeout', $e->getMessage());
                $this->recordLog($user, $widgetClient, $tokenName, $key->dbModel?->id, $key->name, $keyModel, 504, null, $durationMs, $e->getMessage(), $requestMessages);

                $lastStatus = 504;
                $lastError = $this->openAiError(
                    'Upstream AI request timed out.',
                    'timeout_error',
                    'upstream_timeout'
                );

                continue;
            } catch (Throwable $e) {
                $durationMs = $this->elapsedMs($startedAt);
                $this->pool->markTransientFailure($key, 'exception', $e->getMessage());
                $this->recordLog($user, $widgetClient, $tokenName, $key->dbModel?->id, $key->name, $keyModel, 502, null, $durationMs, $e->getMessage(), $requestMessages);

                $lastStatus = 502;
                $lastError = $this->openAiError($e->getMessage(), 'upstream_error', 'upstream_error');

                continue;
            }

            $durationMs = $this->elapsedMs($startedAt);

            if ($response->successful()) {
                $body = $response->json();
                if (! is_array($body) || ! isset($body['choices'])) {
                    $this->pool->markTransientFailure($key, 'invalid_json', 'Unexpected response format from upstream AI');
                    $this->recordLog($user, $widgetClient, $tokenName, $key->dbModel?->id, $key->name, $keyModel, 502, null, $durationMs, 'Unexpected response format from upstream AI', $requestMessages);

                    $lastStatus = 502;
                    $lastError = $this->openAiError('Unexpected response format from upstream AI.', 'upstream_error', 'invalid_response');

                    continue;
                }

                $this->pool->markSuccess($key);

                $usage = is_array($body['usage'] ?? null) ? $body['usage'] : null;
                $this->pool->recordProviderUsage($key, $response, $usage);

                $hallucinationNote = null;
                if ($satekCtx['is_satek']) {
                    if ($this->hallucinationGuard->isEnabled()) {
                        $audit = $this->hallucinationGuard->auditResponseBody($body, $satekCtx);
                        if (! $audit['ok']) {
                            $flagged = array_merge(
                                $audit['ungrounded_prices'] ?? [],
                                $audit['ungrounded_urls'] ?? [],
                                $audit['ungrounded_contacts'] ?? [],
                                $audit['ungrounded_discounts'] ?? [],
                                ! empty($audit['language_mismatch']) ? ['language_mismatch'] : []
                            );
                            $repaired = false;

                            if ($this->hallucinationGuard->isAutoRepairEnabled()) {
                                $repairPayload = $this->hallucinationGuard->buildRepairPayload(
                                    $upstreamPayload,
                                    $audit['reply'],
                                    $audit,
                                    $satekCtx
                                );

                                try {
                                    $repairRes = $this->client->chatCompletions($key, $repairPayload);
                                    if ($repairRes->successful()) {
                                        $repairBody = $repairRes->json();
                                        if (is_array($repairBody) && isset($repairBody['choices'])) {
                                            $repairUsage = is_array($repairBody['usage'] ?? null) ? $repairBody['usage'] : null;
                                            $this->pool->recordProviderUsage($key, $repairRes, $repairUsage);
                                            $secondAudit = $this->hallucinationGuard->auditResponseBody($repairBody, $satekCtx);
                                            $body = $repairBody;
                                            if ($secondAudit['ok']) {
                                                $repaired = true;
                                                $hallucinationNote = '[HallucinationGuard auto-repaired: '.implode(', ', $flagged).']';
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
                                    $audit['ungrounded_discounts'] ?? []
                                );
                                if ($stillUngrounded !== []) {
                                    $body = $this->hallucinationGuard->applySafeAbstentionToBody(
                                        $body,
                                        $audit,
                                        (string) ($satekCtx['language'] ?? 'vi')
                                    );
                                    $hallucinationNote = '[HallucinationGuard abstained: '.implode(', ', $stillUngrounded).']';
                                } elseif (! empty($audit['language_mismatch'])) {
                                    $hallucinationNote = '[LanguageGuard repair attempted]';
                                }
                            }
                        }
                    }

                    $body = $this->satekGuard->postProcessResponseBody($body, $satekCtx);
                    if ($hallucinationNote === null) {
                        $this->faqCache->storeFromResponseBody($satekCtx, $payload, $body);
                    }
                }

                $assistantMsg = is_array($body['choices'][0]['message'] ?? null) ? $body['choices'][0]['message'] : [];
                $responseText = is_string($assistantMsg['content'] ?? null) ? $assistantMsg['content'] : null;
                $reasoningText = is_string($assistantMsg['reasoning_content'] ?? null)
                    ? $assistantMsg['reasoning_content']
                    : (is_string($assistantMsg['reasoning'] ?? null) ? $assistantMsg['reasoning'] : null);

                $diagNotes = [];
                if ($ragMeta['compressed']) {
                    $fileNote = ! empty($ragMeta['pruned_files']) ? " · files {$ragMeta['pruned_files']}" : '';
                    $diagNotes[] = "[CloudRAG {$ragMeta['mode']}{$fileNote} {$ragMeta['original_tokens']}→{$ragMeta['compressed_tokens']} tok · {$ragMeta['selected_chunks']} chunks · {$ragMeta['selected_qna']} Q&A]";
                }
                if ($hallucinationNote !== null) {
                    $diagNotes[] = $hallucinationNote;
                }
                if ($diagNotes !== []) {
                    $prefix = implode(' ', $diagNotes);
                    $reasoningText = $reasoningText !== null && trim($reasoningText) !== ''
                        ? $prefix."\n".$reasoningText
                        : $prefix;
                }

                $this->recordLog($user, $widgetClient, $tokenName, $key->dbModel?->id, $key->name, $keyModel, 200, $usage, $durationMs, null, $requestMessages, $responseText, $reasoningText);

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
                'exhausted' => $this->pool->markExhausted($key, $classified['code'], $classified['message']),
                'rate_limited' => $this->pool->markRateLimited($key, $classified['message'], $classified['retry_after'] ?? null),
                'unauthorized' => $this->pool->markUnauthorized($key, $classified['code'], $classified['message']),
                'paid_required', 'transient' => $this->pool->markTransientFailure($key, $classified['code'], $classified['message']),
                default => null,
            };

            $this->recordLog(
                $user,
                $widgetClient,
                $tokenName,
                $key->dbModel?->id,
                $key->name,
                $keyModel,
                $status,
                null,
                $durationMs,
                $classified['message'],
                $requestMessages
            );

            $lastStatus = $status;
            $lastError = $this->openAiError(
                $classified['message'],
                $classified['category'] === 'client_error' ? 'invalid_request_error' : 'upstream_error',
                $classified['code']
            );

            if (! $classified['retryable']) {
                if ($strategy === 'smart_balance_fallback') {
                    return $this->localGateway->chatCompletions($payload, $user, $tokenName, $widgetClient);
                }

                return [
                    'ok' => false,
                    'status' => $status,
                    'data' => $lastError,
                    'key_name' => $key->name,
                ];
            }
        }

        if ($strategy === 'smart_balance_fallback') {
            return $this->localGateway->chatCompletions($payload, $user, $tokenName, $widgetClient);
        }

        return [
            'ok' => false,
            'status' => $lastStatus >= 400 ? $lastStatus : 502,
            'data' => $lastError,
            'key_name' => $lastKeyName,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $usage
     * @param  array<int, mixed>|null  $requestMessages
     */
    private function recordLog(
        ?User $user,
        ?WidgetClient $widgetClient,
        ?string $tokenName,
        ?int $cfKeyId,
        ?string $cfKeyLabel,
        string $model,
        int $statusCode,
        ?array $usage,
        int $durationMs,
        ?string $errorMessage,
        ?array $requestMessages = null,
        ?string $responseText = null,
        ?string $reasoningText = null,
    ): void {
        CfRequestLog::recordGatewayCall(
            $user,
            $widgetClient,
            $tokenName,
            $cfKeyId,
            $cfKeyLabel,
            $model,
            $statusCode,
            $usage,
            $durationMs,
            $errorMessage,
            $requestMessages,
            $responseText,
            $reasoningText,
        );
    }

    /**
     * @return array{error: array{message: string, type: string, param: null, code: string}}
     */
    private function openAiError(string $message, string $type, string $code): array
    {
        return [
            'error' => [
                'message' => $message,
                'type' => $type,
                'param' => null,
                'code' => $code,
            ],
        ];
    }

    private function elapsedMs(int $startedAtNs): int
    {
        return (int) max(0, round((hrtime(true) - $startedAtNs) / 1_000_000));
    }
}
