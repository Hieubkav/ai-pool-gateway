<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin · Workers AI Gateway</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        :root {
            /* Cool Grey Ramp (RUI-065, RUI-072) */
            --grey-900: hsl(215, 28%, 14%);
            --grey-800: hsl(215, 22%, 24%);
            --grey-700: hsl(215, 16%, 36%);
            --grey-500: hsl(215, 14%, 48%);
            --grey-400: hsl(215, 16%, 64%);
            --grey-300: hsl(214, 22%, 86%);
            --grey-200: hsl(214, 26%, 92%);
            --grey-100: hsl(214, 30%, 96%);
            --canvas: hsl(214, 32%, 98%);
            --sidebar-bg: hsl(214, 26%, 96%);
            --surface: #ffffff;
            --well: hsl(214, 28%, 96%);

            /* Primary Blue-Indigo Ramp (RUI-064) */
            --primary-900: hsl(230, 58%, 24%);
            --primary-700: hsl(230, 68%, 42%);
            --primary-600: hsl(230, 68%, 48%);
            --primary-500: hsl(230, 70%, 54%);
            --primary-100: hsl(228, 92%, 96%);

            /* Flipped-Contrast Semantic Pills (RUI-075, RUI-077) */
            --ok-bg: hsl(146, 70%, 94%);
            --ok-fg: hsl(146, 68%, 18%);
            --ok-dot: hsl(146, 60%, 38%);
            --warn-bg: hsl(44, 94%, 92%);
            --warn-fg: hsl(32, 82%, 22%);
            --warn-dot: hsl(36, 86%, 46%);
            --err-bg: hsl(356, 84%, 95%);
            --err-fg: hsl(356, 70%, 26%);
            --err-accent: hsl(356, 72%, 48%);

            --cf-bg: hsl(212, 92%, 94%);
            --cf-fg: hsl(215, 72%, 26%);
            --groq-bg: hsl(24, 96%, 94%);
            --groq-fg: hsl(22, 82%, 26%);

            --radius-sm: 6px;
            --radius-md: 8px;
            --radius-lg: 12px;

            /* 2-layer Shadows (RUI-086, RUI-122) */
            --shadow-card: 0 1px 2px hsla(215, 25%, 15%, 0.05), 0 4px 12px hsla(215, 25%, 15%, 0.04);
            --shadow-btn: inset 0 1px 0 hsla(224, 100%, 88%, 0.35), 0 1px 2px hsla(215, 30%, 15%, 0.16);
            --shadow-modal: 0 20px 50px hsla(215, 35%, 12%, 0.24);
        }

        body {
            margin: 0;
            background: var(--canvas);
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

        /* Top Brand Accent Bar (RUI-113) */
        .accent-bar {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--primary-500), hsl(252, 74%, 60%));
            z-index: 40;
        }

        /* App Shell: Fixed 236px Sidebar + Fluid Main (RUI-039) */
        .app-shell {
            display: grid;
            grid-template-columns: 236px minmax(0, 1fr);
            min-height: 100vh;
            padding-top: 3px;
        }

        .sidebar {
            background: var(--sidebar-bg);
            border-right: 1px solid var(--grey-200);
            padding: 18px 12px 16px;
            display: flex;
            flex-direction: column;
            gap: 18px;
            position: sticky;
            top: 3px;
            height: calc(100vh - 3px);
            overflow-y: auto;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 4px 10px;
        }
        .brand-mark {
            width: 32px;
            height: 32px;
            border-radius: var(--radius-md);
            background: var(--primary-500);
            color: #ffffff;
            display: grid;
            place-items: center;
            box-shadow: var(--shadow-btn);
            flex-shrink: 0;
        }
        .brand-meta { min-width: 0; }
        .brand-title {
            display: block;
            font-size: 15px;
            font-weight: 700;
            letter-spacing: -0.015em;
            color: var(--grey-900);
            line-height: 1.25;
        }
        .brand-model {
            display: block;
            font-size: 12px;
            color: var(--grey-500);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 155px;
        }

        .nav-group {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }
        .nav-section-label {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: var(--grey-500);
            padding: 0 12px 6px;
        }
        .nav-item {
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            padding: 9px 12px;
            border: 0;
            border-left: 3px solid transparent;
            border-radius: var(--radius-md);
            background: transparent;
            color: var(--grey-700);
            font-family: inherit;
            font-size: 14px;
            font-weight: 500;
            text-align: left;
            cursor: pointer;
            transition: background-color 140ms ease, color 140ms ease;
        }
        .nav-item:hover {
            background: hsla(215, 25%, 15%, 0.04);
            color: var(--grey-900);
        }
        .nav-item:focus-visible {
            outline: 2px solid var(--primary-500);
            outline-offset: -2px;
        }
        .nav-item[aria-selected="true"] {
            background: var(--surface);
            color: var(--primary-700);
            font-weight: 600;
            border-left-color: var(--primary-500);
            box-shadow: 0 1px 2px hsla(215, 25%, 15%, 0.05);
        }
        .nav-item-left {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
        }
        .nav-icon {
            width: 16px;
            height: 16px;
            flex-shrink: 0;
            opacity: 0.72;
        }
        .nav-item[aria-selected="true"] .nav-icon { opacity: 1; color: var(--primary-600); }
        .nav-count {
            font-size: 12px;
            font-weight: 600;
            color: var(--grey-500);
            background: var(--grey-200);
            padding: 1px 7px;
            border-radius: 999px;
            flex-shrink: 0;
        }
        .nav-item[aria-selected="true"] .nav-count {
            background: var(--primary-100);
            color: var(--primary-900);
        }

        .sidebar-quota {
            margin-top: auto;
            width: 100%;
            text-align: left;
            font-family: inherit;
            background: var(--surface);
            border: 1px solid var(--grey-200);
            border-radius: var(--radius-md);
            padding: 11px 12px;
            display: flex;
            flex-direction: column;
            gap: 8px;
            box-shadow: 0 1px 2px hsla(215, 25%, 15%, 0.04);
            cursor: pointer;
            transition: border-color 140ms ease, box-shadow 140ms ease;
        }
        .sidebar-quota:hover {
            border-color: var(--primary-500);
            box-shadow: 0 2px 6px hsla(215, 25%, 15%, 0.06);
        }
        .sidebar-quota:focus-visible {
            outline: 2px solid var(--primary-500);
            outline-offset: 1px;
        }
        .sq-head {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: 6px;
        }
        .sq-title {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--grey-500);
        }
        .sq-pct {
            font-size: 14px;
            font-weight: 700;
            color: var(--grey-900);
            letter-spacing: -0.02em;
        }
        .sq-rows {
            display: flex;
            flex-direction: column;
            gap: 6px;
            padding-top: 6px;
            border-top: 1px solid var(--grey-100);
        }
        .sq-metric {
            display: flex;
            flex-direction: column;
            gap: 1px;
        }
        .sq-metric-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 6px;
            font-size: 11px;
            color: var(--grey-500);
        }
        .sq-metric-val {
            font-size: 12px;
            color: var(--grey-500);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .sq-metric-val strong {
            color: var(--grey-900);
            font-weight: 600;
        }

        .sidebar-footer {
            margin-top: 12px;
            padding-top: 12px;
            border-top: 1px solid var(--grey-200);
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .admin-account {
            padding: 0 10px;
            font-size: 12px;
            color: var(--grey-500);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .sidebar-links {
            display: flex;
            align-items: center;
            gap: 6px;
            padding: 0 6px;
        }

        /* Main Workspace */
        .main-wrap {
            min-width: 0;
            padding: 28px 32px 64px;
        }
        .main-inner {
            max-width: 1080px;
            margin: 0 auto;
            display: flex;
            flex-direction: column;
            gap: 24px;
        }

        /* Mobile Topbar + Tabs (< 960px, RUI-037, RUI-110) */
        .mobile-header {
            display: none;
            background: var(--surface);
            border-bottom: 1px solid var(--grey-200);
            position: sticky;
            top: 3px;
            z-index: 25;
        }
        .mobile-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 12px 16px 8px;
        }
        .mobile-tabs {
            display: flex;
            gap: 4px;
            overflow-x: auto;
            padding: 0 12px;
            scrollbar-width: none;
        }
        .mobile-tabs::-webkit-scrollbar { display: none; }
        .mobile-tab {
            border: 0;
            border-bottom: 2px solid transparent;
            background: transparent;
            color: var(--grey-700);
            font-family: inherit;
            font-size: 12px;
            font-weight: 500;
            padding: 9px 10px;
            white-space: nowrap;
            cursor: pointer;
        }
        .mobile-tab[aria-selected="true"] {
            color: var(--primary-700);
            font-weight: 600;
            border-bottom-color: var(--primary-500);
        }

        @media (max-width: 960px) {
            .app-shell { grid-template-columns: 1fr; }
            .sidebar { display: none; }
            .mobile-header { display: block; }
            .main-wrap { padding: 20px 16px 48px; }
        }

        /* Page Header */
        .page-head {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
        }
        .page-head h1 {
            margin: 0 0 2px;
            font-size: 24px;
            font-weight: 700;
            letter-spacing: -0.025em;
            color: var(--grey-900);
        }
        .page-head p {
            margin: 0;
            font-size: 14px;
            color: var(--grey-500);
            max-width: 62ch;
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
        .btn-sm { font-size: 12px; padding: 6px 10px; border-radius: var(--radius-sm); }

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
            box-shadow: 0 1px 2px hsla(215, 25%, 15%, 0.04);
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

        /* Alerts (RUI-111) */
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
            border-left: 4px solid var(--ok-dot);
        }
        .alert-err {
            background: var(--err-bg);
            color: var(--err-fg);
            border-left: 4px solid var(--err-accent);
        }
        .token-reveal {
            background: var(--grey-900);
            color: hsl(194, 88%, 74%);
            border-radius: var(--radius-md);
            padding: 10px 14px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }

        /* KPI Strip (4 balanced cards, RUI-035, RUI-060) */
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
        }
        @media (max-width: 1080px) {
            .kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 520px) {
            .kpi-grid { grid-template-columns: 1fr; }
        }
        .kpi-card {
            background: var(--surface);
            border-radius: var(--radius-lg);
            padding: 16px 20px;
            box-shadow: var(--shadow-card);
            display: flex;
            flex-direction: column;
            gap: 6px;
            text-align: left;
            border: 0;
            font-family: inherit;
        }
        .kpi-card.is-clickable {
            cursor: pointer;
            transition: transform 140ms ease, box-shadow 140ms ease;
        }
        .kpi-card.is-clickable:hover {
            transform: translateY(-1px);
            box-shadow: 0 2px 4px hsla(215, 25%, 15%, 0.06), 0 8px 20px hsla(215, 25%, 15%, 0.06);
        }
        .kpi-label {
            font-size: 12px;
            font-weight: 600;
            color: var(--grey-500);
        }
        .kpi-value {
            font-size: 24px;
            font-weight: 700;
            letter-spacing: -0.025em;
            color: var(--grey-900);
            line-height: 1.15;
        }
        .kpi-unit {
            font-size: 14px;
            font-weight: 500;
            color: var(--grey-500);
        }
        .kpi-sub {
            font-size: 12px;
            color: var(--grey-500);
        }

        /* Cards (Shadow instead of outer border, RUI-122) */
        .card {
            background: var(--surface);
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow-card);
            overflow: hidden;
        }
        .card-narrow {
            max-width: 760px;
        }
        .card-head {
            padding: 18px 24px;
            border-bottom: 1px solid var(--grey-200);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .card-head h2 {
            margin: 0;
            font-size: 16px;
            font-weight: 700;
            letter-spacing: -0.015em;
            color: var(--grey-900);
        }
        .card-sub {
            margin: 2px 0 0;
            font-size: 13px;
            color: var(--grey-500);
        }
        .card-body { padding: 20px 24px; }
        .actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }

        /* Segmented Filter Pills */
        .seg-group {
            display: inline-flex;
            background: var(--grey-100);
            padding: 3px;
            border-radius: var(--radius-md);
            gap: 2px;
        }
        .seg-btn {
            border: 0;
            background: transparent;
            color: var(--grey-700);
            font-family: inherit;
            font-size: 12px;
            font-weight: 600;
            padding: 5px 10px;
            border-radius: var(--radius-sm);
            white-space: nowrap;
            cursor: pointer;
        }
        .seg-btn[aria-pressed="true"] {
            background: var(--surface);
            color: var(--grey-900);
            box-shadow: 0 1px 2px hsla(215, 25%, 15%, 0.08);
        }

        /* Tables (De-emphasized borders, merged columns, tabular-nums, RUI-060, RUI-124, RUI-126) */
        .table-wrap { overflow-x: auto; }
        table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
            font-size: 14px;
        }
        th {
            padding: 9px 16px;
            font-size: 12px;
            font-weight: 600;
            color: var(--grey-500);
            background: var(--canvas);
            border-bottom: 1px solid var(--grey-200);
            white-space: nowrap;
        }
        th.th-num, td.td-num {
            text-align: right;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }
        td {
            padding: 11px 16px;
            vertical-align: middle;
            border-bottom: 1px solid var(--grey-100);
            color: var(--grey-800);
        }
        tbody tr:last-child td { border-bottom: 0; }
        tbody tr:hover { background: hsl(214, 40%, 99%); }
        tbody tr.is-row-clickable { cursor: pointer; }

        .cell-title {
            font-weight: 600;
            color: var(--grey-900);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .cell-meta {
            font-size: 12px;
            color: var(--grey-500);
            margin-top: 3px;
        }

        /* Pills (Flipped Contrast RUI-075 + non-color cues RUI-077) */
        .pill {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 2px 8px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
        }
        .pill-ok { background: var(--ok-bg); color: var(--ok-fg); }
        .pill-warn { background: var(--warn-bg); color: var(--warn-fg); }
        .pill-err { background: var(--err-bg); color: var(--err-fg); }
        .pill-neutral { background: var(--grey-100); color: var(--grey-700); }
        .pill-cf { background: var(--cf-bg); color: var(--cf-fg); }
        .pill-groq { background: var(--groq-bg); color: var(--groq-fg); }

        .status-ok-quiet {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 13px;
            font-weight: 600;
            color: var(--grey-700);
        }
        .status-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: var(--ok-dot);
            flex-shrink: 0;
        }

        /* Progress Bar */
        .prog-track {
            width: 100%;
            height: 5px;
            border-radius: 999px;
            background: var(--grey-200);
            overflow: hidden;
            margin-top: 5px;
        }
        .prog-fill {
            height: 100%;
            border-radius: 999px;
            background: var(--primary-500);
        }
        .prog-fill.is-warn { background: var(--warn-dot); }
        .prog-fill.is-full { background: var(--err-accent); }

        /* Code & Snippets */
        .inline-code {
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 12px;
            background: var(--grey-100);
            color: var(--grey-800);
            padding: 2px 6px;
            border-radius: 4px;
        }
        .snippet-bar {
            display: flex;
            align-items: center;
            gap: 6px;
            background: var(--well);
            border-radius: var(--radius-md);
            padding: 5px 6px 5px 10px;
            max-width: 250px;
        }
        .snippet-text {
            flex: 1;
            min-width: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            color: var(--grey-700);
        }
        .row-actions {
            display: inline-flex;
            flex-wrap: nowrap;
            justify-content: flex-end;
            align-items: center;
            gap: 4px;
            white-space: nowrap;
        }

        /* Inputs */
        .input-well {
            width: 100%;
            padding: 9px 12px;
            border-radius: var(--radius-md);
            border: 1px solid var(--grey-300);
            background: var(--well);
            color: var(--grey-900);
            font-family: inherit;
            font-size: 14px;
            transition: background-color 140ms ease, border-color 140ms ease;
        }
        .input-well:focus-visible {
            outline: 2px solid var(--primary-500);
            outline-offset: 1px;
            background: var(--surface);
            border-color: transparent;
        }
        textarea.input-well { min-height: 92px; resize: vertical; line-height: 1.5; }
        .inline-form {
            display: flex;
            gap: 8px;
            margin-bottom: 16px;
        }

        /* Log Preview & Filter */
        .log-filter-bar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }
        .log-preview {
            max-width: 500px;
            display: flex;
            flex-direction: column;
            gap: 3px;
        }
        .log-q {
            font-size: 14px;
            font-weight: 500;
            color: var(--grey-900);
            display: -webkit-box;
            -webkit-line-clamp: 1;
            -webkit-box-orient: vertical;
            overflow: hidden;
            word-break: break-word;
        }
        .log-a {
            font-size: 13px;
            color: var(--grey-500);
            display: -webkit-box;
            -webkit-line-clamp: 1;
            -webkit-box-orient: vertical;
            overflow: hidden;
            word-break: break-word;
        }
        .log-err-line {
            font-size: 13px;
            color: var(--err-fg);
            display: -webkit-box;
            -webkit-line-clamp: 1;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        .log-satek-pills {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 5px;
            margin-top: 3px;
        }
        .pager {
            padding: 14px 24px;
            border-top: 1px solid var(--grey-200);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            font-size: 13px;
            color: var(--grey-700);
        }

        /* Empty States (RUI-120) */
        .empty {
            padding: 48px 24px;
            text-align: center;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 10px;
        }
        .empty-icon {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            background: var(--primary-100);
            color: var(--primary-600);
            display: grid;
            place-items: center;
        }
        .empty h3 { margin: 0; font-size: 16px; font-weight: 700; color: var(--grey-900); }
        .empty p { margin: 0 0 6px; font-size: 14px; color: var(--grey-500); max-width: 44ch; }

        /* Modals */
        dialog.modal {
            border: 0;
            padding: 0;
            border-radius: 16px;
            background: transparent;
            width: min(820px, calc(100vw - 24px));
            box-shadow: var(--shadow-modal);
            overflow: hidden;
        }
        dialog.modal::backdrop {
            background: hsla(215, 32%, 12%, 0.45);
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
            gap: 20px;
        }
        .modal-aside h3 { margin: 0 0 6px; font-size: 16px; font-weight: 700; }
        .modal-aside p { margin: 0; font-size: 13px; color: var(--grey-700); }
        .modal-main {
            background: var(--surface);
            padding: 24px;
            max-height: 90vh;
            overflow-y: auto;
        }
        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }
        @media (max-width: 560px) { .form-grid { grid-template-columns: 1fr; } }
        .f-group { display: flex; flex-direction: column; gap: 6px; }
        .f-group.full { grid-column: 1 / -1; }
        .f-group label { font-size: 13px; font-weight: 600; color: var(--grey-800); }
        .f-hint { font-size: 12px; color: var(--grey-500); }
        .check-row {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            font-weight: 500;
            color: var(--grey-800);
            cursor: pointer;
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
            list-style: none;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .f-advanced summary::-webkit-details-marker { display: none; }
        .f-advanced-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px 16px;
            margin-top: 14px;
            padding-top: 14px;
            border-top: 1px solid var(--grey-200);
        }
        @media (max-width: 560px) { .f-advanced-grid { grid-template-columns: 1fr; } }
        .swatch-row { display: flex; gap: 6px; margin-top: 4px; }
        .swatch-btn {
            width: 18px;
            height: 18px;
            border-radius: 50%;
            border: 2px solid #ffffff;
            box-shadow: 0 0 0 1px var(--grey-300);
            cursor: pointer;
            padding: 0;
        }
        .modal-footer {
            margin-top: 24px;
            padding-top: 16px;
            border-top: 1px solid var(--grey-200);
            display: flex;
            justify-content: flex-end;
            gap: 8px;
        }

        .preview-box {
            background: var(--surface);
            border-radius: var(--radius-lg);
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
        .pv-chat { border-radius: 10px; overflow: hidden; border: 1px solid var(--grey-200); }
        .pv-hdr { padding: 10px 12px; color: #ffffff; font-size: 13px; font-weight: 700; }
        .pv-body { padding: 10px; background: var(--grey-100); font-size: 12px; color: var(--grey-800); }
        .pv-bubble { background: #ffffff; padding: 8px 10px; border-radius: 8px; }

        dialog.modal.modal-wide {
            width: min(880px, calc(100vw - 24px));
        }
        .log-modal-tabs {
            padding: 10px 24px;
            background: var(--canvas);
            border-bottom: 1px solid var(--grey-200);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }
        .detail-modal-body {
            padding: 20px 24px 24px;
            background: var(--surface);
            display: flex;
            flex-direction: column;
            gap: 16px;
            max-height: 76vh;
            overflow-y: auto;
        }
        .log-tab-panel {
            display: flex;
            flex-direction: column;
            gap: 16px;
        }
        .log-tab-panel[hidden] { display: none !important; }
        .log-kv-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
        }
        @media (max-width: 600px) {
            .log-kv-grid { grid-template-columns: 1fr; }
        }
        .log-kv-card {
            background: var(--well);
            border-radius: var(--radius-md);
            padding: 10px 14px;
            display: flex;
            flex-direction: column;
            gap: 4px;
        }
        .log-kv-label {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--grey-500);
        }
        .log-kv-val {
            font-size: 14px;
            font-weight: 600;
            color: var(--grey-900);
            word-break: break-word;
        }
        .log-summary-card {
            grid-column: 1 / -1;
            background: var(--primary-100);
            border-left: 3px solid var(--primary-500);
            border-radius: var(--radius-md);
            padding: 12px 14px;
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        .log-summary-text {
            font-size: 13px;
            line-height: 1.55;
            color: var(--grey-900);
            white-space: pre-wrap;
            word-break: break-word;
        }
        .log-prev-summary {
            font-size: 12px;
            color: var(--primary-900);
            padding-top: 6px;
            border-top: 1px solid hsla(230, 58%, 34%, 0.16);
            white-space: pre-wrap;
            word-break: break-word;
        }
        .log-reply-card {
            border-radius: var(--radius-md);
            padding: 14px 16px;
            background: var(--canvas);
            box-shadow: var(--shadow-card);
            font-size: 14px;
            line-height: 1.58;
            color: var(--grey-900);
            white-space: pre-wrap;
            word-break: break-word;
        }
        .log-diag-row {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }
        .msg-item {
            border-radius: 10px;
            padding: 12px 14px;
            background: var(--well);
            font-size: 13px;
            white-space: pre-wrap;
            word-break: break-word;
        }
        .msg-item.is-assistant { background: var(--primary-100); color: var(--grey-900); }
        .msg-item.is-system { background: var(--grey-200); color: var(--grey-700); }
        .msg-item-role {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--grey-500);
            margin-bottom: 4px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }
        .msg-item-submeta {
            margin-top: 6px;
            padding-top: 6px;
            border-top: 1px solid hsla(215, 25%, 15%, 0.08);
            font-size: 12px;
            color: var(--grey-700);
        }
        .sim-memory-bar {
            padding: 8px 16px;
            background: var(--primary-100);
            border-bottom: 1px solid var(--grey-200);
            display: flex;
            flex-direction: column;
            gap: 4px;
        }
        .sim-memory-head {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px;
        }
        .sim-memory-text {
            font-size: 12px;
            line-height: 1.45;
            color: var(--grey-800);
            word-break: break-word;
        }

        [hidden] { display: none !important; }
        [data-tab-panel][hidden] { display: none !important; }

        /* FE Simulator Tab (List-first + Equal-height Workbench + KB Uploader) */
        .sim-workbench-bar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 14px;
        }
        .sim-workbench-left {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px;
            min-width: 0;
            flex: 1;
        }
        .sim-name-input {
            border: 1px solid transparent;
            background: transparent;
            color: var(--grey-900);
            font-family: inherit;
            font-size: 16px;
            font-weight: 700;
            padding: 4px 8px;
            border-radius: var(--radius-sm);
            min-width: 180px;
            max-width: 340px;
        }
        .sim-name-input:hover { background: var(--surface); border-color: var(--grey-300); }
        .sim-name-input:focus-visible { outline: 2px solid var(--primary-500); background: var(--surface); border-color: transparent; }

        .sim-grid {
            display: grid;
            grid-template-columns: minmax(0, 456px) minmax(0, 1fr);
            gap: 18px;
            align-items: stretch;
        }
        @media (max-width: 1020px) {
            .sim-grid { grid-template-columns: 1fr; }
        }
        .sim-pane {
            display: flex;
            flex-direction: column;
            height: calc(100vh - 196px);
            min-height: 490px;
            max-height: 660px;
        }
        @media (max-width: 1020px) {
            .sim-pane { height: auto; min-height: 0; max-height: none; }
            .sim-chat-pane { min-height: 460px; max-height: 620px; }
        }
        .sim-card-head {
            padding: 11px 16px;
            min-height: 54px;
            flex-wrap: nowrap;
            gap: 10px;
        }
        .sim-pane-body {
            flex: 1;
            overflow-y: auto;
            padding: 16px;
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        .sim-pane-body[hidden] { display: none !important; }
        .sim-input-sm {
            padding: 8px 10px;
            height: 38px;
            font-size: 13px;
        }
        .sim-toggles {
            display: flex;
            flex-wrap: wrap;
            gap: 14px;
            padding-top: 12px;
            border-top: 1px solid var(--grey-100);
            margin-top: auto;
        }
        .sim-upload-zone {
            border: 1px dashed var(--grey-300);
            background: var(--canvas);
            border-radius: var(--radius-md);
            padding: 12px 14px;
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 10px;
            transition: border-color 120ms ease, background-color 120ms ease;
        }
        .sim-upload-zone.is-dragover {
            border-color: var(--primary-500);
            background: var(--primary-100);
        }
        .sim-import-banner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 9px 14px;
            margin-bottom: 12px;
            border-radius: var(--radius-md);
            font-size: 13px;
            line-height: 1.45;
            background: var(--ok-bg);
            color: var(--ok-fg);
            border-left: 3px solid var(--ok-dot);
        }
        .sim-import-banner.is-warn {
            background: var(--warn-bg);
            color: var(--warn-fg);
            border-left-color: var(--warn-dot);
        }
        .sim-import-banner.is-err {
            background: var(--err-bg);
            color: var(--err-fg);
            border-left-color: var(--err-accent);
        }
        .sim-inline-editor {
            background: var(--well);
            border: 1px solid var(--grey-200);
            border-radius: var(--radius-md);
            padding: 12px;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .sim-file-list {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .sim-file-row {
            border: 1px solid var(--grey-200);
            background: var(--surface);
            border-radius: var(--radius-md);
            padding: 10px 12px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }
        .sim-file-meta {
            display: flex;
            align-items: center;
            gap: 8px;
            min-width: 0;
            flex: 1;
        }
        .sim-file-name {
            font-size: 13px;
            font-weight: 600;
            color: var(--grey-900);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .sim-qna-card {
            border: 1px solid var(--grey-200);
            background: var(--canvas);
            border-radius: var(--radius-md);
            padding: 10px 12px;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .sim-prompt-box {
            margin: 0;
            padding: 12px 16px;
            background: var(--grey-900);
            color: hsl(210, 40%, 88%);
            max-height: 170px;
            overflow-y: auto;
            white-space: pre-wrap;
            word-break: break-word;
            border-bottom: 1px solid var(--grey-200);
        }
        .sim-quick-bar {
            padding: 9px 16px;
            background: var(--canvas);
            border-bottom: 1px solid var(--grey-200);
            display: flex;
            flex-wrap: nowrap;
            overflow-x: auto;
            scrollbar-width: none;
            gap: 6px;
        }
        .sim-quick-bar::-webkit-scrollbar { display: none; }
        .sim-chip {
            border: 1px solid var(--grey-300);
            background: var(--surface);
            color: var(--grey-700);
            border-radius: 999px;
            padding: 4px 10px;
            font-family: inherit;
            font-size: 12px;
            font-weight: 500;
            white-space: nowrap;
            flex-shrink: 0;
            cursor: pointer;
            transition: border-color 120ms ease, color 120ms ease, background-color 120ms ease;
        }
        .sim-chip:hover,
        .sim-chip[aria-pressed="true"] {
            border-color: var(--primary-500);
            color: var(--primary-700);
            background: var(--primary-100);
        }
        .sim-messages {
            flex: 1;
            overflow-y: auto;
            padding: 16px;
            display: flex;
            flex-direction: column;
            gap: 12px;
            background: var(--canvas);
        }
        .sim-empty-chat {
            margin: auto;
            max-width: 36ch;
            text-align: center;
            font-size: 13px;
            color: var(--grey-500);
        }
        .sim-bubble-wrap {
            display: flex;
            flex-direction: column;
            gap: 5px;
            max-width: 86%;
        }
        .sim-bubble-wrap.is-user { align-self: flex-end; align-items: flex-end; }
        .sim-bubble-wrap.is-bot { align-self: flex-start; align-items: flex-start; }
        .sim-bubble {
            padding: 10px 14px;
            border-radius: 12px;
            font-size: 14px;
            line-height: 1.55;
            word-break: break-word;
        }
        .sim-bubble.is-raw { white-space: pre-wrap; }
        .sim-bubble p { margin: 0 0 6px; }
        .sim-bubble p:last-child { margin-bottom: 0; }
        .sim-bubble ul { margin: 4px 0 6px; padding-left: 18px; }
        .sim-bubble ul:last-child { margin-bottom: 0; }
        .sim-bubble li { margin: 2px 0; }
        .sim-bubble a { color: var(--primary-700); text-decoration: underline; font-weight: 500; }
        .sim-bubble-wrap.is-user .sim-bubble {
            background: var(--primary-500);
            color: #ffffff;
            border-bottom-right-radius: 4px;
        }
        .sim-bubble-wrap.is-bot .sim-bubble {
            background: var(--surface);
            color: var(--grey-900);
            border-bottom-left-radius: 4px;
            box-shadow: 0 1px 2px hsla(215, 25%, 15%, 0.06);
        }
        .sim-bubble-wrap.is-err .sim-bubble {
            background: var(--err-bg);
            color: var(--err-fg);
        }
        .sim-meta {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px;
            font-size: 12px;
            color: var(--grey-500);
        }
        .sim-composer {
            padding: 10px 14px;
            background: var(--surface);
            border-top: 1px solid var(--grey-200);
            display: flex;
            align-items: flex-end;
            gap: 8px;
        }

        /* Pipeline Notebook Inspector (Colab-style F0 -> F8 · Refactoring UI RUI-015/060/075/122) */
        .sim-nb-card {
            margin-top: 18px;
            overflow: hidden;
        }
        .sim-nb-head {
            padding: 14px 18px;
            align-items: center;
            gap: 12px;
        }
        .sim-nb-empty {
            padding: 22px 18px 24px;
            background: var(--canvas);
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            gap: 14px;
        }
        .sim-nb-empty[hidden],
        .sim-nb-loading[hidden],
        #sim-nb-body[hidden] { display: none !important; }
        .sim-nb-empty-rail {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: center;
            gap: 6px;
        }
        .sim-nb-mini-node {
            padding: 4px 10px;
            border-radius: 999px;
            background: var(--surface);
            border: 1px solid var(--grey-200);
            font-size: 12px;
            font-weight: 600;
            color: var(--grey-700);
        }
        .sim-nb-arrow {
            color: var(--grey-400);
            font-size: 12px;
            font-weight: 700;
        }
        .sim-nb-empty-desc {
            margin: 0;
            max-width: 62ch;
            font-size: 13px;
            color: var(--grey-700);
            line-height: 1.55;
        }
        .sim-nb-demo-row {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 8px;
        }
        .sim-nb-loading {
            padding: 20px 18px;
            background: var(--canvas);
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .sim-nb-spinner {
            width: 18px;
            height: 18px;
            border-radius: 50%;
            border: 2px solid var(--grey-300);
            border-top-color: var(--primary-500);
            animation: simNbSpin 700ms linear infinite;
            flex-shrink: 0;
        }
        @keyframes simNbSpin { to { transform: rotate(360deg); } }

        .sim-nb-kpis {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px;
            padding: 14px 18px;
            background: var(--canvas);
            border-bottom: 1px solid var(--grey-200);
        }
        @media (max-width: 880px) {
            .sim-nb-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 480px) {
            .sim-nb-kpis { grid-template-columns: 1fr; }
        }
        .sim-nb-kpi {
            background: var(--surface);
            border-radius: var(--radius-md);
            padding: 11px 14px;
            box-shadow: 0 1px 2px hsla(215, 25%, 15%, 0.05);
            display: flex;
            flex-direction: column;
            gap: 3px;
            min-width: 0;
        }
        .sim-nb-kpi-label {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--grey-500);
        }
        .sim-nb-kpi-val {
            font-size: 18px;
            font-weight: 700;
            letter-spacing: -0.02em;
            color: var(--grey-900);
            line-height: 1.25;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .sim-nb-kpi-val.is-ok { color: var(--ok-fg); }
        .sim-nb-kpi-val.is-err { color: var(--err-fg); }
        .sim-nb-kpi-val.is-primary { color: var(--primary-700); }
        .sim-nb-kpi-sub {
            font-size: 12px;
            color: var(--grey-500);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .sim-nb-rail-wrap {
            padding: 12px 18px;
            background: var(--surface);
            border-bottom: 1px solid var(--grey-200);
            overflow-x: auto;
        }
        .sim-nb-rail {
            display: flex;
            align-items: center;
            gap: 6px;
            min-width: max-content;
        }
        .sim-nb-node {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 10px;
            border-radius: var(--radius-md);
            border: 1px solid var(--grey-200);
            background: var(--canvas);
            color: var(--grey-700);
            font-family: inherit;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: transform 120ms ease, border-color 120ms ease, background-color 120ms ease;
        }
        .sim-nb-node:hover { border-color: var(--primary-500); }
        .sim-nb-node:focus-visible { outline: 2px solid var(--primary-500); outline-offset: 1px; }
        .sim-nb-node.st-passed { background: var(--ok-bg); color: var(--ok-fg); border-color: transparent; }
        .sim-nb-node.st-hit { background: var(--ok-bg); color: var(--ok-fg); border-color: var(--ok-dot); box-shadow: 0 0 0 1px var(--ok-dot); }
        .sim-nb-node.st-executed { background: var(--primary-100); color: var(--primary-900); border-color: var(--primary-500); }
        .sim-nb-node.st-blocked { background: var(--err-bg); color: var(--err-fg); border-color: var(--err-accent); }
        .sim-nb-node.st-repaired { background: var(--warn-bg); color: var(--warn-fg); border-color: var(--warn-dot); }
        .sim-nb-node.st-deferred { background: var(--cf-bg); color: var(--cf-fg); border-color: transparent; }
        .sim-nb-node.st-skipped { background: var(--well); color: var(--grey-400); border-color: var(--grey-200); font-weight: 500; }
        .sim-nb-node.is-playing { transform: scale(1.04); box-shadow: 0 0 0 2px var(--primary-500); }
        .sim-nb-node-meta {
            font-size: 11px;
            font-weight: 500;
            opacity: 0.85;
        }

        .sim-nb-cells {
            padding: 14px 18px 18px;
            background: var(--canvas);
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .sim-nb-cell {
            display: grid;
            grid-template-columns: 92px minmax(0, 1fr);
            background: var(--surface);
            border-radius: var(--radius-md);
            box-shadow: 0 1px 2px hsla(215, 25%, 15%, 0.05);
            border-left: 3px solid var(--grey-300);
            overflow: hidden;
            transition: opacity 160ms ease, box-shadow 160ms ease, border-color 160ms ease;
        }
        @media (max-width: 560px) {
            .sim-nb-cell { grid-template-columns: 1fr; }
        }
        .sim-nb-cell.st-passed { border-left-color: var(--ok-dot); }
        .sim-nb-cell.st-hit { border-left-color: var(--ok-dot); background: hsl(146, 50%, 99%); }
        .sim-nb-cell.st-executed { border-left-color: var(--primary-500); }
        .sim-nb-cell.st-blocked { border-left-color: var(--err-accent); background: hsl(356, 70%, 99%); }
        .sim-nb-cell.st-repaired { border-left-color: var(--warn-dot); background: hsl(44, 70%, 99%); }
        .sim-nb-cell.st-deferred { border-left-color: hsl(212, 72%, 52%); }
        .sim-nb-cell.st-skipped {
            border-left-color: var(--grey-200);
            background: var(--well);
            box-shadow: none;
        }
        .sim-nb-cell.is-queued { opacity: 0.32; }
        .sim-nb-cell.is-playing { box-shadow: 0 0 0 2px var(--primary-500), var(--shadow-card); }
        .sim-nb-cell.is-focused { box-shadow: 0 0 0 2px var(--primary-500); }

        .sim-nb-gutter {
            background: var(--well);
            padding: 10px 10px;
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            justify-content: flex-start;
            gap: 4px;
            border-right: 1px solid var(--grey-200);
        }
        @media (max-width: 560px) {
            .sim-nb-gutter {
                flex-direction: row;
                align-items: center;
                justify-content: space-between;
                border-right: 0;
                border-bottom: 1px solid var(--grey-200);
                padding: 7px 12px;
            }
        }
        .sim-nb-in-code {
            font-size: 12px;
            font-weight: 700;
            color: var(--grey-800);
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        .sim-nb-cell.st-skipped .sim-nb-in-code { color: var(--grey-500); font-weight: 600; }
        .sim-nb-tier-tag {
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--grey-500);
        }

        .sim-nb-main {
            padding: 10px 14px;
            min-width: 0;
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        .sim-nb-cell.st-skipped .sim-nb-main {
            padding: 8px 14px;
        }
        .sim-nb-row-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
        }
        .sim-nb-title-group {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
            min-width: 0;
        }
        .sim-nb-cell-title {
            font-size: 13px;
            font-weight: 600;
            color: var(--grey-900);
        }
        .sim-nb-cell.st-skipped .sim-nb-cell-title {
            color: var(--grey-500);
            font-weight: 500;
        }
        .sim-nb-metrics {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 12px;
            font-weight: 600;
            color: var(--grey-700);
            white-space: nowrap;
        }
        .sim-nb-tok-pill {
            padding: 1px 7px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 700;
            background: var(--primary-100);
            color: var(--primary-900);
        }
        .sim-nb-tok-pill.is-zero {
            background: var(--ok-bg);
            color: var(--ok-fg);
        }
        .sim-nb-out {
            font-size: 13px;
            color: var(--grey-800);
            line-height: 1.5;
            background: var(--canvas);
            border-radius: var(--radius-sm);
            padding: 7px 10px;
        }
        .sim-nb-cell.st-skipped .sim-nb-out {
            background: transparent;
            padding: 0;
            font-size: 12px;
            color: var(--grey-500);
        }
        .sim-nb-kv-row {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-top: 6px;
        }
        .sim-nb-kv {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 2px 7px;
            border-radius: 5px;
            background: var(--surface);
            border: 1px solid var(--grey-200);
            font-size: 11px;
            color: var(--grey-700);
        }
        .sim-nb-kv b { color: var(--grey-900); font-weight: 600; }

        .sim-trace-link-btn {
            border: 1px solid var(--grey-300);
            background: var(--surface);
            color: var(--primary-700);
            border-radius: 999px;
            padding: 1px 8px;
            font-family: inherit;
            font-size: 11px;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 120ms ease, border-color 120ms ease;
        }
        .sim-trace-link-btn:hover {
            background: var(--primary-100);
            border-color: var(--primary-500);
        }
        .sim-trace-link-btn:focus-visible {
            outline: 2px solid var(--primary-500);
            outline-offset: 1px;
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { transition: none !important; animation: none !important; }
        }
    </style>
</head>
<body>
    @php
        $totalPool = $poolKeys->count();
        $activePool = $poolKeys->where('status', 'active')->count();
        $activeWidgets = $widgets->where('is_active', true)->count();
        $todayWidgetReq = $widgets->sum('today_requests');
        $currentTab = $activeTab ?? 'pool';
    @endphp

    <div class="accent-bar" aria-hidden="true"></div>

    {{-- Mobile Sticky Header + Horizontal Tabs (< 960px) --}}
    <header class="mobile-header">
        <div class="mobile-top">
            <div class="brand" style="padding:0">
                <div class="brand-mark" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2L2 7l10 5 10-5-10-5z"/><path d="M2 17l10 5 10-5"/><path d="M2 12l10 5 10-5"/></svg>
                </div>
                <span class="brand-title">AI Gateway</span>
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
            <button type="button" class="mobile-tab" role="tab" data-tab-btn="pool" aria-selected="{{ $currentTab === 'pool' ? 'true' : 'false' }}">AI Key Pool ({{ $activePool }}/{{ $totalPool }})</button>
            <button type="button" class="mobile-tab" role="tab" data-tab-btn="logs" aria-selected="{{ $currentTab === 'logs' ? 'true' : 'false' }}">Nhật ký ({{ number_format($recentLogs->total()) }})</button>
            <button type="button" class="mobile-tab" role="tab" data-tab-btn="widgets" aria-selected="{{ $currentTab === 'widgets' ? 'true' : 'false' }}">CDN Widgets ({{ $widgets->count() }})</button>
            <button type="button" class="mobile-tab" role="tab" data-tab-btn="tokens" aria-selected="{{ $currentTab === 'tokens' ? 'true' : 'false' }}">API Tokens ({{ $apiTokens->count() }})</button>
            <button type="button" class="mobile-tab" role="tab" data-tab-btn="simulator" aria-selected="{{ $currentTab === 'simulator' ? 'true' : 'false' }}">FE Simulator</button>
        </nav>
    </header>

    <div class="app-shell">
        {{-- Desktop Fixed Sidebar (236px, RUI-039) --}}
        <aside class="sidebar" aria-label="Menu quản trị">
            <div class="brand">
                <div class="brand-mark" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2L2 7l10 5 10-5-10-5z"/><path d="M2 17l10 5 10-5"/><path d="M2 12l10 5 10-5"/></svg>
                </div>
                <div class="brand-meta">
                    <span class="brand-title">AI Pool Gateway</span>
                    <span class="brand-model mono" title="{{ $defaultModel }}">{{ \Illuminate\Support\Str::afterLast($defaultModel, '/') }}</span>
                </div>
            </div>

            <nav class="nav-group" role="tablist" aria-orientation="vertical">
                <span class="nav-section-label">Điều khiển</span>

                <button type="button" class="nav-item" role="tab" data-tab-btn="pool" aria-selected="{{ $currentTab === 'pool' ? 'true' : 'false' }}">
                    <span class="nav-item-left">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg>
                        <span>AI Key Pool</span>
                    </span>
                    <span class="nav-count num">{{ $activePool }}/{{ $totalPool }}</span>
                </button>

                <button type="button" class="nav-item" role="tab" data-tab-btn="logs" aria-selected="{{ $currentTab === 'logs' ? 'true' : 'false' }}">
                    <span class="nav-item-left">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                        <span>Nhật ký Request</span>
                    </span>
                    <span class="nav-count num">{{ number_format($recentLogs->total()) }}</span>
                </button>

                <button type="button" class="nav-item" role="tab" data-tab-btn="widgets" aria-selected="{{ $currentTab === 'widgets' ? 'true' : 'false' }}">
                    <span class="nav-item-left">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                        <span>CDN Widgets</span>
                    </span>
                    <span class="nav-count num">{{ $widgets->count() }}</span>
                </button>

                <button type="button" class="nav-item" role="tab" data-tab-btn="tokens" aria-selected="{{ $currentTab === 'tokens' ? 'true' : 'false' }}">
                    <span class="nav-item-left">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        <span>API Tokens</span>
                    </span>
                    <span class="nav-count num">{{ $apiTokens->count() }}</span>
                </button>

                <button type="button" class="nav-item" role="tab" data-tab-btn="simulator" aria-selected="{{ $currentTab === 'simulator' ? 'true' : 'false' }}">
                    <span class="nav-item-left">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="5 3 19 12 5 21 5 3"/></svg>
                        <span>FE Simulator</span>
                    </span>
                    <span class="nav-count num">{{ $simulatorProfiles->count() }}</span>
                </button>
            </nav>

            @php
                $cfNeuPct = $poolUsage['neurons_limit'] > 0
                    ? min(100, round(($poolUsage['neurons_used'] / $poolUsage['neurons_limit']) * 100, 1))
                    : 0;
            @endphp
            <button type="button" class="sidebar-quota" onclick="switchTab('pool')" title="Xem chi tiết hạn mức từng key trong AI Key Pool">
                <div class="sq-head">
                    <span class="sq-title">Hạn mức Pool (UTC)</span>
                    <span class="sq-pct num" id="sq-overall-pct">{{ $poolUsage['percent'] }}%</span>
                </div>
                <div class="prog-track" style="margin-top:0" aria-hidden="true">
                    <div
                        id="sq-overall-bar"
                        class="prog-fill {{ $poolUsage['percent'] >= 100 ? 'is-full' : ($poolUsage['percent'] >= 75 ? 'is-warn' : '') }}"
                        style="width: {{ max(0, min(100, $poolUsage['percent'])) }}%"
                    ></div>
                </div>
                <div class="sq-rows">
                    @if ($poolUsage['groq_keys'] > 0)
                        <div class="sq-metric">
                            <div class="sq-metric-top">
                                <span>Groq Token</span>
                                <span class="num" id="sq-groq-req">{{ number_format($poolUsage['groq_used']) }}/{{ number_format($poolUsage['groq_limit']) }} req</span>
                            </div>
                            <div class="sq-metric-val num" id="sq-groq-tok">
                                <strong>{{ number_format($poolUsage['groq_tokens_used']) }}</strong> / {{ number_format($poolUsage['groq_tokens_limit']) }} tok
                            </div>
                        </div>
                    @endif
                    @if ($poolUsage['cloudflare_keys'] > 0)
                        <div class="sq-metric">
                            <div class="sq-metric-top">
                                <span>CF Neurons</span>
                                <span class="num" id="sq-cf-pct">{{ $cfNeuPct }}%</span>
                            </div>
                            <div class="sq-metric-val num" id="sq-cf-neu">
                                <strong>{{ number_format($poolUsage['neurons_used'], 1) }}</strong> / {{ number_format($poolUsage['neurons_limit']) }} neu
                            </div>
                        </div>
                    @endif
                </div>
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
                    <div>
                        <h1 id="page-title">AI Pool Gateway</h1>
                        <p id="page-desc">Theo dõi hạn mức Cloudflare &amp; Groq từ <code class="inline-code">.env</code>, cấp mã nhúng CDN và kiểm tra nhật ký.</p>
                    </div>
                    <button type="button" id="page-primary-cta" class="btn btn-primary btn-md" onclick="openCreateModal()" @if ($currentTab === 'simulator') hidden @endif>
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

                {{-- 4 Balanced KPI Cards (ẩn trên FE Simulator để ưu tiên tối đa không gian workbench) --}}
                <section class="kpi-grid" id="global-kpi-strip" aria-label="Thống kê nhanh" @if ($currentTab === 'simulator') hidden @endif>
                    <button type="button" class="kpi-card is-clickable" onclick="switchTab('pool')">
                        <span class="kpi-label">Keys đang hoạt động</span>
                        <span class="kpi-value num">{{ $activePool }} <span class="kpi-unit">/ {{ $totalPool }}</span></span>
                        <span class="kpi-sub num">CF: {{ $poolUsage['cloudflare_keys'] }} · Groq: {{ $poolUsage['groq_keys'] }}</span>
                    </button>

                    <button type="button" class="kpi-card is-clickable" onclick="switchTab('pool')">
                        <span class="kpi-label">Hạn mức Pool (UTC)</span>
                        <span class="kpi-value num" id="kpi-pool-pct">{{ $poolUsage['percent'] }}%</span>
                        <div class="prog-track" aria-hidden="true">
                            <div
                                id="kpi-pool-bar"
                                class="prog-fill {{ $poolUsage['percent'] >= 100 ? 'is-full' : ($poolUsage['percent'] >= 75 ? 'is-warn' : '') }}"
                                style="width: {{ max(0, min(100, $poolUsage['percent'])) }}%"
                            ></div>
                        </div>
                        <span class="kpi-sub num" id="kpi-pool-sub">
                            @if ($poolUsage['groq_keys'] > 0)
                                {{ number_format($poolUsage['groq_tokens_used']) }} / {{ number_format($poolUsage['groq_tokens_limit']) }} tok
                            @elseif ($poolUsage['cloudflare_keys'] > 0)
                                {{ number_format($poolUsage['neurons_used'], 1) }} / {{ number_format($poolUsage['neurons_limit']) }} neu
                            @else
                                Chưa cấu hình key
                            @endif
                        </span>
                    </button>

                    <button type="button" class="kpi-card is-clickable" onclick="switchTab('widgets')">
                        <span class="kpi-label">Website nhúng CDN</span>
                        <span class="kpi-value num">{{ $activeWidgets }} <span class="kpi-unit">/ {{ $widgets->count() }} bật</span></span>
                        <span class="kpi-sub num">{{ number_format($todayWidgetReq) }} lượt hôm nay</span>
                    </button>

                    <button type="button" class="kpi-card is-clickable" onclick="switchTab('logs')">
                        <span class="kpi-label">Nhật ký Request</span>
                        <span class="kpi-value num">{{ number_format($recentLogs->total()) }}</span>
                        <span class="kpi-sub">Mở bộ lọc &amp; chi tiết →</span>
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
            </div>
        </main>
    </div>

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
            <div class="seg-group" role="tablist" aria-label="Chi tiết Request">
                <button type="button" class="seg-btn" role="tab" data-log-tab="summary" aria-pressed="true" aria-selected="true" onclick="switchLogModalTab('summary')">Kết quả &amp; Summary</button>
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

            {{-- Tab 2: Messages gửi lên (User/Assistant trước, System Prompt thu gọn) --}}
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
        var modal = document.getElementById('widget-modal');
        var logModal = document.getElementById('log-detail-modal');
        var form = document.getElementById('widget-form');

        var TAB_META = {
            pool: {
                title: 'AI Key Pool',
                desc: 'Xoay vòng tự động Cloudflare Workers AI & Groq từ file .env, theo dõi hạn mức theo ngày (UTC).'
            },
            logs: {
                title: 'Nhật ký Request',
                desc: 'Tra cứu hội thoại hỏi → đáp, tokens, Neurons và tốc độ xử lý theo giờ Việt Nam (GMT+7).'
            },
            widgets: {
                title: 'CDN Chat Widgets',
                desc: 'Cấp mã nhúng script cho từng website, khóa theo domain và đặt giới hạn câu hỏi mỗi ngày.'
            },
            tokens: {
                title: 'Server API Tokens',
                desc: 'Tạo Bearer Token chuẩn OpenAI để kết nối Satek CRM hoặc backend nội bộ vào Gateway.'
            },
            simulator: {
                title: 'FE Config Simulator',
                desc: 'Giả lập đầy đủ cấu hình BotConfig của Satek-Client-FE và test trực tiếp trên Pipeline thực tế (không lộ FE).'
            }
        };

        function switchTab(tab, updateUrl) {
            if (!TAB_META[tab]) tab = 'pool';
            document.querySelectorAll('[data-tab-btn]').forEach(function (btn) {
                btn.setAttribute('aria-selected', btn.getAttribute('data-tab-btn') === tab ? 'true' : 'false');
            });
            document.querySelectorAll('[data-tab-panel]').forEach(function (panel) {
                if (panel.getAttribute('data-tab-panel') === tab) {
                    panel.removeAttribute('hidden');
                } else {
                    panel.setAttribute('hidden', '');
                }
            });
            document.getElementById('page-title').textContent = TAB_META[tab].title;
            document.getElementById('page-desc').textContent = TAB_META[tab].desc;

            var kpiStrip = document.getElementById('global-kpi-strip');
            var primaryCta = document.getElementById('page-primary-cta');
            if (kpiStrip) {
                if (tab === 'simulator') kpiStrip.setAttribute('hidden', '');
                else kpiStrip.removeAttribute('hidden');
            }
            if (primaryCta) {
                if (tab === 'simulator') primaryCta.setAttribute('hidden', '');
                else primaryCta.removeAttribute('hidden');
            }

            if (updateUrl !== false && window.history && window.history.replaceState) {
                var url = new URL(window.location.href);
                url.searchParams.set('tab', tab);
                window.history.replaceState({}, '', url.toString());
            }
        }

        document.querySelectorAll('[data-tab-btn]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                switchTab(btn.getAttribute('data-tab-btn'), true);
            });
        });
        switchTab(@json($currentTab), false);

        function filterPoolProvider(provider) {
            document.querySelectorAll('[data-pool-filter]').forEach(function (btn) {
                btn.setAttribute('aria-pressed', btn.getAttribute('data-pool-filter') === provider ? 'true' : 'false');
            });
            document.querySelectorAll('[data-pool-row]').forEach(function (row) {
                var match = provider === 'all' || row.getAttribute('data-pool-row') === provider;
                row.style.display = match ? '' : 'none';
            });
        }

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
            document.getElementById('modal-desc').textContent = 'Cấp mã nhúng dán thẳng vào website, sử dụng pool Cloudflare + Groq của server này.';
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

        function closeModal() { modal.close(); }

        modal.addEventListener('click', function (e) { if (e.target === modal) closeModal(); });
        logModal.addEventListener('click', function (e) { if (e.target === logModal) logModal.close(); });

        function switchLogModalTab(tab) {
            document.querySelectorAll('[data-log-tab]').forEach(function (btn) {
                var active = btn.getAttribute('data-log-tab') === tab;
                btn.setAttribute('aria-pressed', active ? 'true' : 'false');
                btn.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            document.querySelectorAll('[data-log-panel]').forEach(function (panel) {
                if (panel.getAttribute('data-log-panel') === tab) {
                    panel.removeAttribute('hidden');
                } else {
                    panel.setAttribute('hidden', '');
                }
            });
        }

        function parseSatekJsonString(raw) {
            if (typeof raw !== 'string') return null;
            var t = raw.trim();
            if (!t.startsWith('{')) return null;
            try {
                var obj = JSON.parse(t);
                if (!obj || typeof obj !== 'object' || !('reply' in obj)) return null;
                if (!('name' in obj) && !('phone' in obj) && !('summary' in obj)) return null;
                var norm = function (v) {
                    if (typeof v !== 'string') return null;
                    var s = v.trim();
                    return (!s || /^(null|none|n\/a)$/i.test(s)) ? null : s;
                };
                return {
                    reply: typeof obj.reply === 'string' ? obj.reply.trim() : String(obj.reply || ''),
                    name: norm(obj.name),
                    phone: norm(obj.phone),
                    summary: norm(obj.summary)
                };
            } catch (e) {
                return null;
            }
        }

        function extractSystemMemorySections(systemText) {
            if (!systemText) return '';
            var blocks = [];
            var knownMatch = systemText.match(/#\s*THÔNG TIN KHÁCH HÀNG ĐÃ BIẾT[\s\S]*?(?=\n#\s|\n<[a-z_]+>|$)/i);
            if (knownMatch && knownMatch[0]) blocks.push(knownMatch[0].trim());
            var sumMatch = systemText.match(/#\s*TÓM TẮT CUỘC TRÒ CHUYỆN TRƯỚC ĐÓ[\s\S]*?(?=\n#\s|\n<[a-z_]+>|$)/i);
            if (sumMatch && sumMatch[0]) blocks.push(sumMatch[0].trim());
            return blocks.join('\n\n');
        }

        function splitReasoningDiagnostics(raw) {
            if (!raw || typeof raw !== 'string') return { tags: [], thought: '' };
            var tags = [];
            var thoughtLines = [];
            raw.split(/\r?\n/).forEach(function (line) {
                var trimmed = line.trim();
                if (!trimmed) return;
                if (trimmed.startsWith('[') && trimmed.endsWith(']')) {
                    tags.push(trimmed.slice(1, -1));
                } else {
                    thoughtLines.push(line);
                }
            });
            return { tags: tags, thought: thoughtLines.join('\n').trim() };
        }

        function renderDiagnosticPills(container, tags) {
            container.innerHTML = '';
            tags.forEach(function (tag) {
                var pill = document.createElement('span');
                var isGuard = /Guard|blocked|abstained|Shield/i.test(tag);
                var isFast = /FastRouter|FAQ cache/i.test(tag);
                pill.className = 'pill ' + (isGuard ? 'pill-warn' : (isFast ? 'pill-ok' : 'pill-cf'));
                pill.style.fontSize = '11px';
                pill.textContent = tag;
                container.appendChild(pill);
            });
        }

        function flattenMsgContent(content) {
            if (typeof content === 'string') return content;
            if (!Array.isArray(content)) return JSON.stringify(content, null, 2);
            return content.map(function (part) {
                if (typeof part === 'string') return part;
                if (part && typeof part.text === 'string') return part.text;
                if (part && part.type === 'image_url') return '[Hình ảnh đính kèm]';
                return JSON.stringify(part);
            }).join('\n');
        }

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

            var msgs = Array.isArray(log.messages) ? log.messages : [];
            var systemTexts = [];
            var convoMsgs = [];
            var lastUserText = '';

            msgs.forEach(function (m) {
                var role = (m && m.role) ? String(m.role).toLowerCase() : 'user';
                var txt = flattenMsgContent(m ? m.content : '');
                if (role === 'system' || role === 'developer') {
                    if (txt.trim()) systemTexts.push(txt.trim());
                } else {
                    convoMsgs.push({ role: role, text: txt });
                    if (role === 'user' && txt.trim()) lastUserText = txt.trim();
                }
            });

            var fullSystem = systemTexts.join('\n\n');
            var inputMemory = extractSystemMemorySections(fullSystem);

            var satek = log.satek || parseSatekJsonString(log.response_text || '');
            var schemaPill = document.getElementById('log-schema-pill');
            var satekWrap = document.getElementById('log-satek-wrap');
            var plainNotice = document.getElementById('log-plain-notice');

            if (satek) {
                schemaPill.className = 'pill pill-ok';
                schemaPill.textContent = 'JSON 4 trường';
                satekWrap.removeAttribute('hidden');
                plainNotice.setAttribute('hidden', '');

                document.getElementById('log-val-name').textContent = satek.name || '—';
                document.getElementById('log-val-phone').textContent = satek.phone || '—';
                var sumText = satek.summary || '— (Chưa có tóm tắt)';
                document.getElementById('log-val-summary').textContent = sumText;

                var copySumBtn = document.getElementById('log-copy-summary');
                copySumBtn.hidden = !satek.summary;
                copySumBtn.onclick = function () { copyText(satek.summary || '', copySumBtn); };

                var prevWrap = document.getElementById('log-prev-summary-wrap');
                var prevEl = document.getElementById('log-val-prev-summary');
                var sumStatusPill = document.getElementById('log-summary-status-pill');
                var prevSumMatch = fullSystem.match(/#\s*TÓM TẮT CUỘC TRÒ CHUYỆN TRƯỚC ĐÓ\s*\r?\n([\s\S]*?)(?=\n#\s|\n<[a-z_]+>|$)/i);
                var prevSum = prevSumMatch && prevSumMatch[1] ? prevSumMatch[1].trim() : '';
                var currSum = (satek.summary || '').trim();
                if (!prevSum && currSum) {
                    sumStatusPill.className = 'pill pill-ok';
                    sumStatusPill.textContent = 'Mới tạo';
                    sumStatusPill.removeAttribute('hidden');
                } else if (prevSum && currSum && prevSum === currSum) {
                    sumStatusPill.className = 'pill pill-neutral';
                    sumStatusPill.textContent = 'Không đổi (không dup)';
                    sumStatusPill.removeAttribute('hidden');
                } else if (prevSum && currSum) {
                    sumStatusPill.className = 'pill pill-info';
                    sumStatusPill.textContent = 'Đã cập nhật';
                    sumStatusPill.removeAttribute('hidden');
                } else {
                    sumStatusPill.setAttribute('hidden', '');
                }
                if (prevSum && prevSum !== currSum) {
                    prevEl.textContent = prevSum;
                    prevWrap.open = false;
                    prevWrap.removeAttribute('hidden');
                } else {
                    prevWrap.open = false;
                    prevWrap.setAttribute('hidden', '');
                }
            } else {
                schemaPill.className = 'pill pill-neutral';
                schemaPill.textContent = 'Text thuần';
                satekWrap.setAttribute('hidden', '');
                plainNotice.removeAttribute('hidden');
            }

            var latestQWrap = document.getElementById('log-latest-q-wrap');
            if (lastUserText) {
                latestQWrap.removeAttribute('hidden');
                document.getElementById('log-latest-q').textContent = lastUserText;
            } else {
                latestQWrap.setAttribute('hidden', '');
            }

            var cleanReply = (satek && satek.reply) ? satek.reply : (log.response_text || '(Không có nội dung phản hồi)');
            document.getElementById('log-modal-reply').textContent = cleanReply;
            var copyReplyBtn = document.getElementById('log-copy-reply');
            copyReplyBtn.onclick = function () { copyText(cleanReply, copyReplyBtn); };

            // Tab 2: Messages (User/Assistant first, System Prompt collapsed)
            document.getElementById('log-tab-msg-count').textContent = String(msgs.length);

            var inputMemBox = document.getElementById('log-input-memory-box');
            if (inputMemory) {
                inputMemBox.removeAttribute('hidden');
                document.getElementById('log-input-memory-text').textContent = inputMemory;
            } else {
                inputMemBox.setAttribute('hidden', '');
            }

            var msgsContainer = document.getElementById('log-modal-messages');
            msgsContainer.innerHTML = '';
            if (convoMsgs.length > 0) {
                convoMsgs.forEach(function (item, index) {
                    var box = document.createElement('div');
                    box.className = 'msg-item' + (item.role === 'assistant' ? ' is-assistant' : '');

                    var roleEl = document.createElement('div');
                    roleEl.className = 'msg-item-role';
                    var leftRole = document.createElement('span');
                    leftRole.textContent = item.role + ' #' + (index + 1);
                    roleEl.appendChild(leftRole);
                    box.appendChild(roleEl);

                    var parsedTurn = item.role === 'assistant' ? parseSatekJsonString(item.text) : null;
                    var contentEl = document.createElement('div');
                    contentEl.textContent = (parsedTurn && parsedTurn.reply) ? parsedTurn.reply : item.text;
                    box.appendChild(contentEl);

                    if (parsedTurn && (parsedTurn.name || parsedTurn.phone || parsedTurn.summary)) {
                        var sub = document.createElement('div');
                        sub.className = 'msg-item-submeta';
                        var parts = [];
                        if (parsedTurn.name || parsedTurn.phone) {
                            parts.push('Lead: ' + [parsedTurn.name, parsedTurn.phone].filter(Boolean).join(' · '));
                        }
                        if (parsedTurn.summary) {
                            parts.push('Summary: ' + parsedTurn.summary);
                        }
                        sub.textContent = parts.join(' | ');
                        box.appendChild(sub);
                    }

                    msgsContainer.appendChild(box);
                });
            } else {
                var emptyBox = document.createElement('div');
                emptyBox.className = 'msg-item';
                emptyBox.textContent = msgs.length === 0 ? '(Log cũ trước khi bật lưu nội dung)' : '(Request chỉ chứa System Prompt)';
                msgsContainer.appendChild(emptyBox);
            }

            var sysDetails = document.getElementById('log-system-details');
            if (fullSystem) {
                sysDetails.removeAttribute('hidden');
                sysDetails.open = false;
                document.getElementById('log-system-summary-label').textContent = 'System Prompt đầy đủ (' + fullSystem.length.toLocaleString('en-US') + ' ký tự)';
                document.getElementById('log-modal-system').textContent = fullSystem;
                var copySysBtn = document.getElementById('log-copy-system');
                copySysBtn.onclick = function () { copyText(fullSystem, copySysBtn); };
            } else {
                sysDetails.setAttribute('hidden', '');
            }

            // Tab 3: Reasoning & Raw JSON + Gateway diagnostic pills on Tab 1 & Tab 3
            var parsedDiag = splitReasoningDiagnostics(log.reasoning_text || '');
            var diagSummaryWrap = document.getElementById('log-diag-summary-wrap');
            var diagTab3Wrap = document.getElementById('log-diag-tab3-wrap');
            if (parsedDiag.tags.length > 0) {
                renderDiagnosticPills(document.getElementById('log-diag-summary-pills'), parsedDiag.tags);
                renderDiagnosticPills(document.getElementById('log-diag-tab3-pills'), parsedDiag.tags);
                diagSummaryWrap.removeAttribute('hidden');
                diagTab3Wrap.removeAttribute('hidden');
            } else {
                diagSummaryWrap.setAttribute('hidden', '');
                diagTab3Wrap.setAttribute('hidden', '');
            }

            var errDot = document.getElementById('log-tab-err-dot');
            var eWrap = document.getElementById('log-error-wrap');
            if (log.error_message) {
                eWrap.removeAttribute('hidden');
                errDot.removeAttribute('hidden');
                document.getElementById('log-modal-error').textContent = log.error_message;
            } else {
                eWrap.setAttribute('hidden', '');
                errDot.setAttribute('hidden', '');
            }

            document.getElementById('log-modal-reasoning').textContent = parsedDiag.thought
                || (parsedDiag.tags.length > 0 ? '(Model không xuất CoT riêng — xem chẩn đoán Pipeline ở trên)' : '(Không có reasoning/chẩn đoán riêng ở lượt này)');

            var rawText = log.response_text || '(Trống)';
            var prettyRaw = rawText;
            if (typeof rawText === 'string' && rawText.trim().startsWith('{')) {
                try { prettyRaw = JSON.stringify(JSON.parse(rawText), null, 2); } catch (e) {}
            }
            document.getElementById('log-modal-raw').textContent = prettyRaw;
            var copyRawBtn = document.getElementById('log-copy-raw');
            copyRawBtn.onclick = function () { copyText(prettyRaw, copyRawBtn); };

            switchLogModalTab('summary');
            logModal.showModal();
        }

        /* ========== FE Config Simulator (DB Profiles + KB Upload + Multi-Turn Sandbox) ========== */
        var simProfiles = Array.isArray(window.__SIM_PROFILES__) ? window.__SIM_PROFILES__ : [];
        var simCurrentProfile = null;
        var simKbFiles = [];
        var simQnaItems = [];
        var simEditingKbId = null;
        var simHistory = [];
        var simRollingSummary = '';
        var simLeadName = '';
        var simLeadPhone = '';
        var simLastSystemPrompt = '';
        var simBusy = false;
        var simDirty = false;

        function simFormatBytes(bytes) {
            var n = Number(bytes || 0);
            return n >= 1024 ? (n / 1024).toFixed(1) + ' KB' : (n + ' B');
        }

        function simSetSaveState(state, label) {
            var badge = document.getElementById('sim-save-badge');
            if (!badge) return;
            simDirty = state === 'dirty';
            badge.className = 'pill ' + (state === 'saved' ? 'pill-ok' : (state === 'error' ? 'pill-err' : 'pill-warn'));
            badge.textContent = label || (state === 'saved' ? '✓ Đã lưu' : '● Chưa lưu');
        }

        function simMarkDirty() {
            var roleVal = document.getElementById('sim-role').value.trim();
            document.getElementById('sim-chat-title').textContent = roleVal || 'Trợ lý AI';
            simSetSaveState('dirty', '● Chưa lưu');
        }

        function simOpenProfile(id, updateUrl) {
            var found = simProfiles.find(function (p) { return Number(p.id) === Number(id); });
            if (!found) return;
            simCurrentProfile = found;
            simKbFiles = (found.kbFiles || []).map(function (f) { return Object.assign({}, f); });
            simQnaItems = (found.qnaItems || []).map(function (q) { return Object.assign({}, q); });
            simEditingKbId = null;

            document.getElementById('sim-profile-name').value = found.name || '';
            document.getElementById('sim-role').value = found.role || '';
            document.getElementById('sim-pronoun').value = found.pronoun || 'Em/ Anh-Chị (Thân mật, CSKH)';
            document.getElementById('sim-tone').value = found.tone || 'friendly';
            document.getElementById('sim-length').value = String(found.responseLength || '4');
            document.getElementById('sim-temp').value = String(found.temperature ?? 0.4);
            document.getElementById('sim-temp-val').textContent = String(found.temperature ?? 0.4);
            document.getElementById('sim-effort').value = found.reasoningEffort || 'low';
            document.getElementById('sim-fallback').value = found.fallbackAction || 'staff';
            document.getElementById('sim-guidance').value = found.businessGuidance || '';
            document.getElementById('sim-use-kb').checked = found.useKnowledge !== false;
            document.getElementById('sim-use-qa').checked = found.useQa !== false;
            document.getElementById('sim-satek-schema').checked = found.simulateSatekSchema !== false;
            document.getElementById('sim-known-name').value = found.knownName || '';
            document.getElementById('sim-known-phone').value = found.knownPhone || '';
            document.getElementById('sim-chat-title').textContent = found.role || found.name || 'Trợ lý AI';

            document.getElementById('sim-list-view').setAttribute('hidden', '');
            document.getElementById('sim-editor-view').removeAttribute('hidden');
            document.getElementById('sim-kb-editor').setAttribute('hidden', '');

            simSwitchSubtab('behavior');
            simRenderKbList();
            simRenderQnaList();
            simResetChat();
            simSetSaveState('saved', '✓ Đã lưu');
            simHideImportBanner();

            if (updateUrl !== false && window.history && window.history.replaceState) {
                var url = new URL(window.location.href);
                url.searchParams.set('tab', 'simulator');
                url.searchParams.set('profile', String(found.id));
                window.history.replaceState({}, '', url.toString());
            }
        }

        function simBackToList() {
            if (simDirty && !confirm('Bạn có thay đổi chưa lưu vào DB. Vẫn quay lại danh sách?')) {
                return;
            }
            simCurrentProfile = null;
            document.getElementById('sim-editor-view').setAttribute('hidden', '');
            document.getElementById('sim-list-view').removeAttribute('hidden');
            if (window.history && window.history.replaceState) {
                var url = new URL(window.location.href);
                url.searchParams.set('tab', 'simulator');
                url.searchParams.delete('profile');
                window.history.replaceState({}, '', url.toString());
            }
        }

        function simSwitchSubtab(name) {
            document.querySelectorAll('[data-sim-subtab]').forEach(function (b) {
                b.setAttribute('aria-pressed', b.getAttribute('data-sim-subtab') === name ? 'true' : 'false');
            });
            document.querySelectorAll('[data-sim-panel]').forEach(function (p) {
                if (p.getAttribute('data-sim-panel') === name) p.removeAttribute('hidden');
                else p.setAttribute('hidden', '');
            });
        }

        function simReadConfig() {
            return {
                name: document.getElementById('sim-profile-name').value.trim() || 'Cấu hình FE',
                role: document.getElementById('sim-role').value.trim() || 'Trợ lý AI',
                pronoun: document.getElementById('sim-pronoun').value,
                tone: document.getElementById('sim-tone').value,
                responseLength: document.getElementById('sim-length').value,
                temperature: parseFloat(document.getElementById('sim-temp').value || '0.4'),
                reasoningEffort: document.getElementById('sim-effort').value,
                fallbackAction: document.getElementById('sim-fallback').value,
                businessGuidance: document.getElementById('sim-guidance').value,
                useKnowledge: document.getElementById('sim-use-kb').checked,
                useQa: document.getElementById('sim-use-qa').checked,
                simulateSatekSchema: document.getElementById('sim-satek-schema').checked,
                knownName: document.getElementById('sim-known-name').value.trim(),
                knownPhone: document.getElementById('sim-known-phone').value.trim(),
                kbFiles: simKbFiles,
                qnaItems: simQnaItems
            };
        }

        function simRenderKbList() {
            document.getElementById('sim-kb-count').textContent = String(simKbFiles.length);
            var dlBtn = document.getElementById('sim-kb-download-btn');
            if (dlBtn) dlBtn.disabled = simKbFiles.length === 0;
            var wrap = document.getElementById('sim-kb-list');
            wrap.innerHTML = '';
            if (simKbFiles.length === 0) {
                wrap.innerHTML = '<div class="f-hint" style="text-align:center;padding:18px 8px">Chưa có file tài liệu nào. Bấm <strong>↑ Tải lên / .zip</strong> hoặc kéo thả file từ FE vào khung trên.</div>';
                return;
            }
            simKbFiles.forEach(function (f) {
                var row = document.createElement('div');
                row.className = 'sim-file-row';

                var meta = document.createElement('div');
                meta.className = 'sim-file-meta';

                var cb = document.createElement('input');
                cb.type = 'checkbox';
                cb.checked = f.enabled !== false;
                cb.title = 'Bật/tắt file này khi gửi AI';
                cb.onchange = function () {
                    f.enabled = cb.checked;
                    simMarkDirty();
                };

                var info = document.createElement('div');
                info.style.minWidth = '0';
                var nm = document.createElement('div');
                nm.className = 'sim-file-name mono';
                nm.textContent = f.name;
                nm.title = f.name;
                var sz = document.createElement('div');
                sz.className = 'f-hint num';
                sz.textContent = simFormatBytes((f.content || '').length) + (f.enabled === false ? ' · Đang tắt' : '');
                info.appendChild(nm);
                info.appendChild(sz);

                meta.appendChild(cb);
                meta.appendChild(info);

                var acts = document.createElement('div');
                acts.className = 'row-actions';

                var editBtn = document.createElement('button');
                editBtn.type = 'button';
                editBtn.className = 'btn btn-secondary btn-sm';
                editBtn.textContent = 'Sửa';
                editBtn.onclick = function () { simEditKbFile(f.id); };

                var delBtn = document.createElement('button');
                delBtn.type = 'button';
                delBtn.className = 'btn btn-danger-ghost btn-sm';
                delBtn.textContent = 'Xóa';
                delBtn.onclick = function () { simDeleteKbFile(f.id, f.name); };

                acts.appendChild(editBtn);
                acts.appendChild(delBtn);

                row.appendChild(meta);
                row.appendChild(acts);
                wrap.appendChild(row);
            });
        }

        function simStartNewKbFile() {
            simEditingKbId = null;
            document.getElementById('sim-kb-edit-name').value = 'tai_lieu_moi.txt';
            document.getElementById('sim-kb-edit-content').value = '';
            document.getElementById('sim-kb-editor').removeAttribute('hidden');
            document.getElementById('sim-kb-edit-name').focus();
        }

        function simEditKbFile(fileId) {
            var f = simKbFiles.find(function (item) { return item.id === fileId; });
            if (!f) return;
            simEditingKbId = f.id;
            document.getElementById('sim-kb-edit-name').value = f.name;
            document.getElementById('sim-kb-edit-content').value = f.content || '';
            document.getElementById('sim-kb-editor').removeAttribute('hidden');
            document.getElementById('sim-kb-edit-content').focus();
        }

        function simCloseKbEditor() {
            simEditingKbId = null;
            document.getElementById('sim-kb-editor').setAttribute('hidden', '');
        }

        async function simCommitKbFileEdit() {
            var name = document.getElementById('sim-kb-edit-name').value.trim();
            var content = document.getElementById('sim-kb-edit-content').value;
            if (!name) { alert('Vui lòng nhập tên file.'); return; }
            if (simEditingKbId) {
                var target = simKbFiles.find(function (item) { return item.id === simEditingKbId; });
                if (target) {
                    target.name = name;
                    target.content = content;
                    target.size = content.length;
                }
            } else {
                simKbFiles.push({
                    id: 'kb_' + Math.random().toString(36).slice(2, 10),
                    name: name,
                    content: content,
                    size: content.length,
                    enabled: true
                });
            }
            simCloseKbEditor();
            simRenderKbList();
            await simSaveToServer();
        }

        function simShowImportBanner(kind, text) {
            var banner = document.getElementById('sim-import-banner');
            var body = document.getElementById('sim-import-banner-text');
            if (!banner || !body) return;
            banner.className = 'sim-import-banner' + (kind === 'warn' ? ' is-warn' : (kind === 'err' ? ' is-err' : ''));
            body.textContent = text;
            banner.removeAttribute('hidden');
        }

        function simHideImportBanner() {
            var banner = document.getElementById('sim-import-banner');
            if (banner) banner.setAttribute('hidden', '');
        }

        function simDownloadExport(kind) {
            if (!simCurrentProfile) return;
            if (kind === 'kb' && simKbFiles.length === 0) {
                simShowImportBanner('warn', 'Chưa có tài liệu Kho kiến thức nào để tải (.zip).');
                return;
            }
            if (kind === 'qna' && simQnaItems.length === 0) {
                simShowImportBanner('warn', 'Chưa có câu hỏi Q&A nào để tải (.txt).');
                return;
            }
            var url = window.__SIM_ROUTES__.updateBase + '/' + simCurrentProfile.id + '/export/' + encodeURIComponent(kind);
            window.location.assign(url);
        }

        async function simImportFiles(fileList, target, btnEl, defaultLabel, inputEl) {
            if (!simCurrentProfile || !fileList || fileList.length === 0) return;
            var fd = new FormData();
            for (var i = 0; i < fileList.length; i++) {
                fd.append('files[]', fileList[i]);
            }
            fd.append('target', target || 'auto');
            fd.append('mode', 'merge');

            if (btnEl) {
                btnEl.disabled = true;
                btnEl.textContent = 'Đang nhập...';
            }

            try {
                var res = await fetch(window.__SIM_ROUTES__.updateBase + '/' + simCurrentProfile.id + '/import', {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': @json(csrf_token())
                    },
                    body: fd
                });
                var data = await res.json();
                if (!res.ok || !data.ok) {
                    simShowImportBanner('err', data.message || 'Không thể nhập file đã chọn.');
                } else if (data.profile) {
                    simSyncProfileCache(data.profile);
                    simKbFiles = (data.profile.kbFiles || []).map(function (f) { return Object.assign({}, f); });
                    simQnaItems = (data.profile.qnaItems || []).map(function (q) { return Object.assign({}, q); });
                    simRenderKbList();
                    simRenderQnaList();
                    simSetSaveState('saved', '✓ Đã lưu DB');

                    var msg = data.summary || 'Đã nhập dữ liệu thành công.';
                    if (Array.isArray(data.warnings) && data.warnings.length > 0) {
                        msg += ' Lưu ý: ' + data.warnings.join(' ');
                        simShowImportBanner('warn', msg);
                    } else {
                        simShowImportBanner('ok', msg);
                    }

                    if (target === 'auto' && data.stats) {
                        var touchedDocs = (data.stats.added_docs || 0) + (data.stats.updated_docs || 0);
                        var touchedQas = (data.stats.added_qas || 0) + (data.stats.updated_qas || 0);
                        if (touchedDocs > 0 && touchedQas === 0) simSwitchSubtab('kb');
                        else if (touchedQas > 0 && touchedDocs === 0) simSwitchSubtab('qna');
                    }
                }
            } catch (err) {
                simShowImportBanner('err', 'Lỗi tải file lên: ' + (err && err.message ? err.message : String(err)));
            } finally {
                if (inputEl) inputEl.value = '';
                if (btnEl) {
                    btnEl.disabled = false;
                    btnEl.textContent = defaultLabel;
                }
            }
        }

        document.querySelectorAll('[data-sim-dropzone]').forEach(function (zone) {
            var target = zone.getAttribute('data-sim-dropzone') || 'auto';
            zone.addEventListener('dragover', function (e) {
                e.preventDefault();
                zone.classList.add('is-dragover');
            });
            zone.addEventListener('dragleave', function () {
                zone.classList.remove('is-dragover');
            });
            zone.addEventListener('drop', function (e) {
                e.preventDefault();
                zone.classList.remove('is-dragover');
                if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
                    var btn = document.getElementById(target === 'qna' ? 'sim-qna-upload-btn' : 'sim-kb-upload-btn');
                    var label = target === 'qna' ? '↑ Tải file Q&A' : '↑ Tải lên / .zip';
                    simImportFiles(e.dataTransfer.files, target, btn, label, null);
                }
            });
        });

        async function simDeleteKbFile(fileId, fileName) {
            if (!simCurrentProfile || !confirm('Xóa file "' + fileName + '" khỏi Kho kiến thức?')) return;
            try {
                var res = await fetch(window.__SIM_ROUTES__.updateBase + '/' + simCurrentProfile.id + '/kb-files/' + encodeURIComponent(fileId), {
                    method: 'DELETE',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': @json(csrf_token())
                    }
                });
                var data = await res.json();
                if (res.ok && data.ok && data.profile) {
                    simSyncProfileCache(data.profile);
                    simKbFiles = (data.profile.kbFiles || []).map(function (f) { return Object.assign({}, f); });
                    simRenderKbList();
                    simSetSaveState('saved', '✓ Đã cập nhật KB');
                }
            } catch (err) {
                alert('Lỗi xóa file: ' + (err && err.message ? err.message : String(err)));
            }
        }

        function simRenderQnaList() {
            document.getElementById('sim-qna-count').textContent = String(simQnaItems.length);
            var dlBtn = document.getElementById('sim-qna-download-btn');
            if (dlBtn) dlBtn.disabled = simQnaItems.length === 0;
            var wrap = document.getElementById('sim-qna-list');
            wrap.innerHTML = '';
            if (simQnaItems.length === 0) {
                wrap.innerHTML = '<div class="f-hint" style="text-align:center;padding:18px 8px">Chưa có Q&amp;A nào. Bấm <strong>↑ Tải file Q&amp;A</strong> (từ Satek FE) hoặc <strong>+ Thêm Q&amp;A</strong>.</div>';
                return;
            }
            simQnaItems.forEach(function (item, idx) {
                var card = document.createElement('div');
                card.className = 'sim-qna-card';

                var head = document.createElement('div');
                head.style.display = 'flex';
                head.style.justifyContent = 'space-between';
                head.style.alignItems = 'center';
                var lbl = document.createElement('span');
                lbl.className = 'f-hint';
                lbl.style.fontWeight = '700';
                lbl.textContent = 'Q&A #' + (idx + 1);
                var del = document.createElement('button');
                del.type = 'button';
                del.className = 'btn btn-danger-ghost btn-sm';
                del.textContent = 'Xóa';
                del.onclick = function () {
                    simQnaItems.splice(idx, 1);
                    simRenderQnaList();
                    simMarkDirty();
                };
                head.appendChild(lbl);
                head.appendChild(del);

                var qInput = document.createElement('input');
                qInput.type = 'text';
                qInput.className = 'input-well sim-input-sm';
                qInput.placeholder = 'Câu hỏi khách thường hỏi...';
                qInput.value = item.question || '';
                qInput.oninput = function () { item.question = qInput.value; simMarkDirty(); };

                var aInput = document.createElement('textarea');
                aInput.className = 'input-well';
                aInput.style.minHeight = '58px';
                aInput.style.fontSize = '13px';
                aInput.placeholder = 'Câu trả lời mẫu...';
                aInput.value = item.answer || '';
                aInput.oninput = function () { item.answer = aInput.value; simMarkDirty(); };

                card.appendChild(head);
                card.appendChild(qInput);
                card.appendChild(aInput);
                wrap.appendChild(card);
            });
        }

        function simAddQnaItem() {
            simQnaItems.push({ question: '', answer: '' });
            simRenderQnaList();
            simMarkDirty();
        }

        function simSyncProfileCache(updated) {
            var idx = simProfiles.findIndex(function (p) { return Number(p.id) === Number(updated.id); });
            if (idx >= 0) simProfiles[idx] = updated;
            else simProfiles.unshift(updated);
            simCurrentProfile = updated;
        }

        async function simSaveToServer() {
            if (!simCurrentProfile) return;
            var btn = document.getElementById('sim-save-btn');
            var cfg = simReadConfig();
            btn.disabled = true;
            btn.textContent = 'Đang lưu...';

            try {
                var res = await fetch(window.__SIM_ROUTES__.updateBase + '/' + simCurrentProfile.id, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': @json(csrf_token())
                    },
                    body: JSON.stringify(cfg)
                });
                var data = await res.json();
                if (!res.ok || !data.ok) {
                    simSetSaveState('error', '✕ Lỗi lưu');
                    alert(data.message || 'Không thể lưu cấu hình.');
                } else {
                    simSyncProfileCache(data.profile);
                    simKbFiles = (data.profile.kbFiles || []).map(function (f) { return Object.assign({}, f); });
                    simQnaItems = (data.profile.qnaItems || []).map(function (q) { return Object.assign({}, q); });
                    simRenderKbList();
                    simRenderQnaList();
                    simSetSaveState('saved', '✓ Đã lưu DB');
                }
            } catch (err) {
                simSetSaveState('error', '✕ Lỗi mạng');
            } finally {
                btn.disabled = false;
                btn.textContent = 'Lưu cấu hình';
            }
        }

        function simCopyConfigJson(btn) {
            var cfg = simReadConfig();
            var feJson = {
                role: cfg.role,
                pronoun: cfg.pronoun,
                temperature: cfg.temperature,
                tone: cfg.tone,
                responseLength: cfg.responseLength,
                businessGuidance: cfg.businessGuidance,
                useKnowledge: cfg.useKnowledge,
                useQa: cfg.useQa,
                fallbackAction: cfg.fallbackAction
            };
            copyText(JSON.stringify(feJson, null, 2), btn);
        }

        function simTogglePromptPreview() {
            var el = document.getElementById('sim-prompt-preview');
            if (!el.hasAttribute('hidden')) {
                el.setAttribute('hidden', '');
                return;
            }
            el.textContent = simLastSystemPrompt || 'Gửi 1 tin nhắn để xem chính xác System Prompt được ghép từ cấu hình FE & các file KB.';
            el.removeAttribute('hidden');
        }

        function simUpdateMemoryBar() {
            var bar = document.getElementById('sim-memory-bar');
            if (!bar) return;
            var windowCount = Math.min(simHistory.length, 10);
            var hasAnything = simHistory.length > 0 || simRollingSummary !== '' || simLeadName !== '' || simLeadPhone !== '';
            if (!hasAnything) {
                bar.setAttribute('hidden', '');
                return;
            }
            bar.removeAttribute('hidden');
            document.getElementById('sim-mem-window').textContent = 'History gửi AI: ' + windowCount + '/10 tin (tổng ' + simHistory.length + ')';

            var leadEl = document.getElementById('sim-mem-lead');
            var leadParts = [simLeadName, simLeadPhone].filter(Boolean);
            if (leadParts.length > 0) {
                leadEl.textContent = 'Lead: ' + leadParts.join(' · ');
                leadEl.removeAttribute('hidden');
            } else {
                leadEl.setAttribute('hidden', '');
            }

            document.getElementById('sim-mem-summary').textContent = simRollingSummary
                ? ('Summary dài hạn: ' + simRollingSummary)
                : 'Summary dài hạn: (chưa cập nhật)';
        }

        var simTraceRuns = [];
        var simActiveTraceIdx = -1;
        var simNbFilter = 'all';
        var simNbReplayTimers = [];

        function simNbClearTimers() {
            while (simNbReplayTimers.length) {
                clearTimeout(simNbReplayTimers.pop());
            }
        }

        function simNbReset() {
            simNbClearTimers();
            simTraceRuns = [];
            simActiveTraceIdx = -1;
            var empty = document.getElementById('sim-nb-empty');
            var loading = document.getElementById('sim-nb-loading');
            var body = document.getElementById('sim-nb-body');
            var controls = document.getElementById('sim-nb-controls');
            var turnBadge = document.getElementById('sim-nb-turn-badge');
            var exitBadge = document.getElementById('sim-nb-exit-badge');
            if (empty) empty.hidden = false;
            if (loading) loading.hidden = true;
            if (body) body.hidden = true;
            if (controls) controls.hidden = true;
            if (turnBadge) turnBadge.hidden = true;
            if (exitBadge) exitBadge.hidden = true;
        }

        function simNbShowLoading(queryText) {
            simNbClearTimers();
            var empty = document.getElementById('sim-nb-empty');
            var loading = document.getElementById('sim-nb-loading');
            var body = document.getElementById('sim-nb-body');
            var qEl = document.getElementById('sim-nb-loading-query');
            if (empty) empty.hidden = true;
            if (body) body.hidden = true;
            if (loading) loading.hidden = false;
            if (qEl) qEl.textContent = 'Input: "' + String(queryText || '').slice(0, 120) + '"';
        }

        function simNbSetFilter(mode) {
            simNbFilter = mode === 'active' ? 'active' : 'all';
            var btnAll = document.getElementById('sim-nb-filter-all');
            var btnAct = document.getElementById('sim-nb-filter-active');
            if (btnAll) btnAll.setAttribute('aria-pressed', simNbFilter === 'all' ? 'true' : 'false');
            if (btnAct) btnAct.setAttribute('aria-pressed', simNbFilter === 'active' ? 'true' : 'false');
            if (simActiveTraceIdx >= 0 && simTraceRuns[simActiveTraceIdx]) {
                simNbRenderRun(simActiveTraceIdx, false);
            }
        }

        function simNbStatusIcon(status) {
            switch (status) {
                case 'hit': return '✓';
                case 'passed': return '✓';
                case 'executed': return '⚡';
                case 'blocked': return '⛔';
                case 'repaired': return '↻';
                case 'deferred': return '🕒';
                default: return '—';
            }
        }

        function simNbStatusLabel(status) {
            switch (status) {
                case 'hit': return 'Trúng & Trả ngay';
                case 'passed': return 'Đi qua';
                case 'executed': return 'Đã thực thi';
                case 'blocked': return 'Đã chặn 0ms';
                case 'repaired': return 'Đã tự sửa 1 vòng';
                case 'deferred': return 'Chạy ngầm defer()';
                default: return 'Bỏ qua';
            }
        }

        function simNbFormatExitHeadline(trace) {
            if (!trace) return 'Hoàn tất';
            var key = String(trace.key_name || '');
            if (key.indexOf('shield:') === 0) return trace.exit_step + ' · Chặn 0ms (' + key + ')';
            if (key.indexOf('cache:') === 0) return trace.exit_step + ' · Trúng Cache 0đ';
            if (key.indexOf('router:') === 0) return trace.exit_step + ' · Fast-Path 0đ (' + key + ')';
            var f6 = (trace.steps || []).find(function (s) { return s.id === 'F6'; });
            if (f6 && f6.details && f6.details.tier === 'system1') return 'F6b · Model nhẹ 20B (Lite)';
            if (f6 && f6.details && f6.details.tier === 'system2') return 'F6a · Model chính 120B';
            return trace.exit_step + ' · ' + (key || 'Hoàn tất');
        }

        function simNbFocusStep(stepId) {
            var cells = document.querySelectorAll('#sim-nb-cells .sim-nb-cell');
            cells.forEach(function (el) { el.classList.remove('is-focused'); });
            var target = document.getElementById('sim-nb-cell-' + stepId);
            if (!target && simNbFilter === 'active') {
                simNbSetFilter('all');
                target = document.getElementById('sim-nb-cell-' + stepId);
            }
            if (target) {
                target.classList.add('is-focused');
                target.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        }

        function simNbRenderRun(runIdx, scrollIntoView) {
            var run = simTraceRuns[runIdx];
            if (!run || !run.trace) return;
            simNbClearTimers();
            simActiveTraceIdx = runIdx;

            var trace = run.trace;
            var steps = Array.isArray(trace.steps) ? trace.steps : [];

            document.getElementById('sim-nb-empty').hidden = true;
            document.getElementById('sim-nb-loading').hidden = true;
            document.getElementById('sim-nb-body').hidden = false;
            document.getElementById('sim-nb-controls').hidden = false;

            var turnBadge = document.getElementById('sim-nb-turn-badge');
            turnBadge.hidden = false;
            turnBadge.textContent = 'Lượt #' + run.turn + ' · "' + String(run.query || '').slice(0, 46) + (String(run.query || '').length > 46 ? '…' : '') + '"';

            var exitBadge = document.getElementById('sim-nb-exit-badge');
            exitBadge.hidden = false;
            var exitHeadline = simNbFormatExitHeadline(trace);
            exitBadge.textContent = exitHeadline;
            exitBadge.className = 'pill ' + (String(trace.key_name || '').indexOf('shield:') === 0 ? 'pill-err' : (Number(trace.total_tokens || 0) === 0 ? 'pill-ok' : 'pill-cf'));

            // 1. KPI Strip (4 real tabular-nums cards)
            var tokBreakdown = steps
                .filter(function (s) { return Number(s.tokens || 0) > 0; })
                .map(function (s) { return s.id + ': ' + Number(s.tokens).toLocaleString('en-US'); })
                .join(' · ') || 'Không tốn token LLM nào';

            var savedTitle = Number(trace.total_tokens || 0) === 0
                ? '100% LLM (0đ)'
                : (Number(trace.saved_percent || 0) > 0 ? '-' + trace.saved_percent + '% ngữ cảnh' : 'Nạp nguyên văn');
            var savedSub = Number(trace.total_tokens || 0) === 0
                ? 'Dừng sớm tại ' + trace.exit_step + ' · bỏ qua gọi AI chính'
                : (Number(trace.original_context_tokens || 0) > 0
                    ? Number(trace.original_context_tokens).toLocaleString('en-US') + ' → ' + Number(trace.compressed_context_tokens).toLocaleString('en-US') + ' tok'
                    : 'KB nhỏ hơn ngưỡng nén RAG');

            var totalMs = Number(run.duration_ms || trace.total_ms || 0);
            var totalNeu = Number(trace.total_neurons || 0);
            var activeCount = steps.filter(function (s) { return s.status !== 'skipped'; }).length;

            var kpisEl = document.getElementById('sim-nb-kpis');
            kpisEl.innerHTML = ''
                + '<div class="sim-nb-kpi">'
                + '  <span class="sim-nb-kpi-label">Điểm dừng Pipeline</span>'
                + '  <span class="sim-nb-kpi-val ' + (String(trace.key_name || '').indexOf('shield:') === 0 ? 'is-err' : (Number(trace.total_tokens || 0) === 0 ? 'is-ok' : 'is-primary')) + '">' + simEscHtml(exitHeadline) + '</span>'
                + '  <span class="sim-nb-kpi-sub num">Chạy ' + activeCount + '/9 bước · Key: ' + simEscHtml(trace.key_name || 'none') + '</span>'
                + '</div>'
                + '<div class="sim-nb-kpi">'
                + '  <span class="sim-nb-kpi-label">Tổng Token thật</span>'
                + '  <span class="sim-nb-kpi-val num ' + (Number(trace.total_tokens || 0) === 0 ? 'is-ok' : '') + '" id="sim-nb-live-tok">' + Number(trace.total_tokens || 0).toLocaleString('en-US') + ' tok</span>'
                + '  <span class="sim-nb-kpi-sub num">' + simEscHtml(tokBreakdown) + '</span>'
                + '</div>'
                + '<div class="sim-nb-kpi">'
                + '  <span class="sim-nb-kpi-label">Hiệu quả tiết kiệm</span>'
                + '  <span class="sim-nb-kpi-val num is-ok">' + simEscHtml(savedTitle) + '</span>'
                + '  <span class="sim-nb-kpi-sub num">' + simEscHtml(savedSub) + '</span>'
                + '</div>'
                + '<div class="sim-nb-kpi">'
                + '  <span class="sim-nb-kpi-label">Thời gian &amp; Neurons</span>'
                + '  <span class="sim-nb-kpi-val num">' + totalMs.toLocaleString('en-US') + ' ms</span>'
                + '  <span class="sim-nb-kpi-sub num">CF Reranker/Embed: ' + totalNeu.toFixed(3) + ' neu</span>'
                + '</div>';

            // 2. Interactive 9-Node Visual Rail (mirrors Image 2 F0 -> F8)
            var railEl = document.getElementById('sim-nb-rail');
            railEl.innerHTML = '';
            steps.forEach(function (step, idx) {
                if (idx > 0) {
                    var arr = document.createElement('span');
                    arr.className = 'sim-nb-arrow';
                    arr.setAttribute('aria-hidden', 'true');
                    arr.textContent = '→';
                    railEl.appendChild(arr);
                }
                var node = document.createElement('button');
                node.type = 'button';
                node.id = 'sim-nb-node-' + step.id;
                node.className = 'sim-nb-node st-' + step.status;
                node.setAttribute('role', 'listitem');
                node.title = step.id + ': ' + step.title + ' (' + simNbStatusLabel(step.status) + ')';
                node.onclick = function () { simNbFocusStep(step.id); };

                var metaTxt = step.status === 'skipped'
                    ? '0đ'
                    : (Number(step.tokens || 0) > 0
                        ? (Number(step.tokens).toLocaleString('en-US') + 't')
                        : (Number(step.duration_ms || 0) + 'ms'));

                node.innerHTML = '<span aria-hidden="true">' + simNbStatusIcon(step.status) + '</span>'
                    + '<span>' + simEscHtml(step.id) + '</span>'
                    + '<span class="sim-nb-node-meta num">' + simEscHtml(metaTxt) + '</span>';
                railEl.appendChild(node);
            });

            // 3. Google Colab / Jupyter Notebook Cells (In [F0] -> In [F8])
            var cellsEl = document.getElementById('sim-nb-cells');
            cellsEl.innerHTML = '';
            steps.forEach(function (step) {
                if (simNbFilter === 'active' && step.status === 'skipped') {
                    return;
                }
                var cell = document.createElement('article');
                cell.id = 'sim-nb-cell-' + step.id;
                cell.className = 'sim-nb-cell st-' + step.status;

                var tokNum = Number(step.tokens || 0);
                var msNum = Number(step.duration_ms || 0);
                var neuNum = Number(step.neurons || 0);

                var kvHtml = '';
                if (step.details && typeof step.details === 'object' && step.status !== 'skipped') {
                    var kvItems = [];
                    Object.keys(step.details).forEach(function (k) {
                        var v = step.details[k];
                        if (v === null || v === undefined || v === '' || (Array.isArray(v) && v.length === 0)) return;
                        var valStr = Array.isArray(v) ? v.join(', ') : (typeof v === 'boolean' ? (v ? 'Có' : 'Không') : String(v));
                        kvItems.push('<span class="sim-nb-kv mono"><span>' + simEscHtml(k) + ':</span><b>' + simEscHtml(valStr.slice(0, 90)) + '</b></span>');
                    });
                    if (kvItems.length) {
                        kvHtml = '<div class="sim-nb-kv-row">' + kvItems.join('') + '</div>';
                    }
                }

                var engineHtml = step.engine
                    ? '<span class="pill pill-neutral" style="font-size:11px;padding:1px 7px;">' + simEscHtml(step.engine) + '</span>'
                    : '';

                var statusPillClass = step.status === 'blocked' ? 'pill-err'
                    : (step.status === 'repaired' ? 'pill-warn'
                    : ((step.status === 'hit' || step.status === 'passed') ? 'pill-ok'
                    : (step.status === 'executed' ? 'pill-cf' : 'pill-neutral')));

                var metricsHtml = step.status === 'skipped'
                    ? '<span style="color:var(--grey-400)">0 ms · 0 tok</span>'
                    : '<span>' + msNum.toLocaleString('en-US') + ' ms</span>'
                      + '<span class="sim-nb-tok-pill ' + (tokNum === 0 ? 'is-zero' : '') + '">' + tokNum.toLocaleString('en-US') + ' tok</span>'
                      + (neuNum > 0 ? '<span style="color:var(--cf-fg)">' + neuNum.toFixed(3) + ' neu</span>' : '');

                cell.innerHTML = ''
                    + '<div class="sim-nb-gutter">'
                    + '  <span class="sim-nb-in-code mono"><span aria-hidden="true">' + simNbStatusIcon(step.status) + '</span>In [' + simEscHtml(step.id) + ']</span>'
                    + '  <span class="sim-nb-tier-tag">' + simEscHtml(step.tier || '') + '</span>'
                    + '</div>'
                    + '<div class="sim-nb-main">'
                    + '  <div class="sim-nb-row-top">'
                    + '    <div class="sim-nb-title-group">'
                    + '      <span class="sim-nb-cell-title">' + simEscHtml(step.title) + '</span>'
                    + '      <span class="pill ' + statusPillClass + '" style="font-size:10px;padding:1px 6px;">' + simEscHtml(simNbStatusLabel(step.status)) + '</span>'
                    + '      ' + engineHtml
                    + '    </div>'
                    + '    <div class="sim-nb-metrics num">' + metricsHtml + '</div>'
                    + '  </div>'
                    + '  <div class="sim-nb-out">'
                    + '    <div>' + simEscHtml(step.summary || '') + '</div>'
                    + '    ' + kvHtml
                    + '  </div>'
                    + '</div>';

                cellsEl.appendChild(cell);
            });

            if (scrollIntoView) {
                var card = document.getElementById('sim-notebook-card');
                if (card) card.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        }

        function simNbReplayStepByStep() {
            if (simActiveTraceIdx < 0 || !simTraceRuns[simActiveTraceIdx]) return;
            simNbClearTimers();

            var run = simTraceRuns[simActiveTraceIdx];
            var steps = (run.trace && Array.isArray(run.trace.steps)) ? run.trace.steps : [];
            if (!steps.length) return;

            var prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            if (prefersReduced) {
                simNbRenderRun(simActiveTraceIdx, false);
                return;
            }

            // Ensure all visible cells start queued and tick through one-by-one like Google Colab
            var visibleSteps = steps.filter(function (s) { return !(simNbFilter === 'active' && s.status === 'skipped'); });
            visibleSteps.forEach(function (s) {
                var c = document.getElementById('sim-nb-cell-' + s.id);
                if (c) { c.classList.add('is-queued'); c.classList.remove('is-playing', 'is-focused'); }
                var n = document.getElementById('sim-nb-node-' + s.id);
                if (n) n.classList.remove('is-playing');
            });

            var liveTokEl = document.getElementById('sim-nb-live-tok');
            if (liveTokEl) liveTokEl.textContent = '0 tok';

            var runningTok = 0;
            var delay = 0;
            visibleSteps.forEach(function (step, i) {
                var stepDelay = step.status === 'skipped' ? 95 : 320;
                delay += (i === 0 ? 60 : stepDelay);

                (function (st, tMs) {
                    var timer = setTimeout(function () {
                        document.querySelectorAll('#sim-nb-cells .sim-nb-cell.is-playing, #sim-nb-rail .sim-nb-node.is-playing').forEach(function (el) {
                            el.classList.remove('is-playing');
                        });
                        var c = document.getElementById('sim-nb-cell-' + st.id);
                        var n = document.getElementById('sim-nb-node-' + st.id);
                        if (c) {
                            c.classList.remove('is-queued');
                            c.classList.add('is-playing');
                        }
                        if (n) n.classList.add('is-playing');
                        runningTok += Number(st.tokens || 0);
                        if (liveTokEl) liveTokEl.textContent = runningTok.toLocaleString('en-US') + ' tok';
                    }, tMs);
                    simNbReplayTimers.push(timer);
                })(step, delay);
            });

            var endTimer = setTimeout(function () {
                document.querySelectorAll('#sim-nb-cells .sim-nb-cell.is-playing, #sim-nb-rail .sim-nb-node.is-playing').forEach(function (el) {
                    el.classList.remove('is-playing');
                });
            }, delay + 450);
            simNbReplayTimers.push(endTimer);
        }

        function simEscHtml(s) {
            return String(s == null ? '' : s)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        function simResetChat() {
            simHistory = [];
            simRollingSummary = '';
            simLeadName = '';
            simLeadPhone = '';
            simUpdateMemoryBar();
            simNbReset();
            var box = document.getElementById('sim-messages');
            box.innerHTML = '<div class="sim-empty-chat">Chọn câu mẫu phía trên hoặc gõ tin nhắn bên dưới để test trực tiếp Pipeline thật với Kho kiến thức &amp; cấu hình FE bên trái.</div>';
        }

        function simRenderMarkdownSafe(raw) {
            var esc = String(raw || '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');

            var lines = esc.split(/\r?\n/);
            var html = [];
            var inList = false;

            function inlineFmt(str) {
                return str
                    .replace(/\*\*([^*\n]+)\*\*/g, '<strong>$1</strong>')
                    .replace(/\*([^*\n]+)\*/g, '<em>$1</em>')
                    .replace(/&lt;(https?:\/\/[^&\s]+)&gt;/g, '<a href="$1" target="_blank" rel="noopener noreferrer">$1</a>')
                    .replace(/(^|[\s(>])(https?:\/\/[^\s&lt;&gt;&quot;)\]]+)/g, '$1<a href="$2" target="_blank" rel="noopener noreferrer">$2</a>');
            }

            for (var i = 0; i < lines.length; i++) {
                var line = lines[i].trim();
                if (!line) {
                    if (inList) { html.push('</ul>'); inList = false; }
                    continue;
                }
                if (/^(?:-|•|\*)\s+/.test(line)) {
                    if (!inList) { html.push('<ul>'); inList = true; }
                    html.push('<li>' + inlineFmt(line.replace(/^(?:-|•|\*)\s+/, '')) + '</li>');
                } else {
                    if (inList) { html.push('</ul>'); inList = false; }
                    html.push('<p>' + inlineFmt(line) + '</p>');
                }
            }
            if (inList) html.push('</ul>');
            return html.join('');
        }

        function simAppendBubble(role, text, meta) {
            var box = document.getElementById('sim-messages');
            var empty = box.querySelector('.sim-empty-chat');
            if (empty) empty.remove();

            var wrap = document.createElement('div');
            wrap.className = 'sim-bubble-wrap ' + (role === 'user' ? 'is-user' : (role === 'error' ? 'is-bot is-err' : 'is-bot'));

            var bubble = document.createElement('div');
            if (role === 'bot' && text !== 'Đang chạy qua Gateway Pipeline...') {
                bubble.className = 'sim-bubble';
                bubble.innerHTML = simRenderMarkdownSafe(text);
            } else {
                bubble.className = 'sim-bubble is-raw';
                bubble.textContent = text;
            }
            wrap.appendChild(bubble);

            if (meta) {
                var metaRow = document.createElement('div');
                metaRow.className = 'sim-meta num';

                if (meta._styleTag) {
                    var st = document.createElement('span');
                    st.className = 'pill pill-neutral';
                    st.style.fontSize = '11px';
                    st.textContent = meta._styleTag;
                    metaRow.appendChild(st);
                }

                if (meta.key_name) {
                    var k = document.createElement('span');
                    var isZero = /^(shield:|cache:|router:)/.test(meta.key_name);
                    k.className = 'pill ' + (isZero ? 'pill-ok' : 'pill-cf');
                    k.style.fontSize = '11px';
                    k.textContent = meta.key_name;
                    metaRow.appendChild(k);
                }
                if (meta.duration_ms) {
                    var d = document.createElement('span');
                    d.textContent = meta.duration_ms + ' ms';
                    metaRow.appendChild(d);
                }
                if (meta.usage && meta.usage.total_tokens) {
                    var t = document.createElement('span');
                    t.textContent = '· ' + Number(meta.usage.total_tokens).toLocaleString() + ' tok';
                    metaRow.appendChild(t);
                }
                if (meta.parsed && (meta.parsed.name || meta.parsed.phone)) {
                    var lead = document.createElement('span');
                    lead.className = 'pill pill-warn';
                    lead.style.fontSize = '11px';
                    lead.textContent = 'Lead: ' + [meta.parsed.name, meta.parsed.phone].filter(Boolean).join(' · ');
                    metaRow.appendChild(lead);
                }
                if (typeof meta._traceRunIdx === 'number' && meta._traceRunIdx >= 0) {
                    var traceBtn = document.createElement('button');
                    traceBtn.type = 'button';
                    traceBtn.className = 'sim-trace-link-btn';
                    traceBtn.textContent = '▶ Xem Notebook F0→F8';
                    traceBtn.onclick = (function (idx) {
                        return function () { simNbRenderRun(idx, true); };
                    })(meta._traceRunIdx);
                    metaRow.appendChild(traceBtn);
                }
                wrap.appendChild(metaRow);

                if (meta.parsed) {
                    var det = document.createElement('details');
                    det.style.fontSize = '11px';
                    det.style.color = 'var(--grey-500)';
                    var sum = document.createElement('summary');
                    sum.style.cursor = 'pointer';
                    sum.textContent = 'Xem JSON Satek';
                    var pre = document.createElement('pre');
                    pre.className = 'mono';
                    pre.style.margin = '4px 0 0';
                    pre.style.padding = '8px';
                    pre.style.borderRadius = '8px';
                    pre.style.background = 'var(--surface)';
                    pre.style.whiteSpace = 'pre-wrap';
                    pre.textContent = JSON.stringify(meta.parsed, null, 2);
                    det.appendChild(sum);
                    det.appendChild(pre);
                    wrap.appendChild(det);
                }
            }

            box.appendChild(wrap);
            box.scrollTop = box.scrollHeight;
            return wrap;
        }

        function simQuickSend(text) {
            document.getElementById('sim-input').value = text;
            simSendMessage();
        }

        function simHandleSubmit(e) {
            e.preventDefault();
            simSendMessage();
        }

        async function simSendMessage() {
            if (simBusy) return;
            var input = document.getElementById('sim-input');
            var btn = document.getElementById('sim-send-btn');
            var text = input.value.trim();
            if (!text) return;

            input.value = '';
            simHistory.push({ role: 'user', content: text });
            simAppendBubble('user', text);

            var typing = simAppendBubble('bot', 'Đang chạy qua Gateway Pipeline...');
            simNbShowLoading(text);
            simBusy = true;
            btn.disabled = true;

            try {
                var cfgPayload = simReadConfig();
                if (simLeadName) cfgPayload.knownName = simLeadName;
                if (simLeadPhone) cfgPayload.knownPhone = simLeadPhone;
                if (simRollingSummary) cfgPayload.previousSummary = simRollingSummary;

                // Giữ đúng cửa sổ 10 tin nhắn gần nhất như Satek-Manage-BE + dồn trí nhớ xa vào previousSummary
                var windowMessages = simHistory.slice(-10);

                var res = await fetch(window.__SIM_ROUTES__.chat, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': @json(csrf_token())
                    },
                    body: JSON.stringify({
                        messages: windowMessages,
                        config: cfgPayload
                    })
                });
                var data = await res.json();
                typing.remove();

                if (data.system_prompt) {
                    simLastSystemPrompt = data.system_prompt;
                    var pre = document.getElementById('sim-prompt-preview');
                    if (!pre.hasAttribute('hidden')) pre.textContent = simLastSystemPrompt;
                }

                if (data.pool_usage) {
                    updatePoolQuotaWidgets(data.pool_usage);
                }

                if (!res.ok || !data.ok) {
                    simNbReset();
                    simAppendBubble('error', 'Lỗi (' + res.status + '): ' + (data.error || data.message || 'Không thể kết nối AI'), data);
                } else {
                    if (data.parsed && typeof data.parsed === 'object') {
                        if (typeof data.parsed.name === 'string' && data.parsed.name.trim()) simLeadName = data.parsed.name.trim();
                        if (typeof data.parsed.phone === 'string' && data.parsed.phone.trim()) simLeadPhone = data.parsed.phone.trim();
                        if (typeof data.parsed.summary === 'string' && data.parsed.summary.trim()) simRollingSummary = data.parsed.summary.trim();
                    }
                    simHistory.push({ role: 'assistant', content: data.reply || data.raw_content });
                    simUpdateMemoryBar();
                    data._styleTag = (cfgPayload.tone || 'friendly') + ' · ' + String(cfgPayload.pronoun || '').split('(')[0].trim();
                    if (data.trace && Array.isArray(data.trace.steps)) {
                        var runIdx = simTraceRuns.push({
                            turn: simTraceRuns.length + 1,
                            query: text,
                            duration_ms: data.duration_ms || data.trace.total_ms || 0,
                            trace: data.trace
                        }) - 1;
                        data._traceRunIdx = runIdx;
                        simNbRenderRun(runIdx, false);
                    }
                    simAppendBubble('bot', data.reply || '(Trống)', data);
                }
            } catch (err) {
                typing.remove();
                simNbReset();
                simAppendBubble('error', 'Lỗi mạng: ' + (err && err.message ? err.message : String(err)));
            } finally {
                simBusy = false;
                btn.disabled = false;
                input.focus();
            }
        }

        function updatePoolQuotaWidgets(usage) {
            if (!usage || typeof usage !== 'object') return;
            var pct = Number(usage.percent || 0);
            var clamped = Math.max(0, Math.min(100, pct));
            var barClass = 'prog-fill' + (pct >= 100 ? ' is-full' : (pct >= 75 ? ' is-warn' : ''));

            var sqPct = document.getElementById('sq-overall-pct');
            if (sqPct) sqPct.textContent = pct + '%';
            var sqBar = document.getElementById('sq-overall-bar');
            if (sqBar) { sqBar.style.width = clamped + '%'; sqBar.className = barClass; }

            var kpiPct = document.getElementById('kpi-pool-pct');
            if (kpiPct) kpiPct.textContent = pct + '%';
            var kpiBar = document.getElementById('kpi-pool-bar');
            if (kpiBar) { kpiBar.style.width = clamped + '%'; kpiBar.className = barClass; }

            var mobilePill = document.getElementById('mobile-pool-pill');
            if (mobilePill) mobilePill.textContent = 'Pool ' + pct + '%';

            if (Number(usage.groq_keys || 0) > 0) {
                var tokUsed = Number(usage.groq_tokens_used || 0).toLocaleString('en-US');
                var tokLimit = Number(usage.groq_tokens_limit || 0).toLocaleString('en-US');
                var reqUsed = Number(usage.groq_used || 0).toLocaleString('en-US');
                var reqLimit = Number(usage.groq_limit || 0).toLocaleString('en-US');
                var sqGroqTok = document.getElementById('sq-groq-tok');
                if (sqGroqTok) sqGroqTok.innerHTML = '<strong>' + tokUsed + '</strong> / ' + tokLimit + ' tok';
                var sqGroqReq = document.getElementById('sq-groq-req');
                if (sqGroqReq) sqGroqReq.textContent = reqUsed + '/' + reqLimit + ' req';
                var kpiSub = document.getElementById('kpi-pool-sub');
                if (kpiSub) kpiSub.textContent = tokUsed + ' / ' + tokLimit + ' tok';
            }

            if (Number(usage.cloudflare_keys || 0) > 0) {
                var neuUsed = Number(usage.neurons_used || 0);
                var neuLimit = Number(usage.neurons_limit || 0);
                var neuPct = neuLimit > 0 ? Math.min(100, Math.round((neuUsed / neuLimit) * 1000) / 10) : 0;
                var sqCfNeu = document.getElementById('sq-cf-neu');
                if (sqCfNeu) sqCfNeu.innerHTML = '<strong>' + neuUsed.toLocaleString('en-US', { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + '</strong> / ' + neuLimit.toLocaleString('en-US') + ' neu';
                var sqCfPct = document.getElementById('sq-cf-pct');
                if (sqCfPct) sqCfPct.textContent = neuPct + '%';
            }
        }

        if (window.__SIM_INITIAL_ID__) {
            simOpenProfile(window.__SIM_INITIAL_ID__, false);
        }
    </script>
</body>
</html>
