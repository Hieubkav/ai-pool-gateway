<?php

namespace App\Services\Satek;

use App\Models\AiChunkEmbedding;
use App\Services\Cloudflare\CfKeyPoolService;
use App\Services\Cloudflare\PoolKey;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class CloudflareEmbeddingService
{
    private const MAX_BATCH_SIZE = 24;

    public function __construct(
        private readonly CfKeyPoolService $pool,
    ) {}

    public function isEnabled(): bool
    {
        return (bool) config('cloudflare.dense_rag_enabled', true);
    }

    /**
     * Return unit-normalized dense vectors for chunks, loading cached vectors from MySQL and
     * only calling Cloudflare `@cf/baai/bge-m3` for uncached/modified chunks.
     *
     * @param  list<array{source: string, title: string, content: string}>  $chunks
     * @return array<int, list<float>> Map of chunk index => unit float vector
     */
    public function embedChunksWithCache(array $chunks): array
    {
        if (! $this->isEnabled() || $chunks === []) {
            return [];
        }

        $model = (string) config('cloudflare.embedding_model', '@cf/baai/bge-m3');
        $hashesByIdx = [];
        $textsByHash = [];

        foreach ($chunks as $idx => $chunk) {
            $text = $this->formatChunkForEmbedding($chunk);
            $hash = hash('sha256', $model.'||'.$text);
            $hashesByIdx[$idx] = $hash;
            $textsByHash[$hash] = $text;
        }

        $uniqueHashes = array_keys($textsByHash);
        $vectorsByHash = [];

        try {
            $existing = AiChunkEmbedding::query()
                ->where('model', $model)
                ->whereIn('chunk_hash', $uniqueHashes)
                ->get(['chunk_hash', 'vector_b64', 'last_used_at']);

            $touchCutoff = now()->subHours(6);
            $hashesToTouch = [];

            foreach ($existing as $row) {
                $vec = AiChunkEmbedding::decodeVector((string) $row->vector_b64);
                if ($vec !== []) {
                    $vectorsByHash[$row->chunk_hash] = $vec;
                    if ($row->last_used_at === null || $row->last_used_at->lt($touchCutoff)) {
                        $hashesToTouch[] = $row->chunk_hash;
                    }
                }
            }

            // Batched, throttled LRU touch (at most once per 6h per active chunk) so live KB vectors are never pruned
            if ($hashesToTouch !== []) {
                AiChunkEmbedding::query()
                    ->where('model', $model)
                    ->whereIn('chunk_hash', $hashesToTouch)
                    ->update(['last_used_at' => now()]);
            }
        } catch (Throwable $e) {
            report($e);

            return [];
        }

        $missingHashes = array_values(array_diff($uniqueHashes, array_keys($vectorsByHash)));
        if ($missingHashes !== []) {
            foreach (array_chunk($missingHashes, self::MAX_BATCH_SIZE) as $batchHashes) {
                $batchTexts = array_map(static fn (string $h): string => $textsByHash[$h], $batchHashes);
                $embedded = $this->requestEmbeddingsWithFailover($model, $batchTexts);
                if (count($embedded) !== count($batchHashes)) {
                    break;
                }

                $now = now();
                foreach ($batchHashes as $i => $h) {
                    $unit = AiChunkEmbedding::l2Normalize($embedded[$i]);
                    if ($unit === []) {
                        continue;
                    }
                    $vectorsByHash[$h] = $unit;

                    try {
                        AiChunkEmbedding::query()->updateOrCreate(
                            ['chunk_hash' => $h],
                            [
                                'model' => $model,
                                'dimensions' => count($unit),
                                'vector_b64' => AiChunkEmbedding::encodeNormalizedVector($unit),
                                'last_used_at' => $now,
                            ]
                        );
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            }
        }

        $result = [];
        foreach ($hashesByIdx as $idx => $hash) {
            if (isset($vectorsByHash[$hash])) {
                $result[$idx] = $vectorsByHash[$hash];
            }
        }

        return $result;
    }

    /**
     * Embed a query string using `@cf/baai/bge-m3` with short-term cache (10 min).
     *
     * @return list<float>|null
     */
    public function embedQuery(string $query): ?array
    {
        $trimmed = trim($query);
        if (! $this->isEnabled() || $trimmed === '') {
            return null;
        }

        $model = (string) config('cloudflare.embedding_model', '@cf/baai/bge-m3');
        $cacheKey = 'cf_qvec:v1:'.hash('sha256', $model.'||'.mb_strtolower($trimmed, 'UTF-8'));

        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            $vec = AiChunkEmbedding::decodeVector($cached);
            if ($vec !== []) {
                return $vec;
            }
        }

        $embedded = $this->requestEmbeddingsWithFailover($model, [mb_substr($trimmed, 0, 1200, 'UTF-8')]);
        if (! isset($embedded[0]) || ! is_array($embedded[0])) {
            return null;
        }

        $unit = AiChunkEmbedding::l2Normalize($embedded[0]);
        if ($unit === []) {
            return null;
        }

        Cache::put($cacheKey, AiChunkEmbedding::encodeNormalizedVector($unit), 600);

        return $unit;
    }

    /**
     * Dot product on L2-normalized unit vectors equals exact Cosine Similarity in O(d).
     *
     * @param  list<float>  $unitA
     * @param  list<float>  $unitB
     */
    public function cosineSimilarity(array $unitA, array $unitB): float
    {
        $len = min(count($unitA), count($unitB));
        if ($len === 0) {
            return 0.0;
        }

        $dot = 0.0;
        for ($i = 0; $i < $len; $i++) {
            $dot += $unitA[$i] * $unitB[$i];
        }

        return $dot;
    }

    /**
     * @param  array{source: string, title: string, content: string}  $chunk
     */
    private function formatChunkForEmbedding(array $chunk): string
    {
        $sourceClean = trim(preg_replace('/[_-]+/u', ' ', pathinfo($chunk['source'], PATHINFO_FILENAME)) ?? $chunk['source']);
        $title = trim($chunk['title']);
        $header = $title !== '' && $title !== $chunk['source']
            ? "{$sourceClean} - {$title}"
            : $sourceClean;

        return mb_substr("[{$header}]\n".trim($chunk['content']), 0, 2000, 'UTF-8');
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
     * @param  list<string>  $texts
     * @return list<list<float>>
     */
    private function requestEmbeddingsWithFailover(string $model, array $texts): array
    {
        if ($texts === []) {
            return [];
        }

        foreach ($this->pickCloudflareKeys(3) as $key) {
            $attempt = $this->requestEmbeddings($key, $model, $texts);
            if ($attempt['vectors'] !== []) {
                return $attempt['vectors'];
            }
            if (! $attempt['retryable']) {
                break;
            }
        }

        return [];
    }

    /**
     * @param  list<string>  $texts
     * @return array{vectors: list<list<float>>, retryable: bool}
     */
    private function requestEmbeddings(PoolKey $key, string $model, array $texts): array
    {
        if ($texts === [] || trim($key->accountId) === '' || trim($key->apiToken) === '') {
            return ['vectors' => [], 'retryable' => true];
        }

        $baseUrl = rtrim((string) config('cloudflare.base_url', 'https://api.cloudflare.com/client/v4'), '/');
        $url = "{$baseUrl}/accounts/{$key->accountId}/ai/run/{$model}";
        $timeout = max((int) config('cloudflare.embedding_timeout', 4), 2);

        try {
            $response = Http::withToken($key->apiToken)
                ->acceptJson()
                ->asJson()
                ->timeout($timeout)
                ->post($url, ['text' => $texts]);

            if (! $response->successful()) {
                return [
                    'vectors' => [],
                    'retryable' => $this->handleHttpFailure($key, $response),
                ];
            }

            $data = $response->json('result.data');
            if (! is_array($data)) {
                return ['vectors' => [], 'retryable' => false];
            }

            $vectors = [];
            foreach ($data as $row) {
                if (is_array($row) && $row !== []) {
                    $vectors[] = array_map('floatval', array_values($row));
                }
            }

            return ['vectors' => $vectors, 'retryable' => false];
        } catch (Throwable) {
            return ['vectors' => [], 'retryable' => true];
        }
    }

    private function handleHttpFailure(PoolKey $key, Response $response): bool
    {
        $status = $response->status();
        $rawBody = strtolower((string) $response->body());
        $json = $response->json();
        $firstErr = is_array($json['errors'][0] ?? null) ? $json['errors'][0] : [];
        $errCode = (string) ($firstErr['code'] ?? $status);
        $errMsg = (string) ($firstErr['message'] ?? ('CF Embedding HTTP '.$status));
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
