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
    $spentUsd = (float) ($poolUsage['luna_cost_usd'] ?? 0.0);
    $spentPct = (float) ($poolUsage['luna_percent'] ?? 0.0);
@endphp

<section class="card card-narrow" id="settings-section">
    <div class="card-head">
        <div>
            <h2>Ngân sách &amp; Đơn giá OpenAI Luna</h2>
            <p class="card-sub">Lưu trực tiếp trong cơ sở dữ liệu (<code class="inline-code">gateway_settings</code>) — cập nhật ngay trên toàn bộ bảng điều khiển mà không cần sửa <code class="inline-code">.env</code>.</p>
        </div>
        @if (! empty($ls['has_db_overrides']))
            <span class="pill pill-ok">Đang dùng cài đặt DB</span>
        @else
            <span class="pill pill-neutral">Đang dùng mặc định .env</span>
        @endif
    </div>

    <div class="card-body" style="display:flex;flex-direction:column;gap:20px;">
        <div class="settings-live-banner">
            <div>
                <div class="kpi-label">Trạng thái ngân sách hiện tại</div>
                <div class="num" style="font-size:20px;font-weight:700;color:var(--grey-900);margin-top:2px;">
                    Đã dùng ~{{ number_format($spentVnd, 0, ',', '.') }}đ
                    <span style="font-size:13px;font-weight:500;color:var(--grey-500);">(${{ number_format($spentUsd, 4) }} · {{ $spentPct }}%)</span>
                </div>
            </div>
            <div class="num" style="text-align:right;">
                <div class="kpi-label">Còn lại ước tính</div>
                <div style="font-size:16px;font-weight:700;color:var(--ok-fg);margin-top:2px;">
                    ~{{ number_format($remainVnd, 0, ',', '.') }}đ
                    <span style="font-size:12px;font-weight:500;color:var(--grey-500);">/ {{ number_format($currentBudgetVnd, 0, ',', '.') }}đ</span>
                </div>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.settings.luna') }}" style="display:flex;flex-direction:column;gap:18px;">
            @csrf

            <div class="form-grid">
                <div class="f-group">
                    <label for="set-luna-budget-usd">Ngân sách đã nạp (USD) *</label>
                    <input
                        id="set-luna-budget-usd"
                        type="number"
                        name="budget_usd"
                        step="0.01"
                        min="0.01"
                        max="100000"
                        value="{{ old('budget_usd', $ls['budget_usd']) }}"
                        class="input-well num"
                        oninput="syncLunaBudgetPreview()"
                        required
                    >
                    <span class="f-hint num" id="set-luna-budget-vnd-hint">≈ {{ number_format($currentBudgetVnd, 0, ',', '.') }}đ theo tỷ giá bên cạnh</span>
                </div>

                <div class="f-group">
                    <label for="set-luna-usd-vnd">Tỷ giá quy đổi (VNĐ / 1 USD) *</label>
                    <input
                        id="set-luna-usd-vnd"
                        type="number"
                        name="usd_to_vnd"
                        step="100"
                        min="1000"
                        max="100000"
                        value="{{ old('usd_to_vnd', $ls['usd_to_vnd']) }}"
                        class="input-well num"
                        oninput="syncLunaBudgetPreview()"
                        required
                    >
                    <span class="f-hint">Dùng quy đổi chi phí sang VNĐ trên thanh bên và thẻ KPI.</span>
                </div>

                <div class="f-group full">
                    <label for="set-luna-budget-since">Tính chi phí từ ngày (giờ VN GMT+7 · để trống = tính từ đầu)</label>
                    <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;">
                        <input
                            id="set-luna-budget-since"
                            type="date"
                            name="budget_since"
                            value="{{ old('budget_since', $ls['budget_since']) }}"
                            class="input-well num"
                            style="width:180px;"
                        >
                        <button
                            type="button"
                            class="btn btn-secondary btn-sm"
                            onclick="document.getElementById('set-luna-budget-since').value='{{ $todayVn }}';"
                        >Đặt mốc hôm nay ({{ \Carbon\CarbonImmutable::now('Asia/Ho_Chi_Minh')->format('d/m/Y') }})</button>
                        <button
                            type="button"
                            class="btn btn-ghost btn-sm"
                            onclick="document.getElementById('set-luna-budget-since').value='';"
                        >Xóa mốc (tính tất cả)</button>
                    </div>
                    <span class="f-hint">Hữu ích khi bạn vừa nạp thêm đợt tiền mới và muốn đặt lại mốc đếm chi phí từ hôm nay.</span>
                </div>
            </div>

            <details class="f-advanced" open>
                <summary>Đơn giá token OpenAI Luna (USD / 1.000.000 token)</summary>
                <div class="f-advanced-grid" style="grid-template-columns:repeat(3,minmax(0,1fr));">
                    <div class="f-group">
                        <label for="set-luna-in">Input / 1M tok ($)</label>
                        <input
                            id="set-luna-in"
                            type="number"
                            name="price_input_per_1m"
                            step="0.0001"
                            min="0"
                            max="1000"
                            value="{{ old('price_input_per_1m', $ls['price_input_per_1m']) }}"
                            class="input-well num"
                            required
                        >
                    </div>
                    <div class="f-group">
                        <label for="set-luna-cached">Cached Input / 1M ($)</label>
                        <input
                            id="set-luna-cached"
                            type="number"
                            name="price_cached_input_per_1m"
                            step="0.0001"
                            min="0"
                            max="1000"
                            value="{{ old('price_cached_input_per_1m', $ls['price_cached_input_per_1m']) }}"
                            class="input-well num"
                            required
                        >
                    </div>
                    <div class="f-group">
                        <label for="set-luna-out">Output / 1M tok ($)</label>
                        <input
                            id="set-luna-out"
                            type="number"
                            name="price_output_per_1m"
                            step="0.0001"
                            min="0"
                            max="1000"
                            value="{{ old('price_output_per_1m', $ls['price_output_per_1m']) }}"
                            class="input-well num"
                            required
                        >
                    </div>
                </div>
            </details>

            <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;padding-top:6px;border-top:1px solid var(--grey-100);">
                <button type="submit" name="reset_defaults" value="1" class="btn btn-ghost btn-sm" onclick="return confirm('Khôi phục cài đặt Luna về giá trị mặc định trong .env?');">
                    Khôi phục mặc định .env
                </button>
                <button type="submit" class="btn btn-primary btn-md">
                    Lưu cài đặt
                </button>
            </div>
        </form>
    </div>
</section>
