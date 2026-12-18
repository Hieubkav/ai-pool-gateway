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
            --luna-bg: hsl(262, 92%, 95%);
            --luna-fg: hsl(262, 68%, 30%);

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

        /* App Shell: Fixed 244px Sidebar + Fluid Main (collapsible) */
        .app-shell {
            display: grid;
            grid-template-columns: 244px minmax(0, 1fr);
            min-height: 100vh;
            padding-top: 3px;
            transition: grid-template-columns 180ms ease;
        }
        body.sidebar-collapsed .app-shell {
            grid-template-columns: 0px minmax(0, 1fr);
        }

        .sidebar {
            background: var(--sidebar-bg);
            border-right: 1px solid var(--grey-200);
            padding: 14px 10px 12px;
            display: flex;
            flex-direction: column;
            gap: 12px;
            position: sticky;
            top: 3px;
            height: calc(100vh - 3px);
            overflow-y: auto;
            scrollbar-width: none;
            -ms-overflow-style: none;
            min-width: 0;
            transition: opacity 150ms ease, padding 180ms ease;
        }
        .sidebar::-webkit-scrollbar {
            width: 0;
            height: 0;
            display: none;
        }
        body.sidebar-collapsed .sidebar {
            opacity: 0;
            padding: 0;
            border-right-width: 0;
            overflow: hidden;
            pointer-events: none;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 4px 10px;
        }
        .brand-sidebar-head {
            align-items: flex-start;
            justify-content: space-between;
            gap: 8px;
            padding: 2px 6px 4px 10px;
        }
        .brand-lockup {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 4px;
            min-width: 0;
        }
        .brand-logo-img {
            height: 22px;
            width: auto;
            max-width: 112px;
            object-fit: contain;
            display: block;
        }
        .brand-logo-mobile {
            height: 18px;
            max-width: 88px;
        }
        .brand-subtitle-line {
            font-size: 12.5px;
            font-weight: 700;
            color: var(--grey-700);
            letter-spacing: -0.01em;
            line-height: 1.2;
            white-space: nowrap;
        }
        .sidebar-toggle-btn,
        .sidebar-reopen-btn {
            width: 30px;
            height: 30px;
            border-radius: var(--radius-sm);
            border: 1px solid transparent;
            background: transparent;
            color: var(--grey-500);
            display: inline-grid;
            place-items: center;
            cursor: pointer;
            flex-shrink: 0;
            transition: background-color 140ms ease, color 140ms ease, border-color 140ms ease;
        }
        .sidebar-toggle-btn:hover,
        .sidebar-reopen-btn:hover {
            background: var(--surface);
            color: var(--grey-900);
            border-color: var(--grey-200);
            box-shadow: 0 1px 2px hsla(215, 25%, 15%, 0.05);
        }
        .sidebar-toggle-btn:focus-visible,
        .sidebar-reopen-btn:focus-visible {
            outline: 2px solid var(--primary-500);
            outline-offset: 1px;
        }
        .page-head-left {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            min-width: 0;
        }
        .sidebar-reopen-btn {
            display: none;
            margin-top: 2px;
            background: var(--surface);
            border-color: var(--grey-200);
            color: var(--grey-700);
            box-shadow: 0 1px 2px hsla(215, 25%, 15%, 0.05);
        }
        body.sidebar-collapsed .sidebar-reopen-btn {
            display: inline-grid;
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
            gap: 2px;
        }
        .nav-section-label {
            font-size: 10.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: var(--grey-500);
            padding: 0 10px 4px;
        }
        .nav-item {
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 6px;
            padding: 7px 10px;
            border: 0;
            border-left: 3px solid transparent;
            border-radius: var(--radius-md);
            background: transparent;
            color: var(--grey-700);
            font-family: inherit;
            font-size: 13.5px;
            font-weight: 500;
            text-align: left;
            white-space: nowrap;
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
            gap: 8px;
            min-width: 0;
            overflow: hidden;
        }
        .nav-item-left > span {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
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
            border-radius: 11px;
            padding: 11px 12px;
            display: flex;
            flex-direction: column;
            gap: 8px;
            box-shadow: 0 1px 2px hsla(215, 25%, 15%, 0.04), 0 4px 10px hsla(215, 25%, 15%, 0.03);
            cursor: pointer;
            transition: border-color 140ms ease, box-shadow 140ms ease;
        }
        .sidebar-quota:hover {
            border-color: hsl(228, 72%, 82%);
            box-shadow: 0 2px 8px hsla(230, 68%, 48%, 0.09);
        }
        .sidebar-quota:focus-visible {
            outline: 2px solid var(--primary-500);
            outline-offset: 1px;
        }
        .sq-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 6px;
            white-space: nowrap;
        }
        .sq-label {
            font-size: 11.5px;
            font-weight: 600;
            color: var(--grey-500);
        }
        .sq-pill-luna {
            font-size: 11px;
            font-weight: 700;
            padding: 1.5px 7px;
            border-radius: 999px;
            background: var(--luna-bg);
            color: var(--luna-fg);
        }
        .sq-pill-cf {
            font-size: 11px;
            font-weight: 700;
            padding: 1.5px 7px;
            border-radius: 999px;
            background: var(--cf-bg);
            color: var(--cf-fg);
        }
        .sq-metric {
            display: flex;
            flex-direction: column;
            gap: 1px;
        }
        .sq-hero-row {
            display: flex;
            align-items: baseline;
            gap: 4px;
            line-height: 1.1;
        }
        .sq-hero-vnd {
            font-size: 19px;
            font-weight: 700;
            letter-spacing: -0.025em;
            color: var(--grey-900);
        }
        .sq-hero-cap {
            font-size: 11.5px;
            font-weight: 500;
            color: var(--grey-400);
        }
        .sq-sub-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 6px;
            font-size: 11.5px;
            color: var(--grey-500);
            white-space: nowrap;
        }
        .sq-detail-link {
            font-size: 11px;
            font-weight: 600;
            color: var(--primary-600);
        }
        .sq-free-strip {
            padding-top: 8px;
            border-top: 1px solid var(--grey-100);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            font-size: 11px;
            color: var(--grey-500);
            white-space: nowrap;
        }
        .sq-free-item {
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        .sq-free-item strong {
            color: var(--grey-800);
            font-weight: 700;
        }
        .sq-dot {
            width: 6px;
            height: 6px;
            border-radius: 999px;
            flex-shrink: 0;
        }
        .sq-dot-cf { background: var(--primary-500); }
        .sq-dot-groq { background: var(--warn-dot); }
        .sq-is-dim {
            opacity: 0.65;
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
            padding: 16px 22px 44px;
        }
        @media (max-width: 1200px) {
            .main-wrap { padding: 14px 14px 36px; }
        }
        .main-inner {
            max-width: 1320px;
            margin: 0 auto;
            display: flex;
            flex-direction: column;
            gap: 16px;
            transition: max-width 180ms ease;
        }
        body.sidebar-collapsed .main-inner {
            max-width: 1600px;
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
            .app-shell,
            body.sidebar-collapsed .app-shell { grid-template-columns: 1fr; }
            .sidebar { display: none; }
            .sidebar-reopen-btn,
            body.sidebar-collapsed .sidebar-reopen-btn { display: none; }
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

        /* KPI Strip (4 balanced cards, stays 1-row down to 820px) */
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px;
        }
        @media (max-width: 820px) {
            .kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 520px) {
            .kpi-grid { grid-template-columns: 1fr; }
        }
        .kpi-card {
            background: var(--surface);
            border-radius: var(--radius-lg);
            padding: 13px 16px;
            min-height: 108px;
            box-shadow: var(--shadow-card);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 8px;
            text-align: left;
            border: 1px solid transparent;
            font-family: inherit;
        }
        .kpi-card.is-clickable {
            cursor: pointer;
            transition: transform 140ms ease, box-shadow 140ms ease, border-color 140ms ease;
        }
        .kpi-card.is-clickable:hover {
            transform: translateY(-1px);
            border-color: var(--grey-200);
            box-shadow: 0 2px 4px hsla(215, 25%, 15%, 0.06), 0 8px 20px hsla(215, 25%, 15%, 0.06);
        }
        .kpi-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            min-height: 22px;
        }
        .kpi-label {
            font-size: 12px;
            font-weight: 600;
            color: var(--grey-500);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .kpi-pill {
            display: inline-flex;
            align-items: center;
            padding: 2px 7px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 700;
            line-height: 1.25;
            white-space: nowrap;
            flex-shrink: 0;
        }
        .kpi-pill-ok { background: var(--ok-bg); color: var(--ok-fg); }
        .kpi-pill-warn { background: var(--warn-bg); color: var(--warn-fg); }
        .kpi-pill-luna { background: var(--luna-bg); color: var(--luna-fg); }
        .kpi-pill-cf { background: var(--cf-bg); color: var(--cf-fg); }
        .kpi-icon-box {
            width: 22px;
            height: 22px;
            border-radius: 6px;
            background: var(--grey-100);
            color: var(--grey-500);
            display: inline-grid;
            place-items: center;
            flex-shrink: 0;
        }
        .kpi-body {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        .kpi-value {
            font-size: 22px;
            font-weight: 700;
            letter-spacing: -0.025em;
            color: var(--grey-900);
            line-height: 1.1;
            white-space: nowrap;
        }
        .kpi-unit {
            font-size: 12.5px;
            font-weight: 500;
            color: var(--grey-500);
        }
        .kpi-prog {
            margin-top: 0;
            height: 4px;
        }
        .kpi-sub {
            font-size: 11.5px;
            color: var(--grey-500);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            line-height: 1.3;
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
            padding: 14px 18px;
            border-bottom: 1px solid var(--grey-200);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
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

        /* Tables (Compact, high-density, full-width fluid columns) */
        .table-wrap { overflow-x: auto; }
        table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
            font-size: 13.5px;
        }
        th {
            padding: 7px 12px;
            font-size: 11.5px;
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
            padding: 7px 12px;
            vertical-align: middle;
            border-bottom: 1px solid var(--grey-100);
            color: var(--grey-800);
        }
        table.logs-table {
            table-layout: fixed;
        }
        table.logs-table thead th {
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--grey-500);
            padding: 8px 14px;
            background: hsl(214, 30%, 97%);
        }
        table.logs-table td {
            padding: 8px 14px;
        }
        table.logs-table tbody tr:hover {
            background: hsl(224, 60%, 98%);
        }
        table.logs-table tbody tr.is-row-err {
            box-shadow: inset 3px 0 0 var(--err-accent);
        }
        table.logs-table tbody tr.is-row-err:hover {
            background: hsl(356, 80%, 98%);
        }
        .log-col-meta { width: 184px; }
        .log-col-perf { width: 118px; }
        .log-col-act { width: 82px; }
        .log-read-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 5px 12px;
            border-radius: var(--radius-sm);
            border: 1px solid hsl(228, 72%, 86%);
            background: var(--primary-100);
            color: var(--primary-700);
            font-family: inherit;
            font-size: 12px;
            font-weight: 600;
            line-height: 1.2;
            cursor: pointer;
            transition: background-color 140ms ease, color 140ms ease, border-color 140ms ease;
        }
        .log-read-btn:hover,
        tr.is-row-clickable:hover .log-read-btn {
            background: var(--primary-500);
            border-color: var(--primary-500);
            color: #ffffff;
        }
        .log-read-btn:focus-visible {
            outline: 2px solid var(--primary-500);
            outline-offset: 2px;
        }
        .log-meta-top {
            font-size: 12.5px;
            font-weight: 600;
            color: var(--grey-900);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            line-height: 1.3;
        }
        .log-meta-src {
            font-weight: 400;
            color: var(--grey-500);
        }
        .log-meta-sub {
            margin-top: 3px;
            display: flex;
            align-items: center;
            gap: 6px;
            min-width: 0;
        }
        .log-meta-key {
            font-size: 11px;
            color: var(--grey-500);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .log-badge {
            display: inline-flex;
            align-items: center;
            gap: 3px;
            padding: 2px 7px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 600;
            line-height: 1.15;
            white-space: nowrap;
            flex-shrink: 0;
        }
        .log-badge-ok { background: var(--ok-bg); color: var(--ok-fg); }
        .log-badge-luna { background: var(--luna-bg); color: var(--luna-fg); }
        .log-badge-groq { background: var(--groq-bg); color: var(--groq-fg); }
        .log-badge-cf { background: var(--cf-bg); color: var(--cf-fg); }
        .log-badge-err { background: var(--err-bg); color: var(--err-fg); }
        .log-badge-lead { background: var(--warn-bg); color: var(--warn-fg); }
        .log-ms {
            font-size: 13px;
            font-weight: 600;
            color: var(--grey-900);
            line-height: 1.3;
        }
        .log-ms-fast { color: var(--ok-fg); }
        .log-ms-slow { color: var(--warn-fg); }
        .log-ms-err { color: var(--err-fg); }
        .log-tok-sub {
            font-size: 11.5px;
            color: var(--grey-500);
            margin-top: 2px;
        }
        .log-reply-arrow {
            color: var(--grey-400);
            margin-right: 4px;
            font-weight: 500;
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
        .pill-luna { background: var(--luna-bg); color: var(--luna-fg); }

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

        /* Log Preview & Compact 2-Row Filter Header */
        .log-card-head {
            padding: 11px 18px;
            border-bottom: 1px solid var(--grey-100);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }
        .log-head-title {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            min-width: 0;
        }
        .log-head-title h2 {
            margin: 0;
            font-size: 15.5px;
            font-weight: 700;
            letter-spacing: -0.015em;
            color: var(--grey-900);
        }
        .log-count-pill {
            display: inline-flex;
            align-items: center;
            padding: 2px 8px;
            border-radius: 999px;
            background: var(--grey-100);
            color: var(--grey-700);
            font-size: 12px;
            font-weight: 700;
            line-height: 1.25;
        }
        .log-clear-link {
            font-size: 12px;
            font-weight: 600;
            color: var(--grey-500);
            text-decoration: none;
            padding: 2px 7px;
            border-radius: var(--radius-sm);
            transition: background-color 140ms ease, color 140ms ease;
        }
        .log-clear-link:hover {
            background: var(--err-bg);
            color: var(--err-fg);
        }
        .log-head-time {
            display: inline-flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }
        .log-toolbar-strip {
            padding: 8px 18px;
            background: hsl(214, 32%, 98.5%);
            border-bottom: 1px solid var(--grey-200);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }
        .log-ctrl {
            height: 32px;
            padding: 0 10px;
            border-radius: var(--radius-md);
            border: 1px solid var(--grey-300);
            background: var(--surface);
            color: var(--grey-900);
            font-family: inherit;
            font-size: 12.5px;
            transition: border-color 140ms ease, box-shadow 140ms ease;
        }
        .log-ctrl:focus-visible {
            outline: 2px solid var(--primary-500);
            outline-offset: 1px;
            border-color: transparent;
        }
        .log-range-select {
            font-weight: 600;
            color: var(--grey-800);
            padding-right: 26px;
            cursor: pointer;
        }
        .log-date-pill {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            height: 32px;
            padding: 0 8px;
            border-radius: var(--radius-md);
            border: 1px solid var(--grey-300);
            background: var(--surface);
            transition: border-color 140ms ease, box-shadow 140ms ease;
        }
        .log-date-pill:focus-within {
            border-color: var(--primary-500);
            box-shadow: 0 0 0 2px hsla(230, 70%, 54%, 0.16);
        }
        .log-date-bare {
            border: 0;
            background: transparent;
            color: var(--grey-800);
            font-family: inherit;
            font-size: 12px;
            width: 112px;
            height: 28px;
            padding: 0 2px;
            outline: none;
        }
        .log-date-sep {
            color: var(--grey-400);
            font-size: 11.5px;
            user-select: none;
        }
        .log-search-wrap {
            position: relative;
            flex: 1 1 220px;
            min-width: 180px;
            display: flex;
            align-items: center;
        }
        .log-search-icon {
            position: absolute;
            left: 10px;
            color: var(--grey-400);
            pointer-events: none;
        }
        .log-filter-search {
            width: 100%;
            padding-left: 30px;
            font-size: 13px;
        }
        .log-filter-select {
            width: auto;
            color: var(--grey-800);
            cursor: pointer;
        }
        .log-submit-btn {
            height: 32px;
            padding: 0 14px;
            font-size: 12.5px;
            border-radius: var(--radius-md);
            white-space: nowrap;
        }
        .settings-card {
            max-width: 640px;
        }
        .settings-stat-strip {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            padding: 10px 14px;
            border-radius: var(--radius-md);
            background: var(--well);
            border: 1px solid var(--grey-200);
            font-size: 13px;
            color: var(--grey-700);
        }
        .settings-stat-strip strong {
            color: var(--grey-900);
            font-weight: 700;
        }
        .settings-muted {
            font-size: 11.5px;
            color: var(--grey-500);
            font-weight: 500;
        }
        .settings-grid-3 {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
        }
        @media (max-width: 640px) {
            .settings-grid-3 { grid-template-columns: 1fr; }
        }
        .settings-label-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 6px;
        }
        .settings-input {
            padding: 7px 10px !important;
            font-size: 13.5px !important;
        }
        .settings-mini-act {
            border: 0;
            background: transparent;
            padding: 0;
            font-family: inherit;
            font-size: 11.5px;
            font-weight: 600;
            color: var(--primary-600);
            cursor: pointer;
        }
        .settings-mini-act:hover { text-decoration: underline; }
        .settings-mini-act.is-muted { color: var(--grey-500); font-weight: 500; }
        .settings-price-block {
            padding-top: 12px;
            border-top: 1px solid var(--grey-100);
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .settings-section-lbl {
            font-size: 11.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--grey-500);
        }
        .settings-foot {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding-top: 10px;
            border-top: 1px solid var(--grey-100);
        }
        .settings-stack {
            display: flex;
            flex-direction: column;
            gap: 20px;
            max-width: 1040px;
        }
        .warmth-card {
            width: 100%;
        }
        .warmth-head {
            padding: 15px 20px;
            align-items: flex-start;
        }
        .warmth-head-title {
            min-width: 0;
            flex: 1 1 320px;
        }
        .warmth-head-controls {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 12px;
        }
        .warmth-mode-seg button {
            padding: 5px 10px;
            font-size: 12px;
        }
        .tw-switch-wrap {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            user-select: none;
            padding: 4px 10px 4px 6px;
            border-radius: 999px;
            background: var(--well);
            border: 1px solid var(--grey-200);
        }
        .tw-switch-input {
            position: absolute;
            opacity: 0;
            width: 1px;
            height: 1px;
            pointer-events: none;
        }
        .tw-switch-track {
            width: 36px;
            height: 20px;
            border-radius: 999px;
            background: var(--grey-300);
            position: relative;
            transition: background 0.16s ease;
            flex-shrink: 0;
        }
        .tw-switch-thumb {
            position: absolute;
            top: 2px;
            left: 2px;
            width: 16px;
            height: 16px;
            border-radius: 50%;
            background: #fff;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.2);
            transition: transform 0.16s ease;
        }
        .tw-switch-input:checked + .tw-switch-track {
            background: #16a34a;
        }
        .tw-switch-input:checked + .tw-switch-track .tw-switch-thumb {
            transform: translateX(16px);
        }
        .tw-switch-input:focus-visible + .tw-switch-track {
            outline: 2px solid var(--primary-500);
            outline-offset: 2px;
        }
        .tw-switch-label {
            font-size: 12.5px;
            font-weight: 700;
            color: var(--grey-800);
            min-width: 42px;
        }
        .warmth-body {
            padding: 16px 20px 20px;
            display: flex;
            flex-direction: column;
            gap: 16px;
        }
        .warmth-subtabs {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 4px;
            border-radius: var(--radius-md);
            background: var(--well);
            border: 1px solid var(--grey-200);
            align-self: flex-start;
        }
        .warmth-subtab {
            border: 0;
            background: transparent;
            padding: 6px 12px;
            border-radius: 7px;
            font-family: inherit;
            font-size: 12.5px;
            font-weight: 600;
            color: var(--grey-600);
            cursor: pointer;
            transition: background 0.14s ease, color 0.14s ease;
        }
        .warmth-subtab[aria-selected="true"] {
            background: var(--surface);
            color: var(--grey-900);
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.08);
        }
        .warmth-panel {
            display: flex;
            flex-direction: column;
            gap: 14px;
        }
        .warmth-panel[hidden] { display: none; }
        .warmth-cmd-bar {
            display: flex;
            flex-direction: column;
            gap: 10px;
            padding: 14px;
            border-radius: var(--radius-md);
            background: var(--well);
            border: 1px solid var(--grey-200);
        }
        .warmth-cmd-selects {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
        }
        .warmth-cmd-input-row {
            display: flex;
            gap: 10px;
            align-items: center;
        }
        .warmth-cmd-input-row input {
            flex: 1 1 auto;
            min-width: 0;
        }
        .warmth-presets, .warmth-sample-tabs {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px;
        }
        .warmth-chip {
            border: 1px solid var(--grey-200);
            background: var(--surface);
            color: var(--grey-700);
            border-radius: 999px;
            padding: 4px 10px;
            font-family: inherit;
            font-size: 12px;
            font-weight: 500;
            cursor: pointer;
            transition: border-color 0.14s ease, background 0.14s ease, color 0.14s ease;
        }
        .warmth-chip:hover {
            border-color: var(--primary-400);
            color: var(--primary-700);
            background: #eff6ff;
        }
        .warmth-chip.is-active {
            border-color: var(--primary-500);
            background: #eff6ff;
            color: var(--primary-700);
            font-weight: 600;
        }
        .warmth-empty {
            padding: 18px;
            border-radius: var(--radius-md);
            background: var(--well);
            border: 1px dashed var(--grey-300);
            font-size: 13px;
            color: var(--grey-600);
            line-height: 1.55;
        }
        .warmth-alert-err {
            padding: 10px 14px;
            border-radius: var(--radius-md);
            background: var(--err-bg);
            color: var(--err-fg);
            font-size: 13px;
            font-weight: 500;
        }
        .warmth-ab-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
        }
        .warmth-ab-col {
            display: flex;
            flex-direction: column;
            gap: 12px;
            padding: 14px 16px;
            border-radius: var(--radius-md);
            border: 1px solid var(--grey-200);
            background: var(--surface);
            min-width: 0;
        }
        .warmth-ab-col.is-off {
            background: #f8fafc;
        }
        .warmth-ab-col.is-on {
            border-top: 3px solid #16a34a;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
        }
        .warmth-ab-col-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            flex-wrap: wrap;
        }
        .warmth-ab-reply {
            font-size: 13.5px;
            line-height: 1.6;
            color: var(--grey-900);
            white-space: pre-wrap;
            word-break: break-word;
            flex: 1 1 auto;
        }
        .warmth-diff-chips {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }
        .warmth-tag {
            display: inline-flex;
            align-items: center;
            padding: 2px 8px;
            border-radius: 999px;
            font-size: 11.5px;
            font-weight: 600;
            background: #dcfce7;
            color: #14532d;
        }
        .warmth-ab-metrics {
            padding-top: 10px;
            border-top: 1px solid var(--grey-200);
            font-size: 12px;
            color: var(--grey-600);
            display: flex;
            flex-wrap: wrap;
            gap: 6px 12px;
        }
        .warmth-ab-foot {
            margin-top: 10px;
            padding: 10px 14px;
            border-radius: var(--radius-md);
            background: var(--well);
            border: 1px solid var(--grey-200);
            font-size: 12.5px;
            color: var(--grey-700);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }
        .warmth-skeleton-line {
            height: 14px;
            border-radius: 6px;
            background: linear-gradient(90deg, var(--grey-200) 25%, var(--grey-100) 50%, var(--grey-200) 75%);
            background-size: 200% 100%;
            animation: twShimmer 1.4s infinite linear;
        }
        @keyframes twShimmer {
            0% { background-position: 200% 0; }
            100% { background-position: -200% 0; }
        }
        .warmth-sample-stage {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        .warmth-sample-user {
            padding: 10px 14px;
            border-radius: var(--radius-md);
            background: var(--well);
            border: 1px solid var(--grey-200);
            font-size: 13px;
            color: var(--grey-900);
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            align-items: baseline;
        }
        .warmth-anti-gpt {
            padding: 10px 14px;
            border-radius: var(--radius-md);
            background: #fef2f2;
            border: 1px solid #fecaca;
            font-size: 12.5px;
            color: #7f1d1d;
            display: flex;
            align-items: baseline;
            gap: 10px;
            flex-wrap: wrap;
            line-height: 1.5;
        }
        .warmth-rules-list {
            padding-top: 12px;
            border-top: 1px solid var(--grey-200);
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .warmth-rules-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
        }
        .warmth-rule-item {
            padding: 12px 14px;
            border-radius: var(--radius-md);
            background: var(--well);
            border: 1px solid var(--grey-200);
        }
        .warmth-rule-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 4px;
            font-size: 13px;
            color: var(--grey-900);
        }
        .warmth-rule-item p {
            margin: 0;
            font-size: 12.5px;
            color: var(--grey-600);
            line-height: 1.5;
        }
        @media (max-width: 780px) {
            .warmth-ab-grid, .warmth-cmd-selects, .warmth-rules-grid { grid-template-columns: 1fr; }
            .warmth-cmd-input-row { flex-direction: column; align-items: stretch; }
        }
        .log-preview {
            width: 100%;
            max-width: 460px;
            min-width: 0;
            display: flex;
            flex-direction: column;
            gap: 2px;
        }
        .log-line-top,
        .log-line-sub {
            display: flex;
            align-items: center;
            gap: 8px;
            min-width: 0;
        }
        .log-q {
            flex: 1 1 auto;
            min-width: 0;
            font-size: 13.5px;
            font-weight: 600;
            color: var(--grey-900);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            line-height: 1.35;
        }
        .log-a {
            flex: 1 1 auto;
            min-width: 0;
            font-size: 12.5px;
            color: var(--grey-500);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            line-height: 1.35;
        }
        .log-err-line {
            flex: 1 1 auto;
            min-width: 0;
            font-size: 12.5px;
            font-weight: 500;
            color: var(--err-fg);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .log-inline-summary {
            flex: 0 1 260px;
            min-width: 0;
            font-size: 11.5px;
            color: var(--grey-400);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        @media (max-width: 1120px) {
            .log-inline-summary { display: none; }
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
        dialog.modal.modal-wide {
            width: min(980px, calc(100vw - 24px));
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

        /* Live Interactive 3-Tier ISO Flowchart (F0 -> F8 · Zero Emoji) */
        .sim-flow-card {
            margin-top: 18px;
            overflow: hidden;
        }
        .sim-flow-head {
            padding: 14px 18px;
            align-items: center;
            gap: 12px;
        }
        .sim-flow-top-stat {
            font-size: 12px;
            font-weight: 600;
            color: var(--grey-700);
            padding: 4px 10px;
            border-radius: var(--radius-sm);
            background: var(--canvas);
            border: 1px solid var(--grey-200);
            white-space: nowrap;
        }
        .sim-flow-top-stat[hidden],
        .sim-flow-loading[hidden],
        #sim-dev-details[hidden],
        #log-dev-details[hidden] { display: none !important; }
        .log-flow-toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 10px 14px;
            background: var(--canvas);
            border-bottom: 1px solid var(--grey-200);
        }
        .log-flow-card {
            border: 1px solid var(--grey-200);
            border-radius: var(--radius-md);
            overflow: hidden;
            background: var(--surface);
        }
        .sim-flow-loading {
            padding: 10px 18px;
            background: var(--canvas);
            border-bottom: 1px solid var(--grey-200);
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 12px;
            font-weight: 600;
            color: var(--primary-700);
        }
        .sim-flow-spinner {
            width: 14px;
            height: 14px;
            border-radius: 50%;
            border: 2px solid var(--grey-300);
            border-top-color: var(--primary-500);
            animation: simFlowSpin 700ms linear infinite;
            flex-shrink: 0;
        }
        @keyframes simFlowSpin { to { transform: rotate(360deg); } }

        .sim-flow-canvas-wrap {
            width: 100%;
            overflow-x: auto;
            padding: 12px 14px;
            background: var(--surface);
        }
        .sim-flow-svg {
            display: block;
            width: 100%;
            min-width: 740px;
            height: auto;
        }
        .sim-flow-svg text {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            user-select: none;
        }
        .sf-node {
            cursor: pointer;
            transition: opacity 200ms ease;
            outline: none;
        }
        .sf-node:hover rect,
        .sf-node:hover polygon {
            stroke-width: 2.3px;
        }
        .sf-node:focus-visible rect,
        .sf-node:focus-visible polygon {
            stroke-width: 2.6px;
        }
        .sf-edge {
            fill: none;
            transition: opacity 200ms ease, stroke 200ms ease, stroke-width 200ms ease;
        }
        .sf-dim {
            opacity: 0.24;
        }
        .sf-focus rect,
        .sf-focus polygon {
            stroke-width: 2.6px !important;
        }
        @keyframes sfDashFlow {
            to { stroke-dashoffset: -20; }
        }
        .sf-edge-anim {
            stroke-dasharray: 6 4;
            animation: sfDashFlow 680ms linear infinite;
        }
        @media (prefers-reduced-motion: reduce) {
            .sf-edge-anim { animation: none; stroke-dasharray: none; }
            .sf-node, .sf-edge { transition: none !important; }
            .sim-flow-spinner { animation: none; }
        }

        .sim-flow-caption {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 11px 18px;
            background: var(--canvas);
            border-top: 1px solid var(--grey-200);
            font-size: 13px;
            line-height: 1.5;
        }
        .sim-flow-cap-main {
            min-width: 0;
            flex: 1 1 420px;
        }
        .sim-flow-cap-label {
            font-weight: 700;
            color: var(--primary-700);
            margin-right: 6px;
        }
        .sim-flow-cap-text {
            color: var(--grey-800);
        }
        .sim-flow-cap-right {
            font-size: 12px;
            font-weight: 700;
            color: var(--grey-700);
            white-space: nowrap;
        }

        .sim-flow-dev {
            border-top: 1px solid var(--grey-200);
            background: var(--surface);
            padding: 9px 18px;
            font-size: 12px;
            color: var(--grey-500);
        }
        .sim-flow-dev > summary {
            cursor: pointer;
            font-weight: 600;
            color: var(--grey-600);
            user-select: none;
        }
        .sim-flow-dev-table {
            margin-top: 10px;
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        .sim-flow-dev-row {
            display: grid;
            grid-template-columns: 44px 104px 128px minmax(0, 1fr) 136px;
            gap: 8px;
            align-items: baseline;
            padding: 6px 10px;
            border-radius: var(--radius-sm);
            background: var(--canvas);
            font-size: 11.5px;
            color: var(--grey-800);
        }
        .sim-flow-dev-row.is-skip {
            opacity: 0.55;
        }
        @media (max-width: 760px) {
            .sim-flow-dev-row {
                grid-template-columns: 42px 1fr;
            }
        }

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

        /* =========================================================
           Tab: Quy chuẩn & Lưu trữ (Refactoring UI — 3 Sub-Tabs)
           ========================================================= */
        .sr-only {
            position: absolute;
            width: 1px;
            height: 1px;
            padding: 0;
            margin: -1px;
            overflow: hidden;
            clip: rect(0, 0, 0, 0);
            white-space: nowrap;
            border: 0;
        }
        .rules-shell {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }
        .rules-topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
        }
        .rules-topbar-meta {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            color: var(--grey-700);
        }
        .rules-mode-dot {
            width: 8px;
            height: 8px;
            border-radius: 999px;
            flex-shrink: 0;
        }
        .rules-mode-dot.is-luna { background: var(--luna-fg); }
        .rules-mode-dot.is-free { background: var(--primary-500); }
        .rules-subtabs {
            max-width: 100%;
            overflow-x: auto;
            scrollbar-width: none;
            -ms-overflow-style: none;
        }
        .rules-subtabs::-webkit-scrollbar {
            display: none;
        }
        .rules-subpanel {
            display: flex;
            flex-direction: column;
            gap: 18px;
        }
        .rules-subpanel[hidden] {
            display: none !important;
        }
        table.rules-table {
            width: 100%;
        }
        table.rules-table td {
            padding: 10px 12px;
            vertical-align: top;
        }
        table.rules-table thead th {
            padding: 8px 12px;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .rules-col-idx {
            width: 38px;
            color: var(--grey-400);
            font-weight: 700;
            text-align: center !important;
        }
        .rules-col-key {
            width: 31%;
            min-width: 195px;
            max-width: 290px;
        }
        .rules-col-act {
            width: 94px;
            white-space: nowrap;
        }
        .rules-cell-name {
            font-weight: 600;
            color: var(--grey-900);
            font-size: 13.5px;
            line-height: 1.35;
        }
        .rules-cell-meta-row {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px;
            margin-top: 4px;
        }
        .rules-metric-pill {
            display: inline-flex;
            align-items: center;
            padding: 1px 7px;
            border-radius: 999px;
            background: var(--primary-100);
            color: var(--primary-700);
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }
        .rules-cell-metric {
            font-weight: 700;
            color: var(--primary-700);
            white-space: nowrap;
            font-size: 13px;
        }
        .rules-cell-desc {
            font-size: 13px;
            color: var(--grey-700);
            line-height: 1.5;
            min-width: 240px;
        }
        .rules-cell-sub {
            font-size: 11.5px;
            color: var(--grey-500);
            word-break: break-word;
        }
        .rules-cell-ex {
            font-size: 12px;
            color: var(--grey-500);
            line-height: 1.45;
            margin-top: 4px;
        }
        .rules-compact-ul {
            margin: 0;
            padding-left: 16px;
            display: flex;
            flex-direction: column;
            gap: 3px;
            font-size: 12.5px;
            color: var(--grey-700);
        }

        /* Rule Chat-Example & Constant Inspector Modals */
        dialog.modal.rule-demo-modal {
            width: min(560px, calc(100vw - 24px));
        }
        dialog.modal.const-detail-modal {
            width: min(680px, calc(100vw - 24px));
        }
        .const-key-badge {
            display: inline-flex;
            align-items: center;
            padding: 2px 8px;
            border-radius: 6px;
            background: var(--primary-100);
            color: var(--primary-700);
            font-size: 11px;
            font-weight: 700;
        }
        .const-sec-lbl {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--grey-500);
        }
        .const-why-box {
            padding: 11px 14px;
            border-radius: var(--radius-md);
            background: var(--well);
            border-left: 3px solid var(--primary-500);
        }
        .const-chips-grid {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            padding: 10px 12px;
            border-radius: var(--radius-md);
            background: var(--canvas);
            border: 1px solid var(--grey-200);
            max-height: 200px;
            overflow-y: auto;
        }
        .const-chip {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 3px 8px;
            border-radius: 6px;
            background: var(--surface);
            border: 1px solid var(--grey-200);
            font-size: 12px;
            color: var(--grey-900);
        }
        .const-chip-idx {
            font-size: 10.5px;
            color: var(--grey-400);
            font-weight: 600;
        }
        .const-pairs-wrap {
            border: 1px solid var(--grey-200);
            border-radius: var(--radius-md);
            overflow: hidden;
            max-height: 220px;
            overflow-y: auto;
        }
        .const-pairs-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12.5px;
        }
        .const-pairs-table th {
            padding: 6px 10px;
            font-size: 11px;
            background: var(--canvas);
            color: var(--grey-500);
            border-bottom: 1px solid var(--grey-200);
            position: sticky;
            top: 0;
        }
        .const-pairs-table td {
            padding: 6px 10px;
            border-bottom: 1px solid var(--grey-100);
        }
        .const-bullets-box {
            margin: 0;
            padding: 10px 14px 10px 28px;
            border-radius: var(--radius-md);
            background: var(--canvas);
            border: 1px solid var(--grey-200);
            display: flex;
            flex-direction: column;
            gap: 5px;
            font-size: 12.5px;
            color: var(--grey-800);
            line-height: 1.5;
        }
        .rule-demo-shell {
            background: var(--surface);
            display: flex;
            flex-direction: column;
            max-height: 86vh;
        }
        .rule-demo-head {
            padding: 14px 18px;
            border-bottom: 1px solid var(--grey-200);
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
        }
        .rule-demo-head h3 {
            margin: 0;
            font-size: 15.5px;
            font-weight: 700;
            color: var(--grey-900);
            line-height: 1.3;
        }
        .rule-demo-body {
            padding: 16px 18px;
            display: flex;
            flex-direction: column;
            gap: 12px;
            overflow-y: auto;
        }
        .rule-chat-stage {
            background: var(--canvas);
            border: 1px solid var(--grey-200);
            border-radius: var(--radius-lg);
            padding: 14px;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .rule-chat-row {
            display: flex;
            flex-direction: column;
            gap: 3px;
            max-width: 88%;
        }
        .rule-chat-row.is-user {
            align-self: flex-end;
            align-items: flex-end;
        }
        .rule-chat-row.is-bot {
            align-self: flex-start;
            align-items: flex-start;
        }
        .rule-chat-meta {
            font-size: 11px;
            font-weight: 600;
            color: var(--grey-500);
            padding: 0 4px;
        }
        .rule-chat-bubble {
            padding: 9px 12px;
            font-size: 13px;
            line-height: 1.45;
            white-space: pre-wrap;
            word-break: break-word;
        }
        .rule-chat-row.is-user .rule-chat-bubble {
            background: var(--primary-500);
            color: #ffffff;
            border-radius: 14px 14px 4px 14px;
        }
        .rule-chat-row.is-bot .rule-chat-bubble {
            background: var(--surface);
            color: var(--grey-900);
            border: 1px solid var(--grey-200);
            border-radius: 14px 14px 14px 4px;
            box-shadow: 0 1px 2px hsla(215, 25%, 15%, 0.04);
        }
        .rule-chat-sys {
            align-self: center;
            padding: 4px 11px;
            border-radius: 999px;
            font-size: 11.5px;
            font-weight: 600;
            text-align: center;
            max-width: 96%;
        }
        .rule-chat-sys.tone-err { background: var(--err-bg); color: var(--err-fg); }
        .rule-chat-sys.tone-ok { background: var(--ok-bg); color: var(--ok-fg); }
        .rule-chat-sys.tone-warn { background: var(--warn-bg); color: var(--warn-fg); }
        .rule-chat-sys.tone-cf { background: var(--cf-bg); color: var(--cf-fg); }
        .rule-chat-sys.tone-luna { background: var(--luna-bg); color: var(--luna-fg); }
        .rule-demo-note {
            padding: 10px 12px;
            border-radius: var(--radius-md);
            background: var(--well);
            font-size: 12.5px;
            color: var(--grey-700);
            line-height: 1.45;
        }
        .rule-demo-foot {
            padding: 12px 18px;
            border-top: 1px solid var(--grey-200);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }

        /* 4 Clean F1 KPI Cards */
        .rules-kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 14px;
        }
        .rules-kpi-card {
            background: var(--surface);
            border-radius: var(--radius-lg);
            padding: 16px 18px;
            box-shadow: var(--shadow-card);
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .rules-kpi-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }
        .rules-kpi-lbl {
            font-size: 12.5px;
            font-weight: 600;
            color: var(--grey-500);
        }
        .rules-status-txt {
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
        }
        .rules-status-txt.is-on { color: var(--ok-fg); }
        .rules-status-txt.is-off { color: var(--grey-500); }
        .rules-kpi-num {
            font-size: 22px;
            font-weight: 700;
            letter-spacing: -0.02em;
            color: var(--grey-900);
            line-height: 1.2;
        }
        .rules-kpi-desc {
            margin: 0;
            font-size: 12.5px;
            color: var(--grey-500);
            line-height: 1.45;
        }

        /* Sleek 1-Bar 0ms Tester */
        .rules-tester {
            padding: 18px 20px;
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        .rules-tester-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }
        .rules-tester-head h2 {
            margin: 0;
            font-size: 14.5px;
            font-weight: 700;
            color: var(--grey-900);
        }
        .rules-tester-head p {
            margin: 3px 0 0;
            font-size: 12.5px;
            color: var(--grey-500);
        }
        .rules-presets {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }
        .rules-tester-row {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .rules-input {
            flex: 1;
            min-width: 0;
            height: 40px;
            font-size: 13.5px;
        }
        .rules-tester-foot {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }
        .rules-verdict {
            display: flex;
            flex-direction: column;
            gap: 8px;
            padding: 14px 16px;
            border-radius: var(--radius-md);
            background: var(--canvas);
            border: 1px solid var(--grey-200);
            border-left-width: 3px;
        }
        .rules-verdict.is-blocked { border-left-color: var(--err-accent); }
        .rules-verdict.is-fast { border-left-color: var(--ok-dot); }
        .rules-verdict.is-normalize { border-left-color: var(--warn-dot); }
        .rules-verdict.is-pass { border-left-color: var(--primary-500); }
        .rules-verdict-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
        }
        .rules-verdict-head-left {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
            min-width: 0;
        }
        .rules-verdict-title {
            font-size: 13.5px;
            font-weight: 700;
            color: var(--grey-900);
        }
        .rules-verdict-reason {
            margin: 0;
            font-size: 12.5px;
            color: var(--grey-700);
            line-height: 1.5;
        }
        .rules-verdict-ms {
            font-size: 11.5px;
            font-weight: 600;
            color: var(--grey-500);
            white-space: nowrap;
        }
        .rules-reply-preview {
            margin-top: 4px;
            padding-top: 10px;
            border-top: 1px dashed var(--grey-200);
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        .rules-reply-label {
            font-size: 11.5px;
            font-weight: 600;
            color: var(--grey-500);
        }
        .rules-reply-bubble {
            background: var(--surface);
            border: 1px solid var(--grey-200);
            border-radius: 10px 10px 10px 4px;
            padding: 10px 14px;
            font-size: 13px;
            color: var(--grey-900);
            line-height: 1.55;
            white-space: pre-wrap;
            max-width: 68ch;
        }

        /* Clean Divider Lists (RUI-122, RUI-124) */
        .rules-list > * + * {
            border-top: 1px solid var(--grey-100);
        }
        .rules-guard-row {
            display: grid;
            grid-template-columns: minmax(210px, 1.1fr) minmax(0, 1.4fr) minmax(170px, 0.9fr);
            gap: 16px;
            padding: 13px 20px;
            align-items: baseline;
        }
        .rules-guard-col-title {
            font-size: 13.5px;
            font-weight: 600;
            color: var(--grey-900);
        }
        .rules-guard-col-desc {
            font-size: 12.5px;
            color: var(--grey-700);
            line-height: 1.5;
        }
        .rules-guard-col-ex {
            font-size: 11.5px;
            color: var(--grey-500);
            text-align: right;
            word-break: break-word;
        }
        .rules-dev-drawer {
            border-top: 1px solid var(--grey-200);
            background: var(--canvas);
            padding: 11px 20px;
            font-size: 12px;
            color: var(--grey-500);
        }
        .rules-dev-drawer > summary {
            cursor: pointer;
            font-weight: 600;
            user-select: none;
        }
        .rules-dev-regex-wrap {
            margin-top: 12px;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .rules-dev-regex-group {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }
        .rules-dev-regex-group strong {
            font-size: 12px;
            color: var(--grey-800);
        }
        .rules-regex-code {
            display: block;
            padding: 6px 8px;
            border-radius: var(--radius-sm);
            background: var(--surface);
            border: 1px solid var(--grey-200);
            color: var(--grey-800);
            font-size: 11px;
            word-break: break-all;
            white-space: pre-wrap;
        }

        /* Storage Sub-Tab */
        .rules-callout-card {
            padding: 16px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
        }
        .rules-callout-card h2 {
            margin: 0;
            font-size: 14.5px;
            font-weight: 700;
            color: var(--grey-900);
        }
        .rules-callout-card p {
            margin: 4px 0 0;
            font-size: 13px;
            color: var(--grey-700);
            line-height: 1.5;
            max-width: 72ch;
        }
        .rules-cache-row {
            display: grid;
            grid-template-columns: minmax(220px, 1.2fr) minmax(0, 1.5fr) 120px;
            gap: 16px;
            padding: 13px 20px;
            align-items: center;
        }
        .rules-cache-title {
            font-size: 13.5px;
            font-weight: 600;
            color: var(--grey-900);
        }
        .rules-cache-key {
            display: block;
            font-size: 11px;
            font-weight: 400;
            color: var(--grey-400);
            margin-top: 2px;
        }
        .rules-cache-desc {
            font-size: 12.5px;
            color: var(--grey-700);
            line-height: 1.45;
        }
        .rules-cache-ttl {
            text-align: right;
            font-size: 12.5px;
            font-weight: 600;
            color: var(--grey-900);
            white-space: nowrap;
        }

        /* AI Pipeline Sub-Tab */
        .rules-ai-row {
            display: grid;
            grid-template-columns: 108px minmax(0, 1fr);
            gap: 16px;
            padding: 16px 20px;
            align-items: start;
        }
        .rules-ai-badge {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 6px;
        }
        .rules-stage-pill {
            display: inline-flex;
            padding: 3px 10px;
            border-radius: var(--radius-sm);
            background: var(--grey-100);
            color: var(--grey-900);
            font-weight: 700;
            font-size: 12.5px;
        }
        .rules-ai-body h3 {
            margin: 0 0 6px;
            font-size: 14px;
            font-weight: 700;
            color: var(--grey-900);
        }
        .rules-ai-body ul {
            margin: 0;
            padding-left: 18px;
            display: flex;
            flex-direction: column;
            gap: 4px;
            font-size: 13px;
            color: var(--grey-700);
            line-height: 1.5;
        }

        @media (max-width: 1080px) {
            .rules-kpi-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        @media (max-width: 760px) {
            .rules-kpi-grid {
                grid-template-columns: 1fr;
            }
            .rules-tester-row {
                flex-direction: column;
                align-items: stretch;
            }
            .rules-guard-row,
            .rules-cache-row,
            .rules-ai-row {
                grid-template-columns: 1fr;
                gap: 6px;
            }
            .rules-guard-col-ex,
            .rules-cache-ttl {
                text-align: left;
            }
            .rules-ai-badge {
                flex-direction: row;
                align-items: center;
            }
        }

        /* ================= PHP RAG LAB (?tab=rag — Refactoring UI) ================= */
        .rag-cmd-card {
            padding: 16px 18px;
        }
        .rag-engine-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
            padding-bottom: 12px;
            border-bottom: 1px solid var(--grey-200);
        }
        .rag-cmd-row {
            display: flex;
            gap: 10px;
            align-items: center;
        }
        .rag-cmd-select {
            width: 280px;
            flex-shrink: 0;
        }
        .rag-cmd-input-wrap {
            flex: 1;
            min-width: 0;
            display: flex;
            gap: 8px;
            align-items: center;
        }
        .rag-cmd-btn {
            white-space: nowrap;
            flex-shrink: 0;
        }
        .rag-cmd-footer {
            margin-top: 10px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            flex-wrap: wrap;
        }
        .rag-history-mini {
            padding: 10px 12px;
            border-radius: var(--radius-md);
            background: var(--well);
            border: 1px solid var(--grey-200);
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .rag-history-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            flex-wrap: wrap;
        }
        .rag-history-list {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        .rag-history-item {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .rag-history-item select {
            width: 112px;
            flex-shrink: 0;
        }
        .rag-result-stack {
            margin-top: 14px;
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        .rag-dropdown-card {
            border-left: 4px solid var(--primary-500);
            overflow: hidden;
        }
        .rag-dropdown-card.is-fast { border-left-color: #16a34a; }
        .rag-dropdown-card.is-oos { border-left-color: #d97706; }
        .rag-dropdown-card.is-blocked { border-left-color: #dc2626; }
        .rag-all-dropdown summary {
            padding: 14px 18px;
            cursor: pointer;
            list-style: none;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }
        .rag-all-dropdown summary::-webkit-details-marker { display: none; }
        .rag-all-dropdown[open] summary {
            border-bottom: 1px solid var(--grey-200);
            background: var(--well);
        }
        .rag-dropdown-left {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
            flex-wrap: wrap;
        }
        .rag-dropdown-texts {
            display: flex;
            flex-direction: column;
            gap: 2px;
            min-width: 0;
        }
        .rag-dropdown-caret {
            font-size: 12.5px;
            font-weight: 600;
            color: var(--primary-600);
            white-space: nowrap;
        }
        .rag-dropdown-body {
            padding: 14px 18px 18px;
            display: flex;
            flex-direction: column;
            gap: 14px;
            background: var(--surface);
        }
        .rag-dd-tabs {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
            padding-bottom: 12px;
            border-bottom: 1px solid var(--grey-200);
        }
        .rag-dd-panel {
            display: flex;
            flex-direction: column;
            gap: 14px;
        }
        .rag-dd-panel[hidden] {
            display: none;
        }
        .rag-dd-section {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .rag-dd-title {
            font-size: 11.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--grey-500);
        }
        .rag-dd-item {
            padding: 12px 14px;
            border-radius: var(--radius-md);
            background: var(--well);
            border: 1px solid var(--grey-200);
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        .rag-dd-item-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            flex-wrap: wrap;
        }
        .rag-dd-item-body {
            font-size: 13px;
            line-height: 1.55;
            color: var(--grey-700);
            white-space: pre-line;
            word-break: break-word;
            max-width: 72ch;
        }
        .rag-answer-card {
            padding: 18px 20px;
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        .rag-answer-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
            padding-bottom: 10px;
            border-bottom: 1px solid var(--grey-200);
        }
        .rag-answer-heading {
            font-size: 15px;
            font-weight: 700;
            color: var(--grey-900);
        }
        .rag-answer-body {
            font-size: 14.5px;
            line-height: 1.65;
            color: var(--grey-900);
            white-space: pre-line;
            word-break: break-word;
            max-width: 70ch;
        }
        .rag-verdict-title {
            font-size: 14px;
            font-weight: 700;
            color: var(--grey-900);
        }
        .rag-verdict-sub {
            font-size: 12.5px;
            color: var(--grey-600);
        }
        .rag-shortcircuit-card {
            padding: 16px 18px;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .rag-shortcircuit-label {
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--grey-500);
        }
        .rag-shortcircuit-bubble {
            padding: 12px 14px;
            border-radius: var(--radius-md);
            background: var(--well);
            border: 1px solid var(--grey-200);
            font-size: 14px;
            line-height: 1.6;
            color: var(--grey-900);
            max-width: 68ch;
            white-space: pre-wrap;
        }
        .rag-oos-catalog {
            padding: 12px 14px;
            border-radius: var(--radius-md);
            background: var(--well);
            border: 1px solid var(--grey-200);
            font-size: 13px;
            line-height: 1.6;
            color: var(--grey-700);
            white-space: pre-wrap;
            max-height: 200px;
            overflow-y: auto;
        }
        .rag-two-col {
            display: grid;
            grid-template-columns: minmax(0, 7fr) minmax(0, 5fr);
            gap: 16px;
            align-items: start;
        }
        .rag-col-main, .rag-col-side {
            display: flex;
            flex-direction: column;
            gap: 10px;
            min-width: 0;
        }
        .rag-col-label {
            font-size: 11.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--grey-500);
            padding: 0 2px;
        }
        .rag-card-stack {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .rag-doc-card {
            padding: 14px 16px;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .rag-doc-card.is-top {
            border-left: 3px solid var(--primary-500);
        }
        .rag-doc-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 10px;
        }
        .rag-doc-title-row {
            display: flex;
            align-items: flex-start;
            gap: 8px;
            min-width: 0;
        }
        .rag-rank-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 24px;
            height: 24px;
            flex-shrink: 0;
            border-radius: var(--radius-sm);
            background: var(--primary-100);
            color: var(--primary-700);
            font-weight: 700;
            font-size: 12px;
        }
        .rag-rank-badge.is-muted {
            background: var(--grey-100);
            color: var(--grey-700);
        }
        .rag-doc-title {
            margin: 0;
            font-size: 14px;
            font-weight: 700;
            color: var(--grey-900);
            line-height: 1.4;
        }
        .rag-doc-body {
            font-size: 13.5px;
            line-height: 1.6;
            color: var(--grey-700);
            max-width: 68ch;
            white-space: pre-line;
            word-break: break-word;
        }
        .rag-doc-body.is-clamped {
            display: -webkit-box;
            -webkit-line-clamp: 3;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        .rag-doc-foot {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            padding-top: 2px;
        }
        .rag-expand-btn {
            border: 0;
            background: none;
            padding: 0;
            font-size: 12.5px;
            font-weight: 600;
            color: var(--primary-600);
            cursor: pointer;
        }
        .rag-expand-btn:hover { text-decoration: underline; }
        mark.rag-hl {
            background: #fef08a;
            color: var(--grey-900);
            padding: 0 3px;
            border-radius: 3px;
            font-weight: 600;
        }
        mark.rag-hl-syn {
            background: #fde68a;
            color: var(--grey-900);
            padding: 0 3px;
            border-radius: 3px;
            font-weight: 600;
            border-bottom: 1.5px dashed #7c3aed;
        }
        .rag-dev-details {
            border-top: 1px solid var(--grey-200);
        }
        .rag-dev-details summary {
            padding: 12px 18px;
            cursor: pointer;
            font-size: 13px;
            font-weight: 600;
            color: var(--grey-600);
            display: flex;
            align-items: center;
            justify-content: space-between;
            list-style: none;
        }
        .rag-dev-details summary::-webkit-details-marker { display: none; }
        .rag-dev-body {
            padding: 4px 18px 16px;
        }
        .rag-bench-summary {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            padding: 16px 20px;
            border-bottom: 1px solid var(--grey-200);
            background: var(--well);
        }
        .rag-bench-stat {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }
        .rag-bench-stat strong {
            font-size: 22px;
            line-height: 1.2;
            color: var(--grey-900);
        }
        .rag-xray-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px 18px;
        }
        .rag-xray-cell {
            display: flex;
            flex-direction: column;
            gap: 4px;
            min-width: 0;
        }
        .rag-xray-cell.full {
            grid-column: 1 / -1;
        }
        .rag-xray-label {
            font-size: 11.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--grey-500);
        }
        .rag-xray-val {
            font-size: 13px;
            color: var(--grey-900);
            background: var(--well);
            border: 1px solid var(--grey-200);
            border-radius: var(--radius-md);
            padding: 8px 10px;
            word-break: break-word;
            line-height: 1.5;
        }
        .rag-pill-row {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }
        .rag-bar-track {
            height: 8px;
            border-radius: 999px;
            background: var(--grey-200);
            overflow: hidden;
            flex: 1;
        }
        .rag-bar-fill {
            height: 100%;
            border-radius: 999px;
            background: var(--primary-500);
        }
        .rag-bar-fill.is-ok { background: #16a34a; }
        .rag-bar-fill.is-warn { background: #d97706; }
        .rag-bar-fill.is-low { background: #dc2626; }
        @media (max-width: 960px) {
            .rag-cmd-row { flex-direction: column; align-items: stretch; }
            .rag-cmd-select { width: 100%; }
            .rag-two-col { grid-template-columns: 1fr; }
        }
        @media (max-width: 760px) {
            .rag-xray-grid, .rag-bench-summary { grid-template-columns: 1fr; }
            .rag-history-item { flex-direction: column; align-items: stretch; }
            .rag-history-item select { width: 100%; }
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { transition: none !important; animation: none !important; }
        }
    </style>
