<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Cloudflare\CfKeyPoolService;
use App\Services\Cloudflare\LunaBillingSettingsService;
use App\Services\Cloudflare\PoolCacheKeys;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SettingsAdminController extends Controller
{
    public function updateLunaBilling(
        Request $request,
        LunaBillingSettingsService $billing,
        CfKeyPoolService $pool,
        PoolCacheKeys $cacheKeys,
    ): RedirectResponse {
        if ($request->boolean('reset_defaults')) {
            $billing->resetToEnvDefaults($pool->allKeys(), $cacheKeys);

            return redirect()
                ->route('admin.dashboard', ['tab' => 'settings'])
                ->with('success', 'Đã khôi phục cài đặt ngân sách & đơn giá Luna về giá trị mặc định trong .env.');
        }

        $validated = $request->validate([
            'budget_usd' => ['required', 'numeric', 'min:0.01', 'max:100000'],
            'usd_to_vnd' => ['required', 'integer', 'min:1000', 'max:100000'],
            'budget_since' => ['nullable', 'date_format:Y-m-d'],
            'price_input_per_1m' => ['required', 'numeric', 'min:0', 'max:1000'],
            'price_cached_input_per_1m' => ['required', 'numeric', 'min:0', 'max:1000'],
            'price_output_per_1m' => ['required', 'numeric', 'min:0', 'max:1000'],
        ]);

        $billing->save($validated, $pool->allKeys(), $cacheKeys);

        $budgetUsd = number_format((float) $validated['budget_usd'], 2);
        $budgetVnd = number_format((int) round((float) $validated['budget_usd'] * (int) $validated['usd_to_vnd']), 0, ',', '.');

        return redirect()
            ->route('admin.dashboard', ['tab' => 'settings'])
            ->with('success', "Đã lưu cài đặt ngân sách Luna (\${$budgetUsd} ≈ {$budgetVnd}đ) vào cơ sở dữ liệu.");
    }
}
