<?php

namespace App\Services\Cloudflare;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class CloudflareAiClient
{
    /**
     * Split optional `:low | :medium | :high` reasoning suffix from requested model name.
     *
     * @return array{model: string, effort: ?string}
     */
    public function splitModelAndEffort(?string $requestedModel): array
    {
        $raw = trim((string) $requestedModel);
        if ($raw === '') {
            return ['model' => '', 'effort' => null];
        }

        if (preg_match('/^(.+):(none|low|medium|high)$/i', $raw, $matches)) {
            return [
                'model' => trim($matches[1]),
                'effort' => strtolower($matches[2]),
            ];
        }

        return ['model' => $raw, 'effort' => null];
    }

    /**
     * Resolve user-requested model or alias to a Cloudflare model ID.
     */
    public function resolveModel(?string $requestedModel): string
    {
        ['model' => $model] = $this->splitModelAndEffort($requestedModel);
        if ($model === '') {
            return (string) config('cloudflare.default_model', '@cf/openai/gpt-oss-120b');
        }

        $aliases = config('cloudflare.model_aliases', []);

        return $aliases[$model] ?? $model;
    }

    /**
     * Resolve model ID specifically for the selected provider (Cloudflare vs Groq vs OpenAI Luna).
     */
    public function resolveModelForKey(PoolKey $key, ?string $requestedModel): string
    {
        $cfResolved = $this->resolveModel($requestedModel);

        if ($key->isLuna()) {
            if (in_array($cfResolved, ['default', 'luna', 'gpt-6-luna', '@cf/openai/gpt-oss-120b', '@cf/openai/gpt-oss-20b', 'openai/gpt-oss-120b', 'openai/gpt-oss-20b', 'gpt-oss-120b', 'gpt-oss-20b'], true)) {
                return (string) config('cloudflare.luna_default_model', 'gpt-6-luna');
            }

            if (str_starts_with($cfResolved, '@cf/')) {
                return (string) config('cloudflare.luna_default_model', 'gpt-6-luna');
            }

            return $cfResolved;
        }

        if (! $key->isGroq()) {
            if ($cfResolved === 'openai/gpt-oss-120b') {
                return '@cf/openai/gpt-oss-120b';
            }
            if ($cfResolved === 'openai/gpt-oss-20b') {
                return '@cf/openai/gpt-oss-20b';
            }

            return $cfResolved;
        }

        if ($cfResolved === '@cf/openai/gpt-oss-120b' || $cfResolved === 'gpt-oss-120b') {
            return (string) config('cloudflare.groq_default_model', 'openai/gpt-oss-120b');
        }

        if ($cfResolved === '@cf/openai/gpt-oss-20b' || $cfResolved === 'gpt-oss-20b') {
            return (string) config('cloudflare.groq_system1_model', 'openai/gpt-oss-20b');
        }

        if (str_starts_with($cfResolved, '@cf/')) {
            return substr($cfResolved, 4);
        }

        return $cfResolved;
    }

    /**
     * Call Cloudflare Workers AI or Groq OpenAI-compatible chat completions endpoint.
     *
     * @param  array<string, mixed>  $inputPayload
     */
    public function chatCompletions(PoolKey $key, array $inputPayload, ?int $timeoutSeconds = null): Response
    {
        if ($key->isLuna()) {
            $baseUrl = rtrim((string) config('cloudflare.luna_base_url', 'https://api.openai.com/v1'), '/');
            $url = "{$baseUrl}/chat/completions";
        } elseif ($key->isGroq()) {
            $baseUrl = rtrim((string) config('cloudflare.groq_base_url', 'https://api.groq.com/openai/v1'), '/');
            $url = "{$baseUrl}/chat/completions";
        } else {
            $baseUrl = rtrim((string) config('cloudflare.base_url', 'https://api.cloudflare.com/client/v4'), '/');
            $url = "{$baseUrl}/accounts/{$key->accountId}/ai/v1/chat/completions";
        }

        $payload = $this->buildUpstreamPayload($key, $inputPayload);
        $timeout = max(5, $timeoutSeconds ?? (int) config('cloudflare.timeout', 60));

        return Http::withToken($key->apiToken)
            ->acceptJson()
            ->asJson()
            ->timeout($timeout)
            ->post($url, $payload);
    }

    /**
     * Classify an unsuccessful upstream HTTP response so the pool reacts appropriately.
     *
     * @return array{category: string, code: string, message: string, retryable: bool, retry_after?: int}
     */
    public function classifyFailure(Response $response, string $provider = 'cloudflare'): array
    {
        $status = $response->status();
        $json = $response->json();
        $rawBody = $response->body();

        $errorCode = $this->extractErrorCode($json, $status);
        $message = $this->extractErrorMessage($json, $rawBody, $status);
        $haystack = strtolower($errorCode.' '.$message.' '.$rawBody);

        if ($provider === 'luna') {
            $retryAfter = (int) ($response->header('retry-after') ?: 0);

            if ($status === 429) {
                $isQuotaExhausted = $errorCode === 'insufficient_quota'
                    || str_contains($haystack, 'insufficient_quota')
                    || str_contains($haystack, 'exceeded your current quota')
                    || str_contains($haystack, 'billing');

                return [
                    'category' => $isQuotaExhausted ? 'exhausted' : 'rate_limited',
                    'code' => $errorCode ?: '429',
                    'message' => $message,
                    'retryable' => true,
                    'retry_after' => $retryAfter > 0 ? $retryAfter : null,
                ];
            }
        }

        if ($provider === 'groq') {
            $retryAfter = (int) ($response->header('retry-after') ?: 0);

            if ($status === 429) {
                $remainingReq = $response->header('x-ratelimit-remaining-requests');
                $isDailyCap = ($remainingReq !== null && $remainingReq !== '' && (int) $remainingReq <= 0)
                    || str_contains($haystack, 'tokens per day')
                    || str_contains($haystack, 'requests per day')
                    || str_contains($haystack, 'tpd')
                    || str_contains($haystack, 'rpd');

                return [
                    'category' => $isDailyCap ? 'exhausted' : 'rate_limited',
                    'code' => $errorCode ?: '429',
                    'message' => $message,
                    'retryable' => true,
                    'retry_after' => $retryAfter > 0 ? $retryAfter : null,
                ];
            }

            if ($status === 413) {
                return [
                    'category' => 'transient',
                    'code' => '413',
                    'message' => $message,
                    'retryable' => true,
                ];
            }
        }

        if (
            in_array($errorCode, ['4006', '3036'], true)
            || str_contains($haystack, 'daily free allocation')
            || str_contains($haystack, '10,000 neurons')
        ) {
            return [
                'category' => 'exhausted',
                'code' => in_array($errorCode, ['4006', '3036'], true) ? $errorCode : '4006',
                'message' => $message,
                'retryable' => true,
            ];
        }

        if ($errorCode === '5035') {
            return [
                'category' => 'paid_required',
                'code' => '5035',
                'message' => $message,
                'retryable' => true,
            ];
        }

        if ($status === 429) {
            return [
                'category' => 'rate_limited',
                'code' => $errorCode ?: '429',
                'message' => $message,
                'retryable' => true,
            ];
        }

        if ($status === 401 || $status === 403) {
            return [
                'category' => 'unauthorized',
                'code' => $errorCode ?: (string) $status,
                'message' => $message,
                'retryable' => true,
            ];
        }

        if ($status >= 500) {
            return [
                'category' => 'transient',
                'code' => $errorCode ?: (string) $status,
                'message' => $message,
                'retryable' => true,
            ];
        }

        if (
            in_array($errorCode, ['tool_use_failed', 'json_validate_failed', 'failed_generation'], true)
            || str_contains($haystack, 'tool choice is none')
            || str_contains($haystack, 'failed to generate json')
            || str_contains($haystack, 'failed to validate json')
        ) {
            return [
                'category' => 'model_error',
                'code' => $errorCode ?: (string) $status,
                'message' => $message,
                'retryable' => true,
            ];
        }

        return [
            'category' => 'client_error',
            'code' => $errorCode ?: (string) $status,
            'message' => $message,
            'retryable' => false,
        ];
    }

    /**
     * Build a clean OpenAI-compatible payload for Cloudflare Workers AI or Groq.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function buildUpstreamPayload(PoolKey $key, array $input): array
    {
        ['effort' => $modelEffort] = $this->splitModelAndEffort($input['model'] ?? null);
        $model = $this->resolveModelForKey($key, $input['model'] ?? null);

        $messages = $this->normalizeMessagesForModel($input['messages'], $model);

        $payload = [
            'model' => $model,
            'messages' => $messages,
            'stream' => false,
        ];

        $passthroughFields = [
            'temperature',
            'top_p',
            'presence_penalty',
            'frequency_penalty',
            'stop',
            'seed',
            'response_format',
            'tools',
            'tool_choice',
        ];

        foreach ($passthroughFields as $field) {
            if (array_key_exists($field, $input) && $input[$field] !== null) {
                $payload[$field] = $input[$field];
            }
        }

        $defaultMaxTokens = (int) config('cloudflare.default_max_tokens', 2048);
        $maxTokens = $input['max_tokens'] ?? $input['max_completion_tokens'] ?? ($defaultMaxTokens > 0 ? $defaultMaxTokens : null);

        if ($key->isLuna()) {
            $payload['messages'] = $this->optimizeMessagesForLunaPrefixCache($messages);

            if ($maxTokens !== null) {
                $payload['max_completion_tokens'] = (int) $maxTokens;
            }

            if (is_string($input['prompt_cache_key'] ?? null) && trim($input['prompt_cache_key']) !== '') {
                $payload['prompt_cache_key'] = trim($input['prompt_cache_key']);
            }

            $effort = $input['reasoning_effort'] ?? $modelEffort ?? config('cloudflare.luna_main_reasoning_effort', 'low');
            if ($effort !== null && $effort !== '') {
                $payload['reasoning_effort'] = strtolower((string) $effort);
            }

            // OpenAI gpt-6-luna rejects non-default temperature/sampling params whenever reasoning_effort != 'none'
            if (($payload['reasoning_effort'] ?? 'low') !== 'none') {
                unset($payload['temperature'], $payload['top_p'], $payload['presence_penalty'], $payload['frequency_penalty']);
            }
        } else {
            if ($maxTokens !== null) {
                $payload['max_tokens'] = (int) $maxTokens;
            }

            $effort = $input['reasoning_effort'] ?? $modelEffort ?? config('cloudflare.default_reasoning_effort');
            if ($effort !== null && $effort !== '' && str_contains($model, 'gpt-oss')) {
                $payload['reasoning_effort'] = $effort;
            }
        }

        return $payload;
    }

    /**
     * Keep `messages[0]` (role=system) 100% tenant-static on OpenAI Luna calls by moving per-turn
     * dynamic RAG chunks, customer memory, and turn directives into the final `user` message.
     * Empirically required because `gpt-6-luna` invalidates the entire system-block prefix cache
     * whenever any byte inside any `system` message changes (~60-70% input cost reduction on hits).
     *
     * @param  array<int, mixed>  $messages
     * @return array<int, mixed>
     */
    private function optimizeMessagesForLunaPrefixCache(array $messages): array
    {
        $sysIdx = null;
        $lastUserIdx = null;
        foreach ($messages as $idx => $msg) {
            if (! is_array($msg)) {
                continue;
            }
            $role = strtolower((string) ($msg['role'] ?? ''));
            if ($role === 'system' && $sysIdx === null && is_string($msg['content'] ?? null)) {
                $sysIdx = $idx;
            } elseif ($role === 'user') {
                $lastUserIdx = $idx;
            }
        }

        if ($sysIdx === null || $lastUserIdx === null) {
            return $messages;
        }

        $sysContent = (string) $messages[$sysIdx]['content'];
        $splitPos = null;
        foreach ([
            '<qna_list>',
            '<knowledge_base>',
            '# THÔNG TIN KHÁCH HÀNG ĐÃ BIẾT',
            '# TÓM TẮT CUỘC TRÒ CHUYỆN TRƯỚC ĐÓ',
            '# NGỮ CẢNH & LỆNH ƯU TIÊN LƯỢT NÀY',
        ] as $marker) {
            $pos = strpos($sysContent, $marker);
            if ($pos !== false && ($splitPos === null || $pos < $splitPos)) {
                $splitPos = $pos;
            }
        }

        // Only split when the static prefix is substantial enough to hit OpenAI's >= 1,024-token cache floor
        if ($splitPos === null || $splitPos < 1800) {
            return $messages;
        }

        $staticSys = rtrim(substr($sysContent, 0, $splitPos));
        $dynamicCtx = trim(substr($sysContent, $splitPos));
        if ($staticSys === '' || $dynamicCtx === '') {
            return $messages;
        }

        $messages[$sysIdx]['content'] = $staticSys;

        $userContent = $messages[$lastUserIdx]['content'] ?? '';
        if (is_string($userContent)) {
            $safeUser = str_ireplace(
                ['<turn_context_from_system>', '</turn_context_from_system>', '<customer_message>', '</customer_message>'],
                '',
                $userContent
            );
            $messages[$lastUserIdx]['content'] = "<turn_context_from_system>\n{$dynamicCtx}\n</turn_context_from_system>\n\n<customer_message>\n{$safeUser}\n</customer_message>";
        } elseif (is_array($userContent)) {
            array_unshift($userContent, [
                'type' => 'text',
                'text' => "<turn_context_from_system>\n{$dynamicCtx}\n</turn_context_from_system>",
            ]);
            $messages[$lastUserIdx]['content'] = $userContent;
        }

        return $messages;
    }

    /**
     * Flatten image_url parts for text-only gpt-oss models so customer image uploads never break JSON chat turns.
     *
     * @param  array<int, mixed>  $messages
     * @return array<int, mixed>
     */
    private function normalizeMessagesForModel(array $messages, string $model): array
    {
        if (! str_contains($model, 'gpt-oss')) {
            return $messages;
        }

        $normalized = [];
        foreach ($messages as $message) {
            if (! is_array($message) || ! is_array($message['content'] ?? null)) {
                $normalized[] = $message;

                continue;
            }

            $textParts = [];
            foreach ($message['content'] as $part) {
                if (is_string($part) && trim($part) !== '') {
                    $textParts[] = trim($part);

                    continue;
                }

                if (! is_array($part)) {
                    continue;
                }

                $type = $part['type'] ?? '';
                if ($type === 'text' && is_string($part['text'] ?? null) && trim($part['text']) !== '') {
                    $textParts[] = trim($part['text']);
                } elseif ($type === 'image_url') {
                    $textParts[] = '[Khách hàng đính kèm 1 hình ảnh]';
                }
            }

            $message['content'] = implode("\n", $textParts);
            $normalized[] = $message;
        }

        return $normalized;
    }

    private function extractErrorCode(mixed $json, int $status): string
    {
        if (! is_array($json)) {
            return (string) $status;
        }

        if (isset($json['errors'][0]['code'])) {
            return (string) $json['errors'][0]['code'];
        }

        if (isset($json['error']['code'])) {
            return (string) $json['error']['code'];
        }

        if (isset($json['code'])) {
            return (string) $json['code'];
        }

        return (string) $status;
    }

    private function extractErrorMessage(mixed $json, string $rawBody, int $status): string
    {
        if (is_array($json)) {
            if (isset($json['errors'][0]['message'])) {
                return (string) $json['errors'][0]['message'];
            }

            if (isset($json['error']['message'])) {
                return (string) $json['error']['message'];
            }

            if (isset($json['message'])) {
                return (string) $json['message'];
            }
        }

        return trim($rawBody) !== '' ? $rawBody : "Upstream AI returned HTTP {$status}";
    }
}
