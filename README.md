<p align="center">
  <img src="public/assets/images/logo-full.png" alt="Logo R&A Vietnamese Cuisine" width="160" />
</p>

<h1 align="center">
  R&A — Restaurant Management & AI<br/>
  <sub>Website quản lý dịch vụ nhà hàng tích hợp AI tư vấn thực đơn</sub>
</h1>

<p align="center">
  <em>Đặt bàn/đặt tiệc trực tuyến, đặt cọc qua mã VietQR (SePay), quản trị thực đơn, đơn hàng, tồn kho và trợ lý AI gợi ý món bằng Google Gemini — PHP MVC + FastAPI + PostgreSQL, triển khai trên Vercel</em>
</p>

<p align="center">
  <a href="#-quick-start"><img src="https://img.shields.io/badge/Quick_Start-▶-00C853?style=for-the-badge" alt="Quick Start" /></a>
  <a href="#-features"><img src="https://img.shields.io/badge/Features-🚀-2196F3?style=for-the-badge" alt="Features" /></a>
  <a href="#️-system-architecture"><img src="https://img.shields.io/badge/Architecture-🏗️-FF6F00?style=for-the-badge" alt="Architecture" /></a>
  <a href="#-tech-stack"><img src="https://img.shields.io/badge/Tech_Stack-⚡-7C4DFF?style=for-the-badge" alt="Tech Stack" /></a>
  <a href="https://rma-gray.vercel.app/"><img src="https://img.shields.io/badge/Live_Demo-🌐-1B4332?style=for-the-badge" alt="Live Demo" /></a>
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.2+-777BB4?style=flat-square&logo=php&logoColor=white" alt="PHP 8.2+" />
  <img src="https://img.shields.io/badge/PostgreSQL-16%2F17-4169E1?style=flat-square&logo=postgresql&logoColor=white" alt="PostgreSQL" />
  <img src="https://img.shields.io/badge/FastAPI-009688?style=flat-square&logo=fastapi&logoColor=white" alt="FastAPI" />
  <img src="https://img.shields.io/badge/Python-3.11+-3776AB?style=flat-square&logo=python&logoColor=white" alt="Python" />
  <img src="https://img.shields.io/badge/Google_Gemini-AI-4285F4?style=flat-square&logo=google&logoColor=white" alt="Gemini AI" />
  <img src="https://img.shields.io/badge/SePay-VietQR-00A86B?style=flat-square" alt="SePay VietQR" />
  <img src="https://img.shields.io/badge/Chart.js-FF6384?style=flat-square&logo=chartdotjs&logoColor=white" alt="Chart.js" />
  <img src="https://img.shields.io/badge/Vercel-000000?style=flat-square&logo=vercel&logoColor=white" alt="Vercel" />
  <img src="https://img.shields.io/badge/Composer-885630?style=flat-square&logo=composer&logoColor=white" alt="Composer" />
  <img src="https://img.shields.io/badge/License-MIT-green?style=flat-square" alt="License" />
</p>

<br/>

<!-- HERO BANNER -->
<p align="center">
  <img src="docs/screenshots/home.jpg" alt="Trang chủ R&A" width="90%" />
</p>
<p align="center"><sub>📸 <i>Trang chủ — hero toàn màn hình, thực đơn nổi bật, combo và lối tắt tới đặt bàn/tư vấn AI</i></sub></p>

---

## 📋 Mục Lục

<details>
<summary>🔍 Nhấn để mở rộng</summary>

- [✨ Giới Thiệu](#-giới-thiệu)
- [🎯 Bài Toán Giải Quyết](#-bài-toán-giải-quyết)
- [🚀 Features](#-features)
- [🤖 AI Pipeline](#-ai-pipeline)
- [🏗️ System Architecture](#️-system-architecture)
- [⚡ Tech Stack](#-tech-stack)
- [📸 Screenshots](#-screenshots)
- [🏁 Quick Start](#-quick-start)
- [📁 Project Structure](#-project-structure)
- [🔌 API Documentation](#-api-documentation)
- [💳 Payment Flow](#-payment-flow)
- [☁️ Deployment](#️-deployment)
- [🧪 Testing](#-testing)
- [🔮 Roadmap](#-roadmap)
- [📄 License](#-license)

</details>

---

## ✨ Giới Thiệu

**R&A** là website quản lý dịch vụ cho một nhà hàng món Việt: khách xem thực đơn và combo, **đặt bàn hoặc đặt tiệc trực tuyến**, **đặt cọc bằng mã VietQR** (đối soát tự động qua webhook SePay) và hỏi **trợ lý AI** để được gợi ý món theo số khách, ngân sách và khẩu vị.

Phía quản trị có bảng điều khiển doanh thu, quản lý thực đơn/nhóm món/combo, đặt bàn, đơn hàng, nhân sự & ca làm, **tồn kho nguyên liệu** (tự xuất kho theo định lượng món khi đơn được thanh toán) và báo cáo xuất CSV. Quyền truy cập theo vai trò (RBAC) với 6 vai trò và 12 quyền.

> 🎓 *Đồ Án Tốt Nghiệp — Xây dựng website quản lý dịch vụ nhà hàng tích hợp AI tư vấn thực đơn và thanh toán trực tuyến*

🌐 **Bản chạy thật:** <https://rma-gray.vercel.app/>

---

## 🎯 Bài Toán Giải Quyết

<table>
<tr>
<td width="60">❌</td>
<td width="40%"><b>Vấn đề</b></td>
<td width="60">✅</td>
<td width="40%"><b>Giải pháp</b></td>
</tr>
<tr>
<td>🚫</td>
<td>Đặt bàn qua điện thoại, dễ trùng bàn, khó kiểm soát</td>
<td>📅</td>
<td>Đặt bàn/tiệc online, xem bàn trống theo khung giờ trước khi gửi</td>
</tr>
<tr>
<td>🚫</td>
<td>Khách đặt tiệc rồi không đến, nhà hàng mất chỗ</td>
<td>💳</td>
<td>Đặt cọc qua mã VietQR, webhook SePay xác nhận tự động</td>
</tr>
<tr>
<td>🚫</td>
<td>Khách không biết gọi món gì cho đủ người, vừa túi tiền</td>
<td>🤖</td>
<td>AI tư vấn thực đơn (Gemini + RAG) theo số khách, ngân sách, kiêng cữ</td>
</tr>
<tr>
<td>🚫</td>
<td>Theo dõi nguyên liệu bằng sổ tay, hết hàng mới biết</td>
<td>📦</td>
<td>Tồn kho theo định lượng món, cảnh báo dưới mức tối thiểu & sắp hết hạn</td>
</tr>
<tr>
<td>🚫</td>
<td>Báo cáo doanh thu tổng hợp thủ công</td>
<td>📊</td>
<td>Dashboard biểu đồ Chart.js + xuất CSV đặt bàn, đơn, tồn kho</td>
</tr>
</table>

---

## 🚀 Features

<table>
<tr>
<td width="50%">

### 🍲 Thực Đơn & Combo
- **100 món / 12 combo** — Ảnh WebP thật cho từng món, mô tả & nguyên liệu
- **Tìm kiếm & lọc** — Theo tên, mức giá, nhóm món; phân trang
- **Trang chi tiết món** — Giá, thành phần, món liên quan
- **Combo theo dịp** — Tầm trung / Cao cấp / VIP, đặt tiệc nhanh từ combo
- **Trang chủ** — Hiệu ứng cuộn, parallax, nội dung quản trị được

</td>
<td width="50%">

### 📅 Đặt Bàn / Đặt Tiệc
- **2 hình thức** — Bàn thường (không cọc) và tiệc/đoàn (có cọc)
- **Bàn trống theo giờ** — `/bookings/availability` trả JSON khung giờ còn chỗ
- **Điền sẵn từ combo** — `?type=party&party_size=8&note=...`
- **Quản lý của tôi** — Xem, hủy, thanh toán cọc đơn đặt
- **Admin duyệt** — Xác nhận / hoàn thành / hủy, gán bàn & khu vực

</td>
</tr>
<tr>
<td width="50%">

### 💳 Thanh Toán SePay / VietQR
- **Tiền cọc tự tính** — 40.000 ₫/khách, tối thiểu 200.000 ₫, tối đa 500.000 ₫
- **Mã VietQR** — Nội dung chuyển khoản = mã hoá đơn để đối soát
- **Webhook ngân hàng SePay** — Xác thực `Authorization: Apikey`, chống xử lý trùng
- **Trạng thái real-time** — Trang cọc tự hỏi `/api/payments/{id}/status`
- **Đổi tài khoản nhận tiền** — Qua `VIETQR_BANK` / `VIETQR_ACCOUNT` / `VIETQR_HOLDER`

</td>
<td width="50%">

### 🧠 AI Tư Vấn Thực Đơn (Gemini)
- **Hỏi bằng tiếng Việt tự nhiên** — Một ô nhập, không cần form
- **Tự hiểu ngữ cảnh** — Đọc số khách, ngân sách, kiêng cữ từ câu hỏi và các lượt trước
- **RAG** — Truy xuất món từ knowledge base bằng Voyage embeddings (`voyage-4-lite`)
- **Model dự phòng** — `GEMINI_MODEL` → `GEMINI_FALLBACK_MODEL` → rule-based
- **Lịch sử hội thoại** — Lưu trong `ai_conversations` / `ai_messages`

</td>
</tr>
<tr>
<td width="50%">

### 📦 Tồn Kho Nguyên Liệu
- **Định lượng món** — `menu_item_ingredients` cho từng món
- **Tự xuất kho** — Trừ nguyên liệu khi đơn được thanh toán
- **Nhập/xuất/điều chỉnh** — Lịch sử `stock_movements` đầy đủ
- **Cảnh báo** — Dưới mức tối thiểu, hết hạn trong 3 ngày
- **Nhà cung cấp** — Gắn nguyên liệu với supplier

</td>
<td width="50%">

### 📊 Dashboard & Báo Cáo
- **KPI hôm nay** — Doanh thu ngày/tháng, đơn, đặt bàn chờ, nguyên liệu sắp hết
- **Biểu đồ** — Doanh thu 6 tháng, trạng thái đặt bàn (Chart.js)
- **Món bán chạy** — Top món theo số lượng & doanh thu
- **Xuất CSV** — Đặt bàn, đơn hàng, tồn kho
- **Audit log** — Ghi lại thao tác quản trị quan trọng

</td>
</tr>
<tr>
<td width="50%">

### 🔐 Tài Khoản & Phân Quyền
- **Đăng ký / đăng nhập** — Mật khẩu bcrypt, session an toàn
- **RBAC** — 6 vai trò: khách, lễ tân, thu ngân, bếp, quản lý, admin
- **12 quyền** — `menu.manage`, `booking.manage`, `inventory.manage`, ...
- **CSRF + CSP** — Token CSRF cho mọi form/API ghi dữ liệu
- **Hồ sơ cá nhân** — Đổi thông tin, đổi mật khẩu

</td>
<td width="50%">

### 🏢 Vận Hành Nhà Hàng
- **Thực đơn / nhóm món / combo** — CRUD, ẩn/hiện, upload ảnh
- **Đơn hàng** — Theo dõi & cập nhật trạng thái
- **Nhân sự & ca làm** — Thêm nhân viên, xếp ca
- **Nội dung trang chủ** — Quản trị viên tự chỉnh
- **Sidebar theo quyền** — Mỗi vai trò chỉ thấy mục được phép

</td>
</tr>
</table>

---

## 🤖 Agentic AI Harness & Contextual Retrieval RAG

### Kiến trúc Agentic Harness (Tool Calling + Contextual Hybrid RAG + SePay + HITL)

```
┌──────────────────────────────────────────────────────────────────────────────┐
│           R&A AGENTIC AI HARNESS (FastAPI + PostgreSQL pgvector)             │
│                                                                              │
│  ┌──────────────┐   ┌────────────────────┐   ┌────────────────────────────┐  │
│  │ Floating AI  │   │ PHP AiService      │   │ Gemini Native Function     │  │
│  │ Drawer / /ai │──►│ /api/ai/chat       │──►│ Calling Loop (max 5 steps) │  │
│  │ (Guest/User) │   │ (X-Internal-Token) │   │ + Prompt Injection Guard   │  │
│  └──────────────┘   └────────────────────┘   └─────────────┬──────────────┘  │
│                                                            │                 │
│     ┌──────────────────────────────────────────────────────┴──────────────┐  │
│     ▼                              ▼                                      ▼  │
│  [READ_KB]                    [READ_DB / CALC]                   [PROPOSE_WRITE]
│  search_knowledge_base        query_menu_and_combos              propose_booking_and_payment
│  • Contextual Retrieval       check_table_availability           request_cancel_booking
│    (2-line validated header)  calculate_deposit_quote                    │   │
│  • voyage-4-lite (1024d)      read_my_bookings_and_logs                  │   │
│  • BM25 + pgvector Cosine                                                ▼   │
│    + Weighted RRF + Siblings                             ┌────────────────────────┐
│                                                          │ Guardrail Engine (HITL)│
│  (Lưu vết mọi lượt gọi vào ai_tool_logs)                 └────┬──────────────┬────┘
│                                                               │              │
│                        ┌──────────────────────────────────────┘              │
│                        ▼ (Cần cọc VietQR: AIDEP...)                          ▼ (≥12 khách / VIP / VAT / hoàn cọc)
│               ┌─────────────────────┐                             ┌───────────────────────┐
│               │ Trả thẻ VietQR ngay │                             │ Hàng đợi HITL Admin   │
│               │ trong khung chat    │                             │ /admin/ai-approvals   │
│               └──────────┬──────────┘                             └──────────┬────────────┘
│                          │ SePay IPN (/api/payments/sepay/ipn)               │ Admin Approve
│                          ▼                                                   ▼
│               ┌───────────────────────────────────────────────────────────────────┐
│               │  Gated Atomic DB WRITE (FOR UPDATE lock -> reservations,          │
│               │  reservation_tables, invoices, payments, notifications, chat)     │
│               └───────────────────────────────────────────────────────────────────┘
└──────────────────────────────────────────────────────────────────────────────┘
```

### Kho Tri thức Contextual Retrieval (`kb_documents` + `kb_chunks` + `menu_embeddings`)
- **Dữ liệu động từ PostgreSQL:** 100 món (`menu_items` + định lượng nguyên liệu `menu_item_ingredients` + tình trạng tồn kho thực tế), 12 combo (`combos` + `combo_items`), danh sách khu vực & bàn (`zones`/`tables`).
- **Tài liệu nghiệp vụ có cấu trúc:** Chính sách đặt bàn/đặt cọc/hủy bàn hoàn cọc, giờ mở cửa & tiện ích, hướng dẫn thanh toán VietQR & SePay, FAQ dị ứng thực phẩm/ăn chay/trẻ nhỏ, quy định giới hạn quyền AI & HITL.
- **Contextual Retrieval + Delta Sync (`python backend/sync_kb.py` hoặc nút đồng bộ tại `/admin/ai-approvals`):** Gắn header ngữ cảnh 2 dòng (có bộ kiểm duyệt chống bịa số + đồng nghĩa tiếng Việt/tiếng Anh), nhúng vector 1024 chiều bằng Voyage AI `voyage-4-lite` (`input_type` query/document), lưu bền vững trên PostgreSQL (`pgvector` HNSW cosine hoặc fallback `JSONB`), kết hợp **Vietnamese Okapi BM25 + Vector Cosine + Weighted RRF + Sibling Expansion**.

### Cấu hình model

| Biến | Mặc định | Vai trò |
|:-----|:--------:|:--------|
| `GEMINI_MODEL` | `gemini-3.5-flash-lite` | Model chính cho Agentic Function Calling & Contextualizer |
| `GEMINI_FALLBACK_MODEL` | `gemini-3.5-flash` | Dùng khi model chính lỗi |
| `VOYAGE_API_KEY` | — | Khoá API Voyage AI cho embedding (bắt buộc để dùng vector; thiếu thì chỉ dùng BM25/từ khoá) |
| `VOYAGE_MAX_BATCH_TOKENS` | `6000` | Số token ước tính tối đa mỗi request Voyage (tài khoản chưa thêm thẻ: 3 request + 10K token mỗi phút; mỗi lần đồng bộ nhúng tiếp phần còn thiếu) |
| `EMBEDDING_MODEL` | `voyage-4-lite` | Embeddings cho Contextual Hybrid RAG |
| `EMBEDDING_FALLBACK_MODEL` | _(trống)_ | Model dự phòng tuỳ chọn, ví dụ `gemini-embedding-001` (dùng `GEMINI_API_KEY`) |
| `EMBEDDING_DIM` | `1024` | Số chiều vector chuẩn hóa L2 (voyage-4-lite: 256/512/1024/2048) |
| `AI_TIMEOUT` | `45` (prod) | Thời gian PHP chờ backend AI (giây) |

### Phân tầng quyền & Human-in-the-Loop (HITL)
- **Khách vãng lai:** Dùng ngay nút Trợ lý AI nổi ở mọi trang để tra cứu Contextual RAG, thực đơn/combo, bàn trống và báo giá cọc.
- **Khách đã đăng nhập:** Toàn quyền xem lịch sử đơn, nhận mã VietQR (`AIDEP...`), xác nhận bàn thường 1 chạm, và tự động ghi nhận đặt bàn ngay khi SePay Webhook báo nhận cọc.
- **Guardrail bắt buộc Quản trị viên duyệt (`/admin/ai-approvals`):** Đoàn ≥ 12 khách, Phòng VIP, ghép ≥ 3 bàn, cọc ≥ 600.000 ₫ hoặc Combo VIP, yêu cầu điều khoản đặc biệt (giảm giá, trang trí, mang rượu, xuất VAT), và hủy đơn đã đóng cọc.

---

## 🏗️ System Architecture

```
┌─────────────────────────────────────────────────────────────────────────┐
│                             CLIENT LAYER                                │
│                                                                         │
│  ┌──────────────┐  ┌──────────────┐  ┌──────────────┐  ┌─────────────┐  │
│  │ Trang khách  │  │ Đặt bàn &    │  │  AI tư vấn   │  │  Quản trị   │  │
│  │ (thực đơn,   │  │ đặt cọc QR   │  │  (chat)      │  │ (Chart.js)  │  │
│  │  combo)      │  │              │  │              │  │             │  │
│  └──────┬───────┘  └──────┬───────┘  └──────┬───────┘  └──────┬──────┘  │
│         └─────────────────┴────────┬────────┴─────────────────┘         │
│                  HTML (SSR) + fetch JSON + CSRF token                   │
└────────────────────────────────────┼────────────────────────────────────┘
                                     │ HTTPS
┌────────────────────────────────────┼────────────────────────────────────┐
│                  VERCEL SERVICES   │                                    │
│                                    ▼                                    │
│  ┌───────────────────────────────────────────────────────────────────┐  │
│  │  app — PHP 8.4 MVC (FrankenPHP container)                         │  │
│  │                                                                   │  │
│  │  ┌──────────────┐  ┌────────────────┐  ┌────────────────────────┐ │  │
│  │  │ public/      │  │ api/           │  │ Services               │ │  │
│  │  │ Router +     │  │ REST JSON      │  │ • AiService (proxy)    │ │  │
│  │  │ Controllers  │  │ • auth • menu  │  │ • SepayService (QR)    │ │  │
│  │  │ + Views      │  │ • bookings     │  │ • PaymentService       │ │  │
│  │  │              │  │ • admin/*      │  │ • ReportService        │ │  │
│  │  │              │  │ • payments/ipn │  │ • AuditService         │ │  │
│  │  └──────┬───────┘  └───────┬────────┘  └───────────┬────────────┘ │  │
│  └─────────┼──────────────────┼───────────────────────┼──────────────┘  │
│            │                  │     binding AI_BASE_URL (private)       │
│            │                  │                       ▼                 │
│            │                  │         ┌──────────────────────────┐    │
│            │                  │         │ backend — FastAPI (sin1) │    │
│            │                  │         │ /api/ai/recommend        │    │
│            │                  │         │ rag.py + knowledge.json  │───►│── Google Gemini API
│            │                  │         └──────────────────────────┘    │
└────────────┼──────────────────┼─────────────────────────────────────────┘
             ▼                  ▼
┌─────────────────────────────────────────┐      ┌─────────────────────────┐
│  PostgreSQL 16/17 (Aiven) — 31 bảng     │      │  SePay                  │
│  users · roles · menu_items · combos    │◄─────│  webhook IPN khi có     │
│  reservations · orders · invoices       │      │  tiền vào tài khoản     │
│  payments · ingredients · stock_moves   │      │  (VietQR)               │
│  ai_conversations · audit_logs · ...    │      └─────────────────────────┘
└─────────────────────────────────────────┘
```

### 🔄 Luồng đặt tiệc có cọc

```
  Khách                        PHP App                       SePay / Ngân hàng
    │                             │                                  │
    │── Chọn combo / đặt tiệc ───►│                                  │
    │                             │── Kiểm tra bàn trống             │
    │                             │── Tạo reservation + invoice cọc  │
    │◄── /bookings/{id}/pay ──────│                                  │
    │    (mã VietQR, số tiền,     │                                  │
    │     nội dung = mã hoá đơn)  │                                  │
    │                                                                │
    │── Quét QR, chuyển khoản ──────────────────────────────────────►│
    │                             │◄── POST /api/payments/sepay/ipn ─│
    │                             │── Xác thực secret/HMAC           │
    │                             │── Đối soát mã hoá đơn, chống trùng│
    │                             │── deposit_paid, trạng thái đơn   │
    │── Hỏi trạng thái ──────────►│                                  │
    │◄── "Đã nhận cọc" ───────────│                                  │
```

---

## ⚡ Tech Stack

### 🤖 AI

| Technology | Purpose |
|:---:|:---|
| ![Gemini](https://img.shields.io/badge/-Google_Gemini_3.5_Flash-4285F4?style=flat-square&logo=google&logoColor=white) | Sinh gợi ý thực đơn bằng tiếng Việt |
| ![Embeddings](https://img.shields.io/badge/-Voyage_AI_voyage--4--lite-1F2937?style=flat-square) | Vector hoá món ăn cho RAG |
| ![FastAPI](https://img.shields.io/badge/-FastAPI-009688?style=flat-square&logo=fastapi&logoColor=white) | Dịch vụ AI riêng, chỉ PHP gọi được (token nội bộ) |
| ![RAG](https://img.shields.io/badge/-RAG_+_Rule--based-FF6B6B?style=flat-square) | Truy xuất món liên quan, fallback khi không có Gemini |

### 🎨 Frontend

| Technology | Version | Purpose |
|:---:|:---:|:---|
| ![PHP Views](https://img.shields.io/badge/-PHP_Views_(SSR)-777BB4?style=flat-square&logo=php&logoColor=white) | 8.x | Giao diện render phía server |
| ![CSS](https://img.shields.io/badge/-Design_tokens_CSS-1572B6?style=flat-square&logo=css3&logoColor=white) | — | `tokens.css`, `components.css`, `site.css`, `admin.css`, `theme-eva.css` (lớp giao diện đơn sắc chung) |
| ![JavaScript](https://img.shields.io/badge/-Vanilla_JS-F7DF1E?style=flat-square&logo=javascript&logoColor=black) | ES2020 | Bàn trống, chat AI, hiệu ứng cuộn (`motion.js`) |
| ![Chart.js](https://img.shields.io/badge/-Chart.js-FF6384?style=flat-square&logo=chartdotjs&logoColor=white) | 4.x | Biểu đồ dashboard & báo cáo |
| ![WebP](https://img.shields.io/badge/-WebP_images-5A0FC8?style=flat-square) | — | 112 ảnh món/combo, nguồn trong `CREDITS.md` |

### 🖥️ Backend

| Technology | Version | Purpose |
|:---:|:---:|:---|
| ![PHP](https://img.shields.io/badge/-PHP_MVC-777BB4?style=flat-square&logo=php&logoColor=white) | 8.2+ | Router, Controller, Model, View tự viết |
| ![Composer](https://img.shields.io/badge/-Composer-885630?style=flat-square&logo=composer&logoColor=white) | 2.x | PSR-4 autoload |
| ![VietQR](https://img.shields.io/badge/-VietQR_+_SePay_webhook-00A86B?style=flat-square) | — | Mã QR chuyển khoản & đối soát tự động |
| ![PostgreSQL](https://img.shields.io/badge/-PostgreSQL-4169E1?style=flat-square&logo=postgresql&logoColor=white) | 16/17 | CSDL chính (PDO `pdo_pgsql`) |
| ![Python](https://img.shields.io/badge/-Python_+_Uvicorn-3776AB?style=flat-square&logo=python&logoColor=white) | 3.11+ | Chạy dịch vụ AI |

### 🧰 Infrastructure

| Tool | Purpose |
|:---:|:---|
| ![Vercel](https://img.shields.io/badge/-Vercel_Services-000000?style=flat-square&logo=vercel&logoColor=white) | 1 project: `app` (container) + `backend` (FastAPI private) |
| ![FrankenPHP](https://img.shields.io/badge/-FrankenPHP_+_Caddy-1F88C0?style=flat-square&logo=caddy&logoColor=white) | Web server cho container PHP |
| ![Aiven](https://img.shields.io/badge/-Aiven_PostgreSQL-FF3554?style=flat-square) | PostgreSQL được quản lý cho production |
| ![Playwright](https://img.shields.io/badge/-Playwright_+_axe-2EAD33?style=flat-square&logo=playwright&logoColor=white) | Chụp màn hình & kiểm tra accessibility |
| ![Git](https://img.shields.io/badge/-Git-F05032?style=flat-square&logo=git&logoColor=white) | Version control |

---

## 📸 Screenshots

<details>
<summary>🏠 <b>Trang chủ</b> — Hero & giới thiệu</summary>
<br/>
<p align="center">
  <img src="docs/screenshots/home.jpg" alt="Trang chủ" width="90%" />
</p>
<p align="center"><sub>
  <i>Hero ảnh tràn viền, tiêu đề serif in hoa căn giữa, ô hỏi AI và các nút "Xem thực đơn", "Đặt bàn/tiệc"; header trắng cố định có tìm kiếm, cuộn xuống để xem món nổi bật và combo.</i>
</sub></p>
</details>

<details>
<summary>🍲 <b>Thực đơn</b> — Tìm kiếm & lọc món</summary>
<br/>
<p align="center">
  <img src="docs/screenshots/menu.jpg" alt="Thực đơn" width="90%" />
</p>
<p align="center"><sub>
  <i>100 món chia 5 nhóm, tìm theo tên, lọc theo mức giá và nhóm món, thẻ món có ảnh thật và giá.</i>
</sub></p>
</details>

<details>
<summary>🥢 <b>Chi tiết món</b> — Giá, thời gian & nguyên liệu</summary>
<br/>
<p align="center">
  <img src="docs/screenshots/dish-detail.jpg" alt="Chi tiết món" width="90%" />
</p>
<p align="center"><sub>
  <i>Ảnh món, giá, thời gian chế biến, nhóm món và định lượng nguyên liệu cho 1 phần; đặt bàn kèm món hoặc hỏi AI về món này.</i>
</sub></p>
</details>

<details>
<summary>🎉 <b>Combo</b> — Combo cho mọi dịp</summary>
<br/>
<p align="center">
  <img src="docs/screenshots/combos.jpg" alt="Combo" width="90%" />
</p>
<p align="center"><sub>
  <i>12 combo phân hạng Tầm trung / Cao cấp / VIP; bấm đặt tiệc để mở form đặt bàn đã điền sẵn số khách và ghi chú.</i>
</sub></p>
</details>

<details>
<summary>📅 <b>Đặt bàn / tiệc</b> — Form 3 bước</summary>
<br/>
<p align="center">
  <img src="docs/screenshots/booking.jpg" alt="Đặt bàn" width="90%" />
</p>
<p align="center"><sub>
  <i>Chọn hình thức (bàn thường / tiệc-đoàn), ngày giờ và số khách, xem bàn trống; khung tóm tắt bên phải tính tiền cọc dự kiến.</i>
</sub></p>
</details>

<details>
<summary>🤖 <b>AI tư vấn</b> — Hỏi R&A nên ăn gì</summary>
<br/>
<p align="center">
  <img src="docs/screenshots/ai.jpg" alt="AI tư vấn" width="90%" />
</p>
<p align="center"><sub>
  <i>Chat bằng tiếng Việt với các gợi ý nhanh (đặt tiệc, Phòng VIP, thực đơn không hải sản, giờ mở cửa & đặt cọc). AI trả lời kèm thẻ món và giá; danh sách hội thoại gần đây ở cột trái.</i>
</sub></p>
</details>

<details>
<summary>🔐 <b>Đăng nhập</b> — Tài khoản khách hàng</summary>
<br/>
<p align="center">
  <img src="docs/screenshots/login.jpg" alt="Đăng nhập" width="90%" />
</p>
<p align="center"><sub>
  <i>Khung hai cột: ảnh không gian nhà hàng bên trái, form đăng nhập (email/mật khẩu hoặc Google) bên phải.</i>
</sub></p>
</details>

<details>
<summary>📊 <b>Bảng điều khiển</b> — Tổng quan hôm nay</summary>
<br/>
<p align="center">
  <img src="docs/screenshots/admin-dashboard.jpg" alt="Dashboard" width="90%" />
</p>
<p align="center"><sub>
  <i>KPI doanh thu ngày/tháng, đơn, đặt bàn chờ xác nhận, nguyên liệu sắp hết, tin nhắn AI; biểu đồ doanh thu 6 tháng và trạng thái đặt bàn.</i>
</sub></p>
</details>

<details>
<summary>📦 <b>Tồn kho</b> — Nguyên liệu & cảnh báo</summary>
<br/>
<p align="center">
  <img src="docs/screenshots/admin-inventory.jpg" alt="Tồn kho" width="90%" />
</p>
<p align="center"><sub>
  <i>Danh sách nguyên liệu với tồn kho, mức tối thiểu, hạn sử dụng, nhà cung cấp; nhãn "Cần nhập thêm" và lịch sử nhập/xuất.</i>
</sub></p>
</details>

<details>
<summary>📈 <b>Báo cáo</b> — Thống kê & xuất CSV</summary>
<br/>
<p align="center">
  <img src="docs/screenshots/admin-reports.jpg" alt="Báo cáo" width="90%" />
</p>
<p align="center"><sub>
  <i>Doanh thu theo tháng, món bán chạy, trạng thái đặt bàn; xuất CSV đặt bàn, đơn hàng và tồn kho.</i>
</sub></p>
</details>

<details>
<summary>🍽️ <b>Quản lý thực đơn</b> — Món ăn</summary>
<br/>
<p align="center">
  <img src="docs/screenshots/admin-menu.jpg" alt="Quản lý thực đơn" width="90%" />
</p>
<p align="center"><sub>
  <i>Lọc theo tên và nhóm món, bảng món có ảnh, giá, trạng thái đang bán/ẩn; thêm, sửa và ẩn món.</i>
</sub></p>
</details>

<details>
<summary>🛡️ <b>Duyệt đặt bàn AI</b> — Kho tri thức & hàng đợi duyệt</summary>
<br/>
<p align="center">
  <img src="docs/screenshots/admin-ai-approvals.jpg" alt="Duyệt đặt bàn AI" width="90%" />
</p>
<p align="center"><sub>
  <i>Chỉ số chờ duyệt / chờ VietQR / đã xác nhận, đồng bộ kho tri thức RAG, hàng đợi yêu cầu vượt ngưỡng tự động và lịch sử webhook SePay.</i>
</sub></p>
</details>

---

## 🏁 Quick Start

### 📋 Prerequisites

| Requirement | Version | Note |
|:---|:---:|:---|
| **PHP** | ≥ 8.2 | Extensions `pdo_pgsql`, `mbstring`, `curl`, `openssl`, `fileinfo` |
| **Composer** | ≥ 2.x | Cài dependencies PHP |
| **PostgreSQL** | 16 / 17 | Database `restaurant_management_ai` |
| **Python** | ≥ 3.11 | Cho dịch vụ AI và `database/seed.py` (`psycopg[binary]`, `bcrypt`) |
| **Gemini API key** | — | Tuỳ chọn; không có thì AI chạy rule-based |
| **SePay** | — | Tuỳ chọn; API key webhook ngân hàng (`SEPAY_WEBHOOK_SECRET`) |

### ⚙️ Installation

**1️⃣ Clone the repository**

```bash
git clone https://github.com/Sherwin1605/restaurant-management-ai.git
cd restaurant-management-ai
composer install
```

**2️⃣ Database Setup**

```bash
# PostgreSQL đang chạy và đã tạo database
psql -h 127.0.0.1 -p 5432 -U demo -d restaurant_management_ai -f database/schema.sql

# Nạp dữ liệu demo (deterministic, seed 42)
pip install "psycopg[binary]" bcrypt
python database/seed.py
```

**3️⃣ Cấu hình `.env`**

```bash
cp .env.example .env
```

Chỉnh sửa `.env`:
```env
# App
APP_URL=http://localhost:8000
APP_ENV=local

# PostgreSQL (hoặc DATABASE_URL=postgresql://user:pass@host:5432/db?sslmode=require)
DB_HOST=127.0.0.1
DB_PORT=5432
DB_NAME=restaurant_management_ai
DB_USER=demo
DB_PASS=...

# AI service (FastAPI)
AI_BASE_URL=http://127.0.0.1:8001
AI_INTERNAL_TOKEN=change-me-internal-token

# Google Gemini (tuỳ chọn)
GEMINI_API_KEY=your-gemini-api-key
GEMINI_MODEL=gemini-3.5-flash-lite
GEMINI_FALLBACK_MODEL=gemini-3.5-flash

# SePay webhook ngân hàng (tuỳ chọn, để tự xác nhận tiền cọc)
SEPAY_WEBHOOK_SECRET=
GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=
```

**4️⃣ Chạy web app**

```bash
php -S 127.0.0.1:8000 -t public public/router.php
```

**5️⃣ Chạy dịch vụ AI** (terminal khác, trong thư mục `backend`)

```bash
cd backend
python -m venv .venv
source .venv/bin/activate        # Windows: .venv\Scripts\activate
pip install -r requirements.txt
uvicorn api.main:app --reload --port 8001
```

**6️⃣ Access the application**

| Service | URL | Note |
|:--------|:----|:-----|
| 🌐 Website | [`http://localhost:8000`](http://localhost:8000) | Trang khách |
| 🛠️ Quản trị | [`http://localhost:8000/admin`](http://localhost:8000/admin) | Cần tài khoản staff/admin |
| 🔌 REST API | [`http://localhost:8000/api/health`](http://localhost:8000/api/health) | JSON |
| 🤖 AI service | [`http://localhost:8001/api/health`](http://localhost:8001/api/health) | FastAPI |

**🔑 Tài khoản demo**

| Vai trò | Email | Mật khẩu |
|:--------|:------|:---------|
| Quản trị viên | `admin@demo.local` | `Admin123!` |
| Quản lý | `manager@demo.local` | `Manager123!` |
| Bếp / Lễ tân / Thu ngân | `kitchen@` · `receptionist@` · `cashier@demo.local` | `Staff123!` |
| Khách hàng | `customer@demo.local` | `Customer123!` |

> Dữ liệu demo được sinh tự động, không dùng dữ liệu nhà hàng thật.

---

## 📁 Project Structure

```
restaurant-management-ai/
│
├── 🧩 app/                               # PHP MVC
│   ├── Core/                             # Router, Request, Response, Database, Auth, Csrf, Env
│   ├── Controllers/                      # Home, Menu, Combo, Booking, Ai, Auth, Account, Api
│   │   └── Admin/                        # Dashboard, Menu, Category, Combo, Booking, Order,
│   │                                     # Staff, Inventory, Report, Setting
│   ├── Models/                           # MenuItem, Combo, Reservation, Order, Invoice,
│   │                                     # Payment, Ingredient, User
│   ├── Services/                         # AiService, SepayService, PaymentService,
│   │                                     # ReportService, AuditService, Uploader
│   ├── Views/                            # layouts/, home, menu, combos, booking, ai, admin/...
│   └── bootstrap.php
│
├── 🌐 public/                            # Web root
│   ├── index.php                         # Front controller + routes web
│   ├── router.php                        # Router cho php -S
│   └── assets/                           # css/ (tokens, components, site, admin), js/, images/
│
├── 🔌 api/
│   └── index.php                         # REST API /api/* (dùng chung app/bootstrap.php)
│
├── 🤖 backend/                           # FastAPI AI service
│   ├── api/main.py                       # /api/health, /api/ai/recommend, /api/ai/probe
│   ├── ai_service.py                     # Gemini client, parse ngữ cảnh, fallback
│   ├── rag.py                            # Embeddings + keyword retrieval
│   ├── knowledge.json                    # Knowledge base món ăn
│   └── vercel.json                       # Region sin1, maxDuration
│
├── 🗄️ database/
│   ├── schema.sql                        # 31 bảng PostgreSQL
│   ├── seed.py                           # Nạp dữ liệu demo (seed 42, chạy lại ra cùng kết quả)
│   └── seed_data.py                      # Giá, mô tả, ảnh, nguyên liệu & công thức 100 món
│
├── 🧪 tools/                             # run_core_tests.php, run_extra_tests.php,
│                                         # screenshots.js, axe.js
├── 📚 docs/                              # screenshots/ (ảnh cho README)
├── 🐳 Dockerfile.vercel · Caddyfile      # Container FrankenPHP cho Vercel
├── ☁️ vercel.json                        # Vercel Services: app + backend
├── 📘 DEPLOY.md                          # Hướng dẫn triển khai chi tiết
└── 📖 README.md                          # ← You are here!
```

---

## 🔌 API Documentation

### Endpoints Overview

<details>
<summary>🔐 <b>Auth</b></summary>

```http
GET    /api/auth/csrf                      # Lấy CSRF token
POST   /api/auth/register                  # Đăng ký
POST   /api/auth/login                     # Đăng nhập
POST   /api/auth/logout                    # Đăng xuất
GET    /api/auth/me                        # Người dùng hiện tại
```
</details>

<details>
<summary>🍲 <b>Menu & Combos</b></summary>

```http
GET    /api/menu                           # Danh sách món
GET    /api/menu/{id}                      # Chi tiết món
GET    /api/combos                         # Danh sách combo
GET    /api/combos/{id}                    # Chi tiết combo
```
</details>

<details>
<summary>📅 <b>Bookings & Orders</b></summary>

```http
GET    /api/bookings                       # Đặt bàn của tôi
POST   /api/bookings                       # Tạo đặt bàn/tiệc
GET    /api/bookings/{id}                  # Chi tiết
POST   /api/bookings/{id}/cancel           # Hủy
GET    /api/orders                         # Đơn của tôi
GET    /api/orders/{id}                    # Chi tiết đơn
```

**Booking Request:**
```json
{
  "reservation_type": "party",
  "reservation_date": "2026-12-24",
  "start_time": "18:00",
  "party_size": 8,
  "special_requests": "Combo 03, có trẻ nhỏ"
}
```
</details>

<details>
<summary>🤖 <b>AI</b></summary>

```http
POST   /api/ai/recommend                   # Hỏi AI (cần đăng nhập)
GET    /api/ai/history                     # Lịch sử hội thoại
GET    /api/ai/status                      # Trạng thái cấu hình (?probe=1 gọi Gemini thật)
```

**Request:**
```json
{
  "message": "6 người, khoảng 1 triệu, có trẻ nhỏ, không ăn cay",
  "conversation_id": 12
}
```

Response có `answer`, danh sách món gợi ý và `fallback_reason` khi không dùng được Gemini.
</details>

<details>
<summary>💳 <b>Payments</b></summary>

```http
POST   /api/payments/checkout              # Tạo thanh toán cho hoá đơn của khách
GET    /api/payments/{id}/status           # Trạng thái thanh toán
POST   /api/payments/sepay/ipn             # Webhook SePay (Apikey / X-Secret-Key / HMAC)
```
</details>

<details>
<summary>🛠️ <b>Admin</b> (cần quyền + CSRF)</summary>

```http
GET    /api/admin/summary                  # KPI tổng quan          (report.view)
GET    /api/admin/bookings                 # Danh sách đặt bàn      (booking.manage)
POST   /api/admin/bookings/{id}/status     # Đổi trạng thái
GET    /api/admin/orders                   # Danh sách đơn          (order.manage)
POST   /api/admin/orders/{id}/status       # Đổi trạng thái
GET    /api/admin/inventory                # Tồn kho                (inventory.manage)
POST   /api/admin/inventory/movements      # Nhập / xuất / điều chỉnh
GET    /api/admin/reports                  # Số liệu báo cáo        (report.view)
```
</details>

---

## 💳 Payment Flow

### VietQR + SePay webhook

```
┌─────────────┐   tạo hoá đơn   ┌───────────────┐   ảnh QR    ┌─────────────────┐
│ Đặt tiệc    │────────────────►│ SepayService  │────────────►│ /bookings/{id}/ │
│ (≥ 6 khách  │                 │ transferQr()  │             │ pay (khách quét)│
│  hoặc tiệc) │                 │ nội dung = mã │             │                 │
└─────────────┘                 │ hoá đơn       │             └────────┬────────┘
                                └───────────────┘                      │ chuyển khoản
                                                                       ▼
┌─────────────┐  cập nhật cọc   ┌───────────────┐   IPN       ┌─────────────────┐
│ reservation │◄────────────────│ PaymentService│◄────────────│ SePay webhook   │
│ invoice     │                 │ idempotent    │             │ biến động số dư │
│ payment     │                 │ sepay_webhook_│             │                 │
└─────────────┘                 │ logs          │             └─────────────────┘
                                └───────────────┘
```

- **Tiền cọc:** 40.000 ₫ × số khách, tối thiểu 200.000 ₫, tối đa 500.000 ₫ (tiệc hoặc từ 6 khách).
- **Xác thực webhook:** `X-Secret-Key` = `SEPAY_WEBHOOK_SECRET`, hoặc chữ ký HMAC `sha256=` kèm `X-SePay-Timestamp`; sai trả `401` kèm lý do.
- **Chống trùng:** mỗi giao dịch được ghi vào `sepay_webhook_logs`, gửi lại không cộng tiền hai lần.
- **Chưa cấu hình SePay:** `POST /api/payments/checkout` trả `422` để báo rõ thiếu thông tin.

---

## ☁️ Deployment

Production chạy trên **Vercel Services** (một project, hai service) — xem chi tiết trong [`DEPLOY.md`](DEPLOY.md).

| Service | Runtime | Ghi chú |
|:--------|:--------|:--------|
| `app` | Container `Dockerfile.vercel` (FrankenPHP, PHP 8.4) | Nhận toàn bộ request, binding `AI_BASE_URL` tới `backend` |
| `backend` | FastAPI, region `sin1` | Private, chỉ `app` gọi được bằng `AI_INTERNAL_TOKEN` |

**Biến môi trường cần đặt trên Vercel:** `DATABASE_URL`, `AI_INTERNAL_TOKEN` (giống nhau ở cả hai service), `GEMINI_API_KEY`, `GEMINI_MODEL`, `GEMINI_FALLBACK_MODEL`, `SEPAY_WEBHOOK_SECRET`. Redeploy sau khi đổi biến.

> ⚠️ Gemini chặn một số vùng của Vercel ("User location is not supported"), vì vậy backend AI được cố định ở `sin1` trong `backend/vercel.json`.

---

## 🧪 Testing

```bash
php tools/run_core_tests.php      # 24 ca kiểm thử gốc theo báo cáo
php tools/run_extra_tests.php     # Bộ TCX bổ sung (giao diện, ảnh, đặt cọc, ...)
node tools/screenshots.js out/ / /menu /combos   # Chụp 1440×900 & 390×844, báo tràn ngang
```

Kiểm tra accessibility bằng `tools/axe.js` (axe-core qua Playwright).

Kết quả kiểm thử tải, bảo mật và accessibility: xem [`tests/README.md`](tests/README.md).

---

## 🔮 Roadmap

- [x] 🍲 Thực đơn 100 món + 12 combo có ảnh thật
- [x] 📅 Đặt bàn / đặt tiệc với kiểm tra bàn trống
- [x] 💳 Đặt cọc VietQR + webhook SePay tự đối soát
- [x] 🧠 AI tư vấn thực đơn (Gemini + RAG + fallback)
- [x] 📦 Tồn kho theo định lượng, tự xuất kho khi thanh toán
- [x] 📊 Dashboard Chart.js + xuất CSV
- [x] 🔐 RBAC 6 vai trò, CSRF, CSP, audit log
- [x] ☁️ Triển khai Vercel Services + PostgreSQL Aiven
- [ ] 🛒 Gọi món trực tuyến / giao hàng
- [ ] 📱 Progressive Web App (PWA)
- [ ] 🔔 Thông báo email / Zalo khi đặt bàn được xác nhận
- [ ] 🌍 Đa ngôn ngữ (i18n)

---

## 🤝 Contributing

Contributions, issues, và feature requests đều được chào đón!

```bash
# Fork → Clone → Branch → Commit → Push → PR
git checkout -b feature/amazing-feature
git commit -m "feat: add amazing feature"
git push origin feature/amazing-feature
```

Không commit `.env`, API key hay thông tin SePay.

---

## 📄 License

Distributed under the **MIT License**. See [LICENSE](LICENSE) for more information.

---

<p align="center">

### 📬 Contact

</p>

<p align="center">
  <a href="https://github.com/Sherwin1605"><img src="https://img.shields.io/badge/GitHub-100000?style=for-the-badge&logo=github&logoColor=white" alt="GitHub" /></a>
  <a href="https://rma-gray.vercel.app/"><img src="https://img.shields.io/badge/Live_Demo-000000?style=for-the-badge&logo=vercel&logoColor=white" alt="Live Demo" /></a>
</p>

---

<p align="center">
  <sub><b>R&A — Restaurant Management & AI</b> — Graduation Thesis Project</sub>
</p>

<p align="center">
  <img src="https://capsule-render.vercel.app/api?type=waving&color=gradient&customColorList=6,11,20&height=100&section=footer" width="100%" />
</p>
