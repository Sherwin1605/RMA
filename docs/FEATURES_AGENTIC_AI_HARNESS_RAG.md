# Tài liệu Tổng hợp Tính năng Phát triển — R&A Agentic AI Harness & Contextual Hybrid RAG

> Tài liệu mô tả toàn bộ kiến trúc, tính năng mới, cải tiến UX, các lỗi nền tảng (P0) đã khắc phục, thay đổi cơ sở dữ liệu, danh sách API và kết quả kiểm thử kể từ thời điểm clone repository gốc (`Sherwin1605/RMA`).

---

## 1. Tổng quan nâng cấp (Before vs. After)

| Hạng mục | Phiên bản gốc của repo | Sau khi phát triển & nâng cấp |
|---|---|---|
| **Vai trò của AI** | Chatbot hỏi đáp thực đơn đơn thuần (1 chiều, chỉ đọc menu) | **Agentic AI Harness** có khả năng tra cứu, tính báo giá, giữ bàn, xuất VietQR, nhận sự kiện thanh toán SePay để ghi CSDL và chuyển duyệt quản lý (HITL) |
| **Kho tri thức (KB) & RAG** | Chỉ dùng danh sách món đơn giản, chưa có tài liệu vận hành & lưu vector lâu dài trong DB | **Contextual Retrieval Hybrid RAG** lưu bền vững trên PostgreSQL (`117` tài liệu · `125` chunks: `100` món kèm công thức/tồn kho/dị ứng + `12` combo + `5` tài liệu chính sách/giờ mở cửa/VietQR/FAQ dị ứng) |
| **Cơ chế truy xuất** | Tìm kiếm vector đơn thuần / fallback từ khóa | **Hybrid Search**: `Gemini Embedding 2` (768 chiều, `pgvector` HNSW cosine + fallback JSONB) kết hợp **Vietnamese Okapi BM25** (chuẩn hóa dấu, bigram, nhân đôi trọng số tiêu đề) + **Weighted RRF** + **Sibling Expansion**, áp dụng cho cả tra cứu chính sách lẫn gợi ý món/combo |
| **Kiến trúc mô hình AI** | Chỉ dùng Gemini cho mọi tác vụ | **Dual-Model Architecture**: **DeepSeek (`deepseek-chat`)** đảm nhiệm Chat & Native Function Calling (tự động fallback sang **Gemini** nếu gián đoạn), **Gemini (`gemini-embedding-2` / `gemini-embedding-001`)** đảm nhiệm Embedding & Contextual Retrieval |
| **An toàn & Kiểm soát hành động** | Chưa có phân quyền công cụ hay cơ chế duyệt | **7 Scoped Tools** quyền hữu hạn, **Single Source of Truth** đồng nhất giá cọc, quy trình đặt bàn **3 chặng** (gom đủ thông tin → xác minh Họ tên & SĐT thật → xác nhận tóm tắt), **6 quy tắc Guardrail HITL** bắt buộc quản trị duyệt |
| **Thanh toán cọc & Ghi CSDL** | Khách phải tự sang trang đặt bàn thủ công | AI tự tính cọc tách dòng, sinh **VietQR thật** kèm mã `AIDEP...` → **SePay Webhook** bắn về `/api/payments/sepay/ipn` → cấp quyền `WRITE` nguyên tử (`SELECT ... FOR UPDATE`) ghi chính thức vào `reservations` + `invoices` + `payments` |
| **Trí nhớ hội thoại** | Cắt ngắn còn 8 tin nhắn (4 lượt), dễ quên ngày/giờ | Đọc toàn bộ lịch sử phiên trực tiếp từ PostgreSQL `ai_messages` để kiểm tra ràng buộc (không bao giờ quên lượt đầu), gửi tối đa 24 tin gần nhất + neo tóm tắt cho LLM |
| **Trải nghiệm người dùng (UI/UX)** | Chỉ có 1 trang `/ai`, thiếu điểm chạm chat nhanh | **Chat-First UI chuẩn Production**: nút FAB nổi góc phải + Slide-over Drawer trên toàn web, thanh hỏi nhanh trên Hero, nút pill `Chat AI` trên header, sạch 100% thuật ngữ kỹ thuật ở giao diện khách, kiểm soát thông minh việc hiển thị ảnh món |
| **Quản trị AI & Đối soát** | Chưa có giao diện quản trị AI | Trung tâm **Duyệt đặt bàn AI** (`/admin/ai-approvals`) gồm hàng đợi HITL, nút đồng bộ Contextual KB, bảng lịch sử nhận giao dịch SePay Webhook và nhật ký thực thi công cụ (`ai_tool_logs`) |
| **Độ tin cậy hệ thống gốc** | Tồn tại một số lỗi P0 (IDOR, cọc ngẫu nhiên, lỗi trừ kho, upload ảnh, cache CSP) | Đã vá triệt để toàn bộ lỗi P0 và giữ 100% tương thích kiến trúc PHP + FastAPI + PostgreSQL + Vercel Services của chủ repo |

---

## 2. Kiến trúc tổng thể hệ thống

### 2.1. Sơ đồ kiến trúc thành phần

```mermaid
flowchart LR
    User["Khách hàng / Quản trị viên (Web UI)"] --> PHP["PHP 8.4 MVC App (public/ & api/)"]
    SePay["SePay Bank Webhook (IPN thật)"] -->|"POST /api/payments/sepay/ipn (Apikey / HMAC)"| PHP

    PHP -->|"X-Internal-Token"| FastAPI["FastAPI AI Harness (backend/)"]
    PHP --> PG[("PostgreSQL 16/17 + pgvector HNSW")]
    FastAPI --> PG

    FastAPI -->|"Chat & Native Tool Calling (Primary)"| DeepSeek["DeepSeek API (deepseek-chat)"]
    FastAPI -->|"Chat Fallback"| GeminiChat["Gemini API (gemini-3.5-flash-lite)"]
    FastAPI -->|"Contextual Retrieval & 768-d Embeddings"| GeminiEmb["Gemini Embedding 2 (gemini-embedding-2)"]

    FastAPI -->|"VietQR URL"| VietQR["vietqr.app (BIDV / 96247RMA)"]
```

### 2.2. Luồng đặt bàn, VietQR, SePay Webhook & Human-in-the-Loop

```mermaid
sequenceDiagram
    actor Guest as Khách hàng
    participant UI as Chat UI (/ai & Drawer)
    participant PHP as PHP MVC + SepayService
    participant Harness as FastAPI AI Harness + Guardrails
    participant DB as PostgreSQL (pgvector)
    participant SePay as SePay Webhook
    actor Admin as Quản trị viên (/admin/ai-approvals)

    Guest->>UI: Hỏi món/combo & yêu cầu đặt bàn
    UI->>PHP: POST /api/ai/chat
    PHP->>Harness: Forward message + user_context (full_name, phone)
    Harness->>DB: Load full history (ai_messages) + Hybrid RAG (pgvector + BM25)
    Harness->>Harness: _resolve_booking_plan() (bàn trống, khu vực, báo giá cọc)
    Harness-->>UI: Trả lời ngắn gọn + Thẻ Tóm tắt dự kiến (Người đặt, SĐT, Bàn, Cọc)

    Guest->>UI: Xác minh SĐT hợp lệ & bấm "Xác nhận & Tạo mã VietQR"
    UI->>PHP: POST /api/ai/chat
    PHP->>Harness: Chạy validate_booking_prerequisites() -> OK
    Harness->>DB: INSERT ai_action_requests (status=awaiting_payment, AIDEP...)
    Harness-->>UI: Thẻ Thông tin giữ bàn + Mã VietQR thật (hiệu lực GMT+7)

    Guest->>SePay: Quét VietQR chuyển khoản thật đúng nội dung AIDEP...
    SePay->>PHP: POST /api/payments/sepay/ipn (Authorization: Apikey)
    PHP->>DB: Ghi sepay_webhook_logs (chống trùng event_id)
    PHP->>Harness: POST /api/ai/events/sepay-paid

    alt Đơn chuẩn (không dính cờ HITL)
        Harness->>DB: Khóa bàn FOR UPDATE -> INSERT reservations + invoices + payments
        Harness-->>UI: Auto-poll cập nhật "Đã xác nhận đặt bàn (Mã RB...)"
    else Đơn rủi ro cao (VIP / ≥12 khách / Combo VIP / VAT / ≥600k)
        Harness->>DB: UPDATE status = awaiting_admin_approval (giữ chờ duyệt)
        Harness-->>UI: Auto-poll cập nhật "Chờ nhà hàng xác nhận"
        Admin->>PHP: POST /admin/ai-approvals/{id}/approve
        PHP->>Harness: POST /api/ai/actions/{id}/admin-decision
        Harness->>DB: Khóa bàn FOR UPDATE -> INSERT reservations + invoices + payments
        Harness-->>UI: Auto-poll cập nhật "Đã xác nhận đặt bàn (Mã RB...)"
    end
```

---

## 3. Chi tiết các nhóm tính năng đã phát triển

### 3.1. Kho Tri thức thực tế & Contextual Retrieval Hybrid RAG

Các tệp chính:
- [backend/kb_catalog.py](../backend/kb_catalog.py)
- [backend/contextualizer.py](../backend/contextualizer.py)
- [backend/hybrid_rag.py](../backend/hybrid_rag.py)
- [backend/sync_kb.py](../backend/sync_kb.py)

**Năng lực triển khai:**
1. **Catalog đồng bộ trực tiếp từ dữ liệu thật (`kb_catalog.py`):**
   - Đọc sống toàn bộ `100 menu_items` đang bán kèm công thức nguyên liệu (`menu_item_ingredients`), tồn kho thực tế (`ingredients.stock_qty`) và phân tích tự động nhãn dị ứng/khẩu vị (`hải sản/giáp xác`, `cay`, `đậu phộng/mè`, `thịt bò`, `thịt heo`, `chay`, `đồ uống`).
   - Đọc sống `12 combos` kèm danh sách món thành phần (`combo_items`), phân khúc (`medium`, `premium`, `vip`), số khách khuyến nghị.
   - Đọc sống `zones` (`Trong nhà`, `Ban công`, `Private room / Phòng VIP`) và `tables` (14 bàn) để sinh 5 tài liệu vận hành chuẩn hóa theo Markdown sections:
     - `policy:booking-deposit` — Chính sách đặt bàn, biểu phí đặt cọc tách mức, giữ bàn 15 phút & quy định hủy/hoàn cọc.
     - `policy:opening-hours` — Giờ mở cửa `10:00 – 22:00` (last order `21:15`), khung giờ cao điểm, sức chứa từng khu vực thật.
     - `policy:payment-sepay` — Hướng dẫn thanh toán VietQR, đối soát tự động SePay và xử lý sự cố chuyển khoản.
     - `policy:allergy-faq` — FAQ dị ứng hải sản, đậu phộng/mè, nước mắm, ăn chay, trẻ nhỏ và lưu ý nhiễm chéo.
     - `policy:ai-guardrails-hitl` — Quyền hữu hạn của AI và danh mục trường hợp bắt buộc quản trị duyệt.
2. **Contextual Retrieval (`contextualizer.py`):**
   - Trước khi embed, mỗi chunk được bổ sung phần đầu ngữ cảnh 2 dòng (tóm tắt vai trò đoạn văn trong toàn tài liệu + từ khóa đồng nghĩa Việt/Anh) có **validator tự kiểm duyệt** (kiểm tra cấu trúc 2 dòng, cấm lời mở đầu thừa, cấm tự bịa con số không có trong đoạn gốc), kết hợp **SHA-256 delta cache** trong PostgreSQL để không tốn lại quota LLM/embedding khi dữ liệu không đổi.
3. **Hybrid Retrieval (`hybrid_rag.py`):**
   - **Vector Search:** Embed truy vấn bằng `gemini-embedding-2` (768 chiều, chuẩn hóa L2, fallback `gemini-embedding-001` khi quá tải) → truy vấn độ tương đồng cosine qua **`pgvector` HNSW** (`<=>`) hoặc tự fallback sang cosine trên cột `embedding_json` nếu máy chủ PostgreSQL chưa cài `pgvector`.
   - **Lexical Search (BM25 tiếng Việt):** Bộ tokenizer riêng cho tiếng Việt có khử dấu, loại stopword, sinh bigram ghép từ và nhân `2x` trọng số tiêu đề mục.
   - **Weighted RRF & Sibling Expansion:** Hợp nhất xếp hạng bằng Reciprocal Rank Fusion (`1.2 / (40 + rank_bm25) + 1.0 / (40 + rank_vec) + sim_bonus`) và tự động mở rộng các đoạn liền kề (`chunk_index ± 1`) để LLM không bị mất ngữ cảnh.
   - **Áp dụng cho cả gợi ý thực đơn/combo:** `tool_query_menu_and_combos` chạy trực tiếp `hybrid_rag.hybrid_search(..., doc_types=['menu_item', 'combo'])` để xếp hạng theo ngữ nghĩa rồi lọc chặt theo dữ liệu sống từ PostgreSQL (đang bán, còn tồn kho, dị ứng, giá trần, số khách).

---

### 3.2. Agentic AI Harness & Hệ thống 7 Công cụ quyền hữu hạn (Scoped Tools)

Các tệp chính:
- [backend/harness.py](../backend/harness.py)
- [backend/harness_tools.py](../backend/harness_tools.py)
- [backend/guardrails.py](../backend/guardrails.py)

**Ma trận phân quyền 7 công cụ:**

| Công cụ | Scope | Yêu cầu đăng nhập | Chức năng & giới hạn |
|---|---|---|---|
| `search_knowledge_base` | `read_kb` | Không (Guest OK) | Truy xuất Contextual Hybrid RAG (chính sách, giờ mở cửa, VietQR, FAQ dị ứng) |
| `query_menu_and_combos` | `read_db` | Không (Guest OK) | Hybrid RAG món/combo kết hợp lọc sống tồn kho, giá, dị ứng, số khách |
| `check_table_availability` | `read_db` | Không (Guest OK) | Kiểm tra bàn trống thật theo ngày/giờ/khu vực/mã bàn (`T03`, `T12, T09`) |
| `calculate_deposit_quote` | `read_calc` | Không (Guest OK) | Tính cọc tách dòng & dựng thẻ tóm tắt đặt bàn dự kiến từ `_resolve_booking_plan` |
| `read_my_bookings_and_logs` | `read_db` | **Có** | Đọc đơn đặt bàn & yêu cầu AI thuộc đúng `user_id` đang đăng nhập (chống IDOR) |
| `propose_booking_and_payment` | `propose_write` | **Có** | Tạo bản ghi đề xuất trong `ai_action_requests` + sinh mã VietQR (`AIDEP...`), **không ghi thẳng `reservations`** |
| `request_cancel_booking` | `propose_write` | **Có** | Tạo yêu cầu hủy đơn thuộc `user_id`; nếu đã đóng cọc tự chuyển Admin duyệt hoàn cọc |

**3 cổng cấp quyền ghi dữ liệu nguyên tử (Gated Atomic DB Write):**
AI không bao giờ có quyền ghi trực tiếp vào bảng `reservations` trong lượt chat. Mọi thao tác ghi đều chạy khóa hàng `SELECT ... FOR UPDATE` trên bảng `tables` chống double-booking qua đúng 3 cổng:
1. **`confirm_action()` (`write_db_auto`):** Áp dụng cho bàn thường miễn cọc (`0 ₫`) không dính cờ HITL sau khi khách bấm nút xác nhận trực tiếp.
2. **`handle_sepay_paid_event()` (`write_db_webhook`):** Kích hoạt khi SePay Webhook báo chuyển khoản đủ tiền khớp mã `AIDEP...` và đơn không dính cờ HITL.
3. **`admin_decide_action()` (`write_db_hitl`):** Kích hoạt khi Quản trị viên phê duyệt hoặc từ chối trên `/admin/ai-approvals`.

---

### 3.3. Quy trình đặt bàn kín kẽ: Single Source of Truth, Xác minh Liên hệ & Trí nhớ toàn phiên

Các cải tiến cốt lõi đảm bảo **không có kẽ hở nghiệp vụ**:
1. **Single Source of Truth (`_resolve_booking_plan`):**
   - Cả báo giá (`calculate_deposit_quote`), thẻ xem trước (`tool_preview_booking_summary`) và lệnh giữ bàn (`propose_booking_and_payment`) dùng chung một hàm giải khu vực/bàn/combo/cọc.
   - Ánh xạ chính xác các tên gọi tiếng Việt (`Phòng VIP`, `khu VIP`, `phòng riêng`) vào đúng khu vực `Private room` trong DB — loại bỏ hoàn toàn lỗi lệch cọc (`500.000 ₫` vs `438.000 ₫`) hay tự ý đẩy khách từ Phòng VIP về bàn thường.
   - Tôn trọng tuyệt đối mã bàn khách chỉ định (`table_no = T03`) và hỗ trợ tự động ghép bàn cùng khu vực khi đoàn lớn vượt sức chứa 1 bàn đơn (ví dụ `14` khách Phòng VIP → `T12 + T09`).
   - Tự động ưu tiên xếp khu vực thường (`Trong nhà`, `Ban công`) cho khách không yêu cầu VIP để tránh đẩy nhầm khách thường sang mức cọc Phòng VIP.
2. **Chống đoán giờ & Quy trình xác nhận 3 chặng (`validate_booking_prerequisites`):**
   - Chặn cứng bằng code Python khi khách thiếu ngày hoặc giờ đến cụ thể (không bao giờ tự bịa `18:00`).
   - **Xác minh Họ tên & SĐT liên hệ (`is_valid_vn_phone`, `extract_vn_phone`):** Tự động lấy SĐT hợp lệ từ hồ sơ tài khoản (`users`/`customers`); nếu hồ sơ trống hoặc chứa SĐT giả (`011111111111`, `0987654321`, `0999999999`...) hệ thống chặn tạo giữ chỗ cho tới khi khách cung cấp Họ tên + SĐT Việt Nam thật, sau đó hiển thị rõ `Người đặt · SĐT` trên mọi thẻ và lưu vào đơn đặt bàn.
   - Luôn hiển thị **Thẻ Tóm tắt đặt bàn dự kiến** kèm nút xác nhận để khách kiểm tra trước khi sinh mã VietQR.
3. **Trí nhớ hội thoại toàn phiên (`_load_full_conversation_history`):**
   - Đọc toàn bộ lịch sử phiên từ bảng `ai_messages` trong PostgreSQL cho lớp kiểm tra ràng buộc (không giới hạn 4 lượt như cũ) và đưa tối đa 24 tin nhắn gần nhất kèm bản neo các lượt đầu vào ngữ cảnh DeepSeek.
4. **Biểu phí đặt cọc tách dòng minh bạch (`calculate_deposit_quote`):**
   - `1–3` khách bàn thường (mọi khung giờ) & `4–5` khách ngoài giờ cao điểm: **Miễn cọc (`0 ₫`)**.
   - `4–5` khách khung giờ cao điểm tối cuối tuần (`T6–CN 18:00–20:30`): **`100.000 ₫`**.
   - Đặt tiệc / từ `6` khách trở lên: **`40.000 ₫ / khách`** (khung `200.000 – 500.000 ₫`), cộng **`100.000 ₫`** phụ thu giữ chỗ giờ cao điểm tối cuối tuần (tối đa `600.000 ₫`).
   - Khu vực **Phòng VIP (`Private room`)**: không phụ thu phí phòng, cọc tối thiểu **`500.000 ₫`** để khóa phòng riêng.
   - Đặt trước **Combo tiệc**: tối thiểu **`20%` giá trị combo** (lấy mức cao hơn giữa cọc khách/VIP và 20% combo, tối đa `1.000.000 ₫`).

---

### 3.4. Thanh toán VietQR thật & SePay Webhook (100% Production)

Các tệp chính:
- [app/Services/SepayService.php](../app/Services/SepayService.php)
- [app/Controllers/ApiController.php](../app/Controllers/ApiController.php)
- [app/Services/AiService.php](../app/Services/AiService.php)

**Năng lực triển khai:**
- Gỡ bỏ hoàn toàn mọi nút/API giả lập demo — hệ thống chỉ đối soát qua **SePay Webhook thật** tại `POST /api/payments/sepay/ipn`.
- Hỗ trợ đủ 3 phương thức xác thực của SePay (`Authorization: Apikey <secret>`, `X-SePay-Signature` HMAC-SHA256 + `X-SePay-Timestamp`, và `X-Secret-Key`).
- Tách chính xác mã đối soát 17 ký tự `AIDEP + yymmdd + 6 hex` ngay cả khi ngân hàng bỏ dấu cách hoặc nối liền mã giao dịch phía sau (ví dụ `MBVCB.998877.AIDEP261217XXXXXXFT26351`).
- Chống xử lý trùng lặp (idempotent) theo `event_id` trên bảng `sepay_webhook_logs`; kiểm tra đủ số tiền cọc trước khi kích hoạt AI ghi đơn; tự cập nhật trạng thái trực tiếp trên khung chat qua cơ chế polling `3.5s`.

---

### 3.5. Guardrails Bảo mật & Trung tâm Duyệt Human-in-the-Loop (HITL)

Các tệp chính:
- [app/Controllers/Admin/AiApprovalController.php](../app/Controllers/Admin/AiApprovalController.php)
- [app/Views/admin/ai/approvals.php](../app/Views/admin/ai/approvals.php)
- [app/Views/layouts/admin.php](../app/Views/layouts/admin.php)

**6 quy tắc tự động chuyển Quản trị viên duyệt:**
1. `large_party`: Đoàn đông từ **12 khách trở lên**.
2. `vip_zone`: Đặt bàn tại **Phòng VIP (`Private room`)**.
3. `multi_table_merge`: Cần **ghép từ 3 bàn trở lên**.
4. `high_deposit`: Tiền cọc từ **600.000 ₫ trở lên**.
5. `vip_combo`: Đặt trước **Combo hạng VIP** (`COMBO10`, `COMBO11`, `COMBO12`).
6. `special_terms_request` / `paid_booking_cancellation`: Có yêu cầu đặc biệt (xuất VAT công ty, trang trí, mang rượu ngoài, giảm giá, bao phòng...) hoặc hủy đơn đã thanh toán cọc.

**Chống Prompt Injection:** Tự động làm sạch thẻ XML giả mạo (`<system>`, `<instructions>`, `<tool_call>`...) và phát hiện các mẫu vượt quyền (`ignore previous instructions`, `set deposit = 0`, `SELECT * FROM`, `reveal system prompt`).

**Giao diện quản trị `/admin/ai-approvals` (Sidebar: *Duyệt đặt bàn AI* kèm badge số đơn chờ):**
- 4 thẻ KPI: *Chờ quản lý duyệt*, *Chờ thanh toán VietQR*, *Đã xác nhận đặt bàn*, *Chỉ mục Kho tri thức (`125/125`, `pgvector HNSW`)*.
- Nút **Đồng bộ Kho tri thức** kích hoạt sync Contextual KB + embeddings trực tiếp từ Admin.
- Hàng đợi duyệt hiển thị đầy đủ Người đặt + SĐT xác minh, thời gian, khu vực/bàn, combo, số tiền SePay đã nhận, lý do kích hoạt HITL và 2 nút **✓ Phê duyệt & Tạo đơn** / **✕ Từ chối**.
- Bảng **Lịch sử nhận giao dịch SePay Webhook** (`sepay_webhook_logs`) và **Nhật ký công cụ Trợ lý AI** (`ai_tool_logs`).

---

### 3.6. Giao diện Chat-First chuẩn Production

Các tệp chính:
- [app/Views/partials/ai-widget.php](../app/Views/partials/ai-widget.php)
- [app/Views/ai/index.php](../app/Views/ai/index.php)
- [app/Views/home/index.php](../app/Views/home/index.php)
- [app/Views/layouts/partials/header.php](../app/Views/layouts/partials/header.php)
- [public/assets/js/ai-harness.js](../public/assets/js/ai-harness.js)
- [public/assets/css/site.css](../public/assets/css/site.css)

**Điểm nổi bật UX:**
- **Đa điểm chạm dễ thấy:** Nút FAB nổi góc dưới-phải kèm hiệu ứng pulse + Slide-over Drawer trên mọi trang công khai (tự ẩn trên `/ai`, `/login`, `/register`), nút pill `Chat AI` trên thanh điều hướng và thanh hỏi nhanh ngay trên Hero trang chủ.
- **Sạch 100% thuật ngữ kỹ thuật ở phía khách hàng:** Ẩn hoàn toàn tên model AI, độ trễ, hộp trace công cụ và các thuật ngữ `RAG/pgvector/HITL/Harness/DB` khỏi khung chat khách (giữ tập trung trong `/admin/ai-approvals`).
- **Tối ưu mật độ thông tin & hiển thị thẻ thông minh:**
  - Trình phân tích Markdown an toàn (DOM-only, không dùng `innerHTML`, hỗ trợ tiêu đề, gạch đầu dòng, chữ đậm lồng mã).
  - Văn bản trên thẻ tóm tắt & thẻ VietQR súc tích 2–3 câu, không lặp lại nội dung thẻ và không có câu chữ mâu thuẫn giữa tự động xác nhận và chờ quản lý duyệt.
  - Thẻ ảnh món/combo **chỉ xuất hiện khi khách đang hỏi gợi ý/xem thực đơn**, khớp đúng món/combo được nhắc (tối đa 3 thẻ) và tự tắt trong mọi lượt đặt bàn, chọn giờ, xem báo giá hay hỏi chính sách.
  - Hiển thị ngày chuẩn `dd/mm/YYYY` và hạn giữ chỗ theo múi giờ Việt Nam **GMT+7**.

---

### 3.7. Các lỗi P0 sẵn có của repo đã được vá kèm

| Tệp | Lỗi gốc (P0) | Cách đã khắc phục |
|---|---|---|
| [ApiController.php](../app/Controllers/ApiController.php) | Lỗ hổng IDOR trên `GET /api/bookings/{id}` (tài khoản khác xem được đơn); tiền cọc đặt bàn qua API dùng giá trị ngẫu nhiên | Siết kiểm tra quyền sở hữu `customer_id`/admin; áp dụng công thức tính cọc xác định đồng bộ với nghiệp vụ |
| [PaymentService.php](../app/Services/PaymentService.php) | `markPaymentPaid()` thiếu tra cứu `order_id`; `decrementStockForOrder()` có lỗi SQL `HY093` (7 placeholder cho 8 tham số) và chưa chống trừ kho lặp | Sửa đủ 8 tham số SQL, bổ sung kiểm tra `stock_movements` idempotent chống trừ kho 2 lần và liên kết đủ `order_id` |
| [OrderController.php](../app/Controllers/Admin/OrderController.php) | Chuyển trạng thái đơn sang `completed` chưa tự động trừ tồn kho | Gọi `PaymentService::decrementStockForOrder()` ngay khi hoàn tất đơn |
| [MenuController.php](../app/Controllers/Admin/MenuController.php) | Lỗi đọc trường upload ảnh `$_FILES['image']` và thiếu `Database::lastId()` trong `audit()` | Sửa tên trường upload và chuẩn hóa ghi audit log |
| [SettingController.php](../app/Controllers/Admin/SettingController.php) | Cập nhật banner không upload ảnh mới làm ghi đè `image_path = NULL` | Giữ nguyên ảnh hiện tại khi không có tệp mới |
| [BookingController.php](../app/Controllers/BookingController.php) | `autoSelectTables()` chưa xử lý tốt việc ghép nhiều bàn cho đoàn đông | Nâng cấp thuật toán tự động ghép bàn liền kề đủ sức chứa |
| [PageCache.php](../app/Core/PageCache.php) | Cache key chỉ theo `$path` gây lẫn CSP `'self'` khi truy cập giữa `localhost` và `127.0.0.1` | Băm cache key theo `VERSION \| HTTP_HOST \| path` |

---

## 4. Cơ sở dữ liệu & Danh sách API mới

### 4.1. Thay đổi Schema PostgreSQL
File migration idempotent: [database/migrations/20261217_ai_harness_rag.sql](../database/migrations/20261217_ai_harness_rag.sql) (đã đồng bộ vào [database/schema.sql](../database/schema.sql)):
- **`ai_messages.metadata JSONB`**: Lưu bền vững structured cards & metadata của mỗi lượt trợ lý AI.
- **`kb_documents`**: Lưu 117 tài liệu nguồn (món, combo, chính sách, giờ mở cửa, thanh toán, FAQ) kèm `content_hash`.
- **`kb_chunks`**: Lưu 125 contextualized chunks kèm `context_summary`, `embedding_text`, `embedding_json` (JSONB) và `embedding_vec vector(768)` kèm index HNSW cosine (`idx_kb_chunks_vec_hnsw`) tự tạo an toàn khi host hỗ trợ `pgvector`.
- **`ai_action_requests`**: Máy trạng thái hành động AI (`awaiting_confirmation` → `awaiting_payment` → `awaiting_admin_approval` → `executed` / `rejected` / `expired` / `failed`), lưu `guardrail_reasons`, `payload`, `payment_reference` (`AIDEP...`), `qr_data`, `sepay_event_id` và liên kết `resulting_reservation_id`.
- **`ai_tool_logs`**: Nhật ký kiểm toán mọi lượt gọi công cụ (`tool_name`, `permission_scope`, `arguments`, `result_summary`, `status`, `latency_ms`).

### 4.2. Các Endpoint đã bổ sung / nâng cấp

| Tầng | Method & Path | Mô tả |
|---|---|---|
| **PHP Web** | `GET /admin/ai-approvals` | Trang quản trị Duyệt đặt bàn AI, Đồng bộ KB, Log SePay & Tool Logs |
| **PHP Web** | `POST /admin/ai-approvals/sync-kb` | Kích hoạt đồng bộ Contextual KB & embeddings |
| **PHP Web** | `POST /admin/ai-approvals/{id}/approve` | Quản trị viên phê duyệt yêu cầu HITL và ghi đặt bàn vào DB |
| **PHP Web** | `POST /admin/ai-approvals/{id}/reject` | Quản trị viên từ chối yêu cầu HITL kèm lý do |
| **PHP API** | `POST /api/ai/chat` | Điểm vào Agentic AI Harness (hỗ trợ cả Guest read-only và User đã đăng nhập) |
| **PHP API** | `GET /api/ai/actions/{id}/status` | Polling trạng thái giữ bàn / thanh toán VietQR / duyệt quản lý |
| **PHP API** | `POST /api/ai/actions/{id}/confirm` | Xác nhận 1 chạm ghi đặt bàn (chỉ áp dụng cho đơn miễn cọc không dính HITL) |
| **PHP API** | `GET /api/admin/ai/kb/status` | Trả thống kê trạng thái Kho tri thức & `pgvector` |
| **PHP API** | `POST /api/admin/ai/kb/sync` | Đồng bộ Contextual KB qua API quản trị |
| **PHP API** | `POST /api/payments/sepay/ipn` | Nhận SePay Webhook thật, tự định tuyến mã `AIDEP...` sang AI Harness |
| **FastAPI** | `POST /api/ai/chat` | Vòng lặp Agentic Tool Calling (`deepseek-chat` + Gemini fallback + Gemini RAG) |
| **FastAPI** | `GET /api/ai/kb/status`, `POST /api/ai/kb/sync` | Kiểm tra và đồng bộ Contextual Hybrid RAG trên PostgreSQL |
| **FastAPI** | `GET /api/ai/actions/{id}`, `POST /api/ai/actions/{id}/confirm`, `POST /api/ai/actions/{id}/admin-decision` | Quản trị máy trạng thái hành động và 3 cổng ghi DB |
| **FastAPI** | `POST /api/ai/events/sepay-paid` | Nhận sự kiện thanh toán đã xác thực từ `SepayService` để cấp quyền `WRITE` hoặc chuyển HITL |

---

## 5. Cấu hình môi trường & Quy tắc Git Hygiene

Các biến môi trường mới trong [.env.example](../.env.example):
- `DEEPSEEK_API_KEY`, `DEEPSEEK_MODEL=deepseek-chat` — Mô hình chính cho luồng Chat & Function Calling (bỏ trống sẽ tự dùng Gemini).
- `GEMINI_API_KEY`, `GEMINI_MODEL=gemini-3.5-flash-lite`, `GEMINI_FALLBACK_MODEL=gemini-3.5-flash`, `GEMINI_EMBEDDING_MODEL=gemini-embedding-2` — Dùng cho Contextual Retrieval, 768-dim Vector Embeddings và dự phòng Chat.
- `SEPAY_WEBHOOK_SECRET`, `VIETQR_BANK`, `VIETQR_ACCOUNT`, `VIETQR_HOLDER` — Cấu hình nhận chuyển khoản VietQR & xác thực webhook SePay thật.
- `AI_BASE_URL`, `AI_INTERNAL_TOKEN` — Giao tiếp nội bộ giữa PHP App và FastAPI Harness.

**Git Hygiene:** Toàn bộ môi trường Docker dựng để kiểm thử cục bộ (`.docker-local/`, `.env`, `.pytest_cache/`, `public/uploads/`) đều bị loại trừ qua `.git/info/exclude` / `.gitignore`. Khi đẩy code lên repository chính chỉ bao gồm đúng mã nguồn PHP + FastAPI + PostgreSQL theo cấu trúc triển khai Vercel Services ban đầu của dự án.

---

## 6. Kết quả kiểm thử & Xác minh

| Bộ kiểm thử | Lệnh chạy | Kết quả | Phạm vi xác minh |
|---|---|---|---|
| **Python Unit & Integration** | `pytest /app/backend/tests/ -v` | **25/25 PASS** | Contextualizer validator, Vietnamese BM25 + RRF, schema migration idempotent, biểu phí cọc, 6 rule HITL, đồng nhất báo giá = VietQR (`500k` VIP + `COMBO11`), khóa bàn `T03`, kiểm tra SĐT giả/thật, trí nhớ phiên dài, Hybrid RAG món/combo, lọc ảnh thừa, SePay write idempotent, toàn bộ 9 test RAG cũ |
| **Harness E2E Suite** | `php tools/run_harness_e2e.php` | **7/7 PASS** | `H-01` Contextual KB `pgvector`, `H-02` Guest Hybrid RAG, `H-03` Chặn thiếu giờ + xác nhận 2 bước + VietQR, `H-04` SePay IPN → AI Write DB chống trùng, `H-05` HITL 14 khách VIP + ghép bàn `T12 + T09` + VAT + Admin duyệt, `H-06` Vá lỗi P0, `H-07` UI khách sạch dev jargon & Admin sạch nút demo |
| **Core Regression Suite** | `php tools/run_core_tests.php` | **24/24 PASS** | Toàn bộ `TC-01`..`TC-24` (thực đơn, AI, đặt bàn, kho, nhân sự, phân quyền, báo cáo) |
| **Extra Regression Suite** | `php tools/run_extra_tests.php` | **28/28 PASS** | Toàn bộ `TCX-01`..`TCX-28` (giao diện, hình ảnh, thanh toán, combo, nhóm món, quản trị) |
| **Live Multi-Turn Stress Replays** | Chạy live với `deepseek-chat` + PostgreSQL | **2/2 PASS** | Tái hiện phiên 7 lượt (`COMBO11` + dời `18:00` + `Phòng VIP` + `8 chè bắp` → nhớ đủ ngữ cảnh, chốt đúng `500.000 ₫`, văn bản gọn không mâu thuẫn) và phiên 4 lượt (`QC Test` SĐT giả `011111111111` + `Bàn T03` → chặn cho tới khi có SĐT thật, khóa đúng `T03` Phòng VIP `500.000 ₫` hạn GMT+7) |
| **Public Tunnel & Live Browser** | Dev Tunnel HTTPS + trình duyệt thật | **0 lỗi console / CSP** | Xác minh `GET /api/health` (200), `POST /api/payments/sepay/ipn` (401 khi thiếu key), hiển thị đầy đủ trên `/`, `/ai`, `/admin/ai-approvals` |
