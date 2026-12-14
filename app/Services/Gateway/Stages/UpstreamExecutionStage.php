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
use Illuminate\Http\Client\ConnectionException;
use Throwable;

class UpstreamExecutionStage
{
    public function __construct(
        private readonly CfKeyPoolService $pool,
        private readonly CloudflareAiClient $client,
        private readonly SatekChatGuardService $satekGuard,
        private readonly SatekCloudRagService $cloudRag,
        private readonly SatekFaqCacheService $faqCache,
        private readonly SatekHallucinationGuardService $hallucinationGuard,
        private readonly GatewayLogger $logger,
    ) {}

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

        $maxAttempts = max((int) config('cloudflare.max_retries', 3), 1);
        $candidates = $this->pool->pickCandidates($maxAttempts, $context->upstreamPayload);

        if ($candidates->isEmpty()) {
            $this->logger->record(
                context: $context,
                keyLabel: null,
                model: $context->resolvedModel,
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
            ];
        }

        $lastStatus = 502;
        $lastError = GatewayContext::openAiError('Upstream AI request failed.', 'upstream_error', 'upstream_error');
        $lastKeyName = null;

        foreach ($candidates as $key) {
            /** @var PoolKey $key */
            $lastKeyName = $key->name;
            $keyModel = $this->client->resolveModelForKey($key, $context->payload['model'] ?? null);
            $startedAt = hrtime(true);

            try {
                $response = $this->client->chatCompletions($key, $context->upstreamPayload);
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
                $this->pool->recordProviderUsage($key, $response, $usage);

                $hallucinationNote = null;
                if ($context->isSatek()) {
                    [$body, $hallucinationNote] = $this->applySatekPostGuards($context, $key, $body);
                }

                $assistantMsg = is_array($body['choices'][0]['message'] ?? null) ? $body['choices'][0]['message'] : [];
                $responseText = is_string($assistantMsg['content'] ?? null) ? $assistantMsg['content'] : null;
                $reasoningText = $this->buildReasoningText($context, $assistantMsg, $hallucinationNote);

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
                'exhausted' => $this->pool->markExhausted($key, $classified['code'], $classified['message']),
                'rate_limited' => $this->pool->markRateLimited($key, $classified['message'], $classified['retry_after'] ?? null),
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
        ];
    }

    /**
     * Run hallucination audit + optional auto-repair + Satek post-processing + deferred FAQ cache store.
     *
     * @param  array<string, mixed>  $body
     * @return array{0: array<string, mixed>, 1: ?string}
     */
    private function applySatekPostGuards(GatewayContext $context, PoolKey $key, array $body): array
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

                    try {
                        $repairRes = $this->client->chatCompletions($key, $repairPayload);
                        if ($repairRes->successful()) {
                            $repairBody = $repairRes->json();
                            if (is_array($repairBody) && isset($repairBody['choices'])) {
                                $repairUsage = is_array($repairBody['usage'] ?? null) ? $repairBody['usage'] : null;
                                $this->pool->recordProviderUsage($key, $repairRes, $repairUsage);
                                $secondAudit = $this->hallucinationGuard->auditResponseBody($repairBody, $context->satekCtx);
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
     */
    private function buildReasoningText(GatewayContext $context, array $assistantMsg, ?string $hallucinationNote): ?string
    {
        $reasoningText = is_string($assistantMsg['reasoning_content'] ?? null)
            ? $assistantMsg['reasoning_content']
            : (is_string($assistantMsg['reasoning'] ?? null) ? $assistantMsg['reasoning'] : null);

        $diagNotes = [];
        if (! empty($context->ragMeta['compressed'])) {
            $fileNote = ! empty($context->ragMeta['pruned_files']) ? " · files {$context->ragMeta['pruned_files']}" : '';
            $diagNotes[] = "[CloudRAG {$context->ragMeta['mode']}{$fileNote} {$context->ragMeta['original_tokens']}→{$context->ragMeta['compressed_tokens']} tok · {$context->ragMeta['selected_chunks']} chunks · {$context->ragMeta['selected_qna']} Q&A]";
        }
        if ($hallucinationNote !== null) {
            $diagNotes[] = $hallucinationNote;
        }

        if ($diagNotes === []) {
            return $reasoningText;
        }

        $prefix = implode(' ', $diagNotes);

        return $reasoningText !== null && trim($reasoningText) !== ''
            ? $prefix."\n".$reasoningText
            : $prefix;
    }
}
