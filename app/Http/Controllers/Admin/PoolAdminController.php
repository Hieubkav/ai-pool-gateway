<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Cloudflare\CfKeyPoolService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PoolAdminController extends Controller
{
    public function reset(CfKeyPoolService $pool): RedirectResponse
    {
        $count = $pool->resetAll();

        return redirect()
            ->route('admin.dashboard')
            ->with('active_tab', 'pool')
            ->with('success', "Đã reset trạng thái cooldown/exhausted cho {$count} key trong pool.");
    }

    public function updateStrategy(Request $request, CfKeyPoolService $pool): RedirectResponse
    {
        $validated = $request->validate([
            'strategy' => ['required', 'string', Rule::in(CfKeyPoolService::STRATEGIES)],
        ]);

        $pool->setStrategy($validated['strategy']);

        return redirect()
            ->route('admin.dashboard')
            ->with('active_tab', 'pool')
            ->with('success', "Đã chuyển chiến lược chia tải pool sang [{$validated['strategy']}].");
    }
}
