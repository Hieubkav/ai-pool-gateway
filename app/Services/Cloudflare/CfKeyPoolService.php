<?php

namespace App\Services\Cloudflare;

use App\Models\CfRequestLog;
use App\Models\GatewaySetting;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

class CfKeyPoolService
{
    private const CURSOR_KEY = 'cf_pool:cursor';

    private const STRATEGY_KEY = 'cf_pool:strategy';

    private ?string $hydratedUtcDate = null;

    /** @var list<string> */
    public const STRATEGIES = [
        'prod',
        'smart_balance',
        'groq_first',
        'cloudflare_first',
        'round_robin',
    ];

    public function isProdLunaMode(): bool
    {
        return $this->activeStrategy() === 'prod';
    }

    public function activeStrategy(): string
    {
        $stored = GatewaySetting::getValue(self::STRATEGY_KEY);
        if (! is_string($stored) || $stored === '') {
            $cached = $this->cache()->get(self::STRATEGY_KEY);
            $stored = is_string($cached) ? $cached : '';
        }

        $raw = $stored !== ''
            ? $stored
            : (string) config('cloudflare.pool_strategy', 'smart_balance');

        if ($raw === 'least_neurons') {
            return 'smart_balance';
        }

        return in_array($raw, self::STRATEGIES, true) ? $raw : 'smart_balance';
    }

    public function setStrategy(string $strategy): void
    {
        if ($strategy === 'least_neurons') {
            $strategy = 'smart_balance';
        }

        if (! in_array($strategy, self::STRATEGIES, true)) {
            throw new \InvalidArgumentException("Unsupported pool strategy [{$strategy}].");
        }

        GatewaySetting::setValue(self::STRATEGY_KEY, $strategy);
        $this->cache()->forever(self::STRATEGY_KEY, $strategy);
    }

    /**
     * Load all configured AI pool keys from .env (KEY1, GROQ1...).
     *
     * @return Collection<int, PoolKey>
     */
    public function allKeys(): Collection
    {
        $items = collect();
        $seen = [];

        foreach ((array) config('cloudflare.env_keys', []) as $envKey) {
            if (! is_array($envKey)) {
                continue;
            }

            $token = (string) ($envKey['api_token'] ?? '');
            $provider = (string) ($envKey['provider'] ?? (str_starts_with($token, 'gsk_')
                ? 'groq'
                : (str_starts_with($token, 'sk-') ? 'luna' : 'cloudflare')));

            $key = new PoolKey(
                id: 'env:'.$envKey['name'],
                name: (string) $envKey['name'],
                accountId: (string) ($envKey['account_id'] ?? ($provider === 'groq' ? 'groq' : ($provider === 'luna' ? 'luna' : ''))),
                apiToken: $token,
                source: 'env',
                provider: $provider,
            );

            $fp = $key->fingerprint();
            if (! isset($seen[$fp])) {
                $seen[$fp] = true;
                $items->push($key);
            }
        }

        return $items;
    }

    /**
     * Pick an ordered list of healthy keys tailored to the active multi-provider strategy, payload size, and model bucket.
     *
     * @param  array<string, mixed>  $payload
     * @return Collection<int, PoolKey>
     */
    public function pickCandidates(int $maxAttempts, array $payload = [], ?string $model = null): Collection
    {
        $this->ensureDailyUsageHydrated();
        $now = CarbonImmutable::now('UTC');
        $effectiveModel = $model ?? (is_string($payload['model'] ?? null) ? $payload['model'] : null);
        $strategy = $this->activeStrategy();
        $explicitLunaModel = $effectiveModel !== null && str_contains(strtolower($effectiveModel), 'luna');
        $wantLuna = $strategy === 'prod' || $explicitLunaModel;

        $healthy = $this->allKeys()
            ->filter(function (PoolKey $key) use ($effectiveModel, $wantLuna): bool {
                if ($wantLuna && ! $key->isLuna()) {
                    return false;
                }
                if (! $wantLuna && $key->isLuna()) {
                    return false;
                }

                return $this->isAvailable($key, $effectiveModel);
            })
            ->values();

        if ($healthy->isEmpty()) {
            return collect();
        }

        $count = $healthy->count();
        $take = min(max($maxAttempts, 1), $count);
        $cursor = $this->incrementCounter(
            $this->cache(),
            self::CURSOR_KEY,
            $now->addDays(30)
        );
        $startIndex = max(0, $cursor - 1) % $count;

        $rotated = collect();
        for ($i = 0; $i < $count; $i++) {
            $rotated->push($healthy->get(($startIndex + $i) % $count));
        }

        if ($strategy === 'round_robin') {
            return $rotated->take($take);
        }

        $estTokens = $this->estimateInputTokens($payload);
        $groqMaxInput = max((int) config('cloudflare.groq_max_input_tokens_per_call', 4500), 1);
        $preferCloudflareForLargePrompt = $estTokens > $groqMaxInput;

        $ranked = $rotated->values()->map(function (PoolKey $key, int $order) use ($strategy, $preferCloudflareForLargePrompt, $effectiveModel): array {
            $usage = $this->usageOf($key, $effectiveModel);
            $tier = match ($strategy) {
                'prod' => 0,
                'groq_first' => ($preferCloudflareForLargePrompt && $key->isGroq())
                    ? 2
                    : ($key->isGroq() ? 0 : 1),
                'cloudflare_first' => $key->isGroq() ? 1 : 0,
                default => ($preferCloudflareForLargePrompt && $key->isGroq()) ? 1 : 0,
            };

            return [
                'key' => $key,
                'tier' => $tier,
                'score' => (int) round($usage['percent'] * 100),
                'order' => $order,
            ];
        })->sort(function (array $a, array $b): int {
            if ($a['tier'] !== $b['tier']) {
                return $a['tier'] <=> $b['tier'];
            }

            if ($a['score'] !== $b['score']) {
                return $a['score'] <=> $b['score'];
            }

            return $a['order'] <=> $b['order'];
        })->pluck('key')->values();

        return $ranked->take($take);
    }

    public function isAvailable(PoolKey $key, ?string $model = null): bool
    {
        $this->ensureDailyUsageHydrated();
        $cache = $this->cache();
        $fp = $key->fingerprint();
        $bucket = $key->isGroq() ? $this->normalizeGroqModelBucket($model) : '';

        if ($cache->has($this->disabledCacheKey($fp)) || $cache->has($this->globalCooldownCacheKey($fp))) {
            return false;
        }

        return ! $cache->has($this->exhaustedCacheKey($fp, $bucket))
            && ! $cache->has($this->cooldownCacheKey($fp, $bucket));
    }

    public function statusOf(PoolKey $key, ?string $model = null): string
    {
        $this->ensureDailyUsageHydrated();
        $cache = $this->cache();
        $fp = $key->fingerprint();

        if ($cache->has($this->disabledCacheKey($fp))) {
            return 'disabled';
        }

        if ($cache->has($this->globalCooldownCacheKey($fp))) {
            return 'cooldown';
        }

        $bucket = $key->isGroq() ? $this->normalizeGroqModelBucket($model) : '';

        if ($cache->has($this->exhaustedCacheKey($fp, $bucket))) {
            return 'exhausted';
        }

        if ($cache->has($this->cooldownCacheKey($fp, $bucket))) {
            return 'cooldown';
        }

        return 'active';
    }

    /**
     * @return array{
     *     unit: string,
     *     used: float,
     *     limit: int,
     *     tokens_used: int,
     *     tokens_limit: int,
     *     neurons_used: float,
     *     neurons_limit: int,
     *     percent: float,
     *     state: string
     * }
     */
    public function usageOf(PoolKey $key, ?string $model = null): array
    {
        $this->ensureDailyUsageHydrated();
        $utcDate = CarbonImmutable::now('UTC')->toDateString();
        $cache = $this->cache();
        $fp = $key->fingerprint();

        if ($key->isLuna()) {
            $reqLimit = max((int) config('cloudflare.luna_daily_requests_per_key', 5000), 1);
            $tokenLimit = max((int) config('cloudflare.luna_daily_tokens_per_key', 1000000), 1);
            $reqUsed = (float) $cache->get($this->lunaUsedCacheKey($fp, $utcDate), 0);
            $tokenUsed = (int) $cache->get($this->lunaTokensCacheKey($fp, $utcDate), 0);

            if ($this->statusOf($key) === 'exhausted') {
                return [
                    'unit' => 'requests',
                    'used' => max($reqUsed, (float) $reqLimit),
                    'limit' => $reqLimit,
                    'tokens_used' => $tokenUsed,
                    'tokens_limit' => $tokenLimit,
                    'neurons_used' => 0.0,
                    'neurons_limit' => 0,
                    'percent' => 100.0,
                    'state' => 'full',
                ];
            }

            $reqPercent = ($reqUsed / $reqLimit) * 100;
            $tokenPercent = ($tokenUsed / $tokenLimit) * 100;
            $percent = min(100.0, round(max($reqPercent, $tokenPercent), 2));
            $state = ($reqUsed <= 0.0 && $tokenUsed <= 0) ? 'unused' : ($percent >= 100.0 ? 'full' : 'partial');

            return [
                'unit' => 'requests',
                'used' => $reqUsed,
                'limit' => $reqLimit,
                'tokens_used' => $tokenUsed,
                'tokens_limit' => $tokenLimit,
                'neurons_used' => 0.0,
                'neurons_limit' => 0,
                'percent' => $percent,
                'state' => $state,
            ];
        }

        if ($key->isGroq()) {
            $defaultLimit = max((int) config('cloudflare.groq_daily_requests_per_key', 1000), 1);
            $tokenLimit = max((int) config('cloudflare.groq_daily_tokens_per_key', 200000), 1);

            if ($model !== null) {
                $bucket = $this->normalizeGroqModelBucket($model);
                $reqLimit = (int) $cache->get($this->groqLimitCacheKey($fp, $utcDate, $bucket), $defaultLimit);
                $reqUsed = (float) $cache->get($this->groqUsedCacheKey($fp, $utcDate, $bucket), 0);
                $tokenUsed = (int) $cache->get($this->groqTokensCacheKey($fp, $utcDate, $bucket), 0);

                if ($this->statusOf($key, $model) === 'exhausted') {
                    return [
                        'unit' => 'requests',
                        'used' => max($reqUsed, (float) $reqLimit),
                        'limit' => $reqLimit,
                        'tokens_used' => $tokenUsed,
                        'tokens_limit' => $tokenLimit,
                        'neurons_used' => 0.0,
                        'neurons_limit' => 0,
                        'percent' => 100.0,
                        'state' => 'full',
                    ];
                }

                $reqPercent = ($reqUsed / max($reqLimit, 1)) * 100;
                $tokenPercent = ($tokenUsed / max($tokenLimit, 1)) * 100;
                $percent = min(100.0, round(max($reqPercent, $tokenPercent), 2));
                $state = ($reqUsed <= 0.0 && $tokenUsed <= 0) ? 'unused' : ($percent >= 100.0 ? 'full' : 'partial');

                return [
                    'unit' => 'requests',
                    'used' => $reqUsed,
                    'limit' => $reqLimit,
                    'tokens_used' => $tokenUsed,
                    'tokens_limit' => $tokenLimit,
                    'neurons_used' => 0.0,
                    'neurons_limit' => 0,
                    'percent' => $percent,
                    'state' => $state,
                ];
            }

            $buckets = $this->trackedGroqBuckets($fp, $utcDate);
            $bucketCount = max(count($buckets), 1);
            $totalReqLimit = 0;
            $reqUsed = 0.0;
            $tokenUsed = 0;

            foreach ($buckets as $b) {
                $bReqLimit = (int) $cache->get($this->groqLimitCacheKey($fp, $utcDate, $b), $defaultLimit);
                $bReqUsed = (float) $cache->get($this->groqUsedCacheKey($fp, $utcDate, $b), 0);
                $bTokenUsed = (int) $cache->get($this->groqTokensCacheKey($fp, $utcDate, $b), 0);

                $totalReqLimit += max($bReqLimit, 1);
                $reqUsed += min($bReqUsed, (float) max($bReqLimit, 1));
                $tokenUsed += min($bTokenUsed, $tokenLimit);
            }

            $reqLimit = $totalReqLimit > 0
                ? $totalReqLimit
                : (int) $cache->get($this->groqLimitCacheKey($fp, $utcDate, ''), $defaultLimit);
            $effectiveTokenLimit = $tokenLimit * $bucketCount;

            if ($this->statusOf($key) === 'exhausted') {
                return [
                    'unit' => 'requests',
                    'used' => max($reqUsed, (float) $reqLimit),
                    'limit' => $reqLimit,
                    'tokens_used' => min($tokenUsed, $effectiveTokenLimit),
                    'tokens_limit' => $effectiveTokenLimit,
                    'neurons_used' => 0.0,
                    'neurons_limit' => 0,
                    'percent' => 100.0,
                    'state' => 'full',
                ];
            }

            $reqPercent = ($reqUsed / max($reqLimit, 1)) * 100;
            $tokenPercent = ($tokenUsed / max($effectiveTokenLimit, 1)) * 100;
            $percent = min(100.0, round(max($reqPercent, $tokenPercent), 2));
            $state = ($reqUsed <= 0.0 && $tokenUsed <= 0) ? 'unused' : ($percent >= 100.0 ? 'full' : 'partial');

            return [
                'unit' => 'requests',
                'used' => $reqUsed,
                'limit' => $reqLimit,
                'tokens_used' => $tokenUsed,
                'tokens_limit' => $effectiveTokenLimit,
                'neurons_used' => 0.0,
                'neurons_limit' => 0,
                'percent' => $percent,
                'state' => $state,
            ];
        }

        $limit = max((int) config('cloudflare.daily_neurons_per_key', 10000), 1);
        $milli = (int) $cache->get($this->neuronsCacheKey($fp, $utcDate), 0);
        $used = round($milli / 1000, 2);

        if ($this->statusOf($key) === 'exhausted') {
            return [
                'unit' => 'neurons',
                'used' => max($used, (float) $limit),
                'limit' => $limit,
                'tokens_used' => 0,
                'tokens_limit' => 0,
                'neurons_used' => max($used, (float) $limit),
                'neurons_limit' => $limit,
                'percent' => 100.0,
                'state' => 'full',
            ];
        }

        $percent = min(100.0, round(($used / $limit) * 100, 2));
        $state = $used <= 0.0 ? 'unused' : ($percent >= 100.0 ? 'full' : 'partial');

        return [
            'unit' => 'neurons',
            'used' => $used,
            'limit' => $limit,
            'tokens_used' => 0,
            'tokens_limit' => 0,
            'neurons_used' => $used,
            'neurons_limit' => $limit,
            'percent' => $percent,
            'state' => $state,
        ];
    }

    /**
     * @return array{
     *     strategy: string,
     *     total_keys: int,
     *     active_keys: int,
     *     exhausted_keys: int,
     *     partial_keys: int,
     *     cloudflare_keys: int,
     *     groq_keys: int,
     *     luna_keys: int,
     *     neurons_used: float,
     *     neurons_limit: int,
     *     groq_used: int,
     *     groq_limit: int,
     *     groq_tokens_used: int,
     *     groq_tokens_limit: int,
     *     luna_used: int,
     *     luna_limit: int,
     *     luna_tokens_used: int,
     *     luna_tokens_limit: int,
     *     cloudflare_percent: float,
     *     groq_percent: float,
     *     luna_percent: float,
     *     percent: float
     * }
     */
    public function poolUsageSummary(): array
    {
        $this->ensureDailyUsageHydrated();
        $keys = $this->allKeys();
        $totalNeuronsUsed = 0.0;
        $totalNeuronsLimit = 0;
        $totalGroqUsed = 0;
        $totalGroqLimit = 0;
        $totalGroqTokensUsed = 0;
        $totalGroqTokensLimit = 0;
        $totalLunaUsed = 0;
        $totalLunaLimit = 0;
        $totalLunaTokensUsed = 0;
        $totalLunaTokensLimit = 0;
        $cfKeys = 0;
        $groqKeys = 0;
        $lunaKeys = 0;
        $active = 0;
        $exhausted = 0;
        $partial = 0;
        $percentSum = 0.0;
        $cfPercentSum = 0.0;
        $groqPercentSum = 0.0;
        $lunaPercentSum = 0.0;

        foreach ($keys as $key) {
            $status = $this->statusOf($key);
            if ($status === 'active') {
                $active++;
            } elseif ($status === 'exhausted') {
                $exhausted++;
            }

            $usage = $this->usageOf($key);
            if ($usage['state'] === 'partial') {
                $partial++;
            }

            $percentSum += $usage['percent'];

            if ($key->isLuna()) {
                $lunaKeys++;
                $lunaPercentSum += $usage['percent'];
                $totalLunaUsed += (int) $usage['used'];
                $totalLunaLimit += $usage['limit'];
                $totalLunaTokensUsed += $usage['tokens_used'];
                $totalLunaTokensLimit += $usage['tokens_limit'];
            } elseif ($key->isGroq()) {
                $groqKeys++;
                $groqPercentSum += $usage['percent'];
                $totalGroqUsed += (int) $usage['used'];
                $totalGroqLimit += $usage['limit'];
                $totalGroqTokensUsed += $usage['tokens_used'];
                $totalGroqTokensLimit += $usage['tokens_limit'];
            } else {
                $cfKeys++;
                $cfPercentSum += $usage['percent'];
                $totalNeuronsUsed += $usage['neurons_used'];
                $totalNeuronsLimit += $usage['neurons_limit'];
            }
        }

        $totalNeuronsUsed = round($totalNeuronsUsed, 2);
        $overallPercent = $keys->isNotEmpty()
            ? min(100.0, round($percentSum / $keys->count(), 2))
            : 0.0;
        $cfPercent = $cfKeys > 0 ? min(100.0, round($cfPercentSum / $cfKeys, 2)) : 0.0;
        $groqPercent = $groqKeys > 0 ? min(100.0, round($groqPercentSum / $groqKeys, 2)) : 0.0;
        $lunaPercent = $lunaKeys > 0 ? min(100.0, round($lunaPercentSum / $lunaKeys, 2)) : 0.0;

        return [
            'strategy' => $this->activeStrategy(),
            'total_keys' => $keys->count(),
            'active_keys' => $active,
            'exhausted_keys' => $exhausted,
            'partial_keys' => $partial,
            'cloudflare_keys' => $cfKeys,
            'groq_keys' => $groqKeys,
            'luna_keys' => $lunaKeys,
            'neurons_used' => $totalNeuronsUsed,
            'neurons_limit' => $totalNeuronsLimit,
            'groq_used' => $totalGroqUsed,
            'groq_limit' => $totalGroqLimit,
            'groq_tokens_used' => $totalGroqTokensUsed,
            'groq_tokens_limit' => $totalGroqTokensLimit,
            'luna_used' => $totalLunaUsed,
            'luna_limit' => $totalLunaLimit,
            'luna_tokens_used' => $totalLunaTokensUsed,
            'luna_tokens_limit' => $totalLunaTokensLimit,
            'cloudflare_percent' => $cfPercent,
            'groq_percent' => $groqPercent,
            'luna_percent' => $lunaPercent,
            'percent' => $overallPercent,
        ];
    }

    /**
     * Record provider-specific quota usage and proactive minute-TPM cooldowns.
     *
     * @param  array<string, mixed>|null  $usage
     */
    public function recordProviderUsage(PoolKey $key, Response $response, ?array $usage, ?string $model = null): void
    {
        if ($key->isLuna()) {
            $now = CarbonImmutable::now('UTC');
            $nextUtcReset = $now->addDay()->startOfDay();
            $utcDate = $now->toDateString();
            $cache = $this->cache();
            $fp = $key->fingerprint();

            $this->incrementCounter($cache, $this->lunaUsedCacheKey($fp, $utcDate), $nextUtcReset, 1);

            $totalTokens = (int) ($usage['total_tokens'] ?? 0);
            if ($totalTokens <= 0) {
                $totalTokens = (int) ($usage['prompt_tokens'] ?? 0) + (int) ($usage['completion_tokens'] ?? 0);
            }
            if ($totalTokens > 0) {
                $this->incrementCounter($cache, $this->lunaTokensCacheKey($fp, $utcDate), $nextUtcReset, $totalTokens);
            }

            $remTokens = $response->header('x-ratelimit-remaining-tokens');
            $resetTokens = (string) ($response->header('x-ratelimit-reset-tokens') ?: '');
            if ($remTokens !== null && $remTokens !== '' && (int) $remTokens < 2400) {
                $cooldownSec = max(2, min($this->parseDurationSeconds($resetTokens), 45));
                $cache->put($this->cooldownCacheKey($fp, ''), 1, $now->addSeconds($cooldownSec));
            }

            return;
        }

        if ($key->isGroq()) {
            $now = CarbonImmutable::now('UTC');
            $nextUtcReset = $now->addDay()->startOfDay();
            $utcDate = $now->toDateString();
            $cache = $this->cache();
            $fp = $key->fingerprint();
            $bucket = $this->normalizeGroqModelBucket($model);
            $this->registerGroqBucket($fp, $utcDate, $bucket, $nextUtcReset);

            $headerLimit = $response->header('x-ratelimit-limit-requests');
            $headerRemaining = $response->header('x-ratelimit-remaining-requests');

            if ($headerLimit !== null && $headerLimit !== '' && $headerRemaining !== null && $headerRemaining !== '') {
                $limit = max((int) $headerLimit, 1);
                $used = max(0, $limit - (int) $headerRemaining);
                $cache->put($this->groqLimitCacheKey($fp, $utcDate, $bucket), $limit, $nextUtcReset);
                $cache->put($this->groqUsedCacheKey($fp, $utcDate, $bucket), $used, $nextUtcReset);
            } else {
                $this->incrementCounter($cache, $this->groqUsedCacheKey($fp, $utcDate, $bucket), $nextUtcReset, 1);
            }

            $totalTokens = (int) ($usage['total_tokens'] ?? 0);
            $cachedTokens = (int) ($usage['prompt_tokens_details']['cached_tokens'] ?? 0);
            $billableTokens = max(0, $totalTokens - $cachedTokens);
            if ($billableTokens > 0) {
                $this->incrementCounter($cache, $this->groqTokensCacheKey($fp, $utcDate, $bucket), $nextUtcReset, $billableTokens);
            }

            $remTokens = $response->header('x-ratelimit-remaining-tokens');
            $resetTokens = (string) ($response->header('x-ratelimit-reset-tokens') ?: '');
            if ($remTokens !== null && $remTokens !== '' && (int) $remTokens < 2400) {
                $cooldownSec = max(2, min($this->parseDurationSeconds($resetTokens), 45));
                $cache->put($this->cooldownCacheKey($fp, $bucket), 1, $now->addSeconds($cooldownSec));
            }

            return;
        }

        $neurons = is_numeric($usage['neurons'] ?? null) ? (float) $usage['neurons'] : null;
        if ($neurons !== null && $neurons > 0) {
            $this->recordNeuronsUsed($key, $neurons);
        }
    }

    public function recordNeuronsUsed(PoolKey $key, float $neurons): void
    {
        $milli = (int) round($neurons * 1000);
        if ($milli <= 0) {
            return;
        }

        $now = CarbonImmutable::now('UTC');
        $nextUtcReset = $now->addDay()->startOfDay();
        $cacheKey = $this->neuronsCacheKey($key->fingerprint(), $now->toDateString());

        $this->incrementCounter($this->cache(), $cacheKey, $nextUtcReset, $milli);
    }

    /**
     * @return array{success_count: int, failure_count: int, last_used_at: ?string, last_error_code: ?string}
     */
    public function statsOf(PoolKey $key): array
    {
        $cache = $this->cache();
        $fp = $key->fingerprint();

        return [
            'success_count' => (int) $cache->get($this->statsSuccessKey($fp), 0),
            'failure_count' => (int) $cache->get($this->statsFailKey($fp), 0),
            'last_used_at' => $cache->get($this->statsLastUsedKey($fp)),
            'last_error_code' => $cache->get($this->statsLastErrKey($fp)),
        ];
    }

    public function markSuccess(PoolKey $key): void
    {
        $fp = $key->fingerprint();
        $now = CarbonImmutable::now('UTC');
        $cache = $this->cache();

        $cache->forget($this->statsLastErrKey($fp));
        $this->incrementCounter($cache, $this->statsSuccessKey($fp), $now->addDays(7));
        $cache->put($this->statsLastUsedKey($fp), $now->toIso8601String(), $now->addDays(7));
    }

    public function markRateLimited(PoolKey $key, string $message = 'HTTP 429 rate limited', ?int $retryAfterSeconds = null, ?string $model = null): void
    {
        $seconds = max($retryAfterSeconds ?? (int) config('cloudflare.cooldown_seconds', 60), 5);
        $now = CarbonImmutable::now('UTC');
        $until = $now->addSeconds($seconds);
        $fp = $key->fingerprint();
        $cache = $this->cache();
        $bucket = $key->isGroq() ? $this->normalizeGroqModelBucket($model) : '';

        $cache->put($this->cooldownCacheKey($fp, $bucket), 1, $until);
        $this->recordFailureStats($cache, $fp, $now, '429');
    }

    public function markExhausted(PoolKey $key, string $code = '4006', string $message = 'Daily free allocation exhausted', ?string $model = null): void
    {
        $now = CarbonImmutable::now('UTC');
        $nextUtcReset = $now->addDay()->startOfDay();
        $fp = $key->fingerprint();
        $cache = $this->cache();
        $bucket = $key->isGroq() ? $this->normalizeGroqModelBucket($model) : '';

        $cache->put($this->exhaustedCacheKey($fp, $bucket), 1, $nextUtcReset);
        $this->recordFailureStats($cache, $fp, $now, $code);
    }

    public function markUnauthorized(PoolKey $key, string $code, string $message): void
    {
        $now = CarbonImmutable::now('UTC');
        $fp = $key->fingerprint();
        $cache = $this->cache();

        $cache->put($this->disabledCacheKey($fp), 1, $now->addDay());
        $this->recordFailureStats($cache, $fp, $now, $code);
    }

    public function markTransientFailure(PoolKey $key, string $code, string $message): void
    {
        $now = CarbonImmutable::now('UTC');
        $until = $now->addSeconds(15);
        $fp = $key->fingerprint();
        $cache = $this->cache();

        $cache->put($this->globalCooldownCacheKey($fp), 1, $until);
        $this->recordFailureStats($cache, $fp, $now, $code);
    }

    public function resetPoolKey(PoolKey $key): void
    {
        $fp = $key->fingerprint();
        $cache = $this->cache();
        $utcDate = CarbonImmutable::now('UTC')->toDateString();

        $cache->forget($this->globalCooldownCacheKey($fp));
        $cache->forget($this->disabledCacheKey($fp));
        $cache->forget($this->statsLastErrKey($fp));

        $buckets = $key->isGroq()
            ? array_values(array_unique(array_merge(['', 'gpt-oss-20b'], $this->trackedGroqBuckets($fp, $utcDate))))
            : [''];

        foreach ($buckets as $bucket) {
            $cache->forget($this->cooldownCacheKey($fp, $bucket));
            $cache->forget($this->exhaustedCacheKey($fp, $bucket));
        }
    }

    public function resetAll(): int
    {
        $all = $this->allKeys();
        foreach ($all as $key) {
            $this->resetPoolKey($key);
        }

        $this->cache()->forget(self::CURSOR_KEY);

        // Keep today's hydration marker set so an explicit admin "Reset Pool" does not immediately re-lock exhausted keys
        $now = CarbonImmutable::now('UTC');
        $utcDate = $now->toDateString();
        $this->cache()->put($this->hydratedCacheKey($utcDate), 1, $now->addDay()->startOfDay());
        $this->hydratedUtcDate = $utcDate;

        return $all->count();
    }

    /**
     * Reconstruct today's UTC pool usage & exhausted flags from `cf_request_logs` when cache is cold
     * (e.g. immediately after `php artisan optimize:clear` on deploy) so Dashboard percentages and
     * key routing stay truthful instead of resetting to 0% and slamming already-exhausted keys.
     */
    public function ensureDailyUsageHydrated(bool $force = false): void
    {
        $now = CarbonImmutable::now('UTC');
        $utcDate = $now->toDateString();

        if (! $force && $this->hydratedUtcDate === $utcDate) {
            return;
        }

        $cache = $this->cache();
        $markerKey = $this->hydratedCacheKey($utcDate);

        if (! $force && $cache->has($markerKey)) {
            $this->hydratedUtcDate = $utcDate;

            return;
        }

        $this->hydratedUtcDate = $utcDate;
        $nextUtcReset = $now->addDay()->startOfDay();
        $cache->put($markerKey, 1, $nextUtcReset);

        try {
            if (! Schema::hasTable('cf_request_logs')) {
                return;
            }

            $keysByName = [];
            foreach ($this->allKeys() as $poolKey) {
                $keysByName[$poolKey->name] = $poolKey;
            }
            if ($keysByName === []) {
                return;
            }

            $utcStartLocal = $now->startOfDay()->setTimezone((string) config('app.timezone', 'UTC'));
            $keyNames = array_keys($keysByName);

            $rows = CfRequestLog::query()
                ->where('created_at', '>=', $utcStartLocal)
                ->whereIn('cf_key_label', $keyNames)
                ->selectRaw('cf_key_label, model, status_code, COUNT(*) as cnt, MAX(id) as max_id, SUM(COALESCE(total_tokens, 0)) as sum_tokens, SUM(COALESCE(neurons, 0)) as sum_neurons')
                ->groupBy('cf_key_label', 'model', 'status_code')
                ->get();

            if ($rows->isEmpty()) {
                return;
            }

            $cfNeuronsByKey = [];
            $groqBucketsByKey = [];
            $lunaStatsByKey = [];
            $okCountByKey = [];
            $failCountByKey = [];
            $maxOkIdByKey = [];
            $maxOkIdByKeyBucket = [];

            foreach ($rows as $row) {
                $label = (string) $row->cf_key_label;
                if (! isset($keysByName[$label])) {
                    continue;
                }
                $poolKey = $keysByName[$label];
                $status = (int) $row->status_code;
                $cnt = (int) $row->cnt;
                $maxId = (int) $row->max_id;

                if ($status >= 200 && $status < 300) {
                    $okCountByKey[$label] = ($okCountByKey[$label] ?? 0) + $cnt;
                    $maxOkIdByKey[$label] = max($maxOkIdByKey[$label] ?? 0, $maxId);
                    if ($poolKey->isLuna()) {
                        $lunaStatsByKey[$label]['req'] = ($lunaStatsByKey[$label]['req'] ?? 0) + $cnt;
                        $lunaStatsByKey[$label]['tok'] = ($lunaStatsByKey[$label]['tok'] ?? 0) + (int) $row->sum_tokens;
                    } elseif ($poolKey->isGroq()) {
                        $bucket = $this->normalizeGroqModelBucket((string) $row->model);
                        $kbKey = $label.'|'.$bucket;
                        $maxOkIdByKeyBucket[$kbKey] = max($maxOkIdByKeyBucket[$kbKey] ?? 0, $maxId);
                        $groqBucketsByKey[$label][$bucket]['req'] = ($groqBucketsByKey[$label][$bucket]['req'] ?? 0) + $cnt;
                        $groqBucketsByKey[$label][$bucket]['tok'] = ($groqBucketsByKey[$label][$bucket]['tok'] ?? 0) + (int) $row->sum_tokens;
                    } else {
                        $cfNeuronsByKey[$label] = ($cfNeuronsByKey[$label] ?? 0.0) + (float) $row->sum_neurons;
                    }
                } else {
                    $failCountByKey[$label] = ($failCountByKey[$label] ?? 0) + $cnt;
                }
            }

            $cfLimit = max((int) config('cloudflare.daily_neurons_per_key', 10000), 1);

            foreach ($cfNeuronsByKey as $label => $sumNeurons) {
                $poolKey = $keysByName[$label];
                $fp = $poolKey->fingerprint();
                $milli = (int) round($sumNeurons * 1000);
                $neuKey = $this->neuronsCacheKey($fp, $utcDate);
                $existingMilli = (int) $cache->get($neuKey, 0);
                if ($milli > $existingMilli) {
                    $cache->put($neuKey, $milli, $nextUtcReset);
                }
                if ($sumNeurons >= $cfLimit) {
                    $cache->put($this->exhaustedCacheKey($fp, ''), 1, $nextUtcReset);
                }
            }

            foreach ($lunaStatsByKey as $label => $stats) {
                $poolKey = $keysByName[$label];
                $fp = $poolKey->fingerprint();

                $usedKey = $this->lunaUsedCacheKey($fp, $utcDate);
                if ($stats['req'] > (int) $cache->get($usedKey, 0)) {
                    $cache->put($usedKey, $stats['req'], $nextUtcReset);
                }

                $tokKey = $this->lunaTokensCacheKey($fp, $utcDate);
                if ($stats['tok'] > (int) $cache->get($tokKey, 0)) {
                    $cache->put($tokKey, $stats['tok'], $nextUtcReset);
                }
            }

            // Hydrate Groq usage counters only; never hard-lock Groq until UTC midnight from DB sums because Groq uses rolling TPD windows
            foreach ($groqBucketsByKey as $label => $buckets) {
                $poolKey = $keysByName[$label];
                $fp = $poolKey->fingerprint();
                foreach ($buckets as $bucket => $stats) {
                    $this->registerGroqBucket($fp, $utcDate, $bucket, $nextUtcReset);

                    $usedKey = $this->groqUsedCacheKey($fp, $utcDate, $bucket);
                    $existingReq = (int) $cache->get($usedKey, 0);
                    if ($stats['req'] > $existingReq) {
                        $cache->put($usedKey, $stats['req'], $nextUtcReset);
                    }

                    $tokKey = $this->groqTokensCacheKey($fp, $utcDate, $bucket);
                    $existingTok = (int) $cache->get($tokKey, 0);
                    if ($stats['tok'] > $existingTok) {
                        $cache->put($tokKey, $stats['tok'], $nextUtcReset);
                    }
                }
            }

            // Restore exhaustion/cooldown markers ONLY when the 429 is newer than the latest 200 OK on that key/bucket
            $exhaustedLogs = CfRequestLog::query()
                ->where('created_at', '>=', $utcStartLocal)
                ->whereIn('cf_key_label', $keyNames)
                ->where('status_code', 429)
                ->whereNotNull('error_message')
                ->get(['id', 'cf_key_label', 'model', 'error_message', 'created_at']);

            $recentGroqCutoff = now()->subMinutes(15);
            foreach ($exhaustedLogs as $log) {
                $label = (string) $log->cf_key_label;
                if (! isset($keysByName[$label])) {
                    continue;
                }
                $poolKey = $keysByName[$label];
                $err = strtolower((string) $log->error_message);
                $fp = $poolKey->fingerprint();
                $logId = (int) $log->id;

                if ($poolKey->isCloudflare()
                    && $logId > ($maxOkIdByKey[$label] ?? 0)
                    && (str_contains($err, 'daily free allocation') || str_contains($err, '4006'))) {
                    $cache->put($this->exhaustedCacheKey($fp, ''), 1, $nextUtcReset);
                } elseif ($poolKey->isLuna()
                    && $logId > ($maxOkIdByKey[$label] ?? 0)
                    && (str_contains($err, 'insufficient_quota') || str_contains($err, 'billing_hard_limit'))) {
                    $cache->put($this->exhaustedCacheKey($fp, ''), 1, $nextUtcReset);
                } elseif ($poolKey->isGroq()
                    && $log->created_at !== null
                    && $log->created_at->gte($recentGroqCutoff)
                    && (str_contains($err, 'tokens per day') || str_contains($err, 'requests per day'))) {
                    $bucket = $this->normalizeGroqModelBucket((string) $log->model);
                    if ($logId > ($maxOkIdByKeyBucket[$label.'|'.$bucket] ?? 0)) {
                        $cache->put($this->cooldownCacheKey($fp, $bucket), 1, $now->addMinutes(10));
                    }
                }
            }

            foreach ($okCountByKey as $label => $cnt) {
                $fp = $keysByName[$label]->fingerprint();
                $sKey = $this->statsSuccessKey($fp);
                if ($cnt > (int) $cache->get($sKey, 0)) {
                    $cache->put($sKey, $cnt, $now->addDays(7));
                }
            }

            foreach ($failCountByKey as $label => $cnt) {
                $fp = $keysByName[$label]->fingerprint();
                $fKey = $this->statsFailKey($fp);
                if ($cnt > (int) $cache->get($fKey, 0)) {
                    $cache->put($fKey, $cnt, $now->addDays(7));
                }
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function hydratedCacheKey(string $utcDate): string
    {
        return "cf_pool:hydrated:{$utcDate}";
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function estimateInputTokens(array $payload): int
    {
        $messages = $payload['messages'] ?? null;
        if (! is_array($messages) || $messages === []) {
            return 0;
        }

        $encoded = json_encode($messages, JSON_UNESCAPED_UNICODE);
        if (! is_string($encoded)) {
            return 0;
        }

        return (int) ceil(mb_strlen($encoded) / 3.5);
    }

    private function parseDurationSeconds(string $raw): int
    {
        $total = 0.0;

        if (preg_match('/(\d+(?:\.\d+)?)h/i', $raw, $m)) {
            $total += (float) $m[1] * 3600;
        }
        if (preg_match('/(\d+(?:\.\d+)?)m(?!s)/i', $raw, $m)) {
            $total += (float) $m[1] * 60;
        }
        if (preg_match('/(\d+(?:\.\d+)?)s/i', $raw, $m)) {
            $total += (float) $m[1];
        }

        return $total > 0 ? (int) ceil($total) : 5;
    }

    private function recordFailureStats(CacheRepository $cache, string $fp, CarbonImmutable $now, string $code): void
    {
        $this->incrementCounter($cache, $this->statsFailKey($fp), $now->addDays(7));
        $cache->put($this->statsLastUsedKey($fp), $now->toIso8601String(), $now->addDays(7));
        $cache->put($this->statsLastErrKey($fp), $code, $now->addDays(7));
    }

    private function incrementCounter(CacheRepository $cache, string $key, CarbonImmutable $expiresAt, int $amount = 1): int
    {
        $cache->add($key, 0, $expiresAt);
        $value = $cache->increment($key, $amount);

        return is_int($value) ? $value : $amount;
    }

    private function normalizeGroqModelBucket(?string $model): string
    {
        $raw = strtolower(trim((string) $model));
        if ($raw === '' || str_contains($raw, 'gpt-oss-120b') || $raw === 'default') {
            return '';
        }

        if (str_contains($raw, 'gpt-oss-20b')) {
            return 'gpt-oss-20b';
        }

        $clean = preg_replace('/[^a-z0-9\-_]+/', '_', $raw) ?? $raw;

        return trim($clean, '_');
    }

    /**
     * @return list<string>
     */
    private function trackedGroqBuckets(string $fp, string $utcDate): array
    {
        $stored = $this->cache()->get($this->groqBucketsKey($fp, $utcDate));
        $buckets = [''];
        if (is_array($stored)) {
            foreach ($stored as $b) {
                if (is_string($b) && $b !== '' && ! in_array($b, $buckets, true)) {
                    $buckets[] = $b;
                }
            }
        }

        return $buckets;
    }

    private function registerGroqBucket(string $fp, string $utcDate, string $bucket, CarbonImmutable $expiresAt): void
    {
        if ($bucket === '') {
            return;
        }

        $cache = $this->cache();
        $listKey = $this->groqBucketsKey($fp, $utcDate);
        $stored = $cache->get($listKey);
        $list = is_array($stored) ? $stored : [];

        if (! in_array($bucket, $list, true)) {
            $list[] = $bucket;
            $cache->put($listKey, $list, $expiresAt);
        }
    }

    private function groqBucketsKey(string $fp, string $utcDate): string
    {
        return "cf_pool:groq_buckets:{$fp}:{$utcDate}";
    }

    private function neuronsCacheKey(string $fp, string $utcDate): string
    {
        return "cf_pool:neurons:{$fp}:{$utcDate}";
    }

    private function groqUsedCacheKey(string $fp, string $utcDate, string $bucket = ''): string
    {
        $suffix = $bucket !== '' ? ":{$bucket}" : '';

        return "cf_pool:groq_used:{$fp}{$suffix}:{$utcDate}";
    }

    private function groqLimitCacheKey(string $fp, string $utcDate, string $bucket = ''): string
    {
        $suffix = $bucket !== '' ? ":{$bucket}" : '';

        return "cf_pool:groq_limit:{$fp}{$suffix}:{$utcDate}";
    }

    private function groqTokensCacheKey(string $fp, string $utcDate, string $bucket = ''): string
    {
        $suffix = $bucket !== '' ? ":{$bucket}" : '';

        return "cf_pool:groq_tokens:{$fp}{$suffix}:{$utcDate}";
    }

    private function lunaUsedCacheKey(string $fp, string $utcDate): string
    {
        return "cf_pool:luna_used:{$fp}:{$utcDate}";
    }

    private function lunaTokensCacheKey(string $fp, string $utcDate): string
    {
        return "cf_pool:luna_tokens:{$fp}:{$utcDate}";
    }

    private function cache(): CacheRepository
    {
        $store = config('cloudflare.cache_store');

        return $store ? Cache::store($store) : Cache::store();
    }

    private function globalCooldownCacheKey(string $fp): string
    {
        return "cf_pool:cooldown_global:{$fp}";
    }

    private function cooldownCacheKey(string $fp, string $bucket = ''): string
    {
        $suffix = $bucket !== '' ? ":{$bucket}" : '';

        return "cf_pool:cooldown:{$fp}{$suffix}";
    }

    private function exhaustedCacheKey(string $fp, string $bucket = ''): string
    {
        $suffix = $bucket !== '' ? ":{$bucket}" : '';

        return "cf_pool:exhausted:{$fp}{$suffix}";
    }

    private function disabledCacheKey(string $fp): string
    {
        return "cf_pool:disabled:{$fp}";
    }

    private function statsSuccessKey(string $fp): string
    {
        return "cf_pool:stats:ok:{$fp}";
    }

    private function statsFailKey(string $fp): string
    {
        return "cf_pool:stats:fail:{$fp}";
    }

    private function statsLastUsedKey(string $fp): string
    {
        return "cf_pool:stats:used:{$fp}";
    }

    private function statsLastErrKey(string $fp): string
    {
        return "cf_pool:stats:err:{$fp}";
    }
}
