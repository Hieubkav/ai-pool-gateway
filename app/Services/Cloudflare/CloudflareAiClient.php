<?php

namespace App\Services\Cloudflare;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class CloudflareAiClient
{
    /**
     * Resolve user-requested model or alias to a Cloudflare model ID.
     */
    public function resolveModel(?string $requestedModel): string
    {
        $model = trim((string) $requestedModel);
        if ($model === '') {
            return (string) config('cloudflare.default_model', '@cf/openai/gpt-oss-120b');
        }

        $aliases = config('cloudflare.model_aliases', []);

        return $aliases[$model] ?? $model;
    }

    /**
     * Resolve model ID specifically for the selected provider (Cloudflare vs Groq).
     */
    public function resolveModelForKey(PoolKey $key, ?string $requestedModel): string
    {
        $cfResolved = $this->resolveModel($requestedModel);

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
            return 'openai/gpt-oss-20b';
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
    public function chatCompletions(PoolKey $key, array $inputPayload): Response
    {
        if ($key->isGroq()) {
            $baseUrl = rtrim((string) config('cloudflare.groq_base_url', 'https://api.groq.com/openai/v1'), '/');
            $url = "{$baseUrl}/chat/completions";
        } else {
            $baseUrl = rtrim((string) config('cloudflare.base_url', 'https://api.cloudflare.com/client/v4'), '/');
            $url = "{$baseUrl}/accounts/{$key->accountId}/ai/v1/chat/completions";
        }

        $payload = $this->buildUpstreamPayload($key, $inputPayload);

        return Http::withToken($key->apiToken)
            ->acceptJson()
            ->asJson()
            ->timeout((int) config('cloudflare.timeout', 60))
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
        $model = $this->resolveModelForKey($key, $input['model'] ?? null);

        $payload = [
            'model' => $model,
            'messages' => $input['messages'],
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

        $maxTokens = $input['max_tokens'] ?? $input['max_completion_tokens'] ?? null;
        if ($maxTokens !== null) {
            $payload['max_tokens'] = (int) $maxTokens;
        }

        $effort = $input['reasoning_effort'] ?? config('cloudflare.default_reasoning_effort');
        if ($effort !== null && $effort !== '' && str_contains($model, 'gpt-oss')) {
            $payload['reasoning_effort'] = $effort;
        }

        return $payload;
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
