<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Đăng nhập Admin · Cloudflare AI Gateway</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        :root {
            --canvas: hsl(214, 32%, 96%);
            --surface: #ffffff;
            --well: hsl(212, 26%, 96%);
            --text-900: hsl(215, 28%, 15%);
            --text-700: hsl(215, 18%, 34%);
            --text-500: hsl(215, 14%, 48%);
            --border-subtle: hsl(214, 24%, 89%);
            --primary: hsl(230, 68%, 52%);
            --primary-hover: hsl(230, 72%, 46%);
            --primary-soft: hsl(230, 88%, 96%);
        }
        body {
            margin: 0;
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 24px 16px;
            background:
                radial-gradient(600px circle at 50% 0%, hsl(228, 85%, 94%), transparent 70%),
                var(--canvas);
            color: var(--text-900);
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            line-height: 1.5;
            -webkit-font-smoothing: antialiased;
        }
        .shell {
            width: 100%;
            max-width: 420px;
        }
        .brand {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            margin-bottom: 24px;
        }
        .brand-mark {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            background: var(--primary);
            color: #ffffff;
            display: grid;
            place-items: center;
            box-shadow:
                inset 0 1px 0 hsla(224, 100%, 84%, 0.45),
                0 4px 10px hsla(230, 68%, 40%, 0.25);
        }
        .brand-name {
            font-size: 16px;
            font-weight: 700;
            letter-spacing: -0.015em;
            color: var(--text-900);
        }
        .card {
            background: var(--surface);
            border-radius: 14px;
            padding: 32px;
            box-shadow:
                0 1px 2px hsla(215, 25%, 15%, 0.06),
                0 12px 32px hsla(215, 25%, 15%, 0.08);
        }
        .card-accent {
            height: 3px;
            width: 48px;
            border-radius: 999px;
            background: var(--primary);
            margin-bottom: 16px;
        }
        h1 {
            margin: 0 0 6px;
            font-size: 20px;
            font-weight: 700;
            letter-spacing: -0.02em;
            color: var(--text-900);
        }
        .subtitle {
            margin: 0 0 24px;
            font-size: 14px;
            color: var(--text-500);
        }
        .alert-err {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            background: hsl(356, 86%, 96%);
            color: hsl(356, 70%, 28%);
            border-left: 3px solid hsl(356, 75%, 52%);
            border-radius: 8px;
            padding: 12px 14px;
            font-size: 13px;
            font-weight: 500;
            margin-bottom: 20px;
        }
        .field {
            margin-bottom: 20px;
        }
        .field:last-of-type {
            margin-bottom: 24px;
        }
        label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: var(--text-700);
            margin-bottom: 6px;
        }
        input[type="text"],
        input[type="email"],
        input[type="password"] {
            width: 100%;
            padding: 10px 14px;
            border-radius: 8px;
            border: 1px solid var(--border-subtle);
            background: var(--well);
            color: var(--text-900);
            font-size: 14px;
            font-family: inherit;
            box-shadow: inset 0 1px 2px hsla(215, 25%, 15%, 0.06);
            transition: background-color 140ms ease, border-color 140ms ease, box-shadow 140ms ease;
        }
        input:focus-visible {
            outline: 2px solid var(--primary);
            outline-offset: 1px;
            background: #ffffff;
            border-color: transparent;
        }
        .btn-primary {
            width: 100%;
            border: 0;
            border-radius: 8px;
            padding: 11px 16px;
            background: var(--primary);
            color: #ffffff;
            font-size: 14px;
            font-weight: 600;
            font-family: inherit;
            cursor: pointer;
            box-shadow:
                inset 0 1px 0 hsla(224, 100%, 84%, 0.45),
                0 1px 3px hsla(230, 60%, 25%, 0.25);
            transition: background-color 140ms ease, transform 120ms ease;
        }
        .btn-primary:hover {
            background: var(--primary-hover);
        }
        .btn-primary:active {
            transform: translateY(1px);
        }
        .btn-primary:focus-visible {
            outline: 2px solid var(--primary);
            outline-offset: 2px;
        }
        .footer-note {
            margin-top: 20px;
            text-align: center;
            font-size: 12px;
            color: var(--text-500);
        }
        .footer-note code {
            background: hsl(214, 24%, 90%);
            color: var(--text-700);
            padding: 2px 6px;
            border-radius: 4px;
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 12px;
        }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { transition: none !important; }
        }
    </style>
</head>
<body>
    <div class="shell">
        <div class="brand">
            <div class="brand-mark" aria-hidden="true">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2L2 7l10 5 10-5-10-5z"/><path d="M2 17l10 5 10-5"/><path d="M2 12l10 5 10-5"/></svg>
            </div>
            <span class="brand-name">Workers AI Gateway</span>
        </div>

        <form class="card" method="POST" action="{{ route('admin.login.submit') }}">
            @csrf
            <div class="card-accent" aria-hidden="true"></div>
            <h1>Đăng nhập quản trị</h1>
            <p class="subtitle">Cấp mã nhúng CDN cho website và theo dõi pool Cloudflare.</p>

            @if ($errors->any())
                <div class="alert-err" role="alert">
                    <span aria-hidden="true">!</span>
                    <span>{{ $errors->first() }}</span>
                </div>
            @endif

            <div class="field">
                <label for="email">Tài khoản Admin</label>
                <input
                    id="email"
                    type="text"
                    name="email"
                    value="{{ old('email') }}"
                    placeholder="admin@admin.com"
                    autocomplete="username"
                    required
                    autofocus
                >
            </div>

            <div class="field">
                <label for="password">Mật khẩu</label>
                <input
                    id="password"
                    type="password"
                    name="password"
                    placeholder="••••••••"
                    autocomplete="current-password"
                    required
                >
            </div>

            <button class="btn-primary" type="submit">Đăng nhập vào /admin</button>
        </form>

        <p class="footer-note">
            Tài khoản được đọc từ <code>ADMIN1</code> / <code>ADMIN1_PASSWORD</code> trong <code>.env</code>
        </p>
    </div>
</body>
</html>
