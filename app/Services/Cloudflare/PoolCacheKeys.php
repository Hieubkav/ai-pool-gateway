<?php

namespace App\Services\Cloudflare;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Facades\Cache;

/**
 * Centralized cache store resolver, counter helper, Groq bucket registry,
 * and key-naming definitions for the multi-provider AI Key Pool.
 */
class PoolCacheKeys
{
    public const CURSOR_KEY = 'cf_pool:cursor';

    public const STRATEGY_KEY = 'cf_pool:strategy';

    public function store(): CacheRepository
    {
        $store = config('cloudflare.cache_store');

        return $store ? Cache::store($store) : Cache::store();
    }

    public function incrementCounter(CacheRepository $cache, string $key, CarbonImmutable $expiresAt, int $amount = 1): int
    {
        $cache->add($key, 0, $expiresAt);
        $value = $cache->increment($key, $amount);

        return is_int($value) ? $value : $amount;
    }

    public function normalizeGroqModelBucket(?string $model): string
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
    public function trackedGroqBuckets(string $fp, string $utcDate): array
    {
        $stored = $this->store()->get($this->groqBuckets($fp, $utcDate));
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

    public function registerGroqBucket(string $fp, string $utcDate, string $bucket, CarbonImmutable $expiresAt): void
    {
        if ($bucket === '') {
            return;
        }

        $cache = $this->store();
        $listKey = $this->groqBuckets($fp, $utcDate);
        $stored = $cache->get($listKey);
        $list = is_array($stored) ? $stored : [];

        if (! in_array($bucket, $list, true)) {
            $list[] = $bucket;
            $cache->put($listKey, $list, $expiresAt);
        }
    }

    public function hydrated(string $utcDate): string
    {
        return "cf_pool:hydrated:{$utcDate}";
    }

    public function groqBuckets(string $fp, string $utcDate): string
    {
        return "cf_pool:groq_buckets:{$fp}:{$utcDate}";
    }

    public function neurons(string $fp, string $utcDate): string
    {
        return "cf_pool:neurons:{$fp}:{$utcDate}";
    }

    public function groqUsed(string $fp, string $utcDate, string $bucket = ''): string
    {
        $suffix = $bucket !== '' ? ":{$bucket}" : '';

        return "cf_pool:groq_used:{$fp}{$suffix}:{$utcDate}";
    }

    public function groqLimit(string $fp, string $utcDate, string $bucket = ''): string
    {
        $suffix = $bucket !== '' ? ":{$bucket}" : '';

        return "cf_pool:groq_limit:{$fp}{$suffix}:{$utcDate}";
    }

    public function groqTokens(string $fp, string $utcDate, string $bucket = ''): string
    {
        $suffix = $bucket !== '' ? ":{$bucket}" : '';

        return "cf_pool:groq_tokens:{$fp}{$suffix}:{$utcDate}";
    }

    public function lunaTotalUsed(string $fp): string
    {
        return "cf_pool:luna_total_used:{$fp}";
    }

    public function lunaTotalTokens(string $fp): string
    {
        return "cf_pool:luna_total_tokens:{$fp}";
    }

    public function lunaTotalMicroUsd(string $fp): string
    {
        return "cf_pool:luna_total_micro_usd:{$fp}";
    }

    public function globalCooldown(string $fp): string
    {
        return "cf_pool:cooldown_global:{$fp}";
    }

    public function cooldown(string $fp, string $bucket = ''): string
    {
        $suffix = $bucket !== '' ? ":{$bucket}" : '';

        return "cf_pool:cooldown:{$fp}{$suffix}";
    }

    public function exhausted(string $fp, string $bucket = ''): string
    {
        $suffix = $bucket !== '' ? ":{$bucket}" : '';

        return "cf_pool:exhausted:{$fp}{$suffix}";
    }

    public function disabled(string $fp): string
    {
        return "cf_pool:disabled:{$fp}";
    }

    public function statsSuccess(string $fp): string
    {
        return "cf_pool:stats:ok:{$fp}";
    }

    public function statsFail(string $fp): string
    {
        return "cf_pool:stats:fail:{$fp}";
    }

    public function statsLastUsed(string $fp): string
    {
        return "cf_pool:stats:used:{$fp}";
    }

    public function statsLastErr(string $fp): string
    {
        return "cf_pool:stats:err:{$fp}";
    }
}
