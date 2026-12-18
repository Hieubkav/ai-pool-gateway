@php
    $ls = $lunaSettings ?? [
        'budget_usd' => 5.0,
        'usd_to_vnd' => 25500,
        'budget_since' => '',
        'price_input_per_1m' => 0.10,
        'price_cached_input_per_1m' => 0.01,
        'price_output_per_1m' => 0.50,
        'has_db_overrides' => false,
    ];
    $todayVn = \Carbon\CarbonImmutable::now('Asia/Ho_Chi_Minh')->format('Y-m-d');
    $currentBudgetVnd = (int) round(((float) $ls['budget_usd']) * ((int) $ls['usd_to_vnd']));
    $spentVnd = (int) ($poolUsage['luna_cost_vnd'] ?? 0);
    $remainVnd = (int) ($poolUsage['luna_remaining_vnd'] ?? max(0, $currentBudgetVnd - $spentVnd));
    $spentPct = (float) ($poolUsage['luna_percent'] ?? 0.0);
@endphp

<section class="card settings-card" id="settings-section">
    <div class="card-head" style="padding:13px 18px;">
        <h2>Ngân sách &amp; Đơn giá OpenAI Luna</h2>
        <span class="pill {{ ! empty($ls['has_db_overrides']) ? 'pill-ok' : 'pill-neutral' }}">
            {{ ! empty($ls['has_db_overrides']) ? 'Đã tùy chỉnh' : 'Mặc định' }}
        </span>
    </div>

    <div class="card-body" style="padding:16px 18px;display:flex;flex-direction:column;gap:14px;">
        <div class="settings-stat-strip num">
            <span>Đã dùng <strong>~{{ number_format($spentVnd, 0, ',', '.') }}đ</strong> <span class="settings-muted">({{ $spentPct }}%)</span></span>
            <span>Còn <strong style="color:var(--ok-fg);">~{{ number_format($remainVnd, 0, ',', '.') }}đ</strong></span>
        </div>

        <form method="POST" action="{{ route('admin.settings.luna') }}" style="display:flex;flex-direction:column;gap:14px;">
            @csrf

            <div class="settings-grid-3">
                <div class="f-group">
                    <div class="settings-label-row">
                        <label for="set-luna-budget-usd">Ngân sách ($)</label>
                        <span class="settings-muted num" id="set-luna-budget-vnd-hint">≈ {{ number_format($currentBudgetVnd, 0, ',', '.') }}đ</span>
                    </div>
                    <input
                        id="set-luna-budget-usd"
                        type="number"
                        name="budget_usd"
                        step="0.01"
                        min="0.01"
                        max="100000"
                        value="{{ old('budget_usd', $ls['budget_usd']) }}"
                        class="input-well settings-input num"
                        oninput="syncLunaBudgetPreview()"
                        required
                    >
                </div>

                <div class="f-group">
                    <div class="settings-label-row">
                        <label for="set-luna-usd-vnd">Tỷ giá (VNĐ)</label>
                    </div>
                    <input
                        id="set-luna-usd-vnd"
                        type="number"
                        name="usd_to_vnd"
                        step="100"
                        min="1000"
                        max="100000"
                        value="{{ old('usd_to_vnd', $ls['usd_to_vnd']) }}"
                        class="input-well settings-input num"
                        oninput="syncLunaBudgetPreview()"
                        required
                    >
                </div>

                <div class="f-group">
                    <div class="settings-label-row">
                        <label for="set-luna-budget-since">Tính từ ngày</label>
                        <span style="display:inline-flex;gap:6px;">
                            <button
                                type="button"
                                class="settings-mini-act"
                                onclick="document.getElementById('set-luna-budget-since').value='{{ $todayVn }}';"
                            >Hôm nay</button>
                            <button
                                type="button"
                                class="settings-mini-act is-muted"
                                onclick="document.getElementById('set-luna-budget-since').value='';"
                            >Xóa</button>
                        </span>
                    </div>
                    <input
                        id="set-luna-budget-since"
                        type="date"
                        name="budget_since"
                        value="{{ old('budget_since', $ls['budget_since']) }}"
                        class="input-well settings-input num"
                    >
                </div>
            </div>

            <div class="settings-price-block">
                <div class="settings-section-lbl">Đơn giá ($ / 1M token)</div>
                <div class="settings-grid-3">
                    <div class="f-group">
                        <label for="set-luna-in">Input</label>
                        <input
                            id="set-luna-in"
                            type="number"
                            name="price_input_per_1m"
                            step="0.0001"
                            min="0"
                            max="1000"
                            value="{{ old('price_input_per_1m', $ls['price_input_per_1m']) }}"
                            class="input-well settings-input num"
                            required
                        >
                    </div>
                    <div class="f-group">
                        <label for="set-luna-cached">Cached</label>
                        <input
                            id="set-luna-cached"
                            type="number"
                            name="price_cached_input_per_1m"
                            step="0.0001"
                            min="0"
                            max="1000"
                            value="{{ old('price_cached_input_per_1m', $ls['price_cached_input_per_1m']) }}"
                            class="input-well settings-input num"
                            required
                        >
                    </div>
                    <div class="f-group">
                        <label for="set-luna-out">Output</label>
                        <input
                            id="set-luna-out"
                            type="number"
                            name="price_output_per_1m"
                            step="0.0001"
                            min="0"
                            max="1000"
                            value="{{ old('price_output_per_1m', $ls['price_output_per_1m']) }}"
                            class="input-well settings-input num"
                            required
                        >
                    </div>
                </div>
            </div>

            <div class="settings-foot">
                <button type="submit" name="reset_defaults" value="1" class="btn btn-ghost btn-sm" onclick="return confirm('Khôi phục cài đặt mặc định?');">
                    Đặt lại mặc định
                </button>
                <button type="submit" class="btn btn-primary btn-sm" style="padding:7px 16px;">
                    Lưu
                </button>
            </div>
        </form>
    </div>
</section>
