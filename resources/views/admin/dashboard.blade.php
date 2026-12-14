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

        .detail-modal-body {
            padding: 24px;
            background: var(--surface);
            display: flex;
            flex-direction: column;
            gap: 16px;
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
        .msg-item.is-assistant { background: var(--primary-100); color: var(--grey-900); }
        .msg-item.is-system { background: var(--grey-200); color: var(--grey-700); }
        .msg-item-role {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--grey-500);
            margin-bottom: 4px;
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
            line-height: 1.5;
            white-space: pre-wrap;
            word-break: break-word;
        }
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
                <div class="preview-label">Messages gửi lên</div>
                <div id="log-modal-messages" style="display:flex;flex-direction:column;gap:8px;"></div>
            </div>

            <div>
                <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;">
                    <span class="preview-label" style="margin:0">Câu trả lời của AI</span>
                    <button type="button" class="btn btn-secondary btn-sm" id="log-copy-reply">Copy câu trả lời</button>
                </div>
                <div class="msg-item is-assistant" id="log-modal-reply"></div>
            </div>

            <details id="log-reasoning-wrap" style="display:none">
                <summary style="cursor:pointer;font-size:13px;font-weight:600;color:var(--primary-600)">Xem phần suy luận &amp; chẩn đoán (Reasoning)</summary>
                <div class="msg-item" id="log-modal-reasoning" style="margin-top:8px;"></div>
            </details>

            <div id="log-error-wrap" style="display:none">
                <div class="preview-label" style="color:var(--err-fg)">Lỗi</div>
                <div class="alert alert-err" id="log-modal-error"></div>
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
            copyBtn.onclick = function () { copyText(replyText, copyBtn); };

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

        /* ========== FE Config Simulator (DB Profiles + KB Upload + Multi-Turn Sandbox) ========== */
        var simProfiles = Array.isArray(window.__SIM_PROFILES__) ? window.__SIM_PROFILES__ : [];
        var simCurrentProfile = null;
        var simKbFiles = [];
        var simQnaItems = [];
        var simEditingKbId = null;
        var simHistory = [];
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

        function simResetChat() {
            simHistory = [];
            var box = document.getElementById('sim-messages');
            box.innerHTML = '<div class="sim-empty-chat">Chọn câu mẫu phía trên hoặc gõ tin nhắn bên dưới để test trực tiếp Pipeline thật với Kho kiến thức &amp; cấu hình FE bên trái.</div>';
        }

        function simAppendBubble(role, text, meta) {
            var box = document.getElementById('sim-messages');
            var empty = box.querySelector('.sim-empty-chat');
            if (empty) empty.remove();

            var wrap = document.createElement('div');
            wrap.className = 'sim-bubble-wrap ' + (role === 'user' ? 'is-user' : (role === 'error' ? 'is-bot is-err' : 'is-bot'));

            var bubble = document.createElement('div');
            bubble.className = 'sim-bubble';
            bubble.textContent = text;
            wrap.appendChild(bubble);

            if (meta) {
                var metaRow = document.createElement('div');
                metaRow.className = 'sim-meta num';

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
            simBusy = true;
            btn.disabled = true;

            try {
                var res = await fetch(window.__SIM_ROUTES__.chat, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': @json(csrf_token())
                    },
                    body: JSON.stringify({
                        messages: simHistory,
                        config: simReadConfig()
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
                    simAppendBubble('error', 'Lỗi (' + res.status + '): ' + (data.error || data.message || 'Không thể kết nối AI'), data);
                } else {
                    simHistory.push({ role: 'assistant', content: data.raw_content || data.reply });
                    simAppendBubble('bot', data.reply || '(Trống)', data);
                }
            } catch (err) {
                typing.remove();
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
