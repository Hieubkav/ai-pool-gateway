# Satek Pool Gateway — AI Chatbot Gateway & CDN Widget (Laravel 12)

Multi-tenant SaaS AI Chatbot Gateway tương thích chuẩn **OpenAI API** (`POST /api/chat/completions`, `/api/v1/chat/completions`), tự động xoay vòng & failover pool key **OpenAI Luna + Cloudflare Workers AI + Groq**, tích hợp pipeline **F0 → F8** (Chống spam 0ms, Semantic FAQ Cache, Hybrid CloudRAG `BM25 + bge-m3 + bge-reranker-base`, Hallucination Guard, Hiệu đính sự "Ngoan" F6 + F7b) và trang quản trị `/admin` + CDN Chat Widget.

---

## Mục lục
1. [Yêu cầu môi trường & Cài đặt nhanh (5 bước)](#1-yêu-cầu-môi-trường--cài-đặt-nhanh-5-bước)
2. [Hướng dẫn thêm Key Cloudflare & OpenAI Luna vào `.env` (Quan trọng)](#2-hướng-dẫn-thêm-key-cloudflare--openai-luna-vào-env-quan-trọng)
3. [Chọn chế độ chạy (`prod` vs `smart_balance`)](#3-chọn-chế-độ-chạy-prod-vs-smart_balance)
4. [Kiểm tra sau khi cắm Key (Checklist 30 giây)](#4-kiểm-tra-sau-khi-cắm-key-checklist-30-giây)
5. [Kiến trúc Pipeline F0 → F8 & Các Tab trong `/admin`](#5-kiến-trúc-pipeline-f0--f8--các-tab-trong-admin)
6. [Tích hợp API chuẩn OpenAI & Nhúng CDN Widget](#6-tích-hợp-api-chuẩn-openai--nhúng-cdn-widget)
7. [Kiểm thử & Chuẩn kiến trúc VietLint](#7-kiểm-thử--chuẩn-kiến-trúc-vietlint)
8. [Triển khai Production & Xử lý lỗi thường gặp](#8-triển-khai-production--xử-lý-lỗi-thường-gặp)

---

## 1. Yêu cầu môi trường & Cài đặt nhanh (5 bước)

- **PHP:** `>= 8.2` (khuyến nghị `8.3`, bật sẵn các extension `pdo_mysql`, `mbstring`, `openssl`, `curl`, `zip`; trên production có Redis bật thêm `phpredis`)
- **Composer:** `>= 2.x`
- **Database:** MySQL `8.0+` hoặc MariaDB `10.6+`

```bash
# Bước 1: Clone repo & cài thư viện PHP
git clone <url-repo>
cd api_olama_cloudflare
composer install

# Bước 2: Tạo file .env từ mẫu và sinh APP_KEY
cp .env.example .env
php artisan key:generate

# Bước 3: Mở file .env điền DB_*, ADMIN1/ADMIN1_PASSWORD, KEY1 (Cloudflare) và LUNA1 (OpenAI Luna)
#         (Xem hướng dẫn chi tiết từng key ở Mục 2 bên dưới)

# Bước 4: Tạo database `api_olama_cloudflare` trong MySQL rồi chạy migration
php artisan migrate

# Bước 5: Chạy server local (trên Windows dùng thêm --no-reload)
php artisan serve --no-reload
```

Sau khi chạy xong, mở trình duyệt:
- **Trang quản trị:** `http://127.0.0.1:8000/admin`
- **Trang thử nghiệm CDN Widget:** `http://127.0.0.1:8000/demo`

---

## 2. Hướng dẫn thêm Key Cloudflare & OpenAI Luna vào `.env` (Quan trọng)

Hệ thống **tự động đọc toàn bộ key trực tiếp từ `.env`** theo quy ước tiền tố tên biến (`KEY1..n`, `LUNA1..n`, `GROQ1..n`, `ADMIN1..n`) — **không cần** nhập tay vào database.

### Tại sao cần thêm CẢ key Cloudflare VÀ key OpenAI Luna?

| Loại Key trong `.env` | Vai trò trong Pipeline F0 → F8 | Chi phí & Hạn mức | Mức độ cần thiết |
|---|---|---|---|
| **Cloudflare Workers AI** (`KEY1`, `KEY2`...) | Chạy **F4 Reranker** (`@cf/baai/bge-reranker-base`) và **F5 Hybrid RAG Embedding** (`@cf/baai/bge-m3`), đồng thời làm model dự phòng (`gpt-oss-120b` / `20b`). | **Miễn phí 0đ** · `10.000` Neurons/key/ngày (reset `07:00` giờ VN). Thêm nhiều key sẽ cộng dồn hạn mức & tự xoay vòng. | **Bắt buộc** (ít nhất 1 key, nên có 2–5 key để dư dả quota Reranker + bge-m3). |
| **OpenAI Luna** (`LUNA1`, `LUNA2`...) | Chạy **não AI chính** ở chế độ **`prod`** (`gpt-6-luna`), tối ưu **Prompt Caching** (`~70–88%` cached input giảm 90% giá xuống `0.01$/1M token`). | Trả phí theo token (rất rẻ, `~2đ – 15đ/lượt`), theo dõi ngân sách theo VNĐ trực tiếp trong `/admin?tab=settings`. | **Bắt buộc nếu chạy chế độ `prod`** (khuyên dùng cho môi trường khách thật). |
| **Groq** (`GROQ1`, `GROQ2`...) | Chạy model dự phòng tốc độ cao (`openai/gpt-oss-120b` / `20b`) khi dùng chế độ `smart_balance` hoặc khi Cloudflare hết quota. | **Miễn phí 0đ** (giới hạn `1.000` req / `200.000` token mỗi key/ngày). | **Tùy chọn** (rất hữu ích khi dev/test 0đ). |

---

### 2.1. Cách lấy & cấu hình Key Cloudflare Workers AI (`KEY1`, `KEY2`...)

1. Đăng nhập [Cloudflare Dashboard](https://dash.cloudflare.com/) → chọn tài khoản.
2. Copy **Account ID** (nằm ở cột phải trang chủ hoặc trong thanh URL: `https://dash.cloudflare.com/<ACCOUNT_ID>/...`).
3. Vào **My Profile → API Tokens → Create Token**:
   - Chọn template **Workers AI** (hoặc Custom Token với quyền `Account → Workers AI → Read`).
   - Tạo token và copy chuỗi `API_TOKEN`.
4. Ghép theo đúng định dạng **`ACCOUNT_ID|API_TOKEN`** (dấu gạch đứng `|`, **không** có khoảng trắng hai bên) vào `.env`:

```env
# Hỗ trợ đánh số tăng dần: KEY1, KEY2, KEY3... (hoặc CF_KEY_1, CF_KEY_2...)
KEY1=your_cloudflare_account_id_1|your_cloudflare_workers_ai_token_1
KEY2=your_cloudflare_account_id_2|your_cloudflare_workers_ai_token_2
```

---

### 2.2. Cách cấu hình Key OpenAI Luna (`LUNA1`, `LUNA2`...)

1. Lấy API Key OpenAI / Luna (`sk-...`) từ nhà cung cấp / tài khoản OpenAI của bạn.
2. Dán vào `.env` theo tiền tố **`LUNA1`**, **`LUNA2`**... (hoặc `LUNA_KEY_1`...) và bật chiến lược `prod`:

```env
# Chiến lược ưu tiên Luna làm não AI chính + Cloudflare làm Reranker & bge-m3 (0đ)
CF_AI_POOL_STRATEGY=prod

# Khai báo key Luna (hỗ trợ nhiều key tự xoay vòng & failover)
LUNA1=sk-your_openai_luna_api_key_1
# LUNA2=sk-your_openai_luna_api_key_2

# Cấu hình endpoint, model & ngân sách theo dõi (có thể đổi live tại /admin?tab=settings)
LUNA_BASE_URL=https://api.openai.com/v1
LUNA_DEFAULT_MODEL=gpt-6-luna
LUNA_MAIN_REASONING_EFFORT=low
LUNA_FAST_REASONING_EFFORT=none
LUNA_BUDGET_USD=5
LUNA_USD_TO_VND=25500
LUNA_PRICE_INPUT_PER_1M=0.10
LUNA_PRICE_CACHED_INPUT_PER_1M=0.01
LUNA_PRICE_OUTPUT_PER_1M=0.50
```

> **Lưu ý:** Ngân sách (`LUNA_BUDGET_USD`), tỷ giá (`LUNA_USD_TO_VND`) và đơn giá token có thể chỉnh trực tiếp trên giao diện **`/admin?tab=settings`** (lưu DB, không cần sửa lại `.env`).

---

### 2.3. Cách cấu hình Key Groq dự phòng (`GROQ1` — Tùy chọn)

Lấy key tại [console.groq.com/keys](https://console.groq.com/keys) (bắt đầu bằng `gsk_...`) và dán vào `.env`:

```env
GROQ1=gsk_your_groq_api_key_1
# GROQ2=gsk_your_groq_api_key_2
```

---

### 2.4. Tài khoản đăng nhập trang quản trị `/admin`

```env
# Hỗ trợ nhiều tài khoản: ADMIN1/ADMIN1_PASSWORD, ADMIN2/ADMIN2_PASSWORD...
# Luôn bọc mật khẩu trong dấu ngoặc kép "..." nếu có ký tự đặc biệt (#, ', $, !)
ADMIN1="admin@example.com"
ADMIN1_PASSWORD="change-me-strong-password"
```

---

## 3. Chọn chế độ chạy (`prod` vs `smart_balance`)

Bạn có thể đặt mặc định qua `CF_AI_POOL_STRATEGY` trong `.env` **hoặc chuyển nhanh 1-click ngay trên `/admin?tab=pool`**:

| Chế độ | Giá trị `.env` | Yêu cầu tối thiểu | Mô tả hoạt động |
|---|---|---|---|
| **Prod (Khuyên dùng)** | `CF_AI_POOL_STRATEGY=prod` | `LUNA1` + `KEY1` | Não AI chính dùng **OpenAI Luna** (`gpt-6-luna` + Prompt Caching ~70–88%), Reranker & `bge-m3` chạy miễn phí trên **Cloudflare**. Nếu Reranker hết quota, tự fallback sang BM25 + Luna `none`. |
| **Miễn phí thông minh** | `CF_AI_POOL_STRATEGY=smart_balance` | `KEY1` (+ tùy chọn `GROQ1`) | Chạy **100% miễn phí 0đ**: tự cân bằng giữa Groq (ưu tiên prompt nhỏ, nhanh) và Cloudflare Workers AI (prompt lớn, nhiều key xoay vòng). |
| **Ưu tiên key ít dùng** | `CF_AI_POOL_STRATEGY=least_neurons` | `KEY1..n` | Luôn chọn key còn nhiều quota nhất. |
| **Xoay vòng tuần tự** | `CF_AI_POOL_STRATEGY=round_robin` | `KEY1..n` | Chia đều request lần lượt qua từng key. |

---

## 4. Kiểm tra sau khi cắm Key (Checklist 30 giây)

Sau khi lưu `.env`, chạy lệnh sau để Laravel nạp lại biến môi trường mới:

```bash
php artisan config:clear
```

1. **Mở `http://127.0.0.1:8000/admin`** và đăng nhập bằng `ADMIN1` / `ADMIN1_PASSWORD`.
2. Vào tab **`Nguồn AI & Key`**:
   - Kiểm tra danh sách đã hiện đủ **`LUNA1`** (OpenAI Luna) và **`KEY1..n`** (Cloudflare) với trạng thái **`Sẵn sàng`**.
   - Nếu thấy `0/0` hoặc thiếu key → kiểm tra lại định dạng `ACCOUNT_ID|API_TOKEN` của `KEY1` hoặc chạy lại `php artisan config:clear`.
3. Vào tab **`Cài đặt`** (`/admin?tab=settings`):
   - Kiểm tra công tắc **Hiệu đính sự "Ngoan" (F6 + F7b)** và bấm **`So sánh A/B (Token thật)`** để xác nhận key Luna + Cloudflare hoạt động mượt ngay lập tức.
4. Kiểm tra nhanh qua API:
   - `GET http://127.0.0.1:8000/api/health` → trả về `{"ok": true}`
   - `GET http://127.0.0.1:8000/api/pool/status` → xem danh sách key & trạng thái pool (không lộ secret).

---

## 5. Kiến trúc Pipeline F0 → F8 & Các Tab trong `/admin`

- **Pipeline (`app/Services/Gateway/Stages/`):**
  - **F0–F1 (`SecurityAndMediaStage`):** Phân tích cấu hình FE đa ngành, chặn prompt injection / tin quá dài / spam lặp / chỉ gửi ảnh ở `0ms · 0đ`, rate-limit theo phiên khách (`6 tin/10s`, `20 tin/phút`).
  - **F2 (`FaqCacheStage`):** Trả lời nhanh 0ms (chào hỏi / cảm ơn / xin gặp nhân viên / chỉ gửi SĐT) + Exact/Alias FAQ Cache.
  - **F3 (`QueryNormalizationStage`):** Chuẩn hóa lỗi gõ tiếng Việt chọn lọc.
  - **F4 (`FastRouterStage`):** 1-Call Batch Reranker (`@cf/baai/bge-reranker-base`) so khớp cùng lúc Q&A + Semantic Cache + File Scope.
  - **F5–F8 (`UpstreamExecutionStage`):**
    - `F5`: Hybrid CloudRAG (`BM25 + bge-m3`) cho câu trong Scope, hoặc Lite Context cho câu ngoài Scope.
    - `F6`: Định tuyến model theo Scope + OpenAI Luna Prompt Caching (`~70–88%` cached input).
    - `F7a`: Hậu kiểm chống bịa giá/URL/hotline/% ưu đãi + chất lượng trả lời (tối đa 1 lần tự sửa trong SLA 24s).
    - `F7b`: 5 lớp làm sạch `0ms` (`ChatboxFormatting`, `ContactCtaGuard`, `MemoryRecallUx`, `StyleAndRegister`, `ToneWarmthGuard`).
    - `F8`: Chạy ngầm `defer()` sau HTTP 200 (ghi log, lưu FAQ Cache sạch, tự dọn DB mỗi 6 giờ — không cần Worker/Cron).
- **Các khu vực trong `/admin`:**
  - `Nguồn AI & Key` · `Lịch sử hội thoại` (có sơ đồ F0–F8 & tab Ngữ cảnh AI) · `Khung chat Web` · `Mã kết nối API` · `Thử nghiệm Bot` · `An ninh & Quy tắc` · `Hằng số & Bộ lọc` · `Tra cứu kiến thức (RAG 0đ)` · `Cài đặt` (Bật/tắt & test A/B sự "Ngoan" + Ngân sách Luna).

---

## 6. Tích hợp API chuẩn OpenAI & Nhúng CDN Widget

### Server-to-Server API (CRM / Backend bất kỳ)
1. Vào **`/admin?tab=tokens`** tạo 1 **Server API Token** (hoặc chạy `php artisan api:create-token`).
2. Cấu hình trên ứng dụng gọi API (tương thích mọi SDK OpenAI):
   - **Base URL:** `https://<domain-cua-ban>/api/v1`
   - **API Key:** `Bearer <server_api_token>`
   - **Endpoint:** `POST /api/v1/chat/completions` (hoặc `/api/chat/completions`)
   - **Model:** `default`, `gpt-6-luna`, hoặc `@cf/openai/gpt-oss-120b`

### Nhúng CDN Chat Widget vào Website
Vào **`/admin?tab=widgets`**, tạo **Widget Site Key**, rồi dán thẻ `<script>` trước thẻ `</body>`:

```html
<script src="https://<domain-cua-ban>/cdn/widget.iife.js" data-code="cw_live_xxxxxxxx" async></script>
```

JavaScript API: `window.AIChatWidget.open()`, `.close()`, `.toggle()`, `.reset()`.

---

## 7. Kiểm thử & Chuẩn kiến trúc VietLint

Repo đã gắn sẵn pre-commit hook **VietLint** để chặn hardcode dữ liệu riêng của 1 tenant và chống lệch SSOT:

```bash
# Kiểm tra kiến trúc, SSOT & quy tắc đa ngành SaaS
php artisan vietlint:check --preset=strict

# Xem danh sách toàn bộ luật VietLint đang áp dụng
php artisan vietlint:rules

# Chạy toàn bộ test PHPUnit
php artisan test
```

---

## 8. Triển khai Production & Xử lý lỗi thường gặp

### Triển khai lên Hosting / VPS (PHP 8.2/8.3 + Redis)
Trên server có Redis cổng `6379`, cập nhật `.env`:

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

Sau khi kéo code mới lên server:

```bash
composer install --no-dev --optimize-autoloader --no-interaction
php artisan migrate --force
php artisan optimize:clear
php artisan config:cache
php artisan view:cache
```

### Lỗi thường gặp khi mới clone & cách xử lý nhanh

| Triệu chứng | Nguyên nhân | Cách khắc phục |
|---|---|---|
| Thêm `KEY1` / `LUNA1` vào `.env` nhưng `/admin` không thấy key | Config đang bị cache cũ hoặc sai định dạng `KEY1` | Đảm bảo `KEY1` có dấu gạch đứng `ACCOUNT_ID|API_TOKEN` (không khoảng trắng), sau đó chạy `php artisan config:clear`. |
| Chế độ `prod` báo lỗi `503 No active pool keys` | Đang bật `CF_AI_POOL_STRATEGY=prod` nhưng chưa khai báo `LUNA1=...` | Thêm `LUNA1=sk-...` vào `.env`, hoặc tạm chuyển `CF_AI_POOL_STRATEGY=smart_balance` để dùng Cloudflare/Groq miễn phí. |
| Đăng nhập `/admin` báo sai mật khẩu dù gõ đúng | Mật khẩu chứa ký tự đặc biệt (`#`, `'`, `$`) nhưng không bọc ngoặc kép trong `.env` | Sửa thành `ADMIN1_PASSWORD="mat-khau-cua-ban"` rồi chạy `php artisan config:clear`. |
| Lỗi `php artisan serve` tự khởi động lại liên tục trên Windows | Cơ chế file-watcher của Laravel trên Windows | Luôn chạy `php artisan serve --no-reload`. |
| Thiếu bảng DB / lỗi SQL `Base table or view not found` | Chưa tạo DB hoặc chưa chạy migration | Tạo database trùng tên `DB_DATABASE` trong `.env` rồi chạy `php artisan migrate`. |
