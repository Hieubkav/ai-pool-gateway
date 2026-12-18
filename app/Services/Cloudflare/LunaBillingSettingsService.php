<?php

declare(strict_types=1);

namespace App\Services\Cloudflare;

use App\Models\GatewaySetting;
use Illuminate\Support\Collection;

/**
 * Single Source of Truth for OpenAI Luna prepaid budget, USD->VND rate, and token pricing.
 * Reads overrides from `gateway_settings` DB table and falls back cleanly to `config('cloudflare.*')`.
 */
class LunaBillingSettingsService
{
    public const KEY_BUDGET_USD = 'luna_budget_usd';
    public const KEY_USD_TO_VND = 'luna_usd_to_vnd';
    public const KEY_BUDGET_SINCE = 'luna_budget_since';
    public const KEY_PRICE_INPUT = 'luna_price_input_per_1m';
    public const KEY_PRICE_CACHED = 'luna_price_cached_input_per_1m';
    public const KEY_PRICE_OUTPUT = 'luna_price_output_per_1m';

    /** @var ?array<string, mixed> */
    private ?array $memo = null;

    /**
     * @return array{
     *   budget_usd: float,
     *   usd_to_vnd: int,
     *   budget_since: string,
     *   price_input_per_1m: float,
     *   price_cached_input_per_1m: float,
     *   price_output_per_1m: float,
     *   has_db_overrides: bool
     * }
     */
    public function get(): array
    {
        if ($this->memo !== null) {
            return $this->memo;
        }

        $dbBudget = GatewaySetting::getValue(self::KEY_BUDGET_USD);
        $dbRate = GatewaySetting::getValue(self::KEY_USD_TO_VND);
        $dbSince = GatewaySetting::getValue(self::KEY_BUDGET_SINCE);
        $dbIn = GatewaySetting::getValue(self::KEY_PRICE_INPUT);
        $dbCached = GatewaySetting::getValue(self::KEY_PRICE_CACHED);
        $dbOut = GatewaySetting::getValue(self::KEY_PRICE_OUTPUT);

        $budgetUsd = ($dbBudget !== null && is_numeric($dbBudget))
            ? max((float) $dbBudget, 0.01)
            : max((float) config('cloudflare.luna_budget_usd', 5.0), 0.01);

        $usdToVnd = ($dbRate !== null && is_numeric($dbRate))
            ? max((int) $dbRate, 1)
            : max((int) config('cloudflare.luna_usd_to_vnd', 25500), 1);

        $budgetSince = $dbSince !== null
            ? trim((string) $dbSince)
            : trim((string) config('cloudflare.luna_budget_since', ''));

        $inRate = ($dbIn !== null && is_numeric($dbIn))
            ? max((float) $dbIn, 0.0)
            : max((float) config('cloudflare.luna_price_input_per_1m', 0.10), 0.0);

        $cachedRate = ($dbCached !== null && is_numeric($dbCached))
            ? max((float) $dbCached, 0.0)
            : max((float) config('cloudflare.luna_price_cached_input_per_1m', 0.01), 0.0);

        $outRate = ($dbOut !== null && is_numeric($dbOut))
            ? max((float) $dbOut, 0.0)
            : max((float) config('cloudflare.luna_price_output_per_1m', 0.50), 0.0);

        $this->memo = [
            'budget_usd' => round($budgetUsd, 2),
            'usd_to_vnd' => $usdToVnd,
            'budget_since' => $budgetSince,
            'price_input_per_1m' => round($inRate, 4),
            'price_cached_input_per_1m' => round($cachedRate, 4),
            'price_output_per_1m' => round($outRate, 4),
            'has_db_overrides' => $dbBudget !== null || $dbRate !== null || $dbSince !== null || $dbIn !== null || $dbCached !== null || $dbOut !== null,
        ];

        return $this->memo;
    }

    /**
     * Persist updated Luna billing settings in DB and invalidate cached cumulative totals so UI updates immediately.
     *
     * @param  array<string, mixed>  $data
     * @param  Collection<int, PoolKey>  $allKeys
     */
    public function save(array $data, Collection $allKeys, PoolCacheKeys $cacheKeys): void
    {
        if (isset($data['budget_usd']) && is_numeric($data['budget_usd'])) {
            GatewaySetting::setValue(self::KEY_BUDGET_USD, (string) round(max((float) $data['budget_usd'], 0.01), 2));
        }
        if (isset($data['usd_to_vnd']) && is_numeric($data['usd_to_vnd'])) {
            GatewaySetting::setValue(self::KEY_USD_TO_VND, (string) max((int) $data['usd_to_vnd'], 1));
        }
        if (array_key_exists('budget_since', $data)) {
            $since = trim((string) ($data['budget_since'] ?? ''));
            GatewaySetting::setValue(self::KEY_BUDGET_SINCE, $since);
        }
        if (isset($data['price_input_per_1m']) && is_numeric($data['price_input_per_1m'])) {
            GatewaySetting::setValue(self::KEY_PRICE_INPUT, (string) round(max((float) $data['price_input_per_1m'], 0.0), 4));
        }
        if (isset($data['price_cached_input_per_1m']) && is_numeric($data['price_cached_input_per_1m'])) {
            GatewaySetting::setValue(self::KEY_PRICE_CACHED, (string) round(max((float) $data['price_cached_input_per_1m'], 0.0), 4));
        }
        if (isset($data['price_output_per_1m']) && is_numeric($data['price_output_per_1m'])) {
            GatewaySetting::setValue(self::KEY_PRICE_OUTPUT, (string) round(max((float) $data['price_output_per_1m'], 0.0), 4));
        }

        $this->flushCache($allKeys, $cacheKeys);
    }

    /**
     * @param  Collection<int, PoolKey>  $allKeys
     */
    public function resetToEnvDefaults(Collection $allKeys, PoolCacheKeys $cacheKeys): void
    {
        foreach ([
            self::KEY_BUDGET_USD,
            self::KEY_USD_TO_VND,
            self::KEY_BUDGET_SINCE,
            self::KEY_PRICE_INPUT,
            self::KEY_PRICE_CACHED,
            self::KEY_PRICE_OUTPUT,
        ] as $k) {
            GatewaySetting::forgetValue($k);
        }

        $this->flushCache($allKeys, $cacheKeys);
    }

    public function clearMemo(): void
    {
        $this->memo = null;
    }

    /**
     * @param  Collection<int, PoolKey>  $allKeys
     */
    private function flushCache(Collection $allKeys, PoolCacheKeys $cacheKeys): void
    {
        $this->memo = null;
        $store = $cacheKeys->store();
        foreach ($allKeys as $key) {
            if (! $key->isLuna()) {
                continue;
            }
            $fp = $key->fingerprint();
            $store->forget($cacheKeys->lunaTotalUsed($fp));
            $store->forget($cacheKeys->lunaTotalTokens($fp));
            $store->forget($cacheKeys->lunaTotalMicroUsd($fp));
        }
    }
}
