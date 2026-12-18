<h1 align="center">
  ☁️ R&A — Hướng Dẫn Triển Khai<br/>
  <sub>Deploy website lên Vercel Services với PostgreSQL quản lý ngoài</sub>
</h1>

<p align="center">
  <em>Một project Vercel gồm hai service: <code>app</code> (PHP/FrankenPHP trong container) và <code>backend</code> (FastAPI + Gemini, private)</em>
</p>

<p align="center">
  <a href="README.md"><img src="https://img.shields.io/badge/README-📖-2196F3?style=for-the-badge" alt="README" /></a>
  <a href="https://rma-gray.vercel.app/"><img src="https://img.shields.io/badge/Live_Demo-🌐-1B4332?style=for-the-badge" alt="Live Demo" /></a>
</p>

<p align="center">
  <img src="https://img.shields.io/badge/Vercel-Services-000000?style=flat-square&logo=vercel&logoColor=white" alt="Vercel Services" />
  <img src="https://img.shields.io/badge/FrankenPHP-PHP_8.4-777BB4?style=flat-square&logo=php&logoColor=white" alt="FrankenPHP" />
  <img src="https://img.shields.io/badge/FastAPI-009688?style=flat-square&logo=fastapi&logoColor=white" alt="FastAPI" />
  <img src="https://img.shields.io/badge/PostgreSQL-16%2F17-4169E1?style=flat-square&logo=postgresql&logoColor=white" alt="PostgreSQL" />
</p>

---

## 📋 Mục Lục

<details>
<summary>🔍 Nhấn để mở rộng</summary>

- [🏗️ Kiến Trúc Triển Khai](#️-kiến-trúc-triển-khai)
- [🚀 Cấu Hình Vercel Services](#-cấu-hình-vercel-services)
- [🗄️ PostgreSQL](#️-postgresql)
- [🔀 Phương Án 2 Project](#-phương-án-2-project)
- [🔐 Biến Môi Trường & Secret](#-biến-môi-trường--secret)
- [💾 Session, Log, Upload](#-session-log-upload)
- [✅ Kiểm Tra Sau Deploy](#-kiểm-tra-sau-deploy)
- [🧠 Kiểm Tra AI Gemini](#-kiểm-tra-ai-gemini)
- [🛠️ Lỗi Thường Gặp](#️-lỗi-thường-gặp)

</details>

---

## 🏗️ Kiến Trúc Triển Khai

```
Vercel project (Services)
├─ app (container PHP/FrankenPHP — Dockerfile.vercel + Caddyfile)
│  ├─ public: /(.*)
│  └─ binding: AI_BASE_URL -> backend (private)
└─ backend (FastAPI api.main:app, region sin1)
   ├─ private, không public
   └─ Gemini / RAG
```

| Service | Root | Runtime | Ghi chú |
|:--------|:-----|:--------|:--------|
| `app` | `.` | Container `Dockerfile.vercel` | Nhận mọi request, PHP xử lý cả `/api/*` |
| `backend` | `backend` | FastAPI `api.main:app` | Private, chỉ `app` gọi qua binding `AI_BASE_URL` |

- `app` **không** chuyển `/api/*` sang `backend`, vì PHP còn nhiều API khác.
- `AI_BASE_URL` do binding tự đưa vào; `AI_INTERNAL_TOKEN` là biến môi trường đặt giống nhau ở cả hai service.

---

## 🚀 Cấu Hình Vercel Services

1. Vercel → **Add New → Project** → import repo, đặt framework là **Services** (`vercel.json` đã khai báo sẵn hai service).
2. Biến môi trường của `app`: `APP_URL`, `APP_ENV=production`, `APP_DEBUG=0`, `APP_HTTPS=1`, `APP_TIMEZONE`, `DATABASE_URL` (hoặc `DB_*`), `AI_INTERNAL_TOKEN`, `SEPAY_WEBHOOK_SECRET`.
3. Biến môi trường của `backend`: `DATABASE_URL` (hoặc `DB_*` trỏ tới cùng PostgreSQL để đọc kho tri thức Contextual RAG `kb_documents`/`kb_chunks`, tồn kho, bàn trống và ghi `ai_action_requests`/`ai_tool_logs`), `GEMINI_API_KEY`, `GEMINI_MODEL=gemini-3.5-flash-lite`, `GEMINI_FALLBACK_MODEL=gemini-3.5-flash` (tuỳ chọn), `VOYAGE_API_KEY`, `EMBEDDING_MODEL=voyage-4-lite`, `AI_INTERNAL_TOKEN`, `VIETQR_BANK`, `VIETQR_ACCOUNT`, `VIETQR_HOLDER`.
4. **Không** đặt tay `AI_BASE_URL`. `GEMINI_API_KEY` chỉ cần ở `backend`.
5. Trỏ webhook ngân hàng SePay về `https://<web>/api/payments/sepay/ipn`.
6. Deploy, rồi làm theo mục [Kiểm Tra Sau Deploy](#-kiểm-tra-sau-deploy).

> ⚠️ Services đang ở bản Beta: mỗi service build riêng nhưng chung deployment/rollback. `backend/vercel.json` đặt `maxDuration: 60` và `regions: ["sin1"]`.

---

## 🗄️ PostgreSQL

Vercel không có database quản lý sẵn, dùng PostgreSQL 16/17 bên ngoài (Aiven, Neon, Supabase, Railway, RDS…).

| Yêu cầu | Chi tiết |
|:--------|:---------|
| Database | `restaurant_management_ai`, user có quyền CREATE/INSERT/UPDATE/DELETE/SELECT |
| Kết nối | Cổng 5432 (hoặc cổng của nhà cung cấp), bật SSL nếu được yêu cầu |
| Chuỗi kết nối | `DATABASE_URL=postgresql://user:***@host:port/dbname?sslmode=require` (ưu tiên hơn `DB_*`) |

```bash
# Tạo bảng (có cả bảng sessions, kb_documents, kb_chunks, ai_action_requests, ai_tool_logs)
psql -h <DB_HOST> -p <DB_PORT> -U <DB_USER> -d <DB_NAME> -f database/schema.sql

# Hoặc nâng cấp an toàn trên DB đã có sẵn dữ liệu (không xóa bảng cũ):
psql -h <DB_HOST> -p <DB_PORT> -U <DB_USER> -d <DB_NAME> -f database/migrations/20261217_ai_harness_rag.sql

# Tuỳ chọn: nạp dữ liệu demo (100 món có ảnh, 12 combo, 150 nguyên liệu, tài khoản demo)
DB_HOST=... DB_PORT=... DB_USER=... DB_PASS=... DB_NAME=... DB_SSLMODE=require python database/seed.py

# Đồng bộ Kho Tri thức Contextual Retrieval & nhúng vector voyage-4-lite vào PostgreSQL
python backend/sync_kb.py
```

> 🔄 Web app tự áp dụng các file `database/migrations/*.sql` (idempotent) ở lần kết nối DB đầu tiên nếu DB còn thiếu cột `ai_messages.metadata` hoặc các bảng AI Harness. Mỗi câu lệnh chạy riêng, kết quả xem ở `GET /api/ai/status` (trường `schema`). Đặt `DB_AUTO_MIGRATE=false` để tắt, user DB cần quyền ALTER/CREATE. File migration không dùng khối `DO $$`, nên dán thẳng vào web SQL editor (tách câu theo dấu `;`) cũng chạy được.

> 💡 Seed chỉ dùng cho demo, chạy lại sẽ xoá và nạp lại dữ liệu (`--no-reset` để ghi đè lên dữ liệu đang có).

---

## 🔀 Phương Án 2 Project

Dùng khi cần deploy/rollback độc lập hoặc Services Beta chưa phù hợp.

### 🤖 Project AI (FastAPI)

| Bước | Cấu hình |
|:-----|:---------|
| Root Directory | `backend` |
| Framework | Để Vercel tự nhận FastAPI/Python |
| Biến môi trường | `GEMINI_API_KEY`, `GEMINI_MODEL`, `VOYAGE_API_KEY`, `EMBEDDING_MODEL`, `AI_INTERNAL_TOKEN` |
| Kiểm tra | `https://<ai-url>/api/health` → `gemini_configured` true/false |

### 🌐 Project Web (PHP)

| Bước | Cấu hình |
|:-----|:---------|
| Root Directory | `/` |
| Preset | **Container** (tự nhận `Dockerfile.vercel`) |
| Biến môi trường | Như service `app`, thêm `AI_BASE_URL=https://<ai-url>` |
| Tuỳ chọn | `VIETQR_BANK`, `VIETQR_ACCOUNT`, `VIETQR_HOLDER` để đổi tài khoản nhận cọc |

---

## 🔐 Biến Môi Trường & Secret

| Biến | Service | Ghi chú |
|:-----|:--------|:--------|
| `DATABASE_URL` / `DB_*` | app | Secret |
| `AI_INTERNAL_TOKEN` | app + backend | Chuỗi ngẫu nhiên dài, giống nhau ở hai bên |
| `GEMINI_API_KEY` | backend | Secret, không bao giờ đưa ra trình duyệt |
| `SEPAY_WEBHOOK_SECRET` | app | API key của webhook ngân hàng SePay |
| `VIETQR_BANK` / `VIETQR_ACCOUNT` / `VIETQR_HOLDER` | app | Tuỳ chọn, mặc định BIDV 96247RMA |
| `GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET` | app | Tuỳ chọn, bật nút "Đăng nhập bằng Google" (OAuth 2.0). Redirect URI: `<APP_URL>/auth/google/callback` |
| `GOOGLE_REDIRECT_URI` | app | Tuỳ chọn, ghi đè redirect URI mặc định |
| `AI_TIMEOUT` | app | Mặc định 45 giây |

- Không commit `.env`; đặt biến trong **Settings → Environment Variables**.
- Sau khi đổi biến phải **Redeploy**, deployment đang chạy không tự nhận giá trị mới.

---

## 💾 Session, Log, Upload

| Thành phần | Cách hoạt động trên Vercel |
|:-----------|:---------------------------|
| 🔑 Session | `DatabaseSessionHandler` lưu trong bảng `sessions` của PostgreSQL |
| 📝 Log | `Logger` ghi file nếu được, đồng thời `error_log` ra runtime log của Vercel |
| 🖼️ Upload | Bị chặn khi chạy trên Vercel (ổ đĩa không bền); cần object storage nếu muốn upload |
| ⏰ Cron/queue | Không có; dùng Vercel Cron/Queues nếu cần tác vụ nền |

---

## ✅ Kiểm Tra Sau Deploy

1. `/api/health` và `/api/menu` trả JSON thành công.
2. Đăng nhập `admin@demo.local` / `Admin123!` (khi đã chạy seed) → `/admin`.
3. Hỏi một câu ở `/ai`, xem log service `backend`.
4. Tạo rồi huỷ một đặt bàn; admin cập nhật đặt bàn/đơn hàng, tồn kho, báo cáo.
5. Quét mã VietQR ở trang đặt cọc, kiểm tra webhook SePay đánh dấu đã thanh toán.
6. Tải lại trang/đăng nhập lại để chắc session còn giữ.

---

## 🧠 Kiểm Tra AI Gemini

Mở `https://<web>/api/ai/status` (không lộ secret). Cần thấy `ai_base_url_set`, `backend_reachable`, `token_accepted` và `backend.gemini_configured` đều là `true`.

| Kết quả | Nguyên nhân |
|:--------|:------------|
| `ai_base_url_set: false` | Binding chưa được đưa vào (framework chưa là **Services**) hoặc thiếu `AI_BASE_URL` ở phương án 2 project |
| `token_accepted: false` | `AI_INTERNAL_TOKEN` hai bên khác nhau |
| `gemini_configured: false` | `backend` không thấy `GEMINI_API_KEY` hoặc chưa Redeploy |
| `fallback_reason: gemini_error …` | Sai tên model, hết quota, key sai; model lỗi sẽ tự thử `GEMINI_FALLBACK_MODEL` |

> ⚠️ Lỗi `User location is not supported`: Gemini chặn một số vùng (ví dụ `hkg1`). Giữ `regions: ["sin1"]` trong `backend/vercel.json`, hoặc chọn Singapore/Washington ở **Project Settings → Functions → Function Region**, rồi Redeploy. Kiểm tra lại bằng `GET /api/ai/status?probe=1` khi đã đăng nhập.

---

## 🛠️ Lỗi Thường Gặp

| Lỗi | Cách xử lý |
|:----|:-----------|
| Không nhận preset Container | Root Directory `/`, có `Dockerfile.vercel` và `Caddyfile` ở thư mục gốc |
| 502 | Container phải nghe đúng `PORT` (`Caddyfile` dùng `{$PORT:80}`); xem runtime log |
| 404 `/api/...` | `public/index.php` chuyển `/api/*` sang `api/index.php`; kiểm tra bản build mới |
| Không kết nối được DB | Host/port/user/pass, allowlist IP, đã import schema, SSL |
| Đăng nhập không giữ | Có bảng `sessions`; `APP_HTTPS=1` khi chạy HTTPS |
| AI trả lời dự phòng | Xem mục [Kiểm Tra AI Gemini](#-kiểm-tra-ai-gemini) |
| Build Composer lỗi | Kiểm tra `composer.lock`, phiên bản PHP và extension trong Dockerfile |

---

<p align="center">
  <sub><b>R&A — Restaurant Management & AI</b> — Graduation Thesis Project</sub>
</p>
