# Cloudflare Workers AI Pool Gateway + CDN Widget (Laravel 12)

API backend chuẩn OpenAI (`POST /api/chat/completions`), trang quản trị `/admin` để cấp key nhúng CDN cho website, và file JS widget nhúng trực tiếp từ `public/cdn/ai-chat.js` dùng mặc định model **`@cf/openai/gpt-oss-120b`**.

## 1. Cấu hình Cloudflare Keys & Tài khoản Admin trong `.env`

Thêm từng cặp `ACCOUNT_ID|API_TOKEN` trực tiếp vào `.env` (hệ thống tự đọc toàn bộ biến `KEY1`, `KEY2`... hoặc `CF_KEY_1`, `CF_KEY_2`... và xoay vòng Round-Robin), cùng tài khoản đăng nhập `/admin`:

```env
KEY1=42cf92bde947db29e0b63850e808f19e|cfut_xxxxxxxxxxxx
KEY2=account_id_2|api_token_2

ADMIN1="admin@admin.com"
ADMIN1_PASSWORD="admin"
```

## 2. Chạy Local (PHP 8.3 + MySQL XAMPP)

1. Chạy migrate:
   ```bash
   php artisan migrate
   ```
2. Chạy server local (trên Windows dùng thêm `--no-reload`):
   ```bash
   php artisan serve --no-reload
   ```
3. Mở trình duyệt:
   - Quản trị tạo key CDN & API token: `http://127.0.0.1:8000/admin` (đăng nhập bằng `ADMIN1` / `ADMIN1_PASSWORD` trong `.env`)
   - Trang test CDN Widget: `http://127.0.0.1:8000/demo`

## 3. Nhúng CDN Chat AI vào Website bất kỳ

Vào `/admin`, tạo một **Widget Site Key** (ví dụ cho `shopa.vn`), sau đó copy đoạn `<script>` dán trước thẻ `</body>` trên website đó:

```html
<script src="https://api-cua-ban.com/cdn/ai-chat.js" data-code="cw_live_xxxxxxxx"></script>
```

Có thể điều khiển bằng JavaScript API: `window.AIChatWidget.open()`, `.close()`, `.toggle()`, `.reset()`.

## 4. API Chuẩn OpenAI (Server-to-Server)

- `POST /api/chat/completions` & `POST /api/v1/chat/completions` (Bearer token từ `/admin` hoặc `php artisan api:create-token`)
- `GET /api/models` & `GET /api/v1/models`
- `GET /api/pool/status`
- `GET /api/health`

## 5. Khi đẩy lên Hosting Vietnix (có Redis cổng 6379)

Trong `.env` trên hosting, đổi 3 dòng sau sang `redis` và bật extension `phpredis` trong PHP 8.3:
```env
CACHE_STORE=redis
SESSION_DRIVER=redis
QUEUE_CONNECTION=redis
REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
```
