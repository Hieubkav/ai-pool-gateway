<?php

namespace App\Services\Cloudflare;

use App\Models\CfRequestLog;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Tracks multi-provider quota usage (Cloudflare neurons, Groq per-model RPD/TPD,
 * and OpenAI Luna cumulative USD/VND budget) plus cold-cache DB hydration from `cf_request_logs`.
 */
class PoolUsageTracker
{
    private ?string $hydratedUtcDate = null;

    public function __construct(
        private readonly PoolCacheKeys $keys = new PoolCacheKeys,
        private readonly LunaBillingSettingsService $lunaBilling = new LunaBillingSettingsService,
    ) {}

    /**
     * Compute current usage metrics for a single PoolKey.
     *
     * @param  callable(PoolKey, ?string): string  $statusResolver
     * @return array<string, mixed>
     */
    public function usageOf(PoolKey $key, callable $statusResolver, ?string $model = null): array
    {
        $utcDate = CarbonImmutable::now('UTC')->toDateString();
        $cache = $this->keys->store();
        $fp = $key->fingerprint();

        if ($key->isLuna()) {
            return $this->lunaUsageOf($key, $fp, $statusResolver($key, null));
        }

        if ($key->isGroq()) {
            return $this->groqUsageOf($key, $fp, $utcDate, $statusResolver, $model);
        }

        $limit = max((int) config('cloudflare.daily_neurons_per_key', 10000), 1);
        $milli = (int) $cache->get($this->keys->neurons($fp, $utcDate), 0);
        $used = round($milli / 1000, 2);

        if ($statusResolver($key, null) === 'exhausted') {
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
     * Aggregate summary across all providers (keeping paid Luna budget separate from free UTC quotas).
     *
     * @param  Collection<int, PoolKey>  $allKeys
     * @param  callable(PoolKey, ?string): string  $statusResolver
     * @return array<string, mixed>
     */
    public function summary(Collection $allKeys, string $strategy, bool $isProdLuna, callable $statusResolver): array
    {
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
        $totalLunaCostUsd = 0.0;
        $totalLunaBudgetUsd = 0.0;
        $cfKeys = 0;
        $groqKeys = 0;
        $lunaKeys = 0;
        $active = 0;
        $exhausted = 0;
        $partial = 0;
        $freePercentSum = 0.0;
        $cfPercentSum = 0.0;
        $groqPercentSum = 0.0;

        foreach ($allKeys as $key) {
            $status = $statusResolver($key, null);
            if ($status === 'active') {
                $active++;
            } elseif ($status === 'exhausted') {
                $exhausted++;
            }

            $usage = $this->usageOf($key, $statusResolver);
            if ($usage['state'] === 'partial') {
                $partial++;
            }

            if ($key->isLuna()) {
                $lunaKeys++;
                $totalLunaUsed += (int) $usage['used'];
                $totalLunaLimit += $usage['limit'];
                $totalLunaTokensUsed += $usage['tokens_used'];
                $totalLunaTokensLimit += $usage['tokens_limit'];
                $totalLunaCostUsd += (float) ($usage['cost_usd'] ?? 0.0);
                $totalLunaBudgetUsd += (float) ($usage['budget_usd'] ?? config('cloudflare.luna_budget_usd', 5.0));
            } elseif ($key->isGroq()) {
                $groqKeys++;
                $groqPercentSum += $usage['percent'];
                $freePercentSum += $usage['percent'];
                $totalGroqUsed += (int) $usage['used'];
                $totalGroqLimit += $usage['limit'];
                $totalGroqTokensUsed += $usage['tokens_used'];
                $totalGroqTokensLimit += $usage['tokens_limit'];
            } else {
                $cfKeys++;
                $cfPercentSum += $usage['percent'];
                $freePercentSum += $usage['percent'];
                $totalNeuronsUsed += $usage['neurons_used'];
                $totalNeuronsLimit += $usage['neurons_limit'];
            }
        }

        $totalNeuronsUsed = round($totalNeuronsUsed, 2);
        $freeKeyCount = $cfKeys + $groqKeys;
        $freePercent = $freeKeyCount > 0 ? min(100.0, round($freePercentSum / $freeKeyCount, 2)) : 0.0;
        $cfPercent = $cfKeys > 0 ? min(100.0, round($cfPercentSum / $cfKeys, 2)) : 0.0;
        $groqPercent = $groqKeys > 0 ? min(100.0, round($groqPercentSum / $groqKeys, 2)) : 0.0;

        $lunaCfg = $this->lunaBilling->get();
        $usdToVnd = $lunaCfg['usd_to_vnd'];
        $effectiveBudgetUsd = $totalLunaBudgetUsd > 0
            ? $totalLunaBudgetUsd
            : $lunaCfg['budget_usd'];
        $lunaCostUsd = round($totalLunaCostUsd, 6);
        $lunaCostVnd = (int) round($totalLunaCostUsd * $usdToVnd);
        $lunaBudgetVnd = (int) round($effectiveBudgetUsd * $usdToVnd);
        $lunaRemainingVnd = max(0, $lunaBudgetVnd - $lunaCostVnd);
        $lunaVndPerReq = $totalLunaUsed > 0 ? (int) round($lunaCostVnd / $totalLunaUsed) : 0;
        $rawLunaPercent = $lunaKeys > 0 ? (($totalLunaCostUsd / $effectiveBudgetUsd) * 100) : 0.0;
        $lunaPercent = min(100.0, $rawLunaPercent > 0 && $rawLunaPercent < 0.01
            ? round($rawLunaPercent, 4)
            : round($rawLunaPercent, 2));

        $overallPercent = $freeKeyCount > 0 ? $freePercent : $lunaPercent;

        return [
            'strategy' => $strategy,
            'is_prod_luna' => $isProdLuna,
            'total_keys' => $allKeys->count(),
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
            'luna_cost_usd' => $lunaCostUsd,
            'luna_cost_vnd' => $lunaCostVnd,
            'luna_budget_usd' => round($effectiveBudgetUsd, 2),
            'luna_budget_vnd' => $lunaBudgetVnd,
            'luna_remaining_vnd' => $lunaRemainingVnd,
            'luna_vnd_per_request' => $lunaVndPerReq,
            'luna_usd_to_vnd' => $usdToVnd,
            'cloudflare_percent' => $cfPercent,
            'groq_percent' => $groqPercent,
            'luna_percent' => $lunaPercent,
            'free_percent' => $freePercent,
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
            $cumulativeTtl = $now->addDays(30);
            $cache = $this->keys->store();
            $fp = $key->fingerprint();

            $this->keys->incrementCounter($cache, $this->keys->lunaTotalUsed($fp), $cumulativeTtl, 1);

            $totalTokens = (int) ($usage['total_tokens'] ?? 0);
            if ($totalTokens <= 0) {
                $totalTokens = (int) ($usage['prompt_tokens'] ?? 0) + (int) ($usage['completion_tokens'] ?? 0);
            }
            if ($totalTokens > 0) {
                $this->keys->incrementCounter($cache, $this->keys->lunaTotalTokens($fp), $cumulativeTtl, $totalTokens);
            }

            $microUsd = $this->computeLunaCostMicroUsd($usage);
            if ($microUsd > 0) {
                $this->keys->incrementCounter($cache, $this->keys->lunaTotalMicroUsd($fp), $cumulativeTtl, $microUsd);
            }

            $this->applyProactiveTpmCooldown($response, $fp, '', $now);

            return;
        }

        if ($key->isGroq()) {
            $now = CarbonImmutable::now('UTC');
            $nextUtcReset = $now->addDay()->startOfDay();
            $utcDate = $now->toDateString();
            $cache = $this->keys->store();
            $fp = $key->fingerprint();
            $bucket = $this->keys->normalizeGroqModelBucket($model);
            $this->keys->registerGroqBucket($fp, $utcDate, $bucket, $nextUtcReset);

            $headerLimit = $response->header('x-ratelimit-limit-requests');
            $headerRemaining = $response->header('x-ratelimit-remaining-requests');

            if ($headerLimit !== null && $headerLimit !== '' && $headerRemaining !== null && $headerRemaining !== '') {
                $limit = max((int) $headerLimit, 1);
                $used = max(0, $limit - (int) $headerRemaining);
                $cache->put($this->keys->groqLimit($fp, $utcDate, $bucket), $limit, $nextUtcReset);
                $cache->put($this->keys->groqUsed($fp, $utcDate, $bucket), $used, $nextUtcReset);
            } else {
                $this->keys->incrementCounter($cache, $this->keys->groqUsed($fp, $utcDate, $bucket), $nextUtcReset, 1);
            }

            $totalTokens = (int) ($usage['total_tokens'] ?? 0);
            $cachedTokens = (int) ($usage['prompt_tokens_details']['cached_tokens'] ?? 0);
            $billableTokens = max(0, $totalTokens - $cachedTokens);
            if ($billableTokens > 0) {
                $this->keys->incrementCounter($cache, $this->keys->groqTokens($fp, $utcDate, $bucket), $nextUtcReset, $billableTokens);
            }

            $this->applyProactiveTpmCooldown($response, $fp, $bucket, $now);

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
        $cacheKey = $this->keys->neurons($key->fingerprint(), $now->toDateString());

        $this->keys->incrementCounter($this->keys->store(), $cacheKey, $nextUtcReset, $milli);
    }

    public function markHydratedToday(): void
    {
        $now = CarbonImmutable::now('UTC');
        $utcDate = $now->toDateString();
        $this->keys->store()->put($this->keys->hydrated($utcDate), 1, $now->addDay()->startOfDay());
        $this->hydratedUtcDate = $utcDate;
    }

    /**
     * Reconstruct today's UTC pool usage & cumulative Luna spend from `cf_request_logs` when cache is cold.
     *
     * @param  Collection<int, PoolKey>  $allKeys
     */
    public function ensureDailyUsageHydrated(Collection $allKeys, bool $force = false): void
    {
        $now = CarbonImmutable::now('UTC');
        $utcDate = $now->toDateString();

        if (! $force && $this->hydratedUtcDate === $utcDate) {
            return;
        }

        $cache = $this->keys->store();
        $markerKey = $this->keys->hydrated($utcDate);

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
            foreach ($allKeys as $poolKey) {
                $keysByName[$poolKey->name] = $poolKey;
            }
            if ($keysByName === []) {
                return;
            }

            $this->hydrateCumulativeLunaSpend($keysByName, $now);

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
                    if ($poolKey->isGroq()) {
                        $bucket = $this->keys->normalizeGroqModelBucket((string) $row->model);
                        $kbKey = $label.'|'.$bucket;
                        $maxOkIdByKeyBucket[$kbKey] = max($maxOkIdByKeyBucket[$kbKey] ?? 0, $maxId);
                        $groqBucketsByKey[$label][$bucket]['req'] = ($groqBucketsByKey[$label][$bucket]['req'] ?? 0) + $cnt;
                        $groqBucketsByKey[$label][$bucket]['tok'] = ($groqBucketsByKey[$label][$bucket]['tok'] ?? 0) + (int) $row->sum_tokens;
                    } elseif ($poolKey->isCloudflare()) {
                        $cfNeuronsByKey[$label] = ($cfNeuronsByKey[$label] ?? 0.0) + (float) $row->sum_neurons;
                    }
                } else {
                    $failCountByKey[$label] = ($failCountByKey[$label] ?? 0) + $cnt;
                }
            }

            $cfLimit = max((int) config('cloudflare.daily_neurons_per_key', 10000), 1);
            foreach ($cfNeuronsByKey as $label => $sumNeurons) {
                $fp = $keysByName[$label]->fingerprint();
                $milli = (int) round($sumNeurons * 1000);
                $neuKey = $this->keys->neurons($fp, $utcDate);
                if ($milli > (int) $cache->get($neuKey, 0)) {
                    $cache->put($neuKey, $milli, $nextUtcReset);
                }
                if ($sumNeurons >= $cfLimit) {
                    $cache->put($this->keys->exhausted($fp, ''), 1, $nextUtcReset);
                }
            }

            foreach ($groqBucketsByKey as $label => $buckets) {
                $fp = $keysByName[$label]->fingerprint();
                foreach ($buckets as $bucket => $stats) {
                    $this->keys->registerGroqBucket($fp, $utcDate, $bucket, $nextUtcReset);

                    $usedKey = $this->keys->groqUsed($fp, $utcDate, $bucket);
                    if ($stats['req'] > (int) $cache->get($usedKey, 0)) {
                        $cache->put($usedKey, $stats['req'], $nextUtcReset);
                    }

                    $tokKey = $this->keys->groqTokens($fp, $utcDate, $bucket);
                    if ($stats['tok'] > (int) $cache->get($tokKey, 0)) {
                        $cache->put($tokKey, $stats['tok'], $nextUtcReset);
                    }
                }
            }

            $this->hydrateRecentExhaustionMarkers($keysByName, $keyNames, $utcStartLocal, $maxOkIdByKey, $maxOkIdByKeyBucket, $now, $nextUtcReset);

            foreach ($okCountByKey as $label => $cnt) {
                $sKey = $this->keys->statsSuccess($keysByName[$label]->fingerprint());
                if ($cnt > (int) $cache->get($sKey, 0)) {
                    $cache->put($sKey, $cnt, $now->addDays(7));
                }
            }

            foreach ($failCountByKey as $label => $cnt) {
                $fKey = $this->keys->statsFail($keysByName[$label]->fingerprint());
                if ($cnt > (int) $cache->get($fKey, 0)) {
                    $cache->put($fKey, $cnt, $now->addDays(7));
                }
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Compute exact OpenAI Luna API cost in micro-USD (1 USD = 1,000,000 micro-USD).
     *
     * @param  array<string, mixed>|null  $usage
     */
    public function computeLunaCostMicroUsd(?array $usage): int
    {
        if (! is_array($usage)) {
            return 0;
        }

        $prompt = max(0, (int) ($usage['prompt_tokens'] ?? 0));
        $cached = max(0, min($prompt, (int) ($usage['prompt_tokens_details']['cached_tokens'] ?? 0)));
        $cacheWrite = max(0, min(max(0, $prompt - $cached), (int) ($usage['prompt_tokens_details']['cache_write_tokens'] ?? 0)));
        $regularPrompt = max(0, $prompt - $cached - $cacheWrite);
        $completion = max(0, (int) ($usage['completion_tokens'] ?? 0));

        if ($prompt === 0 && $completion === 0) {
            $regularPrompt = max(0, (int) ($usage['total_tokens'] ?? 0));
        }

        $lunaCfg = $this->lunaBilling->get();
        $inRate = $lunaCfg['price_input_per_1m'];
        $cacheWriteRate = $inRate * 1.25;
        $cachedRate = $lunaCfg['price_cached_input_per_1m'];
        $outRate = $lunaCfg['price_output_per_1m'];

        $microUsd = ($regularPrompt * $inRate)
            + ($cacheWrite * $cacheWriteRate)
            + ($cached * $cachedRate)
            + ($completion * $outRate);

        return (int) round($microUsd);
    }

    /**
     * @return array<string, mixed>
     */
    private function lunaUsageOf(PoolKey $key, string $fp, string $status): array
    {
        $cache = $this->keys->store();
        $lunaCfg = $this->lunaBilling->get();
        $reqLimit = max((int) config('cloudflare.luna_daily_requests_per_key', 5000), 1);
        $tokenLimit = max((int) config('cloudflare.luna_daily_tokens_per_key', 1000000), 1);
        $budgetUsd = $lunaCfg['budget_usd'];
        $usdToVnd = $lunaCfg['usd_to_vnd'];
        $budgetVnd = (int) round($budgetUsd * $usdToVnd);

        $reqUsed = (float) $cache->get($this->keys->lunaTotalUsed($fp), 0);
        $tokenUsed = (int) $cache->get($this->keys->lunaTotalTokens($fp), 0);
        $microUsd = (int) $cache->get($this->keys->lunaTotalMicroUsd($fp), 0);
        $costUsd = round($microUsd / 1_000_000, 6);
        $costVnd = (int) round(($microUsd / 1_000_000) * $usdToVnd);
        $remainingVnd = max(0, $budgetVnd - $costVnd);

        if ($status === 'exhausted') {
            return [
                'unit' => 'requests',
                'used' => $reqUsed,
                'limit' => $reqLimit,
                'tokens_used' => $tokenUsed,
                'tokens_limit' => $tokenLimit,
                'neurons_used' => 0.0,
                'neurons_limit' => 0,
                'cost_usd' => max($costUsd, $budgetUsd),
                'cost_vnd' => max($costVnd, $budgetVnd),
                'budget_usd' => $budgetUsd,
                'budget_vnd' => $budgetVnd,
                'remaining_vnd' => 0,
                'percent' => 100.0,
                'state' => 'full',
            ];
        }

        $rawPercent = ($costUsd / $budgetUsd) * 100;
        $percent = min(100.0, $rawPercent > 0 && $rawPercent < 0.01
            ? round($rawPercent, 4)
            : round($rawPercent, 2));
        $state = ($reqUsed <= 0.0 && $tokenUsed <= 0 && $microUsd <= 0)
            ? 'unused'
            : ($percent >= 100.0 ? 'full' : 'partial');

        return [
            'unit' => 'requests',
            'used' => $reqUsed,
            'limit' => $reqLimit,
            'tokens_used' => $tokenUsed,
            'tokens_limit' => $tokenLimit,
            'neurons_used' => 0.0,
            'neurons_limit' => 0,
            'cost_usd' => $costUsd,
            'cost_vnd' => $costVnd,
            'budget_usd' => $budgetUsd,
            'budget_vnd' => $budgetVnd,
            'remaining_vnd' => $remainingVnd,
            'percent' => $percent,
            'state' => $state,
        ];
    }

    /**
     * @param  callable(PoolKey, ?string): string  $statusResolver
     * @return array<string, mixed>
     */
    private function groqUsageOf(PoolKey $key, string $fp, string $utcDate, callable $statusResolver, ?string $model): array
    {
        $cache = $this->keys->store();
        $defaultLimit = max((int) config('cloudflare.groq_daily_requests_per_key', 1000), 1);
        $tokenLimit = max((int) config('cloudflare.groq_daily_tokens_per_key', 200000), 1);

        if ($model !== null) {
            $bucket = $this->keys->normalizeGroqModelBucket($model);
            $reqLimit = (int) $cache->get($this->keys->groqLimit($fp, $utcDate, $bucket), $defaultLimit);
            $reqUsed = (float) $cache->get($this->keys->groqUsed($fp, $utcDate, $bucket), 0);
            $tokenUsed = (int) $cache->get($this->keys->groqTokens($fp, $utcDate, $bucket), 0);

            return $this->formatGroqUsageResult($reqUsed, $reqLimit, $tokenUsed, $tokenLimit, $statusResolver($key, $model) === 'exhausted');
        }

        $buckets = $this->keys->trackedGroqBuckets($fp, $utcDate);
        $bucketCount = max(count($buckets), 1);
        $totalReqLimit = 0;
        $reqUsed = 0.0;
        $tokenUsed = 0;

        foreach ($buckets as $b) {
            $bReqLimit = (int) $cache->get($this->keys->groqLimit($fp, $utcDate, $b), $defaultLimit);
            $bReqUsed = (float) $cache->get($this->keys->groqUsed($fp, $utcDate, $b), 0);
            $bTokenUsed = (int) $cache->get($this->keys->groqTokens($fp, $utcDate, $b), 0);

            $totalReqLimit += max($bReqLimit, 1);
            $reqUsed += min($bReqUsed, (float) max($bReqLimit, 1));
            $tokenUsed += min($bTokenUsed, $tokenLimit);
        }

        $reqLimit = $totalReqLimit > 0
            ? $totalReqLimit
            : (int) $cache->get($this->keys->groqLimit($fp, $utcDate, ''), $defaultLimit);
        $effectiveTokenLimit = $tokenLimit * $bucketCount;

        return $this->formatGroqUsageResult(
            $reqUsed,
            $reqLimit,
            min($tokenUsed, $effectiveTokenLimit),
            $effectiveTokenLimit,
            $statusResolver($key, null) === 'exhausted',
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function formatGroqUsageResult(float $reqUsed, int $reqLimit, int $tokenUsed, int $tokenLimit, bool $isExhausted): array
    {
        if ($isExhausted) {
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

    /**
     * @param  array<string, PoolKey>  $keysByName
     */
    private function hydrateCumulativeLunaSpend(array $keysByName, CarbonImmutable $now): void
    {
        $lunaKeyNames = array_values(array_map(
            static fn (PoolKey $k): string => $k->name,
            array_filter($keysByName, static fn (PoolKey $k): bool => $k->isLuna())
        ));
        if ($lunaKeyNames === []) {
            return;
        }

        $lunaQuery = CfRequestLog::query()
            ->whereIn('cf_key_label', $lunaKeyNames)
            ->where('status_code', '>=', 200)
            ->where('status_code', '<', 300);

        $budgetSince = $this->lunaBilling->get()['budget_since'];
        if ($budgetSince !== '') {
            try {
                $sinceBound = preg_match('/^\d{4}-\d{2}-\d{2}$/', $budgetSince) === 1
                    ? CarbonImmutable::createFromFormat('Y-m-d', $budgetSince, 'Asia/Ho_Chi_Minh')
                        ->startOfDay()
                        ->setTimezone((string) config('app.timezone', 'UTC'))
                    : CarbonImmutable::parse($budgetSince);
                $lunaQuery->where('created_at', '>=', $sinceBound);
            } catch (Throwable) {
                // Ignore malformed date
            }
        }

        $lunaRows = $lunaQuery
            ->selectRaw('cf_key_label, COUNT(*) as cnt, SUM(COALESCE(prompt_tokens, 0)) as sum_in, SUM(COALESCE(completion_tokens, 0)) as sum_out, SUM(COALESCE(total_tokens, 0)) as sum_tokens')
            ->groupBy('cf_key_label')
            ->get();

        $cache = $this->keys->store();
        $cumulativeTtl = $now->addDays(30);

        foreach ($lunaRows as $lRow) {
            $label = (string) $lRow->cf_key_label;
            if (! isset($keysByName[$label])) {
                continue;
            }
            $fp = $keysByName[$label]->fingerprint();
            $cnt = (int) $lRow->cnt;
            $tok = (int) $lRow->sum_tokens;
            $microUsd = $this->computeLunaCostMicroUsd([
                'prompt_tokens' => (int) $lRow->sum_in,
                'completion_tokens' => (int) $lRow->sum_out,
                'total_tokens' => $tok,
            ]);

            $usedKey = $this->keys->lunaTotalUsed($fp);
            if ($cnt > (int) $cache->get($usedKey, 0)) {
                $cache->put($usedKey, $cnt, $cumulativeTtl);
            }
            $tokKey = $this->keys->lunaTotalTokens($fp);
            if ($tok > (int) $cache->get($tokKey, 0)) {
                $cache->put($tokKey, $tok, $cumulativeTtl);
            }
            $costKey = $this->keys->lunaTotalMicroUsd($fp);
            if ($microUsd > (int) $cache->get($costKey, 0)) {
                $cache->put($costKey, $microUsd, $cumulativeTtl);
            }
        }
    }

    /**
     * @param  array<string, PoolKey>  $keysByName
     * @param  list<string>  $keyNames
     * @param  array<string, int>  $maxOkIdByKey
     * @param  array<string, int>  $maxOkIdByKeyBucket
     */
    private function hydrateRecentExhaustionMarkers(
        array $keysByName,
        array $keyNames,
        CarbonImmutable $utcStartLocal,
        array $maxOkIdByKey,
        array $maxOkIdByKeyBucket,
        CarbonImmutable $now,
        CarbonImmutable $nextUtcReset,
    ): void {
        $exhaustedLogs = CfRequestLog::query()
            ->where('created_at', '>=', $utcStartLocal)
            ->whereIn('cf_key_label', $keyNames)
            ->where('status_code', 429)
            ->whereNotNull('error_message')
            ->get(['id', 'cf_key_label', 'model', 'error_message', 'created_at']);

        $cache = $this->keys->store();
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
                $cache->put($this->keys->exhausted($fp, ''), 1, $nextUtcReset);
            } elseif ($poolKey->isLuna()
                && $logId > ($maxOkIdByKey[$label] ?? 0)
                && (str_contains($err, 'insufficient_quota') || str_contains($err, 'billing_hard_limit'))) {
                $cache->put($this->keys->exhausted($fp, ''), 1, $nextUtcReset);
            } elseif ($poolKey->isGroq()
                && $log->created_at !== null
                && $log->created_at->gte($recentGroqCutoff)
                && (str_contains($err, 'tokens per day') || str_contains($err, 'requests per day'))) {
                $bucket = $this->keys->normalizeGroqModelBucket((string) $log->model);
                if ($logId > ($maxOkIdByKeyBucket[$label.'|'.$bucket] ?? 0)) {
                    $cache->put($this->keys->cooldown($fp, $bucket), 1, $now->addMinutes(10));
                }
            }
        }
    }

    private function applyProactiveTpmCooldown(Response $response, string $fp, string $bucket, CarbonImmutable $now): void
    {
        $remTokens = $response->header('x-ratelimit-remaining-tokens');
        $resetTokens = (string) ($response->header('x-ratelimit-reset-tokens') ?: '');
        if ($remTokens !== null && $remTokens !== '' && (int) $remTokens < 2400) {
            $cooldownSec = max(2, min($this->parseDurationSeconds($resetTokens), 45));
            $this->keys->store()->put($this->keys->cooldown($fp, $bucket), 1, $now->addSeconds($cooldownSec));
        }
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
}
