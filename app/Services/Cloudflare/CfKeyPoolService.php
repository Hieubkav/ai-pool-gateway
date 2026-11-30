<?php

namespace App\Services\Cloudflare;

use App\Models\CfKey;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class CfKeyPoolService
{
    private const CURSOR_KEY = 'cf_pool:cursor';

    /**
     * Load all configured Cloudflare keys from .env (KEY1, CF_KEY_1...) and optional DB table.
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

            $key = new PoolKey(
                id: 'env:'.$envKey['name'],
                name: (string) $envKey['name'],
                accountId: (string) $envKey['account_id'],
                apiToken: (string) $envKey['api_token'],
                source: 'env',
                dbModel: null,
            );

            $fp = $key->fingerprint();
            if (! isset($seen[$fp])) {
                $seen[$fp] = true;
                $items->push($key);
            }
        }

        if ($this->hasDbTable()) {
            foreach (CfKey::query()->orderBy('id')->get() as $dbKey) {
                $key = new PoolKey(
                    id: 'db:'.$dbKey->id,
                    name: $dbKey->name,
                    accountId: $dbKey->account_id,
                    apiToken: (string) $dbKey->api_token,
                    source: 'db',
                    dbModel: $dbKey,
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
     * Pick an ordered rotation of currently healthy Cloudflare keys.
     *
     * @return Collection<int, PoolKey>
     */
    public function pickCandidates(int $maxAttempts): Collection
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
            CarbonImmutable::now('UTC')->addDays(30)
        );
        $startIndex = max(0, $cursor - 1) % $count;

        $rotated = collect();
        for ($i = 0; $i < $count; $i++) {
            $rotated->push($healthy->get(($startIndex + $i) % $count));
        }

        if (config('cloudflare.pool_strategy', 'least_neurons') === 'least_neurons') {
            $utcDate = $now->toDateString();
            $cache = $this->cache();

            $ranked = $rotated->values()->map(function (PoolKey $key, int $order) use ($cache, $utcDate): array {
                $milli = (int) $cache->get($this->neuronsCacheKey($key->fingerprint(), $utcDate), 0);

                return [
                    'key' => $key,
                    'milli' => $milli,
                    'order' => $order,
                ];
            })->sort(function (array $a, array $b): int {
                if ($a['milli'] !== $b['milli']) {
                    return $a['milli'] <=> $b['milli'];
                }

                return $a['order'] <=> $b['order'];
            })->pluck('key')->values();

            return $ranked->take($take);
        }

        return $rotated->take($take);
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
            $key = new PoolKey(
                id: 'db:'.$key->id,
                name: $key->name,
                accountId: $key->account_id,
                apiToken: (string) $key->api_token,
                source: 'db',
                dbModel: $key,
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
     * @return array{neurons_used: float, neurons_limit: int, percent: float, state: string}
     */
    public function usageOf(PoolKey $key): array
    {
        $limit = max((int) config('cloudflare.daily_neurons_per_key', 10000), 1);
        $utcDate = CarbonImmutable::now('UTC')->toDateString();
        $milli = (int) $this->cache()->get($this->neuronsCacheKey($key->fingerprint(), $utcDate), 0);
        $used = round($milli / 1000, 2);

        if ($this->statusOf($key) === 'exhausted') {
            return [
                'neurons_used' => max($used, (float) $limit),
                'neurons_limit' => $limit,
                'percent' => 100.0,
                'state' => 'full',
            ];
        }

        $percent = min(100.0, round(($used / $limit) * 100, 2));
        $state = $used <= 0.0 ? 'unused' : ($percent >= 100.0 ? 'full' : 'partial');

        return [
            'neurons_used' => $used,
            'neurons_limit' => $limit,
            'percent' => $percent,
            'state' => $state,
        ];
    }

    /**
     * @return array{total_keys: int, active_keys: int, exhausted_keys: int, partial_keys: int, neurons_used: float, neurons_limit: int, percent: float}
     */
    public function poolUsageSummary(): array
    {
        $keys = $this->allKeys();
        $totalUsed = 0.0;
        $totalLimit = 0;
        $active = 0;
        $exhausted = 0;
        $partial = 0;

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

            $totalUsed += $usage['neurons_used'];
            $totalLimit += $usage['neurons_limit'];
        }

        $totalUsed = round($totalUsed, 2);
        $percent = $totalLimit > 0 ? min(100.0, round(($totalUsed / $totalLimit) * 100, 2)) : 0.0;

        return [
            'total_keys' => $keys->count(),
            'active_keys' => $active,
            'exhausted_keys' => $exhausted,
            'partial_keys' => $partial,
            'neurons_used' => $totalUsed,
            'neurons_limit' => $totalLimit,
            'percent' => $percent,
        ];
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

        $cache->forget($this->cooldownCacheKey($fp));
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

    public function markRateLimited(PoolKey $key, string $message = 'HTTP 429 rate limited'): void
    {
        $seconds = max((int) config('cloudflare.cooldown_seconds', 60), 5);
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

        $fp = hash('sha256', $key->account_id.'|'.(string) $key->api_token);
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
