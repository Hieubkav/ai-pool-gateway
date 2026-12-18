# AI Pool Gateway + CDN Chat Widget (Laravel 12)

Multi-tenant SaaS AI Chatbot Gateway tương thích chuẩn OpenAI (`POST /api/chat/completions`, `/api/v1/chat/completions`), hỗ trợ xoay vòng pool key **OpenAI Luna + Cloudflare Workers AI + Groq**, pipeline **F0 → F8** (Chống spam 0ms, Semantic FAQ Cache, Hybrid CloudRAG BM25 + `bge-m3` + `bge-reranker-base`, Hallucination Guard, Hiệu đính sự "Ngoan" F6 + F7b), và trang quản trị `/admin` + CDN Chat Widget nhúng website.

---

## 1. Cài đặt nhanh khi mới Clone (PHP >= 8.2, MySQL/MariaDB)

```bash
# 1. Cài dependencies PHP
composer install

# 2. Tạo file .env từ mẫu và sinh APP_KEY
cp .env.example .env
php artisan key:generate

# 3. Cấu hình DB_*, ADMIN1/ADMIN1_PASSWORD và ít nhất 1 AI key trong .env (xem mục 2)

# 4. Tạo bảng cơ sở dữ liệu
php artisan migrate

# 5. Chạy server local (trên Windows thêm --no-reload)
php artisan serve --no-reload
```

Mở trình duyệt:
- **Admin Dashboard:** `http://127.0.0.1:8000/admin` (đăng nhập bằng `ADMIN1` / `ADMIN1_PASSWORD`)
- **Trang test CDN Widget:** `http://127.0.0.1:8000/demo`

---

## 2. Cấu hình Provider Keys & Tài khoản Admin trong `.env`

Hệ thống tự động quét toàn bộ key theo tiền tố đặt tên — không cần khai báo vào database:

```env
# Tài khoản đăng nhập /admin (hỗ trợ ADMIN1, ADMIN2...)
ADMIN1="admin@example.com"
ADMIN1_PASSWORD="change-me-strong-password"

# Cloudflare Workers AI (định dạng ACCOUNT_ID|API_TOKEN; hỗ trợ KEY1..KEYn hoặc CF_KEY_1..n)
KEY1=your_cloudflare_account_id|your_cloudflare_workers_ai_token
KEY2=your_cloudflare_account_id_2|your_cloudflare_workers_ai_token_2

# Groq dự phòng (hỗ trợ GROQ1..GROQn)
GROQ1=gsk_your_groq_api_key

# OpenAI Luna (hỗ trợ LUNA1..LUNAn; đặt CF_AI_POOL_STRATEGY=prod để chạy chế độ Prod Luna + CF)
LUNA1=sk-your_openai_luna_api_key
CF_AI_POOL_STRATEGY=prod
```

*(Lưu ý: bọc mật khẩu/giá trị trong ngoặc kép `"..."` nếu có ký tự đặc biệt như `#` hoặc `'`.)*

---

## 3. Kiểm thử & Chuẩn kiến trúc (Trước khi commit)

```bash
# Kiểm tra kiến trúc, SSOT & chống hardcode đa ngành (VietLint)
php artisan vietlint:check --preset=strict

# Chạy toàn bộ bộ test PHPUnit
php artisan test
```

---

## 4. Kiến trúc Pipeline F0 → F8 & Endpoints chính

- **Pipeline (`app/Services/Gateway/Stages/`):**
  - `F0–F1` (`SecurityAndMediaStage`): Phân tích header FE, chặn injection/spam/media-only 0ms, rate-limit theo phiên khách.
  - `F2` (`FaqCacheStage`): Chào hỏi/cảm ơn/lead-only 0ms + Exact/Alias FAQ Cache.
  - `F3` (`QueryNormalizationStage`): Chuẩn hóa lỗi gõ tiếng Việt chọn lọc.
  - `F4` (`FastRouterStage`): 1-Call Batch Reranker (`@cf/baai/bge-reranker-base`) cho Q&A + Semantic Cache + File Scope.
  - `F5–F8` (`UpstreamExecutionStage`): Hybrid CloudRAG (`BM25 + bge-m3`), OpenAI Luna Prompt Caching (`~70–88%` hit), F7a Hallucination & Output Quality Audit, F7b 5 ReplyPostProcessors (gồm `ToneWarmthGuardProcessor` bật/tắt tại `/admin?tab=settings`), F8 `defer()` ghi log + cache + tự dọn DB mỗi 6 giờ.
- **Endpoints:**
  - `POST /api/chat/completions` & `POST /api/v1/chat/completions` (Bearer token tạo từ `/admin` hoặc `php artisan api:create-token`)
  - `GET /api/models` & `GET /api/v1/models`
  - `GET /api/pool/status` · `GET /api/health`
  - `GET/POST /v1/shared/chats/...` & `POST /v1/media` (CDN Chat Widget)

---

## 5. Nhúng CDN Chat AI vào Website bất kỳ

Vào `/admin?tab=widgets`, tạo một **Widget Site Key**, rồi dán thẻ `<script>` trước `</body>`:

```html
<script src="https://api-cua-ban.com/cdn/widget.iife.js" data-code="cw_live_xxxxxxxx" async></script>
```

JavaScript API: `window.AIChatWidget.open()`, `.close()`, `.toggle()`, `.reset()`.

---

## 6. Triển khai Production (PHP 8.2/8.3 + Redis)

Trên hosting có Redis cổng `6379`, cập nhật `.env`:

```env
APP_ENV=production
APP_DEBUG=false
CACHE_STORE=redis
SESSION_DRIVER=redis
QUEUE_CONNECTION=redis
REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
```

Sau khi kéo code mới trên server:

```bash
composer install --no-dev --optimize-autoloader --no-interaction
php artisan migrate --force
php artisan optimize:clear
php artisan config:cache
php artisan view:cache
```
