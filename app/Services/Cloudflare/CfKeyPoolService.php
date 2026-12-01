<?php

namespace App\Services\Cloudflare;

use App\Models\CfKey;
use App\Models\GatewaySetting;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class CfKeyPoolService
{
    private const CURSOR_KEY = 'cf_pool:cursor';

    private const STRATEGY_KEY = 'cf_pool:strategy';

    /** @var list<string> */
    public const STRATEGIES = [
        'smart_balance',
        'smart_balance_fallback',
        'local_only',
        'groq_first',
        'cloudflare_first',
        'round_robin',
    ];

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
     * Load all configured AI pool keys from .env (KEY1, GROQ1...) and optional DB table.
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
            $provider = (string) ($envKey['provider'] ?? (str_starts_with($token, 'gsk_') ? 'groq' : 'cloudflare'));

            $key = new PoolKey(
                id: 'env:'.$envKey['name'],
                name: (string) $envKey['name'],
                accountId: (string) ($envKey['account_id'] ?? ($provider === 'groq' ? 'groq' : '')),
                apiToken: $token,
                source: 'env',
                dbModel: null,
                provider: $provider,
            );

            $fp = $key->fingerprint();
            if (! isset($seen[$fp])) {
                $seen[$fp] = true;
                $items->push($key);
            }
        }

        if ($this->hasDbTable()) {
            foreach (CfKey::query()->orderBy('id')->get() as $dbKey) {
                $token = (string) $dbKey->api_token;
                $provider = str_starts_with($token, 'gsk_') ? 'groq' : 'cloudflare';

                $key = new PoolKey(
                    id: 'db:'.$dbKey->id,
                    name: $dbKey->name,
                    accountId: $dbKey->account_id,
                    apiToken: $token,
                    source: 'db',
                    dbModel: $dbKey,
                    provider: $provider,
                );

                $fp = $key->fingerprint();
                if (! isset($seen[$fp])) {
                    $seen[$fp] = true;
                    $items->push($key);
                }
            }
        }

        return $items;
    }

    /**
     * Pick an ordered list of healthy keys tailored to the active multi-provider strategy and payload size.
     *
     * @param  array<string, mixed>  $payload
     * @return Collection<int, PoolKey>
     */
    public function pickCandidates(int $maxAttempts, array $payload = []): Collection
    {
        $now = CarbonImmutable::now('UTC');

        $healthy = $this->allKeys()
            ->filter(fn (PoolKey $key): bool => $this->isAvailable($key, $now))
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

        $strategy = $this->activeStrategy();
        if ($strategy === 'round_robin') {
            return $rotated->take($take);
        }

        $estTokens = $this->estimateInputTokens($payload);
        $groqMaxInput = max((int) config('cloudflare.groq_max_input_tokens_per_call', 4500), 1);
        $preferCloudflareForLargePrompt = $estTokens > $groqMaxInput;

        $ranked = $rotated->values()->map(function (PoolKey $key, int $order) use ($strategy, $preferCloudflareForLargePrompt): array {
            $usage = $this->usageOf($key);
            $tier = match ($strategy) {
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

    public function isAvailable(PoolKey $key, ?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now('UTC');

        if ($key->dbModel) {
            if (! $key->dbModel->is_active) {
                return false;
            }
            if ($key->dbModel->exhausted_until && $key->dbModel->exhausted_until->isFuture()) {
                return false;
            }
            if ($key->dbModel->cooldown_until && $key->dbModel->cooldown_until->isFuture()) {
                return false;
            }
        }

        $cache = $this->cache();
        $fp = $key->fingerprint();

        return ! $cache->has($this->disabledCacheKey($fp))
            && ! $cache->has($this->exhaustedCacheKey($fp))
            && ! $cache->has($this->cooldownCacheKey($fp));
    }

    public function statusOf(PoolKey|CfKey $key): string
    {
        if ($key instanceof CfKey) {
            $token = (string) $key->api_token;
            $key = new PoolKey(
                id: 'db:'.$key->id,
                name: $key->name,
                accountId: $key->account_id,
                apiToken: $token,
                source: 'db',
                dbModel: $key,
                provider: str_starts_with($token, 'gsk_') ? 'groq' : 'cloudflare',
            );
        }

        $cache = $this->cache();
        $fp = $key->fingerprint();

        if (($key->dbModel && ! $key->dbModel->is_active) || $cache->has($this->disabledCacheKey($fp))) {
            return 'disabled';
        }

        if (($key->dbModel?->exhausted_until && $key->dbModel->exhausted_until->isFuture()) || $cache->has($this->exhaustedCacheKey($fp))) {
            return 'exhausted';
        }

        if (($key->dbModel?->cooldown_until && $key->dbModel->cooldown_until->isFuture()) || $cache->has($this->cooldownCacheKey($fp))) {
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
    public function usageOf(PoolKey $key): array
    {
        $utcDate = CarbonImmutable::now('UTC')->toDateString();
        $cache = $this->cache();
        $fp = $key->fingerprint();

        if ($key->isGroq()) {
            $defaultLimit = max((int) config('cloudflare.groq_daily_requests_per_key', 1000), 1);
            $reqLimit = (int) $cache->get($this->groqLimitCacheKey($fp, $utcDate), $defaultLimit);
            $reqUsed = (float) $cache->get($this->groqUsedCacheKey($fp, $utcDate), 0);

            $tokenLimit = max((int) config('cloudflare.groq_daily_tokens_per_key', 200000), 1);
            $tokenUsed = (int) $cache->get($this->groqTokensCacheKey($fp, $utcDate), 0);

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
     *     neurons_used: float,
     *     neurons_limit: int,
     *     groq_used: int,
     *     groq_limit: int,
     *     groq_tokens_used: int,
     *     groq_tokens_limit: int,
     *     percent: float
     * }
     */
    public function poolUsageSummary(): array
    {
        $keys = $this->allKeys();
        $totalNeuronsUsed = 0.0;
        $totalNeuronsLimit = 0;
        $totalGroqUsed = 0;
        $totalGroqLimit = 0;
        $totalGroqTokensUsed = 0;
        $totalGroqTokensLimit = 0;
        $cfKeys = 0;
        $groqKeys = 0;
        $active = 0;
        $exhausted = 0;
        $partial = 0;
        $percentSum = 0.0;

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

            if ($key->isGroq()) {
                $groqKeys++;
                $totalGroqUsed += (int) $usage['used'];
                $totalGroqLimit += $usage['limit'];
                $totalGroqTokensUsed += $usage['tokens_used'];
                $totalGroqTokensLimit += $usage['tokens_limit'];
            } else {
                $cfKeys++;
                $totalNeuronsUsed += $usage['neurons_used'];
                $totalNeuronsLimit += $usage['neurons_limit'];
            }
        }

        $totalNeuronsUsed = round($totalNeuronsUsed, 2);
        $overallPercent = $keys->isNotEmpty()
            ? min(100.0, round($percentSum / $keys->count(), 2))
            : 0.0;

        return [
            'strategy' => $this->activeStrategy(),
            'total_keys' => $keys->count(),
            'active_keys' => $active,
            'exhausted_keys' => $exhausted,
            'partial_keys' => $partial,
            'cloudflare_keys' => $cfKeys,
            'groq_keys' => $groqKeys,
            'neurons_used' => $totalNeuronsUsed,
            'neurons_limit' => $totalNeuronsLimit,
            'groq_used' => $totalGroqUsed,
            'groq_limit' => $totalGroqLimit,
            'groq_tokens_used' => $totalGroqTokensUsed,
            'groq_tokens_limit' => $totalGroqTokensLimit,
            'percent' => $overallPercent,
        ];
    }

    /**
     * Record provider-specific quota usage and proactive minute-TPM cooldowns.
     *
     * @param  array<string, mixed>|null  $usage
     */
    public function recordProviderUsage(PoolKey $key, Response $response, ?array $usage): void
    {
        if ($key->isGroq()) {
            $now = CarbonImmutable::now('UTC');
            $nextUtcReset = $now->addDay()->startOfDay();
            $utcDate = $now->toDateString();
            $cache = $this->cache();
            $fp = $key->fingerprint();

            $headerLimit = $response->header('x-ratelimit-limit-requests');
            $headerRemaining = $response->header('x-ratelimit-remaining-requests');

            if ($headerLimit !== null && $headerLimit !== '' && $headerRemaining !== null && $headerRemaining !== '') {
                $limit = max((int) $headerLimit, 1);
                $used = max(0, $limit - (int) $headerRemaining);
                $cache->put($this->groqLimitCacheKey($fp, $utcDate), $limit, $nextUtcReset);
                $cache->put($this->groqUsedCacheKey($fp, $utcDate), $used, $nextUtcReset);
            } else {
                $this->incrementCounter($cache, $this->groqUsedCacheKey($fp, $utcDate), $nextUtcReset, 1);
            }

            $totalTokens = (int) ($usage['total_tokens'] ?? 0);
            if ($totalTokens > 0) {
                $this->incrementCounter($cache, $this->groqTokensCacheKey($fp, $utcDate), $nextUtcReset, $totalTokens);
            }

            $remTokens = $response->header('x-ratelimit-remaining-tokens');
            $resetTokens = (string) ($response->header('x-ratelimit-reset-tokens') ?: '');
            if ($remTokens !== null && $remTokens !== '' && (int) $remTokens < 1500) {
                $cooldownSec = max(2, min($this->parseDurationSeconds($resetTokens), 60));
                $cache->put($this->cooldownCacheKey($fp), 1, $now->addSeconds($cooldownSec));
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

        $db = $key->dbModel;

        return [
            'success_count' => $db ? $db->success_count : (int) $cache->get($this->statsSuccessKey($fp), 0),
            'failure_count' => $db ? $db->failure_count : (int) $cache->get($this->statsFailKey($fp), 0),
            'last_used_at' => $db?->last_used_at?->toIso8601String() ?? $cache->get($this->statsLastUsedKey($fp)),
            'last_error_code' => $db?->last_error_code ?? $cache->get($this->statsLastErrKey($fp)),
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

        if ($key->dbModel) {
            $key->dbModel->forceFill([
                'success_count' => $key->dbModel->success_count + 1,
                'last_used_at' => $now,
                'cooldown_until' => null,
                'last_error_code' => null,
                'last_error_message' => null,
            ])->save();
        }
    }

    public function markRateLimited(PoolKey $key, string $message = 'HTTP 429 rate limited', ?int $retryAfterSeconds = null): void
    {
        $seconds = max($retryAfterSeconds ?? (int) config('cloudflare.cooldown_seconds', 60), 5);
        $now = CarbonImmutable::now('UTC');
        $until = $now->addSeconds($seconds);
        $fp = $key->fingerprint();
        $cache = $this->cache();

        $cache->put($this->cooldownCacheKey($fp), 1, $until);
        $this->recordFailureStats($cache, $fp, $now, '429');

        if ($key->dbModel) {
            $key->dbModel->forceFill([
                'failure_count' => $key->dbModel->failure_count + 1,
                'last_used_at' => $now,
                'cooldown_until' => $until,
                'last_error_code' => '429',
                'last_error_message' => mb_substr($message, 0, 1000),
            ])->save();
        }
    }

    public function markExhausted(PoolKey $key, string $code = '4006', string $message = 'Daily free allocation exhausted'): void
    {
        $now = CarbonImmutable::now('UTC');
        $nextUtcReset = $now->addDay()->startOfDay();
        $fp = $key->fingerprint();
        $cache = $this->cache();

        $cache->put($this->exhaustedCacheKey($fp), 1, $nextUtcReset);
        $this->recordFailureStats($cache, $fp, $now, $code);

        if ($key->dbModel) {
            $key->dbModel->forceFill([
                'failure_count' => $key->dbModel->failure_count + 1,
                'last_used_at' => $now,
                'exhausted_until' => $nextUtcReset,
                'last_error_code' => $code,
                'last_error_message' => mb_substr($message, 0, 1000),
            ])->save();
        }
    }

    public function markUnauthorized(PoolKey $key, string $code, string $message): void
    {
        $now = CarbonImmutable::now('UTC');
        $fp = $key->fingerprint();
        $cache = $this->cache();

        $cache->put($this->disabledCacheKey($fp), 1, $now->addDay());
        $this->recordFailureStats($cache, $fp, $now, $code);

        if ($key->dbModel) {
            $key->dbModel->forceFill([
                'is_active' => false,
                'failure_count' => $key->dbModel->failure_count + 1,
                'last_used_at' => $now,
                'last_error_code' => $code,
                'last_error_message' => mb_substr($message, 0, 1000),
            ])->save();
        }
    }

    public function markTransientFailure(PoolKey $key, string $code, string $message): void
    {
        $now = CarbonImmutable::now('UTC');
        $until = $now->addSeconds(15);
        $fp = $key->fingerprint();
        $cache = $this->cache();

        $cache->put($this->cooldownCacheKey($fp), 1, $until);
        $this->recordFailureStats($cache, $fp, $now, $code);

        if ($key->dbModel) {
            $key->dbModel->forceFill([
                'failure_count' => $key->dbModel->failure_count + 1,
                'last_used_at' => $now,
                'cooldown_until' => $until,
                'last_error_code' => $code,
                'last_error_message' => mb_substr($message, 0, 1000),
            ])->save();
        }
    }

    public function resetPoolKey(PoolKey $key): void
    {
        $fp = $key->fingerprint();
        $cache = $this->cache();
        $cache->forget($this->cooldownCacheKey($fp));
        $cache->forget($this->exhaustedCacheKey($fp));
        $cache->forget($this->disabledCacheKey($fp));
        $cache->forget($this->statsLastErrKey($fp));

        if ($key->dbModel) {
            $this->resetKey($key->dbModel);
        }
    }

    public function resetKey(CfKey $key): void
    {
        $key->forceFill([
            'is_active' => true,
            'cooldown_until' => null,
            'exhausted_until' => null,
            'last_error_code' => null,
            'last_error_message' => null,
        ])->save();

        $token = (string) $key->api_token;
        $provider = str_starts_with($token, 'gsk_') ? 'groq' : 'cloudflare';
        $fp = hash('sha256', $provider.'|'.$key->account_id.'|'.$token);
        $cache = $this->cache();
        $cache->forget($this->cooldownCacheKey($fp));
        $cache->forget($this->exhaustedCacheKey($fp));
        $cache->forget($this->disabledCacheKey($fp));
        $cache->forget($this->statsLastErrKey($fp));
    }

    public function resetAll(): int
    {
        $all = $this->allKeys();
        foreach ($all as $key) {
            $this->resetPoolKey($key);
        }

        $this->cache()->forget(self::CURSOR_KEY);

        return $all->count();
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

    private function neuronsCacheKey(string $fp, string $utcDate): string
    {
        return "cf_pool:neurons:{$fp}:{$utcDate}";
    }

    private function groqUsedCacheKey(string $fp, string $utcDate): string
    {
        return "cf_pool:groq_used:{$fp}:{$utcDate}";
    }

    private function groqLimitCacheKey(string $fp, string $utcDate): string
    {
        return "cf_pool:groq_limit:{$fp}:{$utcDate}";
    }

    private function groqTokensCacheKey(string $fp, string $utcDate): string
    {
        return "cf_pool:groq_tokens:{$fp}:{$utcDate}";
    }

    private function hasDbTable(): bool
    {
        try {
            return Schema::hasTable('cf_keys');
        } catch (\Throwable) {
            return false;
        }
    }

    private function cache(): CacheRepository
    {
        $store = config('cloudflare.cache_store');

        return $store ? Cache::store($store) : Cache::store();
    }

    private function cooldownCacheKey(string $fp): string
    {
        return "cf_pool:cooldown:{$fp}";
    }

    private function exhaustedCacheKey(string $fp): string
    {
        return "cf_pool:exhausted:{$fp}";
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
