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
            line-height: 1.5;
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
            <p>Trang này mô phỏng một website bên ngoài nhúng <code>widget.iife.js</code> (Shadow DOM + React CDN fork) trỏ thẳng về backend Laravel + Cloudflare Workers AI / Groq pool.</p>
            <div class="btns">
                @if ($widget)
                    <button type="button" class="btn" onclick="window.AIChatWidget && window.AIChatWidget.open()">Mở khung chat</button>
                    <button type="button" class="btn sec" onclick="window.AIChatWidget && window.AIChatWidget.close()">Đóng khung chat</button>
                    <button type="button" class="btn sec" onclick="window.AIChatWidget && window.AIChatWidget.toggle()">Đảo trạng thái</button>
                @endif
                <a class="btn sec" href="{{ route('admin.dashboard') }}">Vào trang /admin</a>
            </div>
        </div>

        @if ($widget)
            @php
                $isSatek = $isSatekMode ?? (request()->query('mode') === 'satek');
                $widgetId = $widget->resolvedWidgetId();
                $snippetCode = $isSatek
                    ? "<script>\n    (function () {\n        var script = document.createElement('script');\n        script.async = true;\n        script.src = " . json_encode(url('/cdn/widget.iife.js'), JSON_UNESCAPED_SLASHES) . ";\n        script.setAttribute('data-code', " . json_encode($widget->site_code) . ");\n        document.head.appendChild(script);\n    })()\n</script>"
                    : "<script>\n    (function () {\n        var script = document.createElement('script');\n        script.async = true;\n        script.src = " . json_encode(url('/cdn/widget.iife.js'), JSON_UNESCAPED_SLASHES) . ";\n        script.setAttribute('data-widget-id', " . json_encode($widgetId) . ");\n        script.setAttribute('data-code', " . json_encode($widget->site_code) . ");\n        document.head.appendChild(script);\n    })()\n</script>";
            @endphp
            <div class="card">
                <h2>Đang test widget: {{ $widget->name }}</h2>
                @if ($isSatek)
                    <p>Chế độ <strong>Satek CRM Live</strong>: CDN đang gọi thẳng về <code>https://crm-api.satek.vn/v1</code> (dữ liệu hội thoại đổ realtime lên <code>crm.satek.vn/chat</code> &amp; <code>localhost:5173/chat</code>).</p>
                @else
                    <p>Dán duy nhất thẻ <code>&lt;script&gt;</code> bên dưới (tạo từ <code>/admin</code>) vào bất kỳ FE / HTML nào là widget tự gọi pool <strong>Cloudflare + Groq</strong> của server này mà không cần đụng BE Satek hay thêm <code>data-api-url</code>:</p>
                @endif
                <pre>{{ $snippetCode }}</pre>
            </div>
        @else
            <div class="card">
                <h2>Chưa có Key CDN nào đang bật</h2>
                <p>Hãy vào <a href="{{ route('admin.dashboard') }}" style="color:#60a5fa">/admin</a> để tạo một key CDN cho website, hoặc mở <code>/demo?code=&lt;CODE_SATEK&gt;&amp;mode=satek</code>.</p>
            </div>
        @endif
    </div>

    @if ($widget)
        <script>
            (function () {
                var script = document.createElement('script');
                script.async = true;
                script.src = @json(url('/cdn/widget.iife.js'));
                @if (! ($isSatekMode ?? (request()->query('mode') === 'satek')))
                script.setAttribute('data-widget-id', @json($widget->resolvedWidgetId()));
                @if (! str_starts_with($widget->site_code, 'cw_live_'))
                script.setAttribute('data-api-url', @json(url('/v1')));
                @endif
                @else
                script.setAttribute('data-defer-bot', 'true');
                @endif
                script.setAttribute('data-code', @json($widget->site_code));
                document.head.appendChild(script);
            })();
        </script>
    @endif
</body>
</html>
