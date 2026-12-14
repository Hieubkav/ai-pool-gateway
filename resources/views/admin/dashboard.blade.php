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
                <span class="model-pill">{{ $defaultModel }}</span>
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

        {{-- Section 1: Website CDN Embed Keys --}}
        @include('admin.partials.widgets')

        {{-- Section 2: Pool Keys (.env) + Server API Tokens --}}
        <div class="two-col">
            @include('admin.partials.pool')
            @include('admin.partials.tokens')
        </div>

        {{-- Section 3: Request Logs --}}
        @include('admin.partials.logs')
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
    </script>
</body>
</html>
