# R&A Agentic Harness & Contextual Retrieval RAG — Design Spec

**Date:** 2026-12-17  
**Repository:** `Sherwin1605/RMA` (PHP 8.4 MVC + FastAPI Python + PostgreSQL 16/17 + SePay VietQR)  
**Status:** Approved for autonomous overnight implementation & verification

---

## 1. Intent & Why

Upgrade R&A from a passive menu Q&A prompt wrapper into an **Agentic AI Harness + Contextual Retrieval RAG platform**:

1. **Unified Knowledge Base with Contextual Retrieval:** Replace stale static `knowledge.json` with a live, PostgreSQL-backed Knowledge Base covering `menu_items` (with recipe ingredients & live stock), `combos` (with included items), `zones`/`tables`, and structured operational policies (booking/deposit/cancellation rules, opening hours, VietQR/SePay payment guide, allergy & dietary FAQ, AI guardrail rules). Enrich every chunk using Anthropic-style **Contextual Retrieval** (2-line validated contextual summary + Vietnamese/English synonyms) before embedding with **`gemini-embedding-2`** (768-d, L2-normalized, `gemini-embedding-001` fallback) and indexing with **Hybrid Search (Vietnamese Okapi BM25 + Cosine Similarity + Weighted RRF + Sibling Expansion)**.
2. **Agentic Harness with Scoped Finite Tools:** Replace the single-shot prompt with a multi-step native **Gemini Function Calling** harness featuring explicit permission tiers (`READ_KB`, `READ_DB`, `READ_CALC`, `PROPOSE_WRITE`, `WRITE_DB_WEBHOOK`, `WRITE_DB_HITL`), full tool-call execution tracing (`ai_tool_logs`), real token accounting (`usageMetadata`), and prompt-injection guardrails.
3. **Closed-Loop VietQR + SePay Webhook → Event-Driven AI Write Action:** AI invokes tools to check live table availability, compute itemized deposits via dedicated pricing logic, issue a real VietQR payment card (`AIDEP...`), and wait for a verified **SePay Webhook** (`POST /api/payments/sepay/ipn`) to dispatch an authenticated internal event (`POST /api/ai/events/sepay-paid`) granting the Harness permission to execute an atomic `WRITE` creating the real `reservation`, `reservation_tables`, `invoice`, `payment`, and `notification` in PostgreSQL.
4. **Human-in-the-Loop (HITL) Guardrails:** High-risk cases (party size ≥ 12, VIP zone, multi-table merge ≥ 3 tables, custom/discount special requests, high deposit ≥ 500,000 VND with manual verification flag, or cancelling a booking with paid deposit) are deterministically intercepted by `guardrails.py`, routed to `ai_action_requests.status = 'awaiting_admin_approval'`, and reviewed by Admin in `/admin/ai-approvals` before any DB write executes.
5. **Prominent Chat-First Web UX:** Elevate the AI Agent across the entire site with a prominent floating launcher button + slide-over Agent Drawer on every public page (supporting guest RAG Q&A immediately and authenticated full Tool Calling + VietQR + HITL actions), upgraded header/hero CTAs, collapsible tool-trace pills, and interactive action/QR/HITL cards.
6. **Zero Mockups & 100% Architecture Compatibility:** All data is read from and written to live PostgreSQL; no mockups; zero heavy ML/LangChain bloat (Vercel serverless compatible); compatible with both `pgvector` and standard PostgreSQL (`JSONB` fallback); local Docker dev files stay git-ignored via `.git/info/exclude`.

---

## 2. Goals, Non-Goals, and Anti-Goals

### Goals
- Complete Contextual Retrieval + Hybrid RAG pipeline persisted in PostgreSQL (`kb_documents`, `kb_chunks`, synced `menu_embeddings`).
- Multi-step Gemini Function Calling Harness with 7 scoped tools, `thoughtSignature` preservation, tool audit logs (`ai_tool_logs`), and exact token telemetry.
- Real VietQR generation (`vietqr.app/img`) + real SePay IPN webhook → FastAPI Harness event dispatch → atomic DB booking write (`FOR UPDATE` table lock).
- Deterministic HITL Guardrail Engine + Admin Approval Queue UI (`/admin/ai-approvals`) + KB Sync dashboard.
- Prominent floating AI Concierge button & drawer on every page + rich interactive cards on both drawer and `/ai`.
- Fix P0 codebase defects (`decrementStockForOrder` wiring, `MenuController` upload & audit ID, `SettingController` image wipe, `ApiController` IDOR & `random_int` deposit, multi-table `autoSelectTables`).
- Maintain 100% pass rate on existing core tests (`24/24`), extra tests (`28/28`), and RAG tests, plus new comprehensive automated test suites.

### Non-Goals
- Replacing PHP MVC or migrating frontend to React/Next.js.
- Adding heavy Python frameworks (LangChain/PyTorch/sentence-transformers) that break Vercel Python limits.
- Touching or migrating Aiven production DB directly from local dev.

### Anti-Goals
- **No mockups:** Never fabricate menu items, prices, table availability, bookings, or fake QR success without hitting real PostgreSQL and real `SepayService::handleIpn()`.
- **No LLM-controlled security decisions:** Ownership checks (`user_id`), deposit calculations, table locks, webhook verification, and HITL guardrail decisions are 100% deterministic server-side code.
- **No leaking local dev infra:** `.docker-local/` and `.env` must never appear in `git status`.

---

## 3. Global Constraints

- **Backend Python runtime:** Python 3.11+, FastAPI, `psycopg[binary]`, `uvicorn`, `python-dotenv` (no heavy frameworks).
- **PHP runtime:** PHP 8.2+ / 8.4 FrankenPHP, `declare(strict_types=1)`, PDO prepared statements (`%s` → `?`), CSRF + RBAC enforced on all mutating endpoints.
- **Database compatibility:** PostgreSQL 16/17. Use `pgvector` (`vector(768)` + HNSW cosine) when extension is available; seamlessly fall back to `embedding_json JSONB` cosine scoring when `pgvector` is absent.
- **Gemini models:** Primary LLM `gemini-3.5-flash-lite` (fallback `gemini-3.5-flash`), Primary Embedding `gemini-embedding-2` (768-dim, L2-normalized, fallback `gemini-embedding-001`). Always preserve `thoughtSignature` and `functionCall.id` across tool turns.
- **Existing tests:** `tools/run_core_tests.php`, `tools/run_extra_tests.php`, and `backend/tests/test_rag.py` must remain green.
- **Design system:** Use existing `tokens.css` variables (`--forest`, `--paper`, `--cream`, `--clay`, `--saffron`, `--font-display`, `--font-body`) and maintain accessible contrast & keyboard navigation.

---

## 4. Key Architectural Decisions

### 4.1 Database Additions (`database/migrations/20261217_ai_harness_rag.sql` + `database/schema.sql`)
- `kb_documents`: Canonical catalog documents (`menu_item`, `combo`, `policy`, `hours`, `payment`, `faq`, `venue`).
- `kb_chunks`: Contextual chunks with `context_summary`, `context_status`, `context_cache_key`, `embedding_text`, `embedding_model`, `embedding_dim`, `embedding_json JSONB`, and optional `embedding_vec vector(768)` + HNSW index.
- `ai_action_requests`: Action state machine (`awaiting_confirmation`, `awaiting_payment`, `awaiting_admin_approval`, `executed`, `rejected`, `expired`, `failed`), `action_code`, `payment_reference` (`AIDEP...`), `guardrail_reasons JSONB`, `payload JSONB`, `qr_data JSONB`, `resulting_reservation_id`, `resulting_invoice_id`, `reviewed_by`, `review_note`.
- `ai_tool_logs`: Every Harness tool invocation with `conversation_id`, `user_id`, `action_request_id`, `tool_name`, `permission_scope`, `arguments JSONB`, `result_summary JSONB`, `status`, `latency_ms`.

### 4.2 Contextual Retrieval & Hybrid RAG Pipeline
1. **Catalog Generation (`backend/kb_catalog.py`):** Pulls live `menu_items` (+ recipes from `menu_item_ingredients` + stock from `ingredients`), live `combos` (+ `combo_items`), live `zones`/`tables`, plus 5 structured restaurant policy Markdown documents (`booking-deposit`, `opening-hours`, `payment-sepay`, `allergy-faq`, `ai-guardrails-hitl`).
2. **Contextualizer (`backend/contextualizer.py`):** Produces a 2-line grounded contextual header (`<1 sentence context>\nTừ khóa: <2-3 VI + 2-3 EN synonyms>`), validates format/no-hallucinated-numbers/no-forbidden-prefixes, retries once, caches by SHA-256 key in `kb_chunks` (delta sync skips unchanged chunks).
3. **Hybrid Retriever (`backend/hybrid_rag.py`):** Vietnamese BM25 (accent-normalized, stopwords removed, compound bigrams, 2x heading boost) + Vector Cosine Similarity (`pgvector` `<=>` or `JSONB` fallback) fused with Weighted RRF (`1.2 / (40 + bm25_rank) + 1.0 / (40 + vec_rank) + sim_bonus`) + Sibling Expansion for policy docs.

### 4.3 Harness Deposit Pricing Logic (`backend/guardrails.py`)
Deterministic itemized deposit calculation (returned transparently to user and stored in `ai_action_requests`):
- Base party/group deposit (`reservation_type == 'party'` or `party_size >= 6`): `min(500_000, max(200_000, party_size * 40_000))`
- Peak weekend evening (`Fri/Sat/Sun` & `18:00 <= start_time <= 20:30`):
  - If `party_size >= 6`: `+100_000` (peak hold surcharge, capped total base+peak at `600_000`)
  - If `4 <= party_size <= 5` and standard table: `100_000` (peak evening table hold)
- VIP Zone (`Phòng VIP` / zone name contains `VIP`): minimum deposit `500_000`
- Pre-order Combo attached: `max(computed_deposit, round(combo.price * 0.20, -3))`, capped at `1_000_000`
- Standard off-peak table (`party_size <= 5`, non-party, non-VIP, no combo): `0` VND.

### 4.4 HITL Guardrail Rules (`backend/guardrails.py`)
Deterministic rules that set `requires_admin_approval = True` and attach structured Vietnamese + code explanations:
1. `large_party`: `party_size >= 12` (đoàn đông từ 12 khách cần quản lý kiểm tra bố trí sảnh/bếp)
2. `vip_zone`: VIP zone requested (khu vực Phòng VIP cần xác nhận giữ phòng)
3. `multi_table_merge`: Assigned tables count `>= 3` (ghép từ 3 bàn trở lên cần lễ tân sắp xếp sơ đồ bàn)
4. `high_deposit_or_combo_event`: Deposit `>= 600_000` VND or VIP combo segment (`segment == 'vip'`)
5. `special_terms_request`: Special requests mention custom pricing, discount, outside alcohol/catering, private decor, invoice/VAT contract (`giảm giá`, `chiết khấu`, `mang rượu`, `trang trí`, `hợp đồng`, `xuất vat`, `bao phòng`)
6. `paid_booking_cancellation`: Cancelling a booking that already has `deposit_paid > 0` (cần quản trị viên duyệt hoàn cọc / bảo lưu theo chính sách)

### 4.5 SePay Webhook → Harness Write Flow
1. `propose_booking_and_payment` creates `ai_action_requests` with `payment_reference = 'AIDEP' + YYMMDD + 6 hex`, `status = 'awaiting_payment'`, and real VietQR URL (`vietqr.app/img`).
2. SePay sends `POST /api/payments/sepay/ipn` (verified via `Authorization: Apikey` / `X-Secret-Key` / HMAC-SHA256).
3. `SepayService::handleIpn()` extracts `AIDEP...` via `referenceFromContent()`, logs idempotently in `sepay_webhook_logs`, and forwards signed internal event to FastAPI `POST /api/ai/events/sepay-paid` (`X-Internal-Token`).
4. FastAPI Harness validates amount & idempotency:
   - If `requires_admin_approval == 0`: executes atomic PostgreSQL transaction (`SELECT ... FOR UPDATE` on `tables`) writing `reservations` (`confirmed`, `deposit_paid`), `reservation_tables`, `invoices` (`paid`), `payments` (`paid`), `notifications`, and appending a confirmation turn to `ai_messages`. Marks `ai_action_requests.status = 'executed'`.
   - If `requires_admin_approval == 1`: records `paid_amount` & `paid_at`, sets `status = 'awaiting_admin_approval'`, appends escalation notice to `ai_messages`, notifies Admin.
5. Admin approves/rejects at `/admin/ai-approvals` → calls FastAPI `POST /api/ai/actions/{id}/admin-decision` → Harness executes the atomic DB write (or marks rejected + records refund note) and updates the customer's chat thread.
6. Local/demo verification: Admin-only endpoint `POST /api/admin/sepay/simulate-webhook` (enabled ONLY when `APP_DEBUG=1`) signs and invokes the exact real `SepayService::handleIpn()` pipeline for live thesis demonstration without bypassing authentication or idempotency.

---

## 5. Verification Plan

1. **Python unit & integration tests (`pytest`):**
   - Existing `backend/tests/test_rag.py` (100% pass)
   - New `backend/tests/test_contextual_rag.py`: contextualizer validator, delta cache, Vietnamese BM25 + RRF + sibling expansion, live DB sync
   - New `backend/tests/test_harness_guardrails.py`: deposit quote logic, all 6 HITL guardrail rules, tool permission isolation, prompt injection stripping, SePay webhook → write execution, HITL approve/reject execution, double-booking lock prevention
2. **PHP functional & regression tests:**
   - `php tools/run_core_tests.php` (24/24 PASS)
   - `php tools/run_extra_tests.php` (28/28 PASS)
   - New E2E test script `tools/run_harness_e2e.php`: tests real PostgreSQL KB sync, guest RAG query, authenticated Gemini Tool Calling booking + VietQR, SePay IPN webhook → auto DB reservation write, HITL large-party/VIP escalation → Admin approve → DB reservation write, P0 bug regressions (`decrementStockForOrder`, `MenuController` upload, IDOR check, deposit formula).
3. **Live Browser UI Verification:** Verify `/` floating chat button & slide-over drawer, `/ai` full harness view with tool traces & VietQR card, `/admin/ai-approvals` HITL queue & KB sync panel, mobile responsiveness, and zero console errors.
4. **Git Hygiene Check:** Confirm `.docker-local/` and `.env` remain completely untracked/ignored.
