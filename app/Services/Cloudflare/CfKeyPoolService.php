<?php

namespace App\Services\Cloudflare;

use App\Models\GatewaySetting;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;

/**
 * Facade managing the multi-provider AI Key Pool (Cloudflare, Groq, OpenAI Luna):
 * strategy selection, candidate picking, health/cooldown state transitions,
 * and delegation of quota/cost tracking & DB hydration to PoolUsageTracker.
 */
class CfKeyPoolService
{
    /** @var list<string> */
    public const STRATEGIES = [
        'prod',
        'smart_balance',
        'groq_first',
        'cloudflare_first',
        'round_robin',
    ];

    private readonly PoolCacheKeys $keys;

    private readonly PoolUsageTracker $usageTracker;

    public function __construct(
        ?PoolCacheKeys $keys = null,
        ?PoolUsageTracker $usageTracker = null,
    ) {
        $this->keys = $keys ?? new PoolCacheKeys;
        $this->usageTracker = $usageTracker ?? new PoolUsageTracker($this->keys);
    }

    public function isProdLunaMode(): bool
    {
        return $this->activeStrategy() === 'prod';
    }

    public function activeStrategy(): string
    {
        $stored = GatewaySetting::getValue(PoolCacheKeys::STRATEGY_KEY);
        if (! is_string($stored) || $stored === '') {
            $cached = $this->keys->store()->get(PoolCacheKeys::STRATEGY_KEY);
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

        GatewaySetting::setValue(PoolCacheKeys::STRATEGY_KEY, $strategy);
        $this->keys->store()->forever(PoolCacheKeys::STRATEGY_KEY, $strategy);
    }

    /**
     * Load all configured AI pool keys from .env (KEY1, GROQ1, LUNA1...).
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
        $cursor = $this->keys->incrementCounter(
            $this->keys->store(),
            PoolCacheKeys::CURSOR_KEY,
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
        $cache = $this->keys->store();
        $fp = $key->fingerprint();
        $bucket = $key->isGroq() ? $this->keys->normalizeGroqModelBucket($model) : '';

        if ($cache->has($this->keys->disabled($fp)) || $cache->has($this->keys->globalCooldown($fp))) {
            return false;
        }

        return ! $cache->has($this->keys->exhausted($fp, $bucket))
            && ! $cache->has($this->keys->cooldown($fp, $bucket));
    }

    public function statusOf(PoolKey $key, ?string $model = null): string
    {
        $this->ensureDailyUsageHydrated();
        $cache = $this->keys->store();
        $fp = $key->fingerprint();

        if ($cache->has($this->keys->disabled($fp))) {
            return 'disabled';
        }

        if ($cache->has($this->keys->globalCooldown($fp))) {
            return 'cooldown';
        }

        $bucket = $key->isGroq() ? $this->keys->normalizeGroqModelBucket($model) : '';

        if ($cache->has($this->keys->exhausted($fp, $bucket))) {
            return 'exhausted';
        }

        if ($cache->has($this->keys->cooldown($fp, $bucket))) {
            return 'cooldown';
        }

        return 'active';
    }

    /**
     * @return array<string, mixed>
     */
    public function usageOf(PoolKey $key, ?string $model = null): array
    {
        $this->ensureDailyUsageHydrated();

        return $this->usageTracker->usageOf(
            $key,
            fn (PoolKey $k, ?string $m = null): string => $this->statusOf($k, $m),
            $model,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function poolUsageSummary(): array
    {
        $this->ensureDailyUsageHydrated();

        return $this->usageTracker->summary(
            $this->allKeys(),
            $this->activeStrategy(),
            $this->isProdLunaMode(),
            fn (PoolKey $k, ?string $m = null): string => $this->statusOf($k, $m),
        );
    }

    /**
     * @param  array<string, mixed>|null  $usage
     */
    public function recordProviderUsage(PoolKey $key, Response $response, ?array $usage, ?string $model = null): void
    {
        $this->usageTracker->recordProviderUsage($key, $response, $usage, $model);
    }

    public function recordNeuronsUsed(PoolKey $key, float $neurons): void
    {
        $this->usageTracker->recordNeuronsUsed($key, $neurons);
    }

    /**
     * @return array{success_count: int, failure_count: int, last_used_at: ?string, last_error_code: ?string}
     */
    public function statsOf(PoolKey $key): array
    {
        $cache = $this->keys->store();
        $fp = $key->fingerprint();

        return [
            'success_count' => (int) $cache->get($this->keys->statsSuccess($fp), 0),
            'failure_count' => (int) $cache->get($this->keys->statsFail($fp), 0),
            'last_used_at' => $cache->get($this->keys->statsLastUsed($fp)),
            'last_error_code' => $cache->get($this->keys->statsLastErr($fp)),
        ];
    }

    public function markSuccess(PoolKey $key): void
    {
        $fp = $key->fingerprint();
        $now = CarbonImmutable::now('UTC');
        $cache = $this->keys->store();

        $cache->forget($this->keys->statsLastErr($fp));
        $this->keys->incrementCounter($cache, $this->keys->statsSuccess($fp), $now->addDays(7));
        $cache->put($this->keys->statsLastUsed($fp), $now->toIso8601String(), $now->addDays(7));
    }

    public function markRateLimited(PoolKey $key, string $message = 'HTTP 429 rate limited', ?int $retryAfterSeconds = null, ?string $model = null): void
    {
        $seconds = max($retryAfterSeconds ?? (int) config('cloudflare.cooldown_seconds', 60), 5);
        $now = CarbonImmutable::now('UTC');
        $until = $now->addSeconds($seconds);
        $fp = $key->fingerprint();
        $cache = $this->keys->store();
        $bucket = $key->isGroq() ? $this->keys->normalizeGroqModelBucket($model) : '';

        $cache->put($this->keys->cooldown($fp, $bucket), 1, $until);
        $this->recordFailureStats($cache, $fp, $now, '429');
    }

    public function markExhausted(PoolKey $key, string $code = '4006', string $message = 'Daily free allocation exhausted', ?string $model = null): void
    {
        $now = CarbonImmutable::now('UTC');
        $nextUtcReset = $now->addDay()->startOfDay();
        $fp = $key->fingerprint();
        $cache = $this->keys->store();
        $bucket = $key->isGroq() ? $this->keys->normalizeGroqModelBucket($model) : '';

        $cache->put($this->keys->exhausted($fp, $bucket), 1, $nextUtcReset);
        $this->recordFailureStats($cache, $fp, $now, $code);
    }

    public function markUnauthorized(PoolKey $key, string $code, string $message): void
    {
        $now = CarbonImmutable::now('UTC');
        $fp = $key->fingerprint();
        $cache = $this->keys->store();

        $cache->put($this->keys->disabled($fp), 1, $now->addDay());
        $this->recordFailureStats($cache, $fp, $now, $code);
    }

    public function markTransientFailure(PoolKey $key, string $code, string $message): void
    {
        $now = CarbonImmutable::now('UTC');
        $until = $now->addSeconds(15);
        $fp = $key->fingerprint();
        $cache = $this->keys->store();

        $cache->put($this->keys->globalCooldown($fp), 1, $until);
        $this->recordFailureStats($cache, $fp, $now, $code);
    }

    public function resetPoolKey(PoolKey $key): void
    {
        $fp = $key->fingerprint();
        $cache = $this->keys->store();
        $utcDate = CarbonImmutable::now('UTC')->toDateString();

        $cache->forget($this->keys->globalCooldown($fp));
        $cache->forget($this->keys->disabled($fp));
        $cache->forget($this->keys->statsLastErr($fp));

        $buckets = $key->isGroq()
            ? array_values(array_unique(array_merge(['', 'gpt-oss-20b'], $this->keys->trackedGroqBuckets($fp, $utcDate))))
            : [''];

        foreach ($buckets as $bucket) {
            $cache->forget($this->keys->cooldown($fp, $bucket));
            $cache->forget($this->keys->exhausted($fp, $bucket));
        }
    }

    public function resetAll(): int
    {
        $all = $this->allKeys();
        foreach ($all as $key) {
            $this->resetPoolKey($key);
        }

        $this->keys->store()->forget(PoolCacheKeys::CURSOR_KEY);
        $this->usageTracker->markHydratedToday();

        return $all->count();
    }

    public function ensureDailyUsageHydrated(bool $force = false): void
    {
        $this->usageTracker->ensureDailyUsageHydrated($this->allKeys(), $force);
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

    private function recordFailureStats(CacheRepository $cache, string $fp, CarbonImmutable $now, string $code): void
    {
        $this->keys->incrementCounter($cache, $this->keys->statsFail($fp), $now->addDays(7));
        $cache->put($this->keys->statsLastUsed($fp), $now->toIso8601String(), $now->addDays(7));
        $cache->put($this->keys->statsLastErr($fp), $code, $now->addDays(7));
    }
}
