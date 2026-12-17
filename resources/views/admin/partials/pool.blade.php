<section class="card">
    <div class="card-head">
        <div>
            <h2>Danh sách Pool Keys (Cloudflare, Groq &amp; Luna)</h2>
            <p class="card-sub">
                @if (($poolUsage['luna_keys'] ?? 0) > 0)
                    @php
                        $pLunaUsd = (float) ($poolUsage['luna_cost_usd'] ?? 0.0);
                        $pLunaUsdStr = $pLunaUsd < 0.01 ? number_format($pLunaUsd, 4) : number_format($pLunaUsd, 2);
                        $pBudgetUsdStr = rtrim(rtrim(number_format((float) ($poolUsage['luna_budget_usd'] ?? 5.0), 2, '.', ''), '0'), '.');
                    @endphp
                    Luna (Trả phí): <strong class="num">~{{ number_format((int) ($poolUsage['luna_cost_vnd'] ?? 0), 0, ',', '.') }}đ</strong> (${{ $pLunaUsdStr }}) / {{ number_format((int) ($poolUsage['luna_budget_vnd'] ?? 127500), 0, ',', '.') }}đ (${{ $pBudgetUsdStr }}) · <strong class="num">{{ $poolUsage['luna_percent'] }}%</strong>
                @endif
                @if ($poolUsage['cloudflare_keys'] > 0)
                    @if (($poolUsage['luna_keys'] ?? 0) > 0) · @endif
                    CF Free (<strong class="num">{{ $poolUsage['cloudflare_percent'] }}%</strong>): <strong class="num">{{ number_format($poolUsage['neurons_used'], 1) }}</strong> / {{ number_format($poolUsage['neurons_limit']) }} neu
                @endif
                @if ($poolUsage['groq_keys'] > 0)
                    @if ($poolUsage['cloudflare_keys'] > 0 || ($poolUsage['luna_keys'] ?? 0) > 0) · @endif
                    Groq Free (<strong class="num">{{ $poolUsage['groq_percent'] }}%</strong>): <strong class="num">{{ number_format($poolUsage['groq_used']) }}</strong> req · <strong class="num">{{ number_format($poolUsage['groq_tokens_used']) }}</strong> tok
                @endif
            </p>
        </div>

        <div class="actions">
            @if ($poolKeys->isNotEmpty())
                <div class="seg-group" role="group" aria-label="Lọc nhà cung cấp">
                    <button type="button" class="seg-btn" data-pool-filter="all" aria-pressed="true" onclick="filterPoolProvider('all')">Tất cả</button>
                    <button type="button" class="seg-btn" data-pool-filter="cloudflare" aria-pressed="false" onclick="filterPoolProvider('cloudflare')">CF ({{ $poolUsage['cloudflare_keys'] }})</button>
                    <button type="button" class="seg-btn" data-pool-filter="groq" aria-pressed="false" onclick="filterPoolProvider('groq')">Groq ({{ $poolUsage['groq_keys'] }})</button>
                    <button type="button" class="seg-btn" data-pool-filter="luna" aria-pressed="false" onclick="filterPoolProvider('luna')">Luna ({{ $poolUsage['luna_keys'] ?? 0 }})</button>
                </div>
            @endif

            <form method="POST" action="{{ route('admin.pool.strategy') }}" style="margin:0;">
                @csrf
                <select name="strategy" class="input-well" style="width:auto;padding:6px 10px;font-size:12px;" onchange="this.form.submit()" aria-label="Chiến lược chia tải pool">
                    <option value="prod" @selected($poolStrategy === 'prod')>Prod (Luna + CF Reranker + bge-m3)</option>
                    <option value="smart_balance" @selected($poolStrategy === 'smart_balance')>Smart Balance (Groq + CF LLM + Reranker + bge-m3)</option>
                    <option value="groq_first" @selected($poolStrategy === 'groq_first')>Groq First (Groq LLM + CF Reranker + bge-m3)</option>
                    <option value="cloudflare_first" @selected($poolStrategy === 'cloudflare_first')>Cloudflare First (CF LLM + Reranker + bge-m3)</option>
                    <option value="round_robin" @selected($poolStrategy === 'round_robin')>Round-Robin (Groq/CF LLM + Reranker + bge-m3)</option>
                </select>
            </form>

            <form method="POST" action="{{ route('admin.pool.reset') }}" style="margin:0">
                @csrf
                <button type="submit" class="btn btn-secondary btn-sm">Reset Pool</button>
            </form>
        </div>
    </div>

    @if ($poolKeys->isEmpty())
        <div class="empty">
            <div class="empty-icon" aria-hidden="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg>
            </div>
            <h3>Chưa có key trong .env</h3>
            <p>Thêm <code class="inline-code">KEY1=ACCOUNT_ID|API_TOKEN</code>, <code class="inline-code">GROQ1=gsk_...</code> hoặc <code class="inline-code">LUNA1=sk-...</code> vào file <code class="inline-code">.env</code> để kích hoạt pool.</p>
        </div>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Key &amp; Nhà cung cấp</th>
                        <th>Trạng thái</th>
                        <th style="min-width:230px">Chi phí (Trả phí) / Hạn mức (UTC)</th>
                        <th class="th-num">OK / Lỗi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($poolKeys as $k)
                        <tr data-pool-row="{{ $k['provider'] }}">
                            <td>
                                <div class="cell-title">
                                    <span>{{ $k['name'] }}</span>
                                    <span class="pill {{ $k['provider'] === 'luna' ? 'pill-luna' : ($k['provider'] === 'groq' ? 'pill-groq' : 'pill-cf') }}">{{ $k['provider_label'] }}</span>
                                </div>
                                <div class="cell-meta mono">
                                    @if (in_array($k['provider'], ['groq', 'luna'], true))
                                        {{ $k['token_masked'] }}
                                    @else
                                        {{ $k['account_id_masked'] }} · {{ $k['token_masked'] }}
                                    @endif
                                </div>
                            </td>
                            <td>
                                @if ($k['status'] === 'active')
                                    <span class="pill pill-ok">✓ Active</span>
                                @elseif ($k['status'] === 'cooldown')
                                    <span class="pill pill-warn">◷ Cooldown</span>
                                @else
                                    <span class="pill pill-err">✕ {{ ucfirst($k['status']) }}</span>
                                @endif
                                @if ($k['last_error_code'])
                                    <div class="cell-meta">Mã lỗi: {{ $k['last_error_code'] }}</div>
                                @endif
                            </td>
                            <td>
                                @if ($k['provider'] === 'luna')
                                    @php
                                        $kUsd = (float) ($k['cost_usd'] ?? 0.0);
                                        $kUsdStr = $kUsd < 0.01 ? number_format($kUsd, 4) : number_format($kUsd, 2);
                                        $kBudUsdStr = rtrim(rtrim(number_format((float) ($k['budget_usd'] ?? 5.0), 2, '.', ''), '0'), '.');
                                    @endphp
                                    <div style="display:flex;justify-content:space-between;gap:8px;font-size:12px" class="num">
                                        <span><strong>~{{ number_format((int) ($k['cost_vnd'] ?? 0), 0, ',', '.') }}đ</strong> / {{ number_format((int) ($k['budget_vnd'] ?? 127500), 0, ',', '.') }}đ (${{ $kBudUsdStr }})</span>
                                        <span style="font-weight:700;color:var(--luna-fg)">{{ $k['usage_percent'] }}%</span>
                                    </div>
                                    <div class="prog-track">
                                        <div
                                            class="prog-fill {{ $k['usage_percent'] >= 100 ? 'is-full' : ($k['usage_percent'] >= 75 ? 'is-warn' : '') }}"
                                            style="width: {{ $k['usage_percent'] > 0 ? max(1.5, min(100, $k['usage_percent'])) : 0 }}%"
                                        ></div>
                                    </div>
                                    <div class="cell-meta num">
                                        {{ number_format($k['used']) }} lượt · {{ number_format($k['tokens_used']) }} tok · ${{ $kUsdStr }} · Còn ~{{ number_format((int) ($k['remaining_vnd'] ?? 0), 0, ',', '.') }}đ
                                    </div>
                                @else
                                    <div style="display:flex;justify-content:space-between;gap:8px;font-size:12px" class="num">
                                        @if ($k['unit'] === 'requests')
                                            <span><strong>{{ number_format($k['used']) }}</strong> / {{ number_format($k['limit']) }} req</span>
                                        @else
                                            <span><strong>{{ number_format($k['used'], 1) }}</strong> / {{ number_format($k['limit']) }} n</span>
                                        @endif
                                        <span style="font-weight:700;color:var(--grey-900)">{{ $k['usage_percent'] }}%</span>
                                    </div>
                                    <div class="prog-track">
                                        <div
                                            class="prog-fill {{ $k['usage_percent'] >= 100 ? 'is-full' : ($k['usage_percent'] >= 75 ? 'is-warn' : '') }}"
                                            style="width: {{ max(0, min(100, $k['usage_percent'])) }}%"
                                        ></div>
                                    </div>
                                    @if ($k['provider'] === 'groq')
                                        <div class="cell-meta num">{{ number_format($k['tokens_used']) }} / {{ number_format($k['tokens_limit']) }} tok</div>
                                    @endif
                                @endif
                            </td>
                            <td class="td-num">
                                <strong style="color:var(--grey-900)">{{ number_format($k['success_count']) }}</strong>
                                <span style="color:var(--grey-400)">/ {{ number_format($k['failure_count']) }}</span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
