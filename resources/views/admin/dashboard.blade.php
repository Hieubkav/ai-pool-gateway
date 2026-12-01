<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin · Workers AI Pool &amp; CDN</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        :root {
            /* Cool Grey Ramp (Refactoring UI p.151) */
            --grey-900: hsl(215, 28%, 15%);
            --grey-800: hsl(215, 22%, 24%);
            --grey-700: hsl(215, 16%, 36%);
            --grey-500: hsl(215, 13%, 50%);
            --grey-300: hsl(214, 22%, 86%);
            --grey-200: hsl(213, 26%, 92%);
            --grey-100: hsl(214, 32%, 96%);
            --surface: #ffffff;
            --well: hsl(212, 26%, 96%);

            /* Primary Blue-Indigo Ramp (Refactoring UI p.150) */
            --primary-900: hsl(230, 58%, 26%);
            --primary-600: hsl(230, 68%, 46%);
            --primary-500: hsl(230, 68%, 52%);
            --primary-100: hsl(228, 90%, 96%);

            /* Semantic Flipped-Contrast Pills (RUI-075, RUI-077) */
            --ok-bg: hsl(146, 72%, 94%);
            --ok-fg: hsl(146, 68%, 18%);
            --warn-bg: hsl(48, 92%, 93%);
            --warn-fg: hsl(32, 82%, 22%);
            --err-bg: hsl(356, 84%, 95%);
            --err-fg: hsl(356, 70%, 26%);
            --err-accent: hsl(356, 72%, 48%);

            --radius-md: 8px;
            --radius-lg: 12px;
            --shadow-btn: inset 0 1px 0 hsla(224, 100%, 85%, 0.4), 0 1px 3px hsla(215, 30%, 15%, 0.16);
            --shadow-card: 0 1px 2px hsla(215, 25%, 15%, 0.05), 0 4px 12px hsla(215, 25%, 15%, 0.06);
            --shadow-modal: 0 20px 50px hsla(215, 35%, 12%, 0.25);
        }

        body {
            margin: 0;
            background: var(--grey-100);
            color: var(--grey-900);
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            font-size: 14px;
            line-height: 1.5;
            -webkit-font-smoothing: antialiased;
        }

        .num { font-variant-numeric: tabular-nums; }
        .mono {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 12px;
        }

        /* Topbar */
        .topbar {
            background: var(--surface);
            border-bottom: 1px solid var(--grey-200);
            position: sticky;
            top: 0;
            z-index: 20;
        }
        .topbar-inner {
            max-width: 1200px;
            margin: 0 auto;
            padding: 12px 24px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .brand-mark {
            width: 32px;
            height: 32px;
            border-radius: 8px;
            background: var(--primary-500);
            color: #ffffff;
            display: grid;
            place-items: center;
            box-shadow: var(--shadow-btn);
            flex-shrink: 0;
        }
        .brand-title {
            font-size: 16px;
            font-weight: 700;
            letter-spacing: -0.015em;
            color: var(--grey-900);
        }
        .model-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 3px 10px;
            border-radius: 999px;
            background: var(--primary-100);
            color: var(--primary-900);
            font-size: 12px;
            font-weight: 600;
        }
        .topbar-right {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 12px;
        }
        .admin-user {
            font-size: 13px;
            font-weight: 500;
            color: var(--grey-700);
        }

        /* Main Container */
        .page {
            max-width: 1200px;
            margin: 0 auto;
            padding: 28px 24px 64px;
            display: flex;
            flex-direction: column;
            gap: 24px;
        }

        /* Page Header */
        .page-head {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            justify-content: space-between;
            gap: 16px;
        }
        .page-head h1 {
            margin: 0 0 4px;
            font-size: 24px;
            font-weight: 700;
            letter-spacing: -0.025em;
            color: var(--grey-900);
        }
        .page-head p {
            margin: 0;
            font-size: 14px;
            color: var(--grey-500);
            max-width: 60ch;
        }

        /* Buttons Pyramid (RUI-031, RUI-032) */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            border-radius: var(--radius-md);
            font-family: inherit;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid transparent;
            transition: background-color 140ms ease, border-color 140ms ease, color 140ms ease, transform 100ms ease;
        }
        .btn:active { transform: translateY(1px); }
        .btn:focus-visible { outline: 2px solid var(--primary-500); outline-offset: 2px; }

        .btn-md { font-size: 14px; padding: 9px 16px; }
        .btn-sm { font-size: 12px; padding: 6px 10px; border-radius: 6px; }

        .btn-primary {
            background: var(--primary-500);
            color: #ffffff;
            box-shadow: var(--shadow-btn);
        }
        .btn-primary:hover { background: var(--primary-600); }

        .btn-secondary {
            background: var(--surface);
            color: var(--grey-800);
            border-color: var(--grey-300);
            box-shadow: 0 1px 2px hsla(215, 25%, 15%, 0.05);
        }
        .btn-secondary:hover { background: var(--grey-100); }

        .btn-ghost {
            background: transparent;
            color: var(--grey-700);
        }
        .btn-ghost:hover {
            background: var(--grey-200);
            color: var(--grey-900);
        }

        .btn-danger-ghost {
            background: transparent;
            color: var(--grey-500);
        }
        .btn-danger-ghost:hover {
            background: var(--err-bg);
            color: var(--err-fg);
        }

        /* Alerts */
        .alert {
            border-radius: var(--radius-lg);
            padding: 14px 18px;
            font-size: 14px;
            display: flex;
            flex-direction: column;
            gap: 10px;
            box-shadow: var(--shadow-card);
        }
        .alert-ok {
            background: var(--ok-bg);
            color: var(--ok-fg);
            border-left: 4px solid hsl(146, 56%, 40%);
        }
        .alert-err {
            background: var(--err-bg);
            color: var(--err-fg);
            border-left: 4px solid var(--err-accent);
        }
        .token-reveal {
            background: var(--grey-900);
            color: hsl(194, 88%, 74%);
            border-radius: 8px;
            padding: 10px 14px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }

        /* KPI Strip */
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 16px;
        }
        .kpi-card {
            background: var(--surface);
            border-radius: var(--radius-lg);
            padding: 20px;
            box-shadow: var(--shadow-card);
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        .kpi-label {
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--grey-500);
        }
        .kpi-value {
            font-size: 28px;
            font-weight: 700;
            letter-spacing: -0.02em;
            color: var(--grey-900);
            line-height: 1.15;
        }
        .kpi-sub {
            font-size: 13px;
            color: var(--grey-700);
        }
        .prog-track {
            width: 100%;
            height: 6px;
            border-radius: 999px;
            background: var(--grey-200);
            overflow: hidden;
            margin-top: 4px;
        }
        .prog-fill {
            height: 100%;
            border-radius: 999px;
            background: var(--primary-500);
            transition: width 200ms ease;
        }
        .prog-fill.is-warn { background: hsl(38, 92%, 48%); }
        .prog-fill.is-full { background: var(--err-accent); }

        /* Cards & Tables */
        .card {
            background: var(--surface);
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow-card);
            overflow: hidden;
        }
        .card-head {
            padding: 18px 24px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            border-bottom: 1px solid var(--grey-200);
        }
        .card-head h2 {
            margin: 0;
            font-size: 16px;
            font-weight: 700;
            color: var(--grey-900);
        }
        .card-sub {
            margin: 2px 0 0;
            font-size: 13px;
            color: var(--grey-500);
        }
        .card-body {
            padding: 20px 24px;
        }
        .two-col {
            display: grid;
            grid-template-columns: 1.15fr 0.85fr;
            gap: 24px;
            align-items: start;
        }
        @media (max-width: 920px) {
            .two-col { grid-template-columns: 1fr; }
        }

        .table-wrap { overflow-x: auto; }
        table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
            font-size: 14px;
        }
        thead {
            background: hsl(212, 34%, 97%);
        }
        th {
            padding: 11px 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--grey-700);
            white-space: nowrap;
        }
        td {
            padding: 16px 20px;
            border-top: 1px solid var(--grey-200);
            vertical-align: top;
        }
        tbody tr:hover {
            background: hsl(214, 40%, 99%);
        }
        .th-num, .td-num {
            text-align: right;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }

        /* Status Pills (RUI-075, RUI-077) */
        .pill {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 3px 9px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
        }
        .pill-ok { background: var(--ok-bg); color: var(--ok-fg); }
        .pill-warn { background: var(--warn-bg); color: var(--warn-fg); }
        .pill-err { background: var(--err-bg); color: var(--err-fg); }
        .pill-neutral { background: var(--grey-200); color: var(--grey-800); }
        .pill-env { background: var(--primary-100); color: var(--primary-900); }
        .pill-cf { background: hsl(28, 94%, 93%); color: hsl(24, 82%, 24%); }
        .pill-groq { background: hsl(265, 86%, 94%); color: hsl(265, 65%, 28%); }

        .cell-title {
            font-weight: 600;
            color: var(--grey-900);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .cell-meta {
            margin-top: 4px;
            font-size: 12px;
            color: var(--grey-500);
        }
        .inline-code {
            display: inline-block;
            background: var(--well);
            color: var(--grey-800);
            padding: 2px 7px;
            border-radius: 5px;
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 12px;
        }

        /* Embed Code Row */
        .snippet-bar {
            display: flex;
            align-items: center;
            gap: 8px;
            background: var(--well);
            border-radius: 8px;
            padding: 6px 8px 6px 12px;
            box-shadow: inset 0 1px 2px hsla(215, 25%, 15%, 0.06);
            max-width: 420px;
        }
        .snippet-text {
            flex: 1;
            min-width: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            color: var(--grey-800);
        }

        .row-actions {
            display: flex;
            flex-wrap: wrap;
            justify-content: flex-end;
            gap: 4px;
        }

        /* Empty States (RUI-120, RUI-121) */
        .empty {
            padding: 40px 24px;
            text-align: center;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 8px;
        }
        .empty-icon {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            background: var(--grey-100);
            color: var(--grey-500);
            display: grid;
            place-items: center;
            margin-bottom: 4px;
        }
        .empty h3 { margin: 0; font-size: 15px; font-weight: 600; color: var(--grey-900); }
        .empty p { margin: 0 0 8px; font-size: 13px; color: var(--grey-500); max-width: 42ch; }

        /* Token Add Inline Form */
        .inline-form {
            display: flex;
            gap: 8px;
            margin-bottom: 16px;
        }
        .input-well {
            width: 100%;
            padding: 9px 12px;
            border-radius: var(--radius-md);
            border: 1px solid var(--grey-300);
            background: var(--well);
            color: var(--grey-900);
            font-size: 14px;
            font-family: inherit;
            box-shadow: inset 0 1px 2px hsla(215, 25%, 15%, 0.06);
            transition: background-color 140ms ease, border-color 140ms ease;
        }
        .input-well:focus-visible {
            outline: 2px solid var(--primary-500);
            outline-offset: 1px;
            background: #ffffff;
            border-color: transparent;
        }
        input[type="color"].input-well {
            height: 40px;
            padding: 3px 5px;
            cursor: pointer;
        }
        textarea.input-well {
            min-height: 76px;
            resize: vertical;
        }

        /* Dialog Modal (Create & Edit Widget) */
        dialog.modal {
            width: min(820px, calc(100vw - 24px));
            max-height: 90vh;
            border: 0;
            border-radius: 16px;
            padding: 0;
            background: var(--grey-100);
            color: var(--grey-900);
            box-shadow: var(--shadow-modal);
            overflow: hidden;
        }
        dialog.modal::backdrop {
            background: hsla(215, 35%, 10%, 0.55);
            backdrop-filter: blur(2px);
        }
        .modal-shell {
            display: grid;
            grid-template-columns: 248px 1fr;
            max-height: 90vh;
        }
        @media (max-width: 760px) {
            .modal-shell { grid-template-columns: 1fr; max-height: 90vh; overflow-y: auto; }
        }
        .modal-aside {
            padding: 24px;
            background: var(--grey-100);
            display: flex;
            flex-direction: column;
            justify-content: flex-start;
            gap: 20px;
        }
        .modal-aside h3 {
            margin: 0 0 6px;
            font-size: 17px;
            font-weight: 700;
            letter-spacing: -0.015em;
        }
        .modal-aside p {
            margin: 0;
            font-size: 13px;
            line-height: 1.5;
            color: var(--grey-700);
        }
        .modal-main {
            background: var(--surface);
            padding: 24px;
            border-radius: 0 16px 16px 0;
            max-height: 90vh;
            overflow-y: auto;
        }
        .f-advanced {
            grid-column: 1 / -1;
            background: var(--well);
            border-radius: 10px;
            padding: 12px 14px;
        }
        .f-advanced summary {
            cursor: pointer;
            font-size: 13px;
            font-weight: 600;
            color: var(--grey-700);
            user-select: none;
            list-style: none;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .f-advanced summary::-webkit-details-marker { display: none; }
        .f-advanced summary::after {
            content: '▾';
            font-size: 12px;
            color: var(--grey-500);
            transition: transform 0.15s ease;
        }
        .f-advanced[open] summary::after { transform: rotate(180deg); }
        .f-advanced-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px 16px;
            margin-top: 14px;
            padding-top: 14px;
            border-top: 1px solid var(--grey-200);
        }
        @media (max-width: 560px) {
            .f-advanced-grid { grid-template-columns: 1fr; }
        }
        .swatch-row {
            display: flex;
            align-items: center;
            gap: 6px;
            margin-top: 4px;
        }
        .swatch-btn {
            width: 18px;
            height: 18px;
            border-radius: 50%;
            border: 2px solid #ffffff;
            box-shadow: 0 0 0 1px var(--grey-300);
            cursor: pointer;
            padding: 0;
        }
        @media (max-width: 760px) {
            .modal-main { border-radius: 0 0 16px 16px; max-height: none; overflow-y: visible; }
        }
        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 18px 16px;
        }
        @media (max-width: 560px) {
            .form-grid { grid-template-columns: 1fr; }
        }
        .f-group { display: flex; flex-direction: column; gap: 6px; }
        .f-group.full { grid-column: 1 / -1; }
        .f-group label {
            font-size: 13px;
            font-weight: 600;
            color: var(--grey-800);
        }
        .f-hint {
            font-size: 12px;
            color: var(--grey-500);
        }
        .check-row {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            font-weight: 500;
            color: var(--grey-800);
            cursor: pointer;
        }
        .modal-footer {
            margin-top: 22px;
            padding-top: 16px;
            border-top: 1px solid var(--grey-200);
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }

        /* Live Mini Preview inside Modal */
        .preview-box {
            background: var(--surface);
            border-radius: 12px;
            padding: 12px;
            box-shadow: var(--shadow-card);
        }
        .preview-label {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--grey-500);
            margin-bottom: 8px;
        }
        .pv-chat {
            border-radius: 10px;
            overflow: hidden;
            border: 1px solid var(--grey-200);
        }
        .pv-hdr {
            padding: 10px 12px;
            color: #ffffff;
            font-size: 13px;
            font-weight: 700;
        }
        .pv-body {
            padding: 10px;
            background: var(--grey-100);
            font-size: 12px;
            color: var(--grey-800);
        }
        .pv-bubble {
            background: #ffffff;
            padding: 8px 10px;
            border-radius: 8px;
            box-shadow: 0 1px 2px hsla(215, 25%, 15%, 0.06);
        }
        .log-filter-bar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }
        .log-preview {
            max-width: 440px;
            display: flex;
            flex-direction: column;
            gap: 4px;
            font-size: 13px;
        }
        .log-line {
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            word-break: break-word;
        }
        .log-role-tag {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            color: var(--grey-500);
            margin-right: 4px;
        }
        .pager {
            padding: 14px 20px;
            border-top: 1px solid var(--grey-200);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            font-size: 13px;
            color: var(--grey-700);
        }
        .detail-modal-body {
            padding: 24px;
            background: var(--surface);
            display: flex;
            flex-direction: column;
            gap: 18px;
            max-height: 82vh;
            overflow-y: auto;
        }
        .msg-item {
            border-radius: 10px;
            padding: 12px 14px;
            background: var(--well);
            font-size: 13px;
            white-space: pre-wrap;
            word-break: break-word;
        }
        .msg-item.is-assistant {
            background: var(--primary-100);
            color: var(--grey-900);
        }
        .msg-item.is-system {
            background: hsl(212, 24%, 92%);
            color: var(--grey-700);
        }
        .msg-item-role {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--grey-500);
            margin-bottom: 4px;
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { transition: none !important; }
        }
    </style>
</head>
<body>
    @php
        $totalPool = $poolKeys->count();
        $activePool = $poolKeys->where('status', 'active')->count();
        $activeWidgets = $widgets->where('is_active', true)->count();
        $todayWidgetReq = $widgets->sum('today_requests');
    @endphp

    <header class="topbar">
        <div class="topbar-inner">
            <div class="brand">
                <div class="brand-mark" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2L2 7l10 5 10-5-10-5z"/><path d="M2 17l10 5 10-5"/><path d="M2 12l10 5 10-5"/></svg>
                </div>
                <span class="brand-title">Workers AI Gateway</span>
                <span class="model-pill">
                    @if ($poolStrategy === 'local_only')
                        🏠 {{ $localAi['model_id'] }} ({{ $localAi['engine'] }})
                    @elseif ($poolStrategy === 'smart_balance_fallback')
                        🛡️ {{ $defaultModel }} + Local Fallback
                    @else
                        {{ $defaultModel }}
                    @endif
                </span>
            </div>

            <div class="topbar-right">
                <span class="admin-user">{{ session('admin_email') }}</span>
                <a class="btn btn-secondary btn-sm" href="{{ route('demo') }}" target="_blank">Mở /demo ↗</a>
                <form method="POST" action="{{ route('admin.logout') }}" style="margin:0">
                    @csrf
                    <button class="btn btn-ghost btn-sm" type="submit">Đăng xuất</button>
                </form>
            </div>
        </div>
    </header>

    <main class="page">
        <div class="page-head">
            <div>
                <h1>Quản lý Key &amp; CDN Chat AI</h1>
                <p>Cấp mã nhúng JS cho từng website, khóa theo domain và theo dõi pool tài khoản Cloudflare từ <code class="inline-code">.env</code>.</p>
            </div>
            <button type="button" class="btn btn-primary btn-md" onclick="openCreateModal()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                Tạo Key CDN mới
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

        {{-- KPI Summary Strip --}}
        <section class="kpi-grid" aria-label="Thống kê nhanh">
            <div class="kpi-card">
                <span class="kpi-label">AI Key Pool (.env)</span>
                <span class="kpi-value num">{{ $activePool }} <span style="font-size:16px;font-weight:500;color:var(--grey-500)">/ {{ $totalPool }} active</span></span>
                <div class="prog-track" aria-label="Phần trăm đã dùng trung bình toàn bộ pool">
                    <div
                        class="prog-fill {{ $poolUsage['percent'] >= 100 ? 'is-full' : ($poolUsage['percent'] >= 75 ? 'is-warn' : '') }}"
                        style="width: {{ max(0, min(100, $poolUsage['percent'])) }}%"
                    ></div>
                </div>
                <span class="kpi-sub num">
                    @if ($poolUsage['cloudflare_keys'] > 0)
                        CF ({{ $poolUsage['cloudflare_keys'] }}): <strong>{{ number_format($poolUsage['neurons_used'], 1) }}</strong>/{{ number_format($poolUsage['neurons_limit']) }} n
                    @endif
                    @if ($poolUsage['groq_keys'] > 0)
                        @if ($poolUsage['cloudflare_keys'] > 0) · @endif
                        Groq ({{ $poolUsage['groq_keys'] }}): <strong>{{ number_format($poolUsage['groq_used']) }}</strong>/{{ number_format($poolUsage['groq_limit']) }} req · {{ number_format($poolUsage['groq_tokens_used']) }}/{{ number_format($poolUsage['groq_tokens_limit']) }} tok
                    @endif
                    · TB <strong>{{ $poolUsage['percent'] }}%</strong>
                </span>
            </div>
            <div class="kpi-card">
                <span class="kpi-label">Website Nhúng CDN</span>
                <span class="kpi-value num">{{ $activeWidgets }} <span style="font-size:16px;font-weight:500;color:var(--grey-500)">/ {{ $widgets->count() }} đang bật</span></span>
                <span class="kpi-sub num">{{ number_format($todayWidgetReq) }} lượt hỏi đáp hôm nay</span>
            </div>
            <div class="kpi-card">
                <span class="kpi-label">Server API Tokens</span>
                <span class="kpi-value num">{{ $apiTokens->count() }}</span>
                <span class="kpi-sub">Endpoint <code class="inline-code">POST /api/chat/completions</code></span>
            </div>
        </section>

        {{-- Section 0: Proactive Gateway Control & Self-Hosted Local Model --}}
        @php
            $diag = $localAi['diagnostics'];
            $vietnixInstallCmd = "mkdir -p storage/app/local-ai/bin storage/app/local-ai/models storage/app/local-ai/tmp && \\\n"
                ."ASSET=$(curl -fsSL https://api.github.com/repos/ggml-org/llama.cpp/releases/latest | /opt/alt/python311/bin/python3 -c 'import sys,json; print(next(a[\"browser_download_url\"] for a in json.load(sys.stdin)[\"assets\"] if \"bin-ubuntu-x64\" in a[\"browser_download_url\"] and \"vulkan\" not in a[\"browser_download_url\"] and \"cuda\" not in a[\"browser_download_url\"]))') && \\\n"
                ."curl -fL -o storage/app/local-ai/tmp/pkg \"\$ASSET\" && \\\n"
                ."if [[ \"\$ASSET\" == *.zip ]]; then /opt/alt/python311/bin/python3 -m zipfile -e storage/app/local-ai/tmp/pkg storage/app/local-ai/bin; else tar -xzf storage/app/local-ai/tmp/pkg -C storage/app/local-ai/bin; fi && \\\n"
                ."rm -f storage/app/local-ai/tmp/pkg && \\\n"
                ."ln -sf \"\$(find storage/app/local-ai/bin -name llama-cli -type f | head -n 1)\" storage/app/local-ai/bin/llama-cli && \\\n"
                ."chmod +x storage/app/local-ai/bin/llama-cli && \\\n"
                ."curl -fL -o storage/app/local-ai/models/model.gguf https://huggingface.co/bartowski/SmolLM2-135M-Instruct-GGUF/resolve/main/SmolLM2-135M-Instruct-Q4_K_M.gguf";
        @endphp
        <section class="card" id="local-ai-section">
            <div class="card-head">
                <div>
                    <h2>Chủ động Điều Phối &amp; Model Nhà Làm ({{ $localAi['model_id'] }})</h2>
                    <p class="card-sub">
                        CRM chỉ cần giữ nguyên <code class="inline-code">model: default</code> — toàn quyền chuyển giữa <strong>Pool Cloudflare/Groq</strong> và <strong>Model Nhà Làm</strong> tại đây, gọi thoải mái không giới hạn quota.
                    </p>
                </div>
                <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                    @if ($poolStrategy === 'local_only')
                        <span class="pill pill-ok">● Đang chạy: Model Nhà Làm 100%</span>
                    @elseif ($poolStrategy === 'smart_balance_fallback')
                        <span class="pill pill-cf">● Pool + Tự cứu Nhà Làm</span>
                    @else
                        <span class="pill pill-neutral">● Đang chạy: {{ $poolStrategy }}</span>
                    @endif
                    <span class="pill {{ $diag['llama_ready'] ? 'pill-ok' : 'pill-warn' }}">
                        {{ $diag['llama_ready'] ? 'llama.cpp: Sẵn sàng ('.$diag['model_size_mb'].' MB)' : 'llama.cpp: Chưa cài (dùng Pure-PHP)' }}
                    </span>
                </div>
            </div>

            <div class="card-body two-col">
                <form method="POST" action="{{ route('admin.local.update') }}" style="display:flex;flex-direction:column;gap:14px;">
                    @csrf
                    <div class="f-group">
                        <label for="local-strategy">Chế độ nhận request từ CRM (<code class="inline-code">model=default</code>)</label>
                        <select id="local-strategy" name="strategy" class="input-well">
                            <option value="local_only" @selected($poolStrategy === 'local_only')>🏠 Chỉ dùng Model Nhà Làm (Không tốn 1 key CF/Groq nào)</option>
                            <option value="smart_balance_fallback" @selected($poolStrategy === 'smart_balance_fallback')>🛡️ Pool CF/Groq trước -> Tự cứu sang Nhà Làm khi hết key</option>
                            <option value="smart_balance" @selected($poolStrategy === 'smart_balance')>Smart Balance (Chỉ Pool CF + Groq)</option>
                            <option value="groq_first" @selected($poolStrategy === 'groq_first')>Groq First (Nhanh nhất trước)</option>
                            <option value="cloudflare_first" @selected($poolStrategy === 'cloudflare_first')>Cloudflare First (Dự phòng Groq)</option>
                            <option value="round_robin" @selected($poolStrategy === 'round_robin')>Round-Robin (Xoay tuần tự)</option>
                        </select>
                        <span class="f-hint">Hoặc CRM có thể gọi trực tiếp tên model <code class="inline-code">{{ $localAi['model_id'] }}</code>, <code class="inline-code">local-php</code>, <code class="inline-code">local-llama</code> bất cứ lúc nào.</span>
                    </div>

                    <div class="f-group">
                        <label for="local-engine">Lõi Model Nhà Làm (Engine nội bộ)</label>
                        <select id="local-engine" name="engine" class="input-well">
                            <option value="php_rag" @selected($localAi['engine'] === 'php_rag')>⚡ Pure-PHP Satek Engine (&lt;30ms, RAM ~5MB, chuẩn Q&amp;A + RAG + Lead JSON)</option>
                            <option value="llama_cpp" @selected($localAi['engine'] === 'llama_cpp')>🧠 Local C++ llama.cpp trên Host Vietnix (Tự fallback về PHP nếu thiếu binary/GGUF)</option>
                        </select>
                    </div>

                    <details class="f-advanced">
                        <summary>Cấu hình nâng cao: Kiến thức dự phòng &amp; Đường dẫn llama.cpp</summary>
                        <div class="f-advanced-grid">
                            <div class="f-group full">
                                <label for="local-knowledge">Kiến thức mặc định (dùng khi caller không gửi &lt;knowledge_base&gt;)</label>
                                <textarea id="local-knowledge" name="default_knowledge" class="input-well" rows="4" placeholder="# Bảng giá dịch vụ&#10;Gói Starter 299k/tháng...">{{ $localAi['default_knowledge'] }}</textarea>
                            </div>
                            <div class="f-group">
                                <label for="local-bin">Đường dẫn <code class="inline-code">llama-cli</code></label>
                                <input id="local-bin" type="text" name="llama_bin" class="input-well mono" value="{{ $diag['binary_path'] }}">
                                <span class="f-hint">Trạng thái: {{ $diag['binary_executable'] ? '✓ Có file thực thi' : '✕ Chưa thấy file' }} · proc_open: {{ $diag['proc_open_enabled'] ? 'Mở' : 'Bị khóa' }}</span>
                            </div>
                            <div class="f-group">
                                <label for="local-model">Đường dẫn Model <code class="inline-code">.gguf</code></label>
                                <input id="local-model" type="text" name="llama_model" class="input-well mono" value="{{ $diag['model_path'] }}">
                                <span class="f-hint">Trạng thái: {{ $diag['model_exists'] ? '✓ '.$diag['model_size_mb'].' MB' : '✕ Chưa tải model' }}</span>
                            </div>
                            <div class="f-group full">
                                <label>Lệnh cài nhanh <code class="inline-code">llama-cli</code> + <code class="inline-code">SmolLM2-135M</code> (~105 MB) trên Terminal Vietnix</label>
                                <div class="token-reveal" style="align-items:flex-start;">
                                    <code class="mono" id="vietnix-llama-cmd" style="white-space:pre-wrap;word-break:break-all;font-size:11px;">{{ $vietnixInstallCmd }}</code>
                                    <button type="button" class="btn btn-secondary btn-sm" onclick="copyText(document.getElementById('vietnix-llama-cmd').textContent, this)">Copy Lệnh</button>
                                </div>
                            </div>
                        </div>
                    </details>

                    <div>
                        <button type="submit" class="btn btn-primary btn-md">Lưu cấu hình chủ động</button>
                    </div>
                </form>

                <div style="background:var(--well);border-radius:10px;padding:16px;display:flex;flex-direction:column;gap:12px;">
                    <div>
                        <strong style="font-size:14px;">Test thử Model Nhà Làm (giả lập CRM gọi <code class="inline-code">model=default</code>)</strong>
                        <p class="card-sub" style="margin-top:2px;">Kiểm tra bóc tách Q&amp;A, bắt tên/SĐT và JSON Schema <code class="inline-code">chat_response</code> ngay tại đây.</p>
                    </div>

                    <div class="f-group">
                        <label for="test-local-msg">Tin nhắn khách hàng</label>
                        <input id="test-local-msg" type="text" class="input-well" value="Chào shop, mình tên Hùng SĐT 0912345678, bên bạn giá gói thiết kế web thế nào?">
                    </div>

                    <div class="f-group">
                        <label for="test-local-sys">System Prompt giả lập từ CRM (tùy chọn)</label>
                        <textarea id="test-local-sys" class="input-well mono" rows="4" style="font-size:11.5px;">Bạn là: Trợ lý tư vấn Satek.
Cách xưng hô với khách hàng: Em - Anh/Chị
# HÀNH VI KHI KHÔNG TÌM THẤY DỮ LIỆU
- Nếu không tìm thấy thông tin phù hợp, hãy thông báo lịch sự và chờ nhân viên hỗ trợ liên hệ lại.
# CÂU HỎI THƯỜNG GẶP (Q&A)
<qna_list>
- Q: Giá gói thiết kế website bên bạn thế nào?
  A: Gói thiết kế web chuẩn SEO bên em hiện từ 4.900.000đ trọn gói năm đầu ạ.
</qna_list></textarea>
                    </div>

                    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">
                        <label class="check-row">
                            <input type="checkbox" id="test-local-satek" checked>
                            <span>Trả chuẩn JSON Schema CRM</span>
                        </label>
                        <button type="button" class="btn btn-secondary btn-sm" id="test-local-btn" onclick="runLocalAiTest()">Chạy Test Ngay →</button>
                    </div>

                    <pre id="test-local-output" class="mono" style="margin:0;background:#0f172a;color:#e2e8f0;padding:12px;border-radius:8px;font-size:11.5px;white-space:pre-wrap;word-break:break-word;display:none;"></pre>
                </div>
            </div>
        </section>

        {{-- Section 1: Website CDN Embed Keys --}}
        <section class="card">
            <div class="card-head">
                <div>
                    <h2>Key nhúng CDN cho Website</h2>
                    <p class="card-sub">Mỗi website có mã <code class="inline-code">data-code</code> riêng, whitelist domain, prompt và giới hạn ngày độc lập.</p>
                </div>
            </div>

            @if ($widgets->isEmpty())
                <div class="empty">
                    <div class="empty-icon" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                    </div>
                    <h3>Chưa có Key CDN nào</h3>
                    <p>Tạo key đầu tiên để lấy đoạn thẻ script nhúng khung chat AI vào website của bạn.</p>
                    <button type="button" class="btn btn-primary btn-sm" onclick="openCreateModal()">+ Tạo Key CDN đầu tiên</button>
                </div>
            @else
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Website &amp; Cấu hình</th>
                                <th>Mã nhúng CDN</th>
                                <th>Trạng thái</th>
                                <th class="th-num">Hôm nay / Tổng</th>
                                <th class="th-num">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($widgets as $w)
                                @php
                                    $widgetId = $w->resolvedWidgetId();
                                    $compactSnippet = '<script src="'.$baseUrl.'/cdn/widget.iife.js" data-code="'.$w->site_code.'" async></script>';
                                    $snippet = $compactSnippet;
                                    $widgetPayload = [
                                        'id' => $w->id,
                                        'name' => $w->name,
                                        'allowed_domains' => $w->allowed_domains,
                                        'allow_localhost' => $w->allow_localhost,
                                        'bot_name' => $w->bot_name,
                                        'welcome_message' => $w->welcome_message,
                                        'primary_color' => $w->primary_color,
                                        'position' => $w->position,
                                        'system_prompt' => $w->system_prompt,
                                        'reasoning_effort' => $w->reasoning_effort,
                                        'daily_limit' => $w->daily_limit,
                                        'is_active' => $w->is_active,
                                    ];
                                @endphp
                                <tr>
                                    <td>
                                        <div class="cell-title">
                                            <span style="width:10px;height:10px;border-radius:50%;background:{{ $w->primary_color }};display:inline-block;flex-shrink:0" aria-hidden="true"></span>
                                            <span>{{ $w->name }}</span>
                                        </div>
                                        <div class="cell-meta">
                                            Bot: <strong>{{ $w->bot_name }}</strong> · Effort: {{ $w->reasoning_effort }}
                                            <br>
                                            Domain: {{ $w->allowed_domains ?: ($w->allow_localhost ? 'chỉ localhost' : 'chưa đặt') }}
                                        </div>
                                    </td>
                                    <td>
                                        <div class="snippet-bar">
                                            <span class="snippet-text mono" title="{{ $snippet }}">{{ $compactSnippet }}</span>
                                            <button type="button" class="btn btn-secondary btn-sm" onclick="copyText(@js($snippet), this)">Copy JS</button>
                                        </div>
                                        <div class="cell-meta">
                                            Code: <code class="inline-code">{{ $w->site_code }}</code>
                                            · <a href="{{ route('demo', ['code' => $w->site_code]) }}" target="_blank" style="color:var(--primary-600);font-weight:600;text-decoration:none">Test /demo ↗</a>
                                        </div>
                                    </td>
                                    <td>
                                        @if ($w->is_active)
                                            <span class="pill pill-ok">✓ Hoạt động</span>
                                        @else
                                            <span class="pill pill-err">✕ Tạm tắt</span>
                                        @endif
                                    </td>
                                    <td class="td-num">
                                        <div style="font-weight:600;color:var(--grey-900)">
                                            {{ number_format($w->today_requests) }}
                                            <span style="font-weight:400;color:var(--grey-500)">/ {{ $w->daily_limit > 0 ? number_format($w->daily_limit) : '∞' }}</span>
                                        </div>
                                        <div class="cell-meta">Tổng: {{ number_format($w->request_count) }}</div>
                                    </td>
                                    <td class="td-num">
                                        <div class="row-actions">
                                            <button type="button" class="btn btn-secondary btn-sm" onclick="openEditModal(@js($widgetPayload))">Sửa</button>
                                            <form method="POST" action="{{ route('admin.widgets.toggle', $w) }}" style="margin:0">
                                                @csrf
                                                <button type="submit" class="btn btn-ghost btn-sm">{{ $w->is_active ? 'Tắt' : 'Bật' }}</button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.widgets.rotate', $w) }}" style="margin:0">
                                                @csrf
                                                <button type="submit" class="btn btn-ghost btn-sm" onclick="return confirm('Đổi mã nhúng mới cho {{ $w->name }}? Mã cũ sẽ ngưng hoạt động.')">Xoay mã</button>
                                            </form>
                                            <form method="POST" action="{{ route('admin.widgets.delete', $w) }}" style="margin:0">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-danger-ghost btn-sm" onclick="return confirm('Xóa key CDN {{ $w->name }}?')">Xóa</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        {{-- Section 2: Pool Keys (.env) + Server API Tokens --}}
        <div class="two-col">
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
                                <option value="smart_balance_fallback" @selected($poolStrategy === 'smart_balance_fallback')>Pool + Tự cứu Nhà Làm</option>
                                <option value="local_only" @selected($poolStrategy === 'local_only')>Chỉ Model Nhà Làm (100%)</option>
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
                        <p>Mở file <code class="inline-code">.env</code> và thêm dòng <code class="inline-code">KEY1=ACCOUNT_ID|API_TOKEN</code>.</p>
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

            <section class="card">
                <div class="card-head">
                    <div>
                        <h2>Server API Tokens (Add-on thay Gemini cho Satek-Manage-BE)</h2>
                        <p class="card-sub">Tạo token dán vào <code class="inline-code">AiConfig.api_key</code> bên Satek để gọi Cloudflare/Groq pool.</p>
                    </div>
                </div>
                <div class="card-body">
                    <div style="background:var(--well);border-radius:10px;padding:12px 14px;font-size:12.5px;line-height:1.65;margin-bottom:14px;color:var(--grey-700);">
                        <div><strong>Cách 1 — Thay thẳng Gemini (không đổi provider):</strong> <code class="inline-code">GEMINI_API={{ $baseUrl }}/v1beta</code></div>
                        <div><strong>Cách 2 — Dùng driver ChatGPT/OpenAI sẵn có:</strong> <code class="inline-code">CHATGPT_API={{ $baseUrl }}/api/v1</code> · Model: <code class="inline-code">@cf/openai/gpt-oss-120b</code></div>
                    </div>
                    <form method="POST" action="{{ route('admin.tokens.store') }}" class="inline-form">
                        @csrf
                        <input type="text" name="token_name" class="input-well" placeholder="Tên ứng dụng (vd: n8n, mobile-app)" required>
                        <button type="submit" class="btn btn-secondary btn-md" style="white-space:nowrap">+ Tạo Token</button>
                    </form>

                    @if ($apiTokens->isEmpty())
                        <p class="card-sub" style="padding:12px 0 4px">Chưa có API token nào được tạo.</p>
                    @else
                        <div class="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Tên Token</th>
                                        <th>Dùng gần nhất</th>
                                        <th class="th-num"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($apiTokens as $token)
                                        <tr>
                                            <td><strong>{{ $token->name }}</strong></td>
                                            <td class="cell-meta">{{ $token->last_used_at?->diffForHumans() ?? 'Chưa dùng' }}</td>
                                            <td class="td-num">
                                                <form method="POST" action="{{ route('admin.tokens.delete', $token->id) }}" style="margin:0">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-danger-ghost btn-sm" onclick="return confirm('Thu hồi token {{ $token->name }}?')">Thu hồi</button>
                                                </form>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </section>
        </div>

        {{-- Section 3: Request Logs (Full list + Prompt/Reply viewer) --}}
        <section class="card" id="logs-section">
            <div class="card-head">
                <div>
                    <h2>Nhật ký Request ({{ number_format($recentLogs->total()) }})</h2>
                    <p class="card-sub">Theo dõi toàn bộ câu hỏi, câu trả lời AI, tokens và Neurons theo giờ Việt Nam (GMT+7).</p>
                </div>
                <form method="GET" action="{{ route('admin.dashboard') }}#logs-section" class="log-filter-bar">
                    <input
                        type="text"
                        name="q"
                        value="{{ $logSearch }}"
                        class="input-well"
                        placeholder="Tìm nội dung hỏi/đáp, key..."
                        style="width:210px;padding:7px 10px;font-size:13px;"
                    >
                    <select name="status" class="input-well" style="width:auto;padding:7px 10px;font-size:13px;">
                        <option value="all" @selected($logStatus === 'all')>Tất cả trạng thái</option>
                        <option value="200" @selected($logStatus === '200')>200 OK</option>
                        <option value="error" @selected($logStatus === 'error')>Lỗi (!= 200)</option>
                    </select>
                    <select name="per_page" class="input-well" style="width:auto;padding:7px 10px;font-size:13px;">
                        <option value="all" @selected($logPerPage === 'all')>Hiện tất cả</option>
                        <option value="25" @selected($logPerPage === '25')>25 dòng</option>
                        <option value="50" @selected($logPerPage === '50')>50 dòng</option>
                        <option value="100" @selected($logPerPage === '100')>100 dòng</option>
                    </select>
                    <button type="submit" class="btn btn-secondary btn-sm">Lọc</button>
                    @if ($logSearch !== '' || $logStatus !== 'all')
                        <a href="{{ route('admin.dashboard') }}#logs-section" class="btn btn-ghost btn-sm">Xóa lọc</a>
                    @endif
                </form>
            </div>

            @if ($recentLogs->isEmpty())
                <div class="empty">
                    <h3>Không tìm thấy log nào</h3>
                    <p>Thử mở trang <code class="inline-code">/demo</code> gửi một câu hỏi hoặc xóa bộ lọc tìm kiếm.</p>
                </div>
            @else
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Thời gian (VN)</th>
                                <th>Nguồn &amp; Key</th>
                                <th>Nội dung (Hỏi → Đáp)</th>
                                <th>Trạng thái</th>
                                <th class="th-num">Tokens / Neurons</th>
                                <th class="th-num">Xử lý</th>
                                <th class="th-num">Chi tiết</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($recentLogs as $log)
                                @php
                                    $promptPreview = $log->latestUserPrompt();
                                    $replyPreview = $log->response_text ?? '';
                                    $logPayload = [
                                        'id' => $log->id,
                                        'time_vn' => $log->created_at?->timezone('Asia/Ho_Chi_Minh')->format('Y-m-d H:i:s'),
                                        'source' => $log->widgetClient ? ('CDN: '.$log->widgetClient->name) : ('API: '.($log->token_name ?? '—')),
                                        'cf_key' => $log->cf_key_label ?? '—',
                                        'model' => $log->model,
                                        'status_code' => $log->status_code,
                                        'prompt_tokens' => $log->prompt_tokens,
                                        'completion_tokens' => $log->completion_tokens,
                                        'total_tokens' => $log->total_tokens,
                                        'neurons' => $log->neurons,
                                        'duration_ms' => $log->duration_ms,
                                        'messages' => $log->request_messages ?? [],
                                        'response_text' => $log->response_text,
                                        'reasoning_text' => $log->reasoning_text,
                                        'error_message' => $log->error_message,
                                    ];
                                @endphp
                                <tr>
                                    <td class="cell-meta mono" style="white-space:nowrap" title="UTC: {{ $log->created_at?->toDateTimeString() }}">
                                        {{ $log->created_at?->timezone('Asia/Ho_Chi_Minh')->format('d/m H:i:s') }}
                                    </td>
                                    <td>
                                        <div>
                                            @if ($log->widgetClient)
                                                <span class="pill pill-neutral">CDN</span> <strong>{{ $log->widgetClient->name }}</strong>
                                            @else
                                                <span class="pill pill-neutral">API</span> <strong>{{ $log->token_name ?? '—' }}</strong>
                                            @endif
                                        </div>
                                        <div class="cell-meta">
                                            Key: <code class="inline-code">{{ $log->cf_key_label ?? '—' }}</code>
                                            @if ($log->cf_key_label && str_starts_with($log->cf_key_label, 'local:'))
                                                <span class="pill pill-ok" style="padding:1px 6px;font-size:10px">LOCAL</span>
                                            @elseif ($log->model && ! str_starts_with($log->model, '@cf/'))
                                                <span class="pill pill-groq" style="padding:1px 6px;font-size:10px">GROQ</span>
                                            @elseif ($log->cf_key_label)
                                                <span class="pill pill-cf" style="padding:1px 6px;font-size:10px">CF</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td>
                                        <div class="log-preview">
                                            @if ($promptPreview !== '')
                                                <div class="log-line"><span class="log-role-tag">Hỏi:</span>{{ $promptPreview }}</div>
                                            @endif
                                            @if ($replyPreview !== '')
                                                <div class="log-line" style="color:var(--grey-700)"><span class="log-role-tag">Đáp:</span>{{ $replyPreview }}</div>
                                            @elseif ($log->error_message)
                                                <div class="log-line" style="color:var(--err-fg)"><span class="log-role-tag">Lỗi:</span>{{ $log->error_message }}</div>
                                            @else
                                                <div class="cell-meta">(Log cũ chưa lưu nội dung chi tiết)</div>
                                            @endif
                                        </div>
                                    </td>
                                    <td>
                                        @if ($log->status_code === 200)
                                            <span class="pill pill-ok">✓ 200</span>
                                        @else
                                            <span class="pill pill-err">✕ {{ $log->status_code }}</span>
                                        @endif
                                    </td>
                                    <td class="td-num">
                                        @if ($log->total_tokens || $log->neurons !== null)
                                            <div>{{ $log->total_tokens ? number_format($log->total_tokens).' tok' : '—' }}</div>
                                            <div class="cell-meta">{{ $log->neurons !== null ? number_format($log->neurons, 2).' neurons' : '' }}</div>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="td-num">{{ number_format($log->duration_ms) }} ms</td>
                                    <td class="td-num">
                                        <button type="button" class="btn btn-secondary btn-sm" onclick="openLogModal(@js($logPayload))">Đọc</button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($recentLogs->hasPages())
                    <div class="pager">
                        <span>Đang xem {{ $recentLogs->firstItem() }}–{{ $recentLogs->lastItem() }} / {{ number_format($recentLogs->total()) }} dòng</span>
                        <div style="display:flex;gap:8px;">
                            @if ($recentLogs->onFirstPage())
                                <span class="btn btn-ghost btn-sm" style="opacity:0.4;pointer-events:none">← Trước</span>
                            @else
                                <a class="btn btn-secondary btn-sm" href="{{ $recentLogs->previousPageUrl() }}#logs-section">← Trước</a>
                            @endif
                            @if ($recentLogs->hasMorePages())
                                <a class="btn btn-secondary btn-sm" href="{{ $recentLogs->nextPageUrl() }}#logs-section">Sau →</a>
                            @else
                                <span class="btn btn-ghost btn-sm" style="opacity:0.4;pointer-events:none">Sau →</span>
                            @endif
                        </div>
                    </div>
                @endif
            @endif
        </section>
    </main>

    {{-- Create / Edit Widget Modal (2-column Refactoring UI layout + Live Preview) --}}
    <dialog class="modal" id="widget-modal" aria-labelledby="modal-title">
        <div class="modal-shell">
            <aside class="modal-aside">
                <div>
                    <h3 id="modal-title">Tạo Key CDN mới</h3>
                    <p id="modal-desc">Cấp mã nhúng cho một website, giới hạn domain được phép gọi và tùy chỉnh giao diện khung chat.</p>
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
                        <summary>Tùy chỉnh hiển thị khi nhúng độc lập (tùy chọn)</summary>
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
    <dialog class="modal" id="log-detail-modal" aria-labelledby="log-modal-title">
        <div class="card-head" style="background:var(--surface)">
            <div>
                <h2 id="log-modal-title">Chi tiết Request</h2>
                <p class="card-sub" id="log-modal-meta"></p>
            </div>
            <button type="button" class="btn btn-secondary btn-sm" onclick="document.getElementById('log-detail-modal').close()">Đóng</button>
        </div>
        <div class="detail-modal-body">
            <div>
                <div style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--grey-500);margin-bottom:8px;">
                    Messages gửi lên
                </div>
                <div id="log-modal-messages" style="display:flex;flex-direction:column;gap:8px;"></div>
            </div>

            <div>
                <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;">
                    <span style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--grey-500);">
                        Câu trả lời của AI
                    </span>
                    <button type="button" class="btn btn-secondary btn-sm" id="log-copy-reply">Copy câu trả lời</button>
                </div>
                <div class="msg-item is-assistant" id="log-modal-reply"></div>
            </div>

            <details id="log-reasoning-wrap" style="display:none">
                <summary style="cursor:pointer;font-size:13px;font-weight:600;color:var(--primary-600)">Xem phần suy luận nội bộ (Reasoning)</summary>
                <div class="msg-item" id="log-modal-reasoning" style="margin-top:8px;"></div>
            </details>

            <div id="log-error-wrap" style="display:none">
                <div style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--err-fg);margin-bottom:6px;">Lỗi</div>
                <div class="alert alert-err" id="log-modal-error"></div>
            </div>
        </div>
    </dialog>

    <script>
        var modal = document.getElementById('widget-modal');
        var logModal = document.getElementById('log-detail-modal');
        var form = document.getElementById('widget-form');

        function copyText(text, btn) {
            navigator.clipboard.writeText(String(text).trim()).then(function () {
                var prev = btn.textContent;
                btn.textContent = 'Đã copy ✓';
                setTimeout(function () { btn.textContent = prev; }, 1400);
            });
        }

        function setBrandPreset(color) {
            document.getElementById('f-color').value = color;
            syncPreview();
        }

        function syncPreview() {
            var color = document.getElementById('f-color').value || '#2563eb';
            document.getElementById('pv-hdr').textContent = document.getElementById('f-bot-name').value || 'Trợ lý AI';
            document.getElementById('pv-hdr').style.background = color;
            document.getElementById('pv-welcome').textContent = document.getElementById('f-welcome').value || 'Xin chào!';
        }

        function openCreateModal() {
            document.getElementById('modal-title').textContent = 'Tạo Key CDN mới';
            document.getElementById('modal-desc').textContent = 'Cấp mã nhúng dán thẳng vào website hoặc FE, sử dụng pool Cloudflare + Groq của server này.';
            document.getElementById('modal-submit').textContent = 'Tạo Key CDN';
            form.action = @json(route('admin.widgets.store'));
            document.getElementById('form-method').value = 'POST';
            document.getElementById('active-row').style.display = 'none';
            document.getElementById('f-advanced').open = false;

            document.getElementById('f-name').value = '';
            document.getElementById('f-domains').value = '';
            document.getElementById('f-prompt').value = '';
            document.getElementById('f-effort').value = 'low';
            document.getElementById('f-limit').value = '500';
            document.getElementById('f-localhost').checked = true;
            document.getElementById('f-active').checked = true;
            document.getElementById('f-bot-name').value = 'Trợ lý AI';
            document.getElementById('f-color').value = '#2563eb';
            document.getElementById('f-welcome').value = 'Xin chào! Tôi có thể giúp gì cho bạn hôm nay?';
            document.getElementById('f-position').value = 'bottom-right';

            syncPreview();
            modal.showModal();
        }

        function openEditModal(w) {
            document.getElementById('modal-title').textContent = 'Sửa cấu hình: ' + w.name;
            document.getElementById('modal-desc').textContent = 'Cập nhật domain được phép, prompt AI hoặc giới hạn câu hỏi trong ngày.';
            document.getElementById('modal-submit').textContent = 'Lưu thay đổi';
            form.action = @json(url('/admin/widgets')) + '/' + w.id;
            document.getElementById('form-method').value = 'PUT';
            document.getElementById('active-row').style.display = 'flex';
            document.getElementById('f-advanced').open = false;

            document.getElementById('f-name').value = w.name || '';
            document.getElementById('f-domains').value = w.allowed_domains || '';
            document.getElementById('f-prompt').value = w.system_prompt || '';
            document.getElementById('f-effort').value = w.reasoning_effort || 'low';
            document.getElementById('f-limit').value = w.daily_limit ?? 500;
            document.getElementById('f-localhost').checked = !!w.allow_localhost;
            document.getElementById('f-active').checked = !!w.is_active;
            document.getElementById('f-bot-name').value = w.bot_name || 'Trợ lý AI';
            document.getElementById('f-color').value = w.primary_color || '#2563eb';
            document.getElementById('f-welcome').value = w.welcome_message || 'Xin chào! Tôi có thể giúp gì cho bạn hôm nay?';
            document.getElementById('f-position').value = w.position === 'bottom-left' ? 'bottom-left' : 'bottom-right';

            syncPreview();
            modal.showModal();
        }

        function closeModal() {
            modal.close();
        }

        modal.addEventListener('click', function (e) {
            if (e.target === modal) closeModal();
        });

        logModal.addEventListener('click', function (e) {
            if (e.target === logModal) logModal.close();
        });

        function openLogModal(log) {
            document.getElementById('log-modal-title').textContent = 'Request #' + log.id + ' · ' + log.source;
            var metaParts = [
                log.time_vn ? ('VN: ' + log.time_vn) : null,
                'Key: ' + log.cf_key,
                'Status: ' + log.status_code,
                log.total_tokens ? ('Tokens: ' + log.total_tokens + ' (' + (log.prompt_tokens || 0) + ' in / ' + (log.completion_tokens || 0) + ' out)') : null,
                log.neurons !== null ? ('Neurons: ' + Number(log.neurons).toFixed(2)) : null,
                'Latency: ' + log.duration_ms + ' ms'
            ].filter(Boolean);
            document.getElementById('log-modal-meta').textContent = metaParts.join(' · ');

            var msgsContainer = document.getElementById('log-modal-messages');
            msgsContainer.innerHTML = '';
            if (Array.isArray(log.messages) && log.messages.length > 0) {
                log.messages.forEach(function (m) {
                    var box = document.createElement('div');
                    var role = (m && m.role) ? String(m.role) : 'user';
                    box.className = 'msg-item' + (role === 'system' ? ' is-system' : '');

                    var roleEl = document.createElement('div');
                    roleEl.className = 'msg-item-role';
                    roleEl.textContent = role;

                    var contentEl = document.createElement('div');
                    var rawContent = m ? m.content : '';
                    contentEl.textContent = typeof rawContent === 'string' ? rawContent : JSON.stringify(rawContent, null, 2);

                    box.appendChild(roleEl);
                    box.appendChild(contentEl);
                    msgsContainer.appendChild(box);
                });
            } else {
                var emptyBox = document.createElement('div');
                emptyBox.className = 'msg-item';
                emptyBox.textContent = '(Log cũ trước khi bật lưu nội dung)';
                msgsContainer.appendChild(emptyBox);
            }

            var replyBox = document.getElementById('log-modal-reply');
            var replyText = log.response_text || '(Không có nội dung phản hồi)';
            replyBox.textContent = replyText;

            var copyBtn = document.getElementById('log-copy-reply');
            copyBtn.onclick = function () {
                copyText(replyText, copyBtn);
            };

            var rWrap = document.getElementById('log-reasoning-wrap');
            if (log.reasoning_text) {
                rWrap.style.display = 'block';
                rWrap.open = false;
                document.getElementById('log-modal-reasoning').textContent = log.reasoning_text;
            } else {
                rWrap.style.display = 'none';
            }

            var eWrap = document.getElementById('log-error-wrap');
            if (log.error_message) {
                eWrap.style.display = 'block';
                document.getElementById('log-modal-error').textContent = log.error_message;
            } else {
                eWrap.style.display = 'none';
            }

            logModal.showModal();
        }

        async function runLocalAiTest() {
            var btn = document.getElementById('test-local-btn');
            var out = document.getElementById('test-local-output');
            btn.disabled = true;
            btn.textContent = 'Đang chạy...';
            out.style.display = 'block';
            out.textContent = 'Đang gọi LocalGatewayService...';

            try {
                var res = await fetch(@json(route('admin.local.test')), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': @json(csrf_token()),
                    },
                    body: JSON.stringify({
                        message: document.getElementById('test-local-msg').value,
                        system_prompt: document.getElementById('test-local-sys').value,
                        engine: document.getElementById('local-engine').value,
                        simulate_satek: document.getElementById('test-local-satek').checked,
                    }),
                });
                var data = await res.json();
                out.textContent = JSON.stringify(data, null, 2);
            } catch (err) {
                out.textContent = 'Lỗi test: ' + (err && err.message ? err.message : String(err));
            } finally {
                btn.disabled = false;
                btn.textContent = 'Chạy Test Ngay →';
            }
        }
    </script>
</body>
</html>
