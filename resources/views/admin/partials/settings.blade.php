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
    $currentBudgetVnd = (int) round(((float) $ls['budget_usd']) * ((int) $ls['usd_to_vnd']));
    $spentVnd = (int) ($poolUsage['luna_cost_vnd'] ?? 0);
    $remainVnd = (int) ($poolUsage['luna_remaining_vnd'] ?? max(0, $currentBudgetVnd - $spentVnd));
    $spentPct = (float) ($poolUsage['luna_percent'] ?? 0.0);

    $tw = $toneWarmthSettings ?? ['enabled' => true, 'mode' => 'balanced', 'has_db_overrides' => false];
    $twEnabled = ! empty($tw['enabled']);
    $twMode = (string) ($tw['mode'] ?? 'balanced');
    $twRules = $toneWarmthRules ?? [];
    $twSamples = $toneWarmthSamples ?? [];
    $simList = $simulatorProfiles ?? collect();
    $defaultSample = $twSamples[0] ?? null;
@endphp

<div class="settings-stack" id="settings-section">
    {{-- Card 1: Hiệu đính sự "Ngoan" (F6 + F7b) — Toggle + Ví dụ 0đ + So sánh A/B token thật --}}
    <section class="card warmth-card" id="settings-warmth-section">
        <div class="card-head warmth-head">
            <div class="warmth-head-title">
                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                    <h2>Hiệu đính sự &ldquo;Ngoan&rdquo; (F6 + F7b)</h2>
                    <span class="pill {{ $twEnabled ? 'pill-ok' : 'pill-neutral' }}" id="tw-status-pill">
                        {{ $twEnabled ? 'Đang bật' : 'Đang tắt' }}
                    </span>
                    <span class="settings-muted" id="tw-save-hint" aria-live="polite"></span>
                </div>
                <p class="card-sub">Mềm hóa lời từ chối, khử văn robot/hợp đồng và lọc nịnh lố kiểu GPT — 0ms ở F7b, giữ nguyên Prompt Cache.</p>
            </div>

            <div class="warmth-head-controls">
                <div class="seg warmth-mode-seg" role="group" aria-label="Mức độ mềm mại">
                    <button
                        type="button"
                        data-tw-mode="balanced"
                        aria-pressed="{{ $twMode === 'balanced' ? 'true' : 'false' }}"
                        onclick="setToneWarmthMode('balanced')"
                    >Cân bằng</button>
                    <button
                        type="button"
                        data-tw-mode="gentle"
                        aria-pressed="{{ $twMode === 'gentle' ? 'true' : 'false' }}"
                        onclick="setToneWarmthMode('gentle')"
                    >Ấm áp CSKH</button>
                </div>

                <label class="tw-switch-wrap" for="tw-enabled-switch" title="Bật hoặc tắt hiệu đính sự Ngoan trong F6 + F7b">
                    <input
                        id="tw-enabled-switch"
                        type="checkbox"
                        class="tw-switch-input"
                        role="switch"
                        aria-checked="{{ $twEnabled ? 'true' : 'false' }}"
                        {{ $twEnabled ? 'checked' : '' }}
                        onchange="toggleToneWarmth(this.checked)"
                    >
                    <span class="tw-switch-track" aria-hidden="true"><span class="tw-switch-thumb"></span></span>
                    <span class="tw-switch-label" id="tw-switch-text">{{ $twEnabled ? 'Bật F7' : 'Tắt F7' }}</span>
                </label>
            </div>
        </div>

        <div class="card-body warmth-body">
            <div class="warmth-subtabs" role="tablist" aria-label="Chế độ xem hiệu đính sự Ngoan">
                <button
                    type="button"
                    role="tab"
                    class="warmth-subtab"
                    data-tw-tab="ab"
                    aria-selected="true"
                    onclick="switchWarmthTab('ab')"
                >So sánh thực tế (Token thật)</button>
                <button
                    type="button"
                    role="tab"
                    class="warmth-subtab"
                    data-tw-tab="examples"
                    aria-selected="false"
                    onclick="switchWarmthTab('examples')"
                >Ví dụ mẫu &amp; 5 quy tắc (0đ)</button>
            </div>

            {{-- Panel 1: Real-token A/B Comparison (OFF vs ON) --}}
            <div data-tw-panel="ab" class="warmth-panel">
                <div class="warmth-cmd-bar">
                    <div class="warmth-cmd-selects">
                        <select id="tw-ab-profile" class="input-well settings-input" aria-label="Hồ sơ kho kiến thức">
                            @forelse ($simList as $sp)
                                <option value="{{ $sp->id }}">{{ $sp->name }}</option>
                            @empty
                                <option value="">Hồ sơ mặc định</option>
                            @endforelse
                        </select>
                        <select id="tw-ab-pronoun" class="input-well settings-input" aria-label="Xưng hô kiểm thử">
                            <option value="keep">Xưng hô: Theo hồ sơ</option>
                            <option value="formal_peer">Tôi / Bạn (Trang trọng)</option>
                            <option value="warm">Em / Anh-Chị (CSKH)</option>
                            <option value="formal_corp">Chúng tôi / Quý khách</option>
                            <option value="casual">Mình / Bạn (Thân thiện)</option>
                        </select>
                    </div>
                    <div class="warmth-cmd-input-row">
                        <input
                            id="tw-ab-message"
                            type="text"
                            class="input-well settings-input"
                            placeholder="Nhập câu hỏi thực tế của khách để chạy so sánh 2 lượt Tắt vs Bật..."
                            value="chat AI thì sao"
                            maxlength="600"
                            onkeydown="if (event.key === 'Enter') { event.preventDefault(); runToneWarmthCompare(); }"
                        >
                        <button type="button" id="tw-ab-run-btn" class="btn btn-primary btn-sm" style="padding:8px 16px;white-space:nowrap;" onclick="runToneWarmthCompare()">
                            So sánh A/B (Token thật)
                        </button>
                    </div>
                </div>

                <div class="warmth-presets">
                    <span class="settings-muted">Thử nhanh:</span>
                    @foreach (['chat AI thì sao', 'dịch vụ nào được ưa chuộng', 'tư vấn giúp tôi dịch vụ đang khuyến mãi', 'giới thiệu dịch vụ AI', 'vậy dịch vụ email thì sao'] as $presetQ)
                        <button type="button" class="warmth-chip" onclick="fillWarmthPrompt(@json($presetQ))">{{ $presetQ }}</button>
                    @endforeach
                </div>

                <div id="tw-ab-error" class="warmth-alert-err" hidden role="alert"></div>

                <div id="tw-ab-empty" class="warmth-empty">
                    Bấm <strong>So sánh A/B (Token thật)</strong> để gọi luồng AI thật 2 lượt độc lập (bỏ qua FAQ Cache): <strong>Bên trái TẮT</strong> hiệu đính vs <strong>Bên phải BẬT</strong> hiệu đính — kèm đúng số token, Cached token, chi phí VNĐ và nhãn hậu kiểm F7b.
                </div>

                <div id="tw-ab-loading" class="warmth-ab-grid" hidden aria-busy="true">
                    <div class="warmth-ab-col is-off">
                        <div class="warmth-ab-col-head"><span class="pill pill-neutral">TẮT · Bản gốc</span><span class="settings-muted">Đang gọi AI lượt 1...</span></div>
                        <div class="warmth-skeleton-line"></div>
                        <div class="warmth-skeleton-line" style="width:76%;"></div>
                    </div>
                    <div class="warmth-ab-col is-on">
                        <div class="warmth-ab-col-head"><span class="pill pill-ok">BẬT · Hiệu đính &ldquo;Ngoan&rdquo;</span><span class="settings-muted">Đang gọi AI lượt 2...</span></div>
                        <div class="warmth-skeleton-line"></div>
                        <div class="warmth-skeleton-line" style="width:82%;"></div>
                    </div>
                </div>

                <div id="tw-ab-result" hidden>
                    <div class="warmth-ab-grid">
                        <article class="warmth-ab-col is-off">
                            <div class="warmth-ab-col-head">
                                <span class="pill pill-neutral">TẮT · Bản gốc</span>
                                <span class="settings-muted num" id="tw-off-meta">—</span>
                            </div>
                            <div class="warmth-ab-reply" id="tw-off-reply"></div>
                            <div class="warmth-ab-metrics num" id="tw-off-metrics"></div>
                        </article>

                        <article class="warmth-ab-col is-on">
                            <div class="warmth-ab-col-head">
                                <span class="pill pill-ok">BẬT · Có sự &ldquo;Ngoan&rdquo; (F6 + F7b)</span>
                                <span class="settings-muted num" id="tw-on-meta">—</span>
                            </div>
                            <div class="warmth-ab-reply" id="tw-on-reply"></div>
                            <div class="warmth-diff-chips" id="tw-on-changes"></div>
                            <div class="warmth-ab-metrics num" id="tw-on-metrics"></div>
                        </article>
                    </div>
                    <div class="warmth-ab-foot num" id="tw-ab-summary"></div>
                </div>
            </div>

            {{-- Panel 2: Zero-token Examples & 5 SSOT Rules --}}
            <div data-tw-panel="examples" class="warmth-panel" hidden>
                @if ($twSamples !== [])
                    <div class="warmth-sample-tabs" role="tablist" aria-label="Tình huống ví dụ">
                        @foreach ($twSamples as $idx => $sample)
                            <button
                                type="button"
                                role="tab"
                                class="warmth-chip {{ $idx === 0 ? 'is-active' : '' }}"
                                data-tw-sample-idx="{{ $idx }}"
                                onclick="selectWarmthSample({{ $idx }})"
                            >{{ $sample['label'] }}</button>
                        @endforeach
                    </div>

                    <div class="warmth-sample-stage" id="tw-sample-stage">
                        <div class="warmth-sample-user">
                            <span class="settings-muted">Khách hỏi:</span>
                            <strong id="tw-sample-user-text">{{ $defaultSample['user'] ?? '' }}</strong>
                        </div>
                        <div class="warmth-ab-grid">
                            <div class="warmth-ab-col is-off">
                                <div class="warmth-ab-col-head"><span class="pill pill-neutral">TẮT · Khô khan</span></div>
                                <div class="warmth-ab-reply" id="tw-sample-cold">{{ $defaultSample['cold'] ?? '' }}</div>
                            </div>
                            <div class="warmth-ab-col is-on">
                                <div class="warmth-ab-col-head"><span class="pill pill-ok">BẬT · Ngoan có duyên</span></div>
                                <div class="warmth-ab-reply" id="tw-sample-warm">{{ $defaultSample['warm'] ?? '' }}</div>
                                <div class="warmth-diff-chips" id="tw-sample-tags">
                                    @foreach (($defaultSample['tags'] ?? []) as $tg)
                                        <span class="warmth-tag">{{ $tg }}</span>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                        <div class="warmth-anti-gpt">
                            <span class="pill pill-err">Tránh nịnh lố kiểu GPT</span>
                            <span id="tw-sample-gpt">{{ $defaultSample['gpt_bad'] ?? '' }}</span>
                        </div>
                    </div>
                @endif

                <div class="warmth-rules-list">
                    <div class="settings-section-lbl">5 trụ cột hiệu đính (Đa ngành · 0% bịa đặt)</div>
                    <div class="warmth-rules-grid">
                        @foreach ($twRules as $rIdx => $rule)
                            <div class="warmth-rule-item">
                                <div class="warmth-rule-top">
                                    <strong>{{ $rIdx + 1 }}. {{ $rule['title'] }}</strong>
                                    <span class="pill pill-neutral">{{ $rule['badge'] }}</span>
                                </div>
                                <p>{{ $rule['desc'] }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- Card 2: Ngân sách & Đơn giá OpenAI Luna (giữ nguyên gọn gàng) --}}
    <section class="card settings-card" id="settings-luna-section">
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

                <div class="form-grid">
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
</div>
