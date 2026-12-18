<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin · Satek Pool Gateway</title>
    @include('admin.partials.styles')
</head>
<body>
    <script>
        try {
            if (localStorage.getItem('satek_admin_sidebar_collapsed') === '1') {
                document.body.classList.add('sidebar-collapsed');
            }
        } catch (e) {}
    </script>
    @php
        $totalPool = $poolKeys->count();
        $activePool = $poolKeys->where('status', 'active')->count();
        $activeWidgets = $widgets->where('is_active', true)->count();
        $todayWidgetReq = $widgets->sum('today_requests');
        $totalLogsAll = (int) ($totalLogsCount ?? $recentLogs->total());
        $isLogsFiltered = $recentLogs->total() !== $totalLogsAll;
        $currentTab = $activeTab ?? 'pool';
        $lunaBudgetUsdTop = (float) ($poolUsage['luna_budget_usd'] ?? ($lunaSettings['budget_usd'] ?? 5.0));
        $lunaBudgetUsdFmt = rtrim(rtrim(number_format($lunaBudgetUsdTop, 2, '.', ''), '0'), '.');
    @endphp

    <div class="accent-bar" aria-hidden="true"></div>

    {{-- Mobile Sticky Header + Horizontal Tabs (< 960px) --}}
    <header class="mobile-header">
        <div class="mobile-top">
            <div class="brand" style="padding:0">
                <img src="{{ asset('images/satek-logo.png') }}" alt="Satek" class="brand-logo-img brand-logo-mobile">
                <span class="brand-title">Pool Gateway</span>
            </div>
            <div class="actions">
                <button type="button" class="pill pill-neutral num" style="border:0;cursor:pointer" onclick="switchTab('pool')" id="mobile-pool-pill" title="Hạn mức Pool (UTC)">Pool {{ $poolUsage['percent'] }}%</button>
                <a class="btn btn-secondary btn-sm" href="{{ route('demo') }}" target="_blank">/demo ↗</a>
                <form method="POST" action="{{ route('admin.logout') }}" style="margin:0">
                    @csrf
                    <button class="btn btn-ghost btn-sm" type="submit">Thoát</button>
                </form>
            </div>
        </div>
        <nav class="mobile-tabs" role="tablist" aria-label="Điều hướng quản trị">
            <button type="button" class="mobile-tab" role="tab" data-tab-btn="pool" aria-selected="{{ $currentTab === 'pool' ? 'true' : 'false' }}">Nguồn AI ({{ $activePool }}/{{ $totalPool }})</button>
            <button type="button" class="mobile-tab" role="tab" data-tab-btn="logs" aria-selected="{{ $currentTab === 'logs' ? 'true' : 'false' }}">Hội thoại ({{ number_format($totalLogsAll) }})</button>
            <button type="button" class="mobile-tab" role="tab" data-tab-btn="widgets" aria-selected="{{ $currentTab === 'widgets' ? 'true' : 'false' }}">Khung chat ({{ $widgets->count() }})</button>
            <button type="button" class="mobile-tab" role="tab" data-tab-btn="tokens" aria-selected="{{ $currentTab === 'tokens' ? 'true' : 'false' }}">Mã API ({{ $apiTokens->count() }})</button>
            <button type="button" class="mobile-tab" role="tab" data-tab-btn="simulator" aria-selected="{{ $currentTab === 'simulator' ? 'true' : 'false' }}">Thử Bot</button>
            <button type="button" class="mobile-tab" role="tab" data-tab-btn="rules" aria-selected="{{ $currentTab === 'rules' ? 'true' : 'false' }}">An ninh &amp; Quy tắc</button>
            <button type="button" class="mobile-tab" role="tab" data-tab-btn="constants" aria-selected="{{ $currentTab === 'constants' ? 'true' : 'false' }}">Hằng số &amp; Bộ lọc</button>
            <button type="button" class="mobile-tab" role="tab" data-tab-btn="rag" aria-selected="{{ $currentTab === 'rag' ? 'true' : 'false' }}">Tra cứu kiến thức</button>
            <button type="button" class="mobile-tab" role="tab" data-tab-btn="settings" aria-selected="{{ $currentTab === 'settings' ? 'true' : 'false' }}">Cài đặt</button>
        </nav>
    </header>

    <div class="app-shell">
        {{-- Desktop Fixed Sidebar (236px, collapsible) --}}
        <aside class="sidebar" id="admin-sidebar" aria-label="Menu quản trị">
            <div class="brand brand-sidebar-head">
                <div class="brand-lockup">
                    <img src="{{ asset('images/satek-logo.png') }}" alt="Satek" class="brand-logo-img">
                    <span class="brand-title brand-subtitle-line">Satek Pool Gateway</span>
                </div>
                <button
                    type="button"
                    class="sidebar-toggle-btn"
                    id="sidebar-collapse-btn"
                    onclick="toggleAdminSidebar()"
                    title="Ẩn thanh bên (Ctrl+B)"
                    aria-label="Ẩn thanh bên"
                    aria-expanded="true"
                >
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><line x1="9" y1="3" x2="9" y2="21"/><polyline points="15 9 12 12 15 15"/></svg>
                </button>
            </div>

            <nav class="nav-group" role="tablist" aria-orientation="vertical">
                <span class="nav-section-label">Điều khiển</span>

                <button type="button" class="nav-item" role="tab" data-tab-btn="pool" aria-selected="{{ $currentTab === 'pool' ? 'true' : 'false' }}">
                    <span class="nav-item-left">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg>
                        <span>Nguồn AI &amp; Key</span>
                    </span>
                    <span class="nav-count num">{{ $activePool }}/{{ $totalPool }}</span>
                </button>

                <button type="button" class="nav-item" role="tab" data-tab-btn="logs" aria-selected="{{ $currentTab === 'logs' ? 'true' : 'false' }}">
                    <span class="nav-item-left">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                        <span>Lịch sử hội thoại</span>
                    </span>
                    <span class="nav-count num">{{ number_format($totalLogsAll) }}</span>
                </button>

                <button type="button" class="nav-item" role="tab" data-tab-btn="widgets" aria-selected="{{ $currentTab === 'widgets' ? 'true' : 'false' }}">
                    <span class="nav-item-left">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                        <span>Khung chat Web</span>
                    </span>
                    <span class="nav-count num">{{ $widgets->count() }}</span>
                </button>

                <button type="button" class="nav-item" role="tab" data-tab-btn="tokens" aria-selected="{{ $currentTab === 'tokens' ? 'true' : 'false' }}">
                    <span class="nav-item-left">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        <span>Mã kết nối API</span>
                    </span>
                    <span class="nav-count num">{{ $apiTokens->count() }}</span>
                </button>

                <button type="button" class="nav-item" role="tab" data-tab-btn="simulator" aria-selected="{{ $currentTab === 'simulator' ? 'true' : 'false' }}">
                    <span class="nav-item-left">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="5 3 19 12 5 21 5 3"/></svg>
                        <span>Thử nghiệm Bot</span>
                    </span>
                    <span class="nav-count num">{{ $simulatorProfiles->count() }}</span>
                </button>

                <button type="button" class="nav-item" role="tab" data-tab-btn="rules" aria-selected="{{ $currentTab === 'rules' ? 'true' : 'false' }}">
                    <span class="nav-item-left">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                        <span>An ninh &amp; Quy tắc</span>
                    </span>
                    <span class="nav-count num">F0–F8</span>
                </button>

                <button type="button" class="nav-item" role="tab" data-tab-btn="constants" aria-selected="{{ $currentTab === 'constants' ? 'true' : 'false' }}">
                    <span class="nav-item-left">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/></svg>
                        <span>Hằng số &amp; Bộ lọc</span>
                    </span>
                    <span class="nav-count num">6 nhóm</span>
                </button>

                <button type="button" class="nav-item" role="tab" data-tab-btn="rag" aria-selected="{{ $currentTab === 'rag' ? 'true' : 'false' }}">
                    <span class="nav-item-left">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                        <span>Tra cứu kiến thức</span>
                    </span>
                    <span class="nav-count num">0đ</span>
                </button>

                <button type="button" class="nav-item" role="tab" data-tab-btn="settings" aria-selected="{{ $currentTab === 'settings' ? 'true' : 'false' }}">
                    <span class="nav-item-left">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                        <span>Cài đặt</span>
                    </span>
                    <span class="nav-count num">${{ $lunaBudgetUsdFmt }}</span>
                </button>
            </nav>

            @php
                $cfPctVal = $poolUsage['cloudflare_percent'] ?? ($poolUsage['neurons_limit'] > 0
                    ? min(100, round(($poolUsage['neurons_used'] / $poolUsage['neurons_limit']) * 100, 2))
                    : 0);
                $groqPctVal = $poolUsage['groq_percent'] ?? 0;
                $lunaPctVal = $poolUsage['luna_percent'] ?? 0;
                $lunaKeysCount = $poolUsage['luna_keys'] ?? 0;
                $isProdMode = ($poolStrategy ?? '') === 'prod';
                $lunaCostUsd = (float) ($poolUsage['luna_cost_usd'] ?? 0.0);
                $lunaCostVnd = (int) ($poolUsage['luna_cost_vnd'] ?? 0);
                $lunaBudgetUsd = (float) ($poolUsage['luna_budget_usd'] ?? 5.0);
                $lunaBudgetVnd = (int) ($poolUsage['luna_budget_vnd'] ?? 127500);
                $lunaRemainVnd = (int) ($poolUsage['luna_remaining_vnd'] ?? max(0, $lunaBudgetVnd - $lunaCostVnd));
                $lunaVndPerReq = (int) ($poolUsage['luna_vnd_per_request'] ?? 0);
                $lunaCostUsdFmt = $lunaCostUsd < 0.01 ? number_format($lunaCostUsd, 4) : number_format($lunaCostUsd, 2);
                $lunaBudgetUsdFmt = rtrim(rtrim(number_format($lunaBudgetUsd, 2, '.', ''), '0'), '.');
                $freePctVal = $poolUsage['free_percent'] ?? $poolUsage['percent'];
            @endphp
            <button type="button" class="sidebar-quota" onclick="switchTab('pool')">
                @if ($lunaKeysCount > 0)
                    <div class="sq-metric {{ $isProdMode ? '' : 'sq-is-dim' }}" id="sq-luna-block" style="gap:7px">
                        <div class="sq-head">
                            <span class="sq-label">Chi phí Luna (${{ $lunaBudgetUsdFmt }})</span>
                            <span class="sq-pill-luna num" id="sq-luna-pct">{{ $lunaPctVal }}%</span>
                        </div>

                        <div class="sq-hero-row num">
                            <span class="sq-hero-vnd" id="sq-luna-vnd">~{{ number_format($lunaCostVnd, 0, ',', '.') }}đ</span>
                            <span class="sq-hero-cap" id="sq-luna-cap">/ {{ number_format($lunaBudgetVnd, 0, ',', '.') }}đ</span>
                        </div>

                        <div class="prog-track" style="margin-top:0;height:4px;" aria-hidden="true">
                            <div
                                id="sq-luna-bar"
                                class="prog-fill {{ $lunaPctVal >= 100 ? 'is-full' : ($lunaPctVal >= 75 ? 'is-warn' : '') }}"
                                style="width: {{ $lunaPctVal > 0 ? max(1.5, min(100, $lunaPctVal)) : 0 }}%"
                            ></div>
                        </div>

                        <div class="sq-sub-row num">
                            <span id="sq-luna-remain">Còn ~{{ number_format($lunaRemainVnd, 0, ',', '.') }}đ</span>
                            <span class="sq-detail-link" id="sq-overall-pct">Chi tiết ›</span>
                        </div>
                    </div>
                @else
                    <div class="sq-head">
                        <span class="sq-label">Hạn mức Miễn phí (UTC)</span>
                        <span class="sq-pill-cf num" id="sq-overall-pct">{{ $freePctVal }}%</span>
                    </div>
                    <div class="prog-track" style="margin-top:0;height:4px;" aria-hidden="true">
                        <div
                            id="sq-overall-bar"
                            class="prog-fill {{ $freePctVal >= 100 ? 'is-full' : ($freePctVal >= 75 ? 'is-warn' : '') }}"
                            style="width: {{ max(0, min(100, $freePctVal)) }}%"
                        ></div>
                    </div>
                @endif

                @if ($poolUsage['cloudflare_keys'] > 0 || $poolUsage['groq_keys'] > 0)
                    <div class="sq-free-strip num">
                        @if ($poolUsage['cloudflare_keys'] > 0)
                            <span class="sq-free-item" title="Cloudflare Neurons miễn phí (reset 07:00 VN)">
                                <span class="sq-dot sq-dot-cf" aria-hidden="true"></span>
                                <span>CF Neurons</span>
                                <strong id="sq-cf-pct">{{ $cfPctVal }}%</strong>
                            </span>
                        @endif
                        @if ($poolUsage['groq_keys'] > 0)
                            <span class="sq-free-item" title="Groq miễn phí (reset 07:00 VN)">
                                <span class="sq-dot sq-dot-groq" aria-hidden="true"></span>
                                <span>Groq</span>
                                <strong id="sq-groq-pct">{{ $groqPctVal }}%</strong>
                            </span>
                        @endif
                    </div>
                @endif
            </button>

            <div class="sidebar-footer">
                <div class="admin-account" title="{{ session('admin_email') }}">{{ session('admin_email') }}</div>
                <div class="sidebar-links">
                    <a class="btn btn-secondary btn-sm" style="flex:1" href="{{ route('demo') }}" target="_blank">Mở /demo ↗</a>
                    <form method="POST" action="{{ route('admin.logout') }}" style="margin:0">
                        @csrf
                        <button class="btn btn-ghost btn-sm" type="submit">Đăng xuất</button>
                    </form>
                </div>
            </div>
        </aside>

        {{-- Main Workspace --}}
        <main class="main-wrap">
            <div class="main-inner">
                <div class="page-head">
                    <div class="page-head-left">
                        <button
                            type="button"
                            class="sidebar-reopen-btn"
                            id="sidebar-expand-btn"
                            onclick="toggleAdminSidebar()"
                            title="Hiện thanh bên (Ctrl+B)"
                            aria-label="Hiện thanh bên"
                        >
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><line x1="9" y1="3" x2="9" y2="21"/><polyline points="13 9 16 12 13 15"/></svg>
                        </button>
                        <div>
                            <h1 id="page-title">Satek Pool Gateway</h1>
                            <p id="page-desc">Theo dõi hạn mức Cloudflare, Groq &amp; Luna từ <code class="inline-code">.env</code>, cấp mã nhúng CDN và kiểm tra nhật ký.</p>
                        </div>
                    </div>
                    <button type="button" id="page-primary-cta" class="btn btn-primary btn-md" onclick="openCreateModal()" @if (in_array($currentTab, ['simulator', 'rules', 'constants', 'rag', 'settings'], true)) hidden @endif>
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                        Tạo Key CDN
                    </button>
                </div>

                @if (session('success'))
                    <div class="alert alert-ok" role="status">
                        <div><strong>✓</strong> {{ session('success') }}</div>
                        @if (session('new_api_token'))
                            <div class="token-reveal">
                                <span class="mono" id="new-api-token">{{ session('new_api_token') }}</span>
                                <button type="button" class="btn btn-secondary btn-sm" onclick="copyText(document.getElementById('new-api-token').textContent, this)">Copy Token</button>
                            </div>
                        @endif
                    </div>
                @endif

                @if ($errors->any())
                    <div class="alert alert-err" role="alert">
                        @foreach ($errors->all() as $err)
                            <div><strong>!</strong> {{ $err }}</div>
                        @endforeach
                    </div>
                @endif

                {{-- 4 Balanced KPI Cards (ẩn trên FE Simulator / Rules / RAG / Settings để ưu tiên tối đa không gian workbench) --}}
                <section class="kpi-grid" id="global-kpi-strip" aria-label="Thống kê nhanh" @if (in_array($currentTab, ['simulator', 'rules', 'constants', 'rag', 'settings'], true)) hidden @endif>
                    <button type="button" class="kpi-card is-clickable" onclick="switchTab('pool')">
                        <div class="kpi-head">
                            <span class="kpi-label">Nguồn AI hoạt động</span>
                            <span class="kpi-pill {{ $activePool === $totalPool && $totalPool > 0 ? 'kpi-pill-ok' : 'kpi-pill-warn' }}">
                                {{ $activePool === $totalPool && $totalPool > 0 ? 'Sẵn sàng' : ($activePool.'/'.$totalPool) }}
                            </span>
                        </div>
                        <div class="kpi-body">
                            <span class="kpi-value num">{{ $activePool }} <span class="kpi-unit">/ {{ $totalPool }} key</span></span>
                        </div>
                        <span class="kpi-sub num">CF {{ $poolUsage['cloudflare_keys'] }} · Groq {{ $poolUsage['groq_keys'] }} · Luna {{ $lunaKeysCount }}</span>
                    </button>

                    <button type="button" class="kpi-card is-clickable" onclick="switchTab('{{ ($lunaKeysCount > 0 && $isProdMode) ? 'settings' : 'pool' }}')">
                        @if ($lunaKeysCount > 0 && $isProdMode)
                            <div class="kpi-head">
                                <span class="kpi-label">Chi phí Luna (${{ $lunaBudgetUsdFmt }})</span>
                                <span class="kpi-pill kpi-pill-luna num" id="kpi-pool-pill">{{ $lunaPctVal }}%</span>
                            </div>
                            <div class="kpi-body">
                                <span class="kpi-value num" id="kpi-pool-pct">~{{ number_format($lunaCostVnd, 0, ',', '.') }}đ</span>
                                <div class="prog-track kpi-prog" aria-hidden="true">
                                    <div
                                        id="kpi-pool-bar"
                                        class="prog-fill {{ $lunaPctVal >= 100 ? 'is-full' : ($lunaPctVal >= 75 ? 'is-warn' : '') }}"
                                        style="width: {{ $lunaPctVal > 0 ? max(1.5, min(100, $lunaPctVal)) : 0 }}%"
                                    ></div>
                                </div>
                            </div>
                            <span class="kpi-sub num" id="kpi-pool-sub">Còn ~{{ number_format($lunaRemainVnd, 0, ',', '.') }}đ · Chỉnh ngân sách ›</span>
                        @else
                            <div class="kpi-head">
                                <span class="kpi-label">Hạn mức Miễn phí (UTC)</span>
                                <span class="kpi-pill kpi-pill-cf num" id="kpi-pool-pill">{{ $freePctVal }}%</span>
                            </div>
                            <div class="kpi-body">
                                <span class="kpi-value num" id="kpi-pool-pct">{{ $freePctVal }}%</span>
                                <div class="prog-track kpi-prog" aria-hidden="true">
                                    <div
                                        id="kpi-pool-bar"
                                        class="prog-fill {{ $freePctVal >= 100 ? 'is-full' : ($freePctVal >= 75 ? 'is-warn' : '') }}"
                                        style="width: {{ max(0, min(100, $freePctVal)) }}%"
                                    ></div>
                                </div>
                            </div>
                            @php
                                $kpiPctParts = [];
                                if ($poolUsage['cloudflare_keys'] > 0) $kpiPctParts[] = 'CF '.$cfPctVal.'%';
                                if ($poolUsage['groq_keys'] > 0) $kpiPctParts[] = 'Groq '.$groqPctVal.'%';
                                if ($lunaKeysCount > 0) $kpiPctParts[] = 'Luna ~'.number_format($lunaCostVnd, 0, ',', '.').'đ';
                            @endphp
                            <span class="kpi-sub num" id="kpi-pool-sub">
                                {{ $kpiPctParts !== [] ? implode(' · ', $kpiPctParts) : 'Chưa cấu hình key' }}
                            </span>
                        @endif
                    </button>

                    <button type="button" class="kpi-card is-clickable" onclick="switchTab('widgets')">
                        <div class="kpi-head">
                            <span class="kpi-label">Khung chat Web</span>
                            <span class="kpi-icon-box" aria-hidden="true">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                            </span>
                        </div>
                        <div class="kpi-body">
                            <span class="kpi-value num">{{ $activeWidgets }} <span class="kpi-unit">/ {{ $widgets->count() }} đang bật</span></span>
                        </div>
                        <span class="kpi-sub num">{{ number_format($todayWidgetReq) }} lượt hỏi hôm nay</span>
                    </button>

                    <button type="button" class="kpi-card is-clickable" onclick="switchTab('logs')">
                        <div class="kpi-head">
                            <span class="kpi-label">Lịch sử hội thoại</span>
                            @if ($isLogsFiltered)
                                <span class="kpi-pill kpi-pill-cf num">Lọc {{ number_format($recentLogs->total()) }}</span>
                            @else
                                <span class="kpi-icon-box" aria-hidden="true">
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                                </span>
                            @endif
                        </div>
                        <div class="kpi-body">
                            <span class="kpi-value num">{{ number_format($totalLogsAll) }} <span class="kpi-unit">lượt chat</span></span>
                        </div>
                        <span class="kpi-sub">
                            @if ($isLogsFiltered)
                                Đang lọc {{ number_format($recentLogs->total()) }} dòng · Xem chi tiết ›
                            @else
                                Mở bộ lọc &amp; chi tiết ›
                            @endif
                        </span>
                    </button>
                </section>

                {{-- Tab Panels (chỉ hiển thị đúng 1 khu vực tại 1 thời điểm) --}}
                <div data-tab-panel="pool" @if ($currentTab !== 'pool') hidden @endif>
                    @include('admin.partials.pool')
                </div>

                <div data-tab-panel="logs" @if ($currentTab !== 'logs') hidden @endif>
                    @include('admin.partials.logs')
                </div>

                <div data-tab-panel="widgets" @if ($currentTab !== 'widgets') hidden @endif>
                    @include('admin.partials.widgets')
                </div>

                <div data-tab-panel="tokens" @if ($currentTab !== 'tokens') hidden @endif>
                    @include('admin.partials.tokens')
                </div>

                <div data-tab-panel="simulator" @if ($currentTab !== 'simulator') hidden @endif>
                    @include('admin.partials.simulator')
                </div>

                <div data-tab-panel="rules" @if ($currentTab !== 'rules') hidden @endif>
                    @include('admin.partials.rules')
                </div>

                <div data-tab-panel="constants" @if ($currentTab !== 'constants') hidden @endif>
                    @include('admin.partials.constants')
                </div>

                <div data-tab-panel="rag" @if ($currentTab !== 'rag') hidden @endif>
                    @include('admin.partials.rag')
                </div>

                <div data-tab-panel="settings" @if ($currentTab !== 'settings') hidden @endif>
                    @include('admin.partials.settings')
                </div>
            </div>
        </main>
    </div>

    {{-- Popup xem chi tiết từng Hằng số / Bộ lọc (Read-only CRUD Inspector) --}}
    <dialog class="modal const-detail-modal" id="const-detail-modal" aria-labelledby="const-detail-title">
        <div class="rule-demo-shell">
            <div class="rule-demo-head">
                <div style="min-width:0;">
                    <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-bottom:5px;">
                        <span id="const-detail-key" class="mono const-key-badge"></span>
                        <span id="const-detail-status" class="pill pill-ok" style="font-size:11px;">Đang bật</span>
                        <span id="const-detail-source" class="f-hint mono" style="font-size:11px;"></span>
                    </div>
                    <h3 id="const-detail-title">Chi tiết hằng số</h3>
                </div>
                <button type="button" class="btn btn-secondary btn-sm" onclick="document.getElementById('const-detail-modal').close()">Đóng</button>
            </div>

            <div class="rule-demo-body" style="gap:14px;">
                <div class="const-why-box">
                    <div class="const-sec-lbl">Lý do áp dụng</div>
                    <p id="const-detail-why" style="margin:4px 0 0;font-size:13px;color:var(--grey-800);line-height:1.5;"></p>
                </div>

                <div id="const-detail-items-wrap" hidden>
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:6px;">
                        <span class="const-sec-lbl" id="const-detail-items-lbl">Giá trị đang áp dụng</span>
                        <span class="log-count-pill num" id="const-detail-items-count"></span>
                    </div>
                    <div id="const-detail-items-body"></div>
                </div>

                <div id="const-detail-demo-wrap" hidden>
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:6px;">
                        <span class="const-sec-lbl">Ví dụ đoạn chat minh họa</span>
                        <span id="const-detail-demo-badge" class="pill pill-ok" style="font-size:10.5px;"></span>
                    </div>
                    <div class="rule-chat-stage" id="const-detail-demo-chat"></div>
                </div>
            </div>

            <div class="rule-demo-foot">
                <span class="f-hint" style="font-size:11.5px;">Chế độ chỉ xem · Đọc trực tiếp từ code (SSOT)</span>
                <button type="button" class="btn btn-primary btn-sm" onclick="document.getElementById('const-detail-modal').close()" style="padding:6px 14px;">
                    Đóng
                </button>
            </div>
        </div>
    </dialog>

    {{-- Popup xem ví dụ đoạn chat minh họa cho từng quy tắc / hằng số --}}
    <dialog class="modal rule-demo-modal" id="rule-demo-modal" aria-labelledby="rule-demo-title">
        <div class="rule-demo-shell">
            <div class="rule-demo-head">
                <div style="min-width:0;">
                    <span id="rule-demo-badge" class="pill pill-err" style="font-size:11px;margin-bottom:5px;">F1 · Chặn 0ms</span>
                    <h3 id="rule-demo-title">Ví dụ đoạn chat</h3>
                </div>
                <button type="button" class="btn btn-secondary btn-sm" onclick="document.getElementById('rule-demo-modal').close()">Đóng</button>
            </div>

            <div class="rule-demo-body">
                <div class="rule-chat-stage" id="rule-demo-chat"></div>
                <div class="rule-demo-note" id="rule-demo-note"></div>
            </div>

            <div class="rule-demo-foot">
                <button type="button" class="btn btn-secondary btn-sm" id="rule-demo-try-btn" onclick="runRuleDemoInTester()" hidden>
                    Thử trực tiếp ở Tab 6 →
                </button>
                <button type="button" class="btn btn-primary btn-sm" onclick="document.getElementById('rule-demo-modal').close()" style="margin-left:auto;padding:6px 14px;">
                    Đã hiểu
                </button>
            </div>
        </div>
    </dialog>

    {{-- Create / Edit Widget Modal --}}
    <dialog class="modal" id="widget-modal" aria-labelledby="modal-title">
        <div class="modal-shell">
            <aside class="modal-aside">
                <div>
                    <h3 id="modal-title">Tạo Key CDN mới</h3>
                    <p id="modal-desc">Cấp mã nhúng cho một website, giới hạn domain được phép gọi và tùy chỉnh khung chat.</p>
                </div>

                <div class="preview-box">
                    <div class="preview-label">Xem trước</div>
                    <div class="pv-chat">
                        <div class="pv-hdr" id="pv-hdr" style="background:#2563eb">Trợ lý AI</div>
                        <div class="pv-body">
                            <div class="pv-bubble" id="pv-welcome">Xin chào! Tôi có thể giúp gì cho bạn hôm nay?</div>
                        </div>
                    </div>
                </div>
            </aside>

            <form class="modal-main" id="widget-form" method="POST" action="{{ route('admin.widgets.store') }}">
                @csrf
                <input type="hidden" name="_method" id="form-method" value="POST">

                <div class="form-grid">
                    <div class="f-group">
                        <label for="f-name">Tên Website *</label>
                        <input id="f-name" type="text" name="name" class="input-well" placeholder="Ví dụ: vitrasau.info.vn" required>
                    </div>

                    <div class="f-group">
                        <label for="f-domains">Domain được phép</label>
                        <input id="f-domains" type="text" name="allowed_domains" class="input-well" placeholder="vitrasau.info.vn, *.vitrasau.info.vn">
                    </div>

                    <div class="f-group full">
                        <label for="f-prompt">System Prompt cho AI</label>
                        <textarea id="f-prompt" name="system_prompt" class="input-well" placeholder="Vai trò, cách xưng hô, thông tin sản phẩm/dịch vụ để AI trả lời đúng ngữ cảnh..."></textarea>
                    </div>

                    <div class="f-group">
                        <label for="f-effort">Mức suy luận</label>
                        <select id="f-effort" name="reasoning_effort" class="input-well">
                            <option value="low">low — nhanh, tiết kiệm quota</option>
                            <option value="medium">medium — cân bằng</option>
                            <option value="high">high — suy luận sâu</option>
                        </select>
                    </div>

                    <div class="f-group">
                        <label for="f-limit">Giới hạn câu hỏi / ngày</label>
                        <input id="f-limit" type="number" name="daily_limit" class="input-well" value="500" min="0" required>
                        <span class="f-hint">Nhập 0 để không giới hạn</span>
                    </div>

                    <div class="f-group full" style="flex-direction:row;flex-wrap:wrap;gap:20px;">
                        <label class="check-row">
                            <input type="checkbox" id="f-localhost" name="allow_localhost" value="1" checked>
                            <span>Cho phép test trên localhost / 127.0.0.1</span>
                        </label>
                        <label class="check-row" id="active-row" style="display:none">
                            <input type="checkbox" id="f-active" name="is_active" value="1" checked>
                            <span>Đang bật hoạt động</span>
                        </label>
                    </div>

                    <details class="f-advanced" id="f-advanced">
                        <summary>Tùy chỉnh hiển thị (tùy chọn)</summary>
                        <div class="f-advanced-grid">
                            <div class="f-group">
                                <label for="f-bot-name">Tên Bot hiển thị</label>
                                <input id="f-bot-name" type="text" name="bot_name" class="input-well" value="Trợ lý AI" oninput="syncPreview()">
                            </div>

                            <div class="f-group">
                                <label for="f-color">Màu chủ đạo</label>
                                <input id="f-color" type="color" name="primary_color" class="input-well" value="#2563eb" oninput="syncPreview()">
                                <div class="swatch-row">
                                    <button type="button" class="swatch-btn" style="background:#2563eb" title="#2563eb" onclick="setBrandPreset('#2563eb')"></button>
                                    <button type="button" class="swatch-btn" style="background:#10b981" title="#10b981" onclick="setBrandPreset('#10b981')"></button>
                                    <button type="button" class="swatch-btn" style="background:#f59e0b" title="#f59e0b" onclick="setBrandPreset('#f59e0b')"></button>
                                    <button type="button" class="swatch-btn" style="background:#e11d48" title="#e11d48" onclick="setBrandPreset('#e11d48')"></button>
                                    <button type="button" class="swatch-btn" style="background:#8b5cf6" title="#8b5cf6" onclick="setBrandPreset('#8b5cf6')"></button>
                                </div>
                            </div>

                            <div class="f-group full">
                                <label for="f-welcome">Lời chào đầu</label>
                                <input id="f-welcome" type="text" name="welcome_message" class="input-well" value="Xin chào! Tôi có thể giúp gì cho bạn hôm nay?" oninput="syncPreview()">
                            </div>

                            <div class="f-group">
                                <label for="f-position">Vị trí nút chat</label>
                                <select id="f-position" name="position" class="input-well">
                                    <option value="bottom-right">Góc phải dưới</option>
                                    <option value="bottom-left">Góc trái dưới</option>
                                </select>
                            </div>
                        </div>
                    </details>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-md" onclick="closeModal()">Hủy</button>
                    <button type="submit" class="btn btn-primary btn-md" id="modal-submit">Tạo Key CDN</button>
                </div>
            </form>
        </div>
    </dialog>

    {{-- Log Detail Modal --}}
    <dialog class="modal modal-wide" id="log-detail-modal" aria-labelledby="log-modal-title">
        <div class="card-head" style="background:var(--surface)">
            <div style="min-width:0">
                <h2 id="log-modal-title">Chi tiết Request</h2>
                <p class="card-sub num" id="log-modal-meta"></p>
            </div>
            <button type="button" class="btn btn-secondary btn-sm" onclick="document.getElementById('log-detail-modal').close()">Đóng</button>
        </div>

        <div class="log-modal-tabs">
            <div class="seg-group" role="tablist" aria-label="Chi tiết Hội thoại">
                <button type="button" class="seg-btn" role="tab" data-log-tab="summary" aria-pressed="true" aria-selected="true" onclick="switchLogModalTab('summary')">Kết quả &amp; Summary</button>
                <button type="button" class="seg-btn" role="tab" data-log-tab="chat" aria-pressed="false" aria-selected="false" onclick="switchLogModalTab('chat')">Đoạn chat (<span id="log-tab-chat-count" class="num">0</span>)</button>
                <button type="button" class="seg-btn" role="tab" data-log-tab="flow" aria-pressed="false" aria-selected="false" onclick="switchLogModalTab('flow')">Sơ đồ F0 → F8</button>
                <button type="button" class="seg-btn" role="tab" data-log-tab="context" aria-pressed="false" aria-selected="false" onclick="switchLogModalTab('context')">Ngữ cảnh AI</button>
                <button type="button" class="seg-btn" role="tab" data-log-tab="messages" aria-pressed="false" aria-selected="false" onclick="switchLogModalTab('messages')">Messages gửi lên (<span id="log-tab-msg-count" class="num">0</span>)</button>
                <button type="button" class="seg-btn" role="tab" data-log-tab="reasoning" aria-pressed="false" aria-selected="false" onclick="switchLogModalTab('reasoning')">Reasoning &amp; Raw <span id="log-tab-err-dot" class="pill pill-err" style="font-size:10px;padding:1px 6px;margin-left:4px;" hidden>Lỗi</span></button>
            </div>
            <span id="log-schema-pill" class="pill pill-neutral" style="font-size:11px;"></span>
        </div>

        <div class="detail-modal-body">
            {{-- Tab 1: Kết quả & Summary (reply, name, phone, summary) --}}
            <div class="log-tab-panel" data-log-panel="summary">
                <div id="log-satek-wrap" class="log-kv-grid" hidden>
                    <div class="log-kv-card">
                        <span class="log-kv-label">Khách hàng (name)</span>
                        <span class="log-kv-val" id="log-val-name">—</span>
                    </div>
                    <div class="log-kv-card">
                        <span class="log-kv-label">Số điện thoại (phone)</span>
                        <span class="log-kv-val mono" id="log-val-phone" style="font-size:13px">—</span>
                    </div>
                    <div class="log-summary-card">
                        <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;">
                            <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                                <span class="log-kv-label" style="color:var(--primary-900)">Trí nhớ dài hạn (summary)</span>
                                <span class="pill pill-neutral" id="log-summary-status-pill" style="font-size:10px;padding:1px 7px;" hidden></span>
                            </div>
                            <button type="button" class="btn btn-ghost btn-sm" id="log-copy-summary" style="padding:2px 8px;font-size:11px;">Copy summary</button>
                        </div>
                        <div class="log-summary-text" id="log-val-summary">—</div>
                        <details id="log-prev-summary-wrap" style="margin-top:8px;border-top:1px dashed var(--line);padding-top:6px;" hidden>
                            <summary style="cursor:pointer;font-size:11.5px;color:var(--ink-soft);font-weight:500;user-select:none;">So sánh tóm tắt đầu vào trước lượt này</summary>
                            <div class="log-prev-summary" id="log-val-prev-summary" style="margin-top:6px;border-top:none;padding-top:0;"></div>
                        </details>
                    </div>
                </div>

                <div id="log-plain-notice" class="f-hint" hidden>
                    Request này trả về văn bản thuần (không bọc JSON 4 trường <span class="mono">reply / name / phone / summary</span>).
                </div>

                <div id="log-latest-q-wrap" hidden>
                    <div class="preview-label">Khách vừa hỏi</div>
                    <div class="msg-item" id="log-latest-q"></div>
                </div>

                <div>
                    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;">
                        <span class="preview-label" style="margin:0">Câu trả lời gửi khách (reply)</span>
                        <button type="button" class="btn btn-secondary btn-sm" id="log-copy-reply">Copy reply</button>
                    </div>
                    <div class="log-reply-card" id="log-modal-reply"></div>
                </div>

                <div id="log-diag-summary-wrap" hidden>
                    <div class="preview-label">Chẩn đoán Gateway (RAG / Guard / Cache)</div>
                    <div class="log-diag-row" id="log-diag-summary-pills"></div>
                </div>
            </div>

            {{-- Tab 1b: Đoạn chat đầy đủ (Hiển thị trực quan toàn bộ hội thoại Khách ↔ Bot) --}}
            <div class="log-tab-panel" data-log-panel="chat" hidden>
                <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
                    <span class="f-hint" id="log-chat-summary-hint">Toàn bộ diễn biến hội thoại gửi lên kèm câu trả lời mới nhất của Bot.</span>
                    <button type="button" class="btn btn-secondary btn-sm" id="log-copy-full-chat">Copy đoạn chat</button>
                </div>
                <div class="rule-chat-stage" id="log-chat-stage"></div>
            </div>

            {{-- Tab 2: Sơ đồ luồng xử lý F0 -> F8 (Shared 3-Tier ISO SVG · Trace thật hoặc dựng lại từ log cũ) --}}
            <div class="log-tab-panel" data-log-panel="flow" hidden>
                <div class="log-flow-card">
                    <div class="log-flow-toolbar">
                        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;min-width:0;">
                            <span id="log-flow-source-badge" class="pill pill-ok" style="font-size:11px;">Trace thật</span>
                            <span id="log-flow-verdict-badge" class="pill pill-cf num" style="font-size:11px;"></span>
                        </div>
                        <div style="display:flex;align-items:center;gap:8px;flex-shrink:0;">
                            <span id="log-flow-top-stat" class="sim-flow-top-stat num"></span>
                            <button type="button" id="log-flow-replay-btn" class="btn btn-secondary btn-sm" onclick="flowChartReplay('log')">Chạy từng bước</button>
                        </div>
                    </div>
                    @include('admin.partials.flow_svg', ['prefix' => 'log'])
                </div>
            </div>

            {{-- Tab 3: Ngữ cảnh AI (3 tab con: PHP RAG · BGE-M3 · Luna / LLM + tô vàng từ đồng nghĩa) --}}
            <div class="log-tab-panel" data-log-panel="context" hidden>
                <div class="rag-dd-tabs" style="margin-bottom:12px;">
                    <div class="seg-group" role="tablist" aria-label="3 tầng ngữ cảnh AI">
                        <button type="button" class="seg-btn" role="tab" data-log-ctx-tab="php" aria-pressed="true" aria-selected="true" onclick="switchLogContextSubTab('php')" id="log-ctx-btn-php">PHP RAG</button>
                        <button type="button" class="seg-btn" role="tab" data-log-ctx-tab="m3" aria-pressed="false" aria-selected="false" onclick="switchLogContextSubTab('m3')" id="log-ctx-btn-m3">BGE-M3</button>
                        <button type="button" class="seg-btn" role="tab" data-log-ctx-tab="llm" aria-pressed="false" aria-selected="false" onclick="switchLogContextSubTab('llm')" id="log-ctx-btn-llm">Luna / LLM</button>
                    </div>
                    <span class="f-hint" id="log-ctx-hint">Soi riêng dữ liệu đầu vào từng tầng (có tô vàng từ đồng nghĩa)</span>
                </div>
                <div id="log-ctx-panel-php" data-log-ctx-panel="php"></div>
                <div id="log-ctx-panel-m3" data-log-ctx-panel="m3" hidden></div>
                <div id="log-ctx-panel-llm" data-log-ctx-panel="llm" hidden></div>
            </div>

            {{-- Tab 4: Messages gửi lên (User/Assistant trước, System Prompt thu gọn) --}}
            <div class="log-tab-panel" data-log-panel="messages" hidden>
                <div id="log-input-memory-box" class="log-summary-card" style="background:var(--well);border-left-color:var(--grey-500);" hidden>
                    <span class="log-kv-label">Trí nhớ đầu vào trích từ System Prompt</span>
                    <div class="log-summary-text" id="log-input-memory-text"></div>
                </div>

                <div>
                    <div class="preview-label">Luồng hội thoại gửi lên AI (User / Assistant)</div>
                    <div id="log-modal-messages" style="display:flex;flex-direction:column;gap:8px;"></div>
                </div>

                <details class="f-advanced" id="log-system-details" hidden>
                    <summary>
                        <span id="log-system-summary-label">System Prompt đầy đủ</span>
                        <span class="f-hint">Bấm để mở/thu gọn</span>
                    </summary>
                    <div style="display:flex;justify-content:flex-end;margin-top:10px;">
                        <button type="button" class="btn btn-secondary btn-sm" id="log-copy-system">Copy System Prompt</button>
                    </div>
                    <div class="msg-item is-system" id="log-modal-system" style="margin-top:8px;"></div>
                </details>
            </div>

            {{-- Tab 3: Reasoning & Raw JSON --}}
            <div class="log-tab-panel" data-log-panel="reasoning" hidden>
                <div id="log-error-wrap" hidden>
                    <div class="preview-label" style="color:var(--err-fg)">Lỗi</div>
                    <div class="alert alert-err" id="log-modal-error"></div>
                </div>

                <div id="log-diag-tab3-wrap" hidden>
                    <div class="preview-label">Chẩn đoán Pipeline (RAG / Cache / Guard)</div>
                    <div class="log-diag-row" id="log-diag-tab3-pills"></div>
                </div>

                <div id="log-reasoning-wrap">
                    <div class="preview-label">Suy luận của Model (Chain-of-Thought)</div>
                    <div class="msg-item" id="log-modal-reasoning"></div>
                </div>

                <div>
                    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;">
                        <span class="preview-label" style="margin:0">Raw Response nguyên bản</span>
                        <button type="button" class="btn btn-secondary btn-sm" id="log-copy-raw">Copy Raw JSON</button>
                    </div>
                    <pre class="msg-item mono" id="log-modal-raw" style="margin:0;font-size:12px;line-height:1.5;"></pre>
                </div>
            </div>
        </div>
    </dialog>

    <script>
        @include('admin.partials.scripts-core')
        @include('admin.partials.scripts-flowchart')
        @include('admin.partials.scripts-simulator')
    </script>
</body>
</html>
