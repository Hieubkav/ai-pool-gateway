<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Demo CDN Chat AI Widget</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            background: #0f172a;
            color: #e2e8f0;
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            padding: 40px 20px;
            line-height: 1.6;
        }
        .wrap { max-width: 820px; margin: 0 auto; display: grid; gap: 20px; }
        .card {
            background: #1e293b;
            border: 1px solid #334155;
            border-radius: 14px;
            padding: 24px;
        }
        h1 { margin: 0 0 8px; font-size: 26px; color: #f8fafc; }
        h2 { margin: 0 0 10px; font-size: 17px; color: #f8fafc; }
        p { margin: 0 0 12px; color: #94a3b8; font-size: 14px; }
        pre {
            background: #020617;
            color: #38bdf8;
            padding: 14px;
            border-radius: 10px;
            overflow-x: auto;
            font-size: 13px;
            margin: 0;
        }
        .btns { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 12px; }
        .btn {
            border: 0;
            border-radius: 8px;
            padding: 9px 15px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            background: #2563eb;
            color: #fff;
            text-decoration: none;
        }
        .btn.sec { background: #334155; color: #f1f5f9; }
    </style>
</head>
<body>
    <div class="wrap">
        <div class="card">
            <h1>Demo Nhúng CDN Chat AI Widget</h1>
            <p>Trang này mô phỏng một website bên ngoài chỉ nhúng duy nhất 1 thẻ <code>&lt;script&gt;</code> trỏ về backend Laravel + Cloudflare Workers AI (<code>@cf/openai/gpt-oss-120b</code>).</p>
            <div class="btns">
                @if ($widget)
                    <button type="button" class="btn" onclick="window.AIChatWidget && window.AIChatWidget.open()">Mở khung chat</button>
                    <button type="button" class="btn sec" onclick="window.AIChatWidget && window.AIChatWidget.close()">Đóng khung chat</button>
                @endif
                <a class="btn sec" href="{{ route('admin.dashboard') }}">Vào trang /admin</a>
            </div>
        </div>

        @if ($widget)
            <div class="card">
                <h2>Đang test widget: {{ $widget->name }}</h2>
                <p>Mã nhúng đang chạy trên trang này (copy dán vào bất kỳ HTML/React/WordPress nào):</p>
                <pre>&lt;script src="{{ url('/cdn/ai-chat.js') }}" data-code="{{ $widget->site_code }}"&gt;&lt;/script&gt;</pre>
            </div>
        @else
            <div class="card">
                <h2>Chưa có Key CDN nào đang bật</h2>
                <p>Hãy vào <a href="{{ route('admin.dashboard') }}" style="color:#60a5fa">/admin</a> để tạo một key CDN cho website rồi mở lại trang này.</p>
            </div>
        @endif
    </div>

    @if ($widget)
        <script src="{{ url('/cdn/ai-chat.js') }}" data-code="{{ $widget->site_code }}"></script>
    @endif
</body>
</html>
