<?php

namespace App\Services\Cloudflare;

use Illuminate\Http\Client\Response;
use Throwable;

/**
 * Shared Cloudflare Workers AI utility for auxiliary models (Reranker & Embeddings):
 * - Picks lowest-usage healthy Cloudflare keys (strictly excluding Groq and Luna).
 * - Classifies HTTP errors and marks exhausted (4006), rate-limited (429),
 *   unauthorized (401/403), or transient (5xx) keys in the pool so callers fail over cleanly.
 */
class CloudflareWorkersAiRunner
{
    public function __construct(
        private readonly CfKeyPoolService $pool,
    ) {}

    /**
     * @return list<PoolKey>
     */
    public function pickCloudflareKeys(int $limit = 3): array
    {
        try {
            return $this->pool->allKeys()
                ->filter(fn (PoolKey $key): bool => $key->isCloudflare() && $this->pool->isAvailable($key))
                ->sortBy(fn (PoolKey $key): float => $this->pool->usageOf($key)['percent'])
                ->take(max(1, $limit))
                ->values()
                ->all();
        } catch (Throwable) {
            return [];
        }
    }

    public function buildRunUrl(PoolKey $key, string $model): string
    {
        $baseUrl = rtrim((string) config('cloudflare.base_url', 'https://api.cloudflare.com/client/v4'), '/');

        return "{$baseUrl}/accounts/{$key->accountId}/ai/run/{$model}";
    }

    /**
     * Classify Cloudflare HTTP failures, update pool health markers, and report whether
     * the caller should immediately rotate to the next healthy Cloudflare key.
     */
    public function handleHttpFailure(PoolKey $key, Response $response, string $contextLabel = 'CF Workers AI'): bool
    {
        $status = $response->status();
        $rawBody = strtolower((string) $response->body());
        $json = $response->json();
        $firstErr = is_array($json['errors'][0] ?? null) ? $json['errors'][0] : [];
        $errCode = (string) ($firstErr['code'] ?? $status);
        $errMsg = (string) ($firstErr['message'] ?? ("{$contextLabel} HTTP {$status}"));
        $haystack = strtolower($errCode.' '.$errMsg.' '.$rawBody);

        if ($errCode === '4006'
            || str_contains($haystack, 'daily free allocation')
            || str_contains($haystack, 'free tier')
            || str_contains($haystack, 'exceeded your daily')) {
            $this->pool->markExhausted($key, '4006', $errMsg);

            return true;
        }

        if ($status === 429 || str_contains($haystack, 'rate limit') || str_contains($haystack, 'too many requests')) {
            $retryHeader = $response->header('Retry-After');
            $retrySec = is_numeric($retryHeader) ? max(5, (int) $retryHeader) : null;
            $this->pool->markRateLimited($key, $errMsg, $retrySec);

            return true;
        }

        if ($status === 401 || $status === 403) {
            $this->pool->markUnauthorized($key, $errCode, $errMsg);

            return true;
        }

        if ($status >= 500 || $status === 408) {
            $this->pool->markTransientFailure($key, $errCode, $errMsg);

            return true;
        }

        return false;
    }
}
