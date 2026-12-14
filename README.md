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
<script src="https://api-cua-ban.com/cdn/widget.iife.js" data-code="cw_live_xxxxxxxx" async></script>
```

Có thể điều khiển bằng JavaScript API: `window.AIChatWidget.open()`, `.close()`, `.toggle()`, `.reset()`.

## 4. Kiến trúc & API Chuẩn OpenAI (Server-to-Server)

- **Gateway Pipeline (`app/Services/Gateway/`)**: `SecurityAndMediaStage` → `FaqCacheStage` → `AbuseBurstStage` → `FastRouterStage` → `UpstreamExecutionStage` (Cloud RAG + Pool Failover + Hallucination Guard), kèm ghi log & lưu FAQ cache bất đồng bộ sau khi trả HTTP response (`afterResponse`).
- `POST /api/chat/completions` & `POST /api/v1/chat/completions` (Bearer token từ `/admin` hoặc `php artisan api:create-token`)
- `GET /api/models` & `GET /api/v1/models`
- `GET /api/pool/status`
- `GET /api/health`
- `GET/POST /v1/shared/chats/...` & `POST /v1/media` (CDN Chat Widget)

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

## 6. Đóng gói Zip Deploy lên Hosting (PHP 8.3)

### Đóng gói kèm sẵn `vendor/` bản production (`--no-dev`)
Chạy tại thư mục gốc dự án trên Windows PowerShell. Lệnh dùng `git archive HEAD` tách sang thư mục tạm để cài `--no-dev`, không dính `.env` local, `node_modules/`, `storage/logs`, hay ảnh test trong `public/uploads/`, và không làm ảnh hưởng `vendor/` dev ở local:

```powershell
$stage = "$env:TEMP\cf_deploy"; $tmp = "$env:TEMP\cf_src.zip"; $out = "..\api_olama_cloudflare-prod.zip"; Remove-Item $stage, $tmp, $out -Recurse -Force -ErrorAction SilentlyContinue; New-Item -ItemType Directory $stage | Out-Null; git archive --format=zip -o $tmp HEAD; tar -xf $tmp -C $stage; Push-Location $stage; composer install --no-dev --optimize-autoloader --no-interaction; $compExit = $LASTEXITCODE; Pop-Location; if ($compExit -eq 0) { tar -a -cf $out -C $stage . }; Remove-Item $stage, $tmp -Recurse -Force; if (Test-Path $out) { Resolve-Path $out }
```

*(Nếu chỉ cần zip mã nguồn sạch để lên hosting tự chạy `composer install --no-dev`: `git archive --format=zip --output=..\api_olama_cloudflare-src.zip HEAD`)*

### Các bước chạy trên hosting sau khi giải nén
1. Upload & giải nén `api_olama_cloudflare-prod.zip`, chọn **PHP 8.3** và trỏ **Document Root** của domain/subdomain vào thư mục `public/`.
2. Tạo file `.env` ngang hàng `artisan` (từ `.env.example`), điền `APP_URL`, `APP_KEY`, thông tin `DB_*`, `KEY1..KEYn` / `GROQ1..GROQn`, `ADMIN1` / `ADMIN1_PASSWORD` *(lưu ý bọc mật khẩu trong ngoặc kép `"..."` nếu có ký tự đặc biệt như `'`)*.
3. Cấp quyền ghi cho `storage/` và `bootstrap/cache/`, rồi chạy trong Terminal của hosting:
   ```bash
   php artisan migrate --force
   php artisan config:cache
   ```
4. Tích hợp với backend OpenAI-compatible (ví dụ Satek CRM): cấu hình endpoint `https://<domain-của-bạn>/api/v1` và dán **Server API Token** tạo từ `/admin` vào làm API key (với model `default` hoặc `@cf/openai/gpt-oss-120b`).
