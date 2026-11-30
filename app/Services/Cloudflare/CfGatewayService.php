<?php

namespace App\Services\Cloudflare;

use App\Models\CfRequestLog;
use App\Models\User;
use App\Models\WidgetClient;
use Illuminate\Http\Client\ConnectionException;
use Throwable;

class CfGatewayService
{
    public function __construct(
        private readonly CfKeyPoolService $pool,
        private readonly CloudflareAiClient $client,
    ) {}

    /**
     * Execute a chat completion request across the Cloudflare key pool with automatic failover.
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
        $maxAttempts = max((int) config('cloudflare.max_retries', 3), 1);
        $candidates = $this->pool->pickCandidates($maxAttempts);
        $resolvedModel = $this->client->resolveModel($payload['model'] ?? null);
        $requestMessages = is_array($payload['messages'] ?? null) ? $payload['messages'] : null;

        if ($candidates->isEmpty()) {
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
            $startedAt = hrtime(true);

            try {
                $response = $this->client->chatCompletions($key, $payload);
            } catch (ConnectionException $e) {
                $durationMs = $this->elapsedMs($startedAt);
                $this->pool->markTransientFailure($key, 'timeout', $e->getMessage());
                $this->recordLog($user, $widgetClient, $tokenName, $key->dbModel?->id, $key->name, $resolvedModel, 504, null, $durationMs, $e->getMessage(), $requestMessages);

                $lastStatus = 504;
                $lastError = $this->openAiError(
                    'Cloudflare Workers AI request timed out.',
                    'timeout_error',
                    'upstream_timeout'
                );

                continue;
            } catch (Throwable $e) {
                $durationMs = $this->elapsedMs($startedAt);
                $this->pool->markTransientFailure($key, 'exception', $e->getMessage());
                $this->recordLog($user, $widgetClient, $tokenName, $key->dbModel?->id, $key->name, $resolvedModel, 502, null, $durationMs, $e->getMessage(), $requestMessages);

                $lastStatus = 502;
                $lastError = $this->openAiError($e->getMessage(), 'upstream_error', 'upstream_error');

                continue;
            }

            $durationMs = $this->elapsedMs($startedAt);

            if ($response->successful()) {
                $body = $response->json();
                if (! is_array($body) || ! isset($body['choices'])) {
                    $this->pool->markTransientFailure($key, 'invalid_json', 'Unexpected response format from Cloudflare');
                    $this->recordLog($user, $widgetClient, $tokenName, $key->dbModel?->id, $key->name, $resolvedModel, 502, null, $durationMs, 'Unexpected response format from Cloudflare', $requestMessages);

                    $lastStatus = 502;
                    $lastError = $this->openAiError('Unexpected response format from Cloudflare Workers AI.', 'upstream_error', 'invalid_response');

                    continue;
                }

                $this->pool->markSuccess($key);

                $usage = is_array($body['usage'] ?? null) ? $body['usage'] : null;
                $neurons = is_numeric($usage['neurons'] ?? null) ? (float) $usage['neurons'] : null;
                if ($neurons !== null && $neurons > 0) {
                    $this->pool->recordNeuronsUsed($key, $neurons);
                }

                $assistantMsg = is_array($body['choices'][0]['message'] ?? null) ? $body['choices'][0]['message'] : [];
                $responseText = is_string($assistantMsg['content'] ?? null) ? $assistantMsg['content'] : null;
                $reasoningText = is_string($assistantMsg['reasoning_content'] ?? null)
                    ? $assistantMsg['reasoning_content']
                    : (is_string($assistantMsg['reasoning'] ?? null) ? $assistantMsg['reasoning'] : null);

                $this->recordLog($user, $widgetClient, $tokenName, $key->dbModel?->id, $key->name, $resolvedModel, 200, $usage, $durationMs, null, $requestMessages, $responseText, $reasoningText);

                return [
                    'ok' => true,
                    'status' => 200,
                    'data' => $body,
                    'key_name' => $key->name,
                ];
            }

            $classified = $this->client->classifyFailure($response);
            $status = $response->status();

            match ($classified['category']) {
                'exhausted' => $this->pool->markExhausted($key, $classified['code'], $classified['message']),
                'rate_limited' => $this->pool->markRateLimited($key, $classified['message']),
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
                $resolvedModel,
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
        if (! config('cloudflare.log_requests', true)) {
            return;
        }

        $storeContent = (bool) config('cloudflare.log_content', true);

        CfRequestLog::create([
            'user_id' => $user?->id,
            'widget_client_id' => $widgetClient?->id,
            'token_name' => $tokenName,
            'cf_key_id' => $cfKeyId,
            'cf_key_label' => $cfKeyLabel,
            'model' => $model,
            'request_messages' => $storeContent ? $requestMessages : null,
            'response_text' => $storeContent ? $responseText : null,
            'reasoning_text' => $storeContent ? $reasoningText : null,
            'status_code' => $statusCode,
            'prompt_tokens' => isset($usage['prompt_tokens']) ? (int) $usage['prompt_tokens'] : null,
            'completion_tokens' => isset($usage['completion_tokens']) ? (int) $usage['completion_tokens'] : null,
            'total_tokens' => isset($usage['total_tokens']) ? (int) $usage['total_tokens'] : null,
            'neurons' => is_numeric($usage['neurons'] ?? null) ? (float) $usage['neurons'] : null,
            'duration_ms' => $durationMs,
            'error_message' => $errorMessage ? mb_substr($errorMessage, 0, 2000) : null,
        ]);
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
