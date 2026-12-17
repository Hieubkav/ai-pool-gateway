<?php

namespace App\Services\Satek;

use App\Services\Cloudflare\CfKeyPoolService;
use App\Services\Cloudflare\PoolKey;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class CloudflareRerankerService
{
    /** Cloudflare Workers AI pricing for @cf/baai/bge-reranker-base: 283 neurons per 1M input tokens */
    private const NEURONS_PER_MILLION_TOKENS = 283.0;

    private const MAX_BATCH_CONTEXTS = 48;

    private const MAX_QUERY_CHARS = 280;

    private const MAX_CONTEXT_CHARS = 950;

    private const CACHE_TTL_SECONDS = 300;

    public function __construct(
        private readonly CfKeyPoolService $pool,
    ) {}

    public function isEnabled(): bool
    {
        return (bool) config('cloudflare.reranker_enabled', true);
    }

    /**
     * Score query against a batch of context strings using Cloudflare `@cf/baai/bge-reranker-base`.
     * Fail-open: returns empty results on timeout, network error, missing CF key, or unexpected payload.
     *
     * @param  list<string>  $contexts
     * @return array{
     *     results: list<array{id: int, score: float}>,
     *     neurons: float,
     *     key_name: ?string
     * }
     */
    public function rerank(string $query, array $contexts, ?int $topK = null): array
    {
        $empty = [
            'results' => [],
            'neurons' => 0.0,
            'key_name' => null,
        ];

        $cleanQuery = $this->sanitizeSlice($query, self::MAX_QUERY_CHARS);
        if (! $this->isEnabled() || $cleanQuery === '' || $contexts === []) {
            return $empty;
        }

        $cleanContexts = [];
        foreach (array_values($contexts) as $ctx) {
            $cleanContexts[] = $this->sanitizeSlice((string) $ctx, self::MAX_CONTEXT_CHARS);
        }

        $model = (string) config('cloudflare.reranker_model', '@cf/baai/bge-reranker-base');
        $effectiveTopK = $topK !== null && $topK > 0 ? min($topK, count($cleanContexts)) : null;

        $cacheKey = 'cf_rerank:v1:'.hash('sha256', implode('||', [
            $model,
            mb_strtolower($cleanQuery, 'UTF-8'),
            json_encode($cleanContexts, JSON_UNESCAPED_UNICODE) ?: '',
            (string) ($effectiveTopK ?? 'all'),
        ]));

        try {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && isset($cached['results']) && is_array($cached['results'])) {
                return [
                    'results' => $cached['results'],
                    'neurons' => 0.0,
                    'key_name' => is_string($cached['key_name'] ?? null) ? $cached['key_name'] : null,
                ];
            }
        } catch (Throwable) {
            // Ignore cache read failures and proceed live
        }

        $candidates = $this->pickCloudflareKeys(3);
        if ($candidates === []) {
            return $empty;
        }

        $baseUrl = rtrim((string) config('cloudflare.base_url', 'https://api.cloudflare.com/client/v4'), '/');
        $timeout = max((int) config('cloudflare.reranker_timeout', 2), 1);
        $scored = [];
        $usedKey = null;

        foreach ($candidates as $key) {
            if (trim($key->accountId) === '' || trim($key->apiToken) === '') {
                continue;
            }

            $url = "{$baseUrl}/accounts/{$key->accountId}/ai/run/{$model}";
            $attempt = count($cleanContexts) <= self::MAX_BATCH_CONTEXTS
                ? $this->requestSingleBatch($key, $url, $timeout, $cleanQuery, $cleanContexts, $effectiveTopK)
                : $this->requestParallelBatches($key, $url, $timeout, $cleanQuery, $cleanContexts);

            if ($attempt['results'] !== []) {
                $scored = $attempt['results'];
                $usedKey = $key;
                break;
            }

            if (! $attempt['retryable']) {
                break;
            }
        }

        if ($scored === [] || ! $usedKey instanceof PoolKey) {
            return $empty;
        }

        usort($scored, static function (array $a, array $b): int {
            $cmp = $b['score'] <=> $a['score'];

            return $cmp !== 0 ? $cmp : ($a['id'] <=> $b['id']);
        });

        if ($effectiveTopK !== null) {
            $scored = array_slice($scored, 0, $effectiveTopK);
        }

        $neurons = $this->estimateNeurons($cleanQuery, $cleanContexts);
        if ($neurons > 0.0) {
            try {
                $this->pool->recordNeuronsUsed($usedKey, $neurons);
            } catch (Throwable) {
                // Non-fatal telemetry failure
            }
        }

        try {
            Cache::put($cacheKey, [
                'results' => $scored,
                'key_name' => $usedKey->name,
            ], self::CACHE_TTL_SECONDS);
        } catch (Throwable) {
            // Ignore cache write failures
        }

        return [
            'results' => $scored,
            'neurons' => $neurons,
            'key_name' => $usedKey->name,
        ];
    }

    /**
     * @param  list<string>  $contexts
     * @return array{results: list<array{id: int, score: float}>, retryable: bool}
     */
    private function requestSingleBatch(
        PoolKey $key,
        string $url,
        int $timeout,
        string $query,
        array $contexts,
        ?int $topK,
    ): array {
        $payload = [
            'query' => $query,
            'contexts' => array_map(static fn (string $text): array => ['text' => $text], $contexts),
        ];
        if ($topK !== null && $topK > 0) {
            $payload['top_k'] = $topK;
        }

        try {
            $response = Http::withToken($key->apiToken)
                ->acceptJson()
                ->asJson()
                ->timeout($timeout)
                ->post($url, $payload);

            if (! $response->successful()) {
                return [
                    'results' => [],
                    'retryable' => $this->handleHttpFailure($key, $response),
                ];
            }

            return [
                'results' => $this->parseRerankerResponse($response, count($contexts), 0),
                'retryable' => false,
            ];
        } catch (Throwable) {
            return ['results' => [], 'retryable' => true];
        }
    }

    /**
     * Split oversized context lists (> 48) into parallel HTTP pool requests.
     *
     * @param  list<string>  $contexts
     * @return array{results: list<array{id: int, score: float}>, retryable: bool}
     */
    private function requestParallelBatches(
        PoolKey $key,
        string $url,
        int $timeout,
        string $query,
        array $contexts,
    ): array {
        $chunks = array_chunk($contexts, self::MAX_BATCH_CONTEXTS);

        try {
            $responses = Http::pool(function (Pool $pool) use ($chunks, $url, $key, $timeout, $query): array {
                $requests = [];
                foreach ($chunks as $batchIdx => $batchContexts) {
                    $requests[] = $pool->as((string) $batchIdx)
                        ->withToken($key->apiToken)
                        ->acceptJson()
                        ->asJson()
                        ->timeout($timeout)
                        ->post($url, [
                            'query' => $query,
                            'contexts' => array_map(static fn (string $text): array => ['text' => $text], $batchContexts),
                        ]);
                }

                return $requests;
            });

            $merged = [];
            $shouldRetry = false;
            foreach ($chunks as $batchIdx => $batchContexts) {
                $resp = $responses[(string) $batchIdx] ?? null;
                if (! $resp instanceof Response) {
                    $shouldRetry = true;
                    continue;
                }
                if (! $resp->successful()) {
                    if ($this->handleHttpFailure($key, $resp)) {
                        $shouldRetry = true;
                    }
                    continue;
                }
                $offset = $batchIdx * self::MAX_BATCH_CONTEXTS;
                foreach ($this->parseRerankerResponse($resp, count($batchContexts), $offset) as $row) {
                    $merged[] = $row;
                }
            }

            if ($merged === [] && $shouldRetry) {
                return ['results' => [], 'retryable' => true];
            }

            return ['results' => $merged, 'retryable' => false];
        } catch (Throwable) {
            return ['results' => [], 'retryable' => true];
        }
    }

    /**
     * Classify Cloudflare HTTP failures so exhausted/rate-limited keys are marked in the pool
     * and the reranker immediately fails over to the next healthy Cloudflare key.
     */
    private function handleHttpFailure(PoolKey $key, Response $response): bool
    {
        $status = $response->status();
        $rawBody = strtolower((string) $response->body());
        $json = $response->json();
        $firstErr = is_array($json['errors'][0] ?? null) ? $json['errors'][0] : [];
        $errCode = (string) ($firstErr['code'] ?? $status);
        $errMsg = (string) ($firstErr['message'] ?? ('CF Reranker HTTP '.$status));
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

    /**
     * Parse Cloudflare Workers AI reranker response defensively.
     * Ignores unrelated JSON payloads (e.g., generic mocked OpenAI chat responses in legacy tests).
     *
     * @return list<array{id: int, score: float}>
     */
    private function parseRerankerResponse(Response $response, int $batchCount, int $globalOffset): array
    {
        if (! $response->successful()) {
            return [];
        }

        $json = $response->json();
        if (! is_array($json)) {
            return [];
        }

        $items = $json['result']['response'] ?? null;
        if (! is_array($items) || $items === []) {
            return [];
        }

        $parsed = [];
        $seen = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            if (! isset($item['id'], $item['score']) || ! is_numeric($item['id']) || ! is_numeric($item['score'])) {
                continue;
            }
            $localId = (int) $item['id'];
            if ($localId < 0 || $localId >= $batchCount || isset($seen[$localId])) {
                continue;
            }
            $seen[$localId] = true;
            $parsed[] = [
                'id' => $globalOffset + $localId,
                'score' => round((float) $item['score'], 6),
            ];
        }

        return $parsed;
    }

    /**
     * @return list<PoolKey>
     */
    private function pickCloudflareKeys(int $limit = 3): array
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

    /**
     * Estimate Cloudflare Workers AI neurons for cross-encoder pairs (283 neurons / 1M input tokens).
     *
     * @param  list<string>  $contexts
     */
    private function estimateNeurons(string $query, array $contexts): float
    {
        $queryTokens = max(1, (int) ceil(mb_strlen($query, 'UTF-8') / 2.6));
        $totalTokens = 0;

        foreach ($contexts as $ctx) {
            $ctxTokens = max(1, (int) ceil(mb_strlen($ctx, 'UTF-8') / 2.6));
            $totalTokens += min(512, $queryTokens + $ctxTokens);
        }

        return round(($totalTokens / 1_000_000.0) * self::NEURONS_PER_MILLION_TOKENS, 4);
    }

    private function sanitizeSlice(string $text, int $maxChars): string
    {
        $normalized = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        if ($normalized === '') {
            return '';
        }

        return mb_substr($normalized, 0, $maxChars, 'UTF-8');
    }
}
