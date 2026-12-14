<section class="card">
    <div class="card-head">
        <div>
            <h2>AI Pool Keys (Cloudflare &amp; Groq)</h2>
            <p class="card-sub">
                <code class="inline-code">cfut_</code> = Cloudflare (10k Neurons/ngày) · <code class="inline-code">gsk_</code> = Groq (1k req &amp; 200k tok/ngày, 8k TPM)
            </p>
        </div>
        <div class="actions">
            <form method="POST" action="{{ route('admin.pool.strategy') }}" style="margin:0;display:flex;gap:6px;align-items:center;">
                @csrf
                <select name="strategy" class="input-well" style="width:auto;padding:5px 10px;font-size:12px;" onchange="this.form.submit()" aria-label="Chiến lược chia tải pool">
                    <option value="smart_balance" @selected($poolStrategy === 'smart_balance')>Smart Balance (Đa hãng chuẩn)</option>
                    <option value="groq_first" @selected($poolStrategy === 'groq_first')>Groq First (Nhanh nhất trước)</option>
                    <option value="cloudflare_first" @selected($poolStrategy === 'cloudflare_first')>Cloudflare First (Dự phòng Groq)</option>
                    <option value="round_robin" @selected($poolStrategy === 'round_robin')>Round-Robin (Xoay tuần tự)</option>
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
            <h3>Chưa có key trong .env</h3>
            <p>Mở file <code class="inline-code">.env</code> và thêm dòng <code class="inline-code">KEY1=ACCOUNT_ID|API_TOKEN</code> hoặc <code class="inline-code">GROQ1=gsk_...</code>.</p>
        </div>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Key</th>
                        <th>Trạng thái</th>
                        <th>Đã dùng (UTC)</th>
                        <th class="th-num">OK / Fail</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($poolKeys as $k)
                        <tr>
                            <td>
                                <div class="cell-title">
                                    <span>{{ $k['name'] }}</span>
                                    <span class="pill {{ $k['provider'] === 'groq' ? 'pill-groq' : 'pill-cf' }}">{{ $k['provider_label'] }}</span>
                                </div>
                                <div class="cell-meta mono">
                                    @if ($k['provider'] === 'groq')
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
                            <td style="min-width:170px">
                                <div style="display:flex;justify-content:space-between;gap:8px;font-size:12px" class="num">
                                    @if ($k['unit'] === 'requests')
                                        <span><strong>{{ number_format($k['used']) }}</strong> / {{ number_format($k['limit']) }} req</span>
                                    @else
                                        <span><strong>{{ number_format($k['used'], 1) }}</strong> / {{ number_format($k['limit']) }} n</span>
                                    @endif
                                    <span style="font-weight:700">{{ $k['usage_percent'] }}%</span>
                                </div>
                                <div class="prog-track">
                                    <div
                                        class="prog-fill {{ $k['usage_percent'] >= 100 ? 'is-full' : ($k['usage_percent'] >= 75 ? 'is-warn' : '') }}"
                                        style="width: {{ max(0, min(100, $k['usage_percent'])) }}%"
                                    ></div>
                                </div>
                                <div class="cell-meta num">
                                    @if ($k['provider'] === 'groq')
                                        {{ number_format($k['tokens_used']) }} / {{ number_format($k['tokens_limit']) }} tok ·
                                    @endif
                                    @if ($k['usage_state'] === 'full')
                                        Đã dùng hết 100%
                                    @elseif ($k['usage_state'] === 'partial')
                                        Đã dùng 1 phần
                                    @else
                                        Chưa dùng hôm nay
                                    @endif
                                </div>
                            </td>
                            <td class="td-num">
                                <strong>{{ number_format($k['success_count']) }}</strong>
                                <span style="color:var(--grey-500)">/ {{ number_format($k['failure_count']) }}</span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
