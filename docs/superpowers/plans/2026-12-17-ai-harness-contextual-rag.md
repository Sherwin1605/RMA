# R&A Agentic Harness & Contextual Retrieval RAG Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build a production-grade Contextual Retrieval Hybrid RAG + Scoped-Tool Agentic Harness with live VietQR/SePay event-driven DB writes, Human-in-the-Loop Admin Approval Guardrails, prominent site-wide Chat UI, and P0 bug fixes on `Sherwin1605/RMA`.

**Architecture:** PostgreSQL stores canonical KB documents (`kb_documents`), contextualized embeddings (`kb_chunks` with optional `pgvector` + JSONB cosine fallback), action state machine (`ai_action_requests`), and tool audit logs (`ai_tool_logs`). FastAPI (`backend/`) runs the Contextual Retrieval sync pipeline, Vietnamese BM25+Vector RRF retriever, and native Gemini Function Calling Harness loop with deterministic guardrails. PHP (`app/`) exposes authenticated proxy/action/HITL/SePay routes, dispatches verified SePay IPN events to FastAPI, renders the global floating chat widget + rich `/ai` cards, and hosts the `/admin/ai-approvals` queue.

**Tech Stack:** PHP 8.4 MVC (FrankenPHP), Python 3.12 FastAPI + `psycopg[binary]`, PostgreSQL 16 (`pgvector`), Google Gemini (`gemini-3.5-flash-lite`, `gemini-embedding-2`), SePay VietQR, Vanilla JS + CSS design tokens.

**Spec:** `docs/superpowers/specs/2026-12-17-ai-harness-contextual-rag-design.md`

## Global Constraints
- Python dependencies stay lightweight (`fastapi`, `uvicorn[standard]`, `python-dotenv`, `psycopg[binary]`) — no LangChain or ML frameworks.
- PostgreSQL compatibility: works with `pgvector` when available and gracefully falls back to `embedding_json JSONB` cosine similarity otherwise.
- Gemini 3 function-calling loops MUST preserve raw model `parts` (including `thoughtSignature` and `functionCall.id`) and capture `usageMetadata` token counts.
- All security, deposit pricing, table locking (`FOR UPDATE`), webhook authentication, and HITL guardrail decisions are deterministic server-side logic (never delegated to LLM text).
- Existing tests (`tools/run_core_tests.php`, `tools/run_extra_tests.php`, `backend/tests/test_rag.py`) must continue passing 100%.
- `.docker-local/` and `.env` remain excluded via `.git/info/exclude` and `.gitignore`.

## Review Focus
1. **Guest vs Authenticated Tool Boundary:** An anonymous visitor using the floating chat drawer must be able to run Contextual RAG Q&A (`search_knowledge_base`, `query_menu_and_combos`, `check_table_availability`, `calculate_deposit_quote`), while `read_my_bookings_and_logs`, `propose_booking_and_payment`, and `request_cancel_booking` must cleanly require login without crashing or leaking user data.
2. **SePay Webhook Idempotency & Race Conditions:** Duplicate SePay IPN deliveries for the same `AIDEP...` reference or concurrent bookings for the same table slot must never double-create reservations or double-credit `deposit_paid`; verified via `sepay_event_id` uniqueness and `SELECT ... FOR UPDATE` on `tables`.
3. **Gemini 3 `thoughtSignature` & Fallback Resilience:** Multi-turn tool calls must return intact `thoughtSignature` parts; if Gemini times out or fails mid-loop, Harness must gracefully fall back without crashing or returning 500.
4. **Contextualizer Hallucination Guardrail & Delta Sync:** Contextual Retrieval must reject invented numbers/acronyms, fall back cleanly when offline, and reuse SHA-256 cached contexts & embeddings on repeat syncs (zero wasted Gemini embedding calls).
5. **HITL Guardrail Enforcement After Payment:** When a booking triggers HITL (e.g., 14 guests or VIP room) AND requires deposit, receiving SePay payment must transition to `awaiting_admin_approval` (NOT auto-`executed`) until an Admin explicitly approves at `/admin/ai-approvals`.

---

### Task 1: Database Migration, Schema Update & Backend DB Connector
**Files:**
- Create: `database/migrations/20261217_ai_harness_rag.sql`
- Modify: `database/schema.sql` (append new tables + performance indexes)
- Modify: `backend/requirements.txt` (add `psycopg[binary]>=3.2,<4.0`)
- Create: `backend/db.py` (PostgreSQL connection pool/helper, `has_pgvector()` probe, transaction context manager)
- Test: `backend/tests/test_db_migration.py`

**Interfaces:**
- Produces: `db.get_conn()`, `db.transaction()`, `db.has_pgvector() -> bool`, `db.ensure_harness_schema() -> None`

- [ ] **Step 1:** Write `database/migrations/20261217_ai_harness_rag.sql` defining `kb_documents`, `kb_chunks` (with safe optional `pgvector` extension + `embedding_vec` + HNSW index), `ai_action_requests`, `ai_tool_logs`, updated_at triggers, and performance indexes; mirror in `database/schema.sql`.
- [ ] **Step 2:** Implement `backend/db.py` reading `DATABASE_URL` / `DB_*` with `dict_row`, `has_pgvector()`, and `ensure_harness_schema()`. Add `psycopg[binary]` to `backend/requirements.txt`.
- [ ] **Step 3:** Apply migration to local PostgreSQL container and verify all 4 new tables, triggers, indexes, and `pgvector` extension exist.
- [ ] **Step 4:** Write and run `backend/tests/test_db_migration.py` verifying schema creation, idempotency, and `has_pgvector()`.

---

### Task 2: Contextual Retrieval Catalog Builder & Hybrid RAG Engine
**Files:**
- Create: `backend/kb_catalog.py` (live DB catalog builder for `menu_items` + recipes/stock, `combos` + items, `zones`/`tables`, plus 5 structured policy/FAQ Markdown documents)
- Create: `backend/contextualizer.py` (2-line Contextual Retrieval prompt, validator, retry, SHA-256 cache key, deterministic rule fallback)
- Create: `backend/hybrid_rag.py` (Vietnamese Okapi BM25 with compound bigrams + 2x heading boost, `gemini-embedding-2` batch embedder, `pgvector`/JSONB cosine search, Weighted RRF, Sibling Expansion, Delta Sync into `kb_documents`/`kb_chunks`/`menu_embeddings`)
- Create: `backend/sync_kb.py` (CLI runner for delta sync)
- Test: `backend/tests/test_contextual_rag.py`

**Interfaces:**
- Consumes: `db.get_conn`, `db.has_pgvector`, `rag._embed_batch`, `rag.embedding_model`, `ai_service._post_json`
- Produces: `hybrid_rag.sync_knowledge_base(use_llm_context: bool = True) -> dict`, `hybrid_rag.hybrid_search(query: str, top_k: int = 8, doc_types: list[str] | None = None) -> dict`, `hybrid_rag.kb_status() -> dict`

- [ ] **Step 1:** Write `backend/tests/test_contextual_rag.py` covering contextualizer validation (rejects bad format/invented numbers/bad prefix), Vietnamese BM25 bigram scoring, RRF fusion, sibling expansion, and delta sync caching.
- [ ] **Step 2:** Implement `backend/kb_catalog.py` reading real `menu_items`, `menu_item_ingredients`, `ingredients`, `combos`, `combo_items`, `zones`, `tables` plus structured policies (booking/deposit/cancel, opening hours, VietQR/SePay guide, allergy FAQ, HITL guardrails).
- [ ] **Step 3:** Implement `backend/contextualizer.py` with grounded 2-line Gemini contextualization + strict validation + deterministic fallback + SHA-256 caching.
- [ ] **Step 4:** Implement `backend/hybrid_rag.py` and `backend/sync_kb.py`, run live delta sync against local PostgreSQL using real `gemini-embedding-2` & `gemini-3.5-flash-lite`, and verify `kb_documents`, `kb_chunks`, `menu_embeddings` are populated with 768-dim vectors.
- [ ] **Step 5:** Run `pytest backend/tests/test_rag.py backend/tests/test_contextual_rag.py -v` and confirm all PASS.

---

### Task 3: Guardrail Engine, Scoped Tools & Agentic Harness Core
**Files:**
- Create: `backend/guardrails.py` (prompt injection sanitizer, deterministic deposit quote calculator, 6 HITL guardrail rules, permission matrix)
- Create: `backend/harness_tools.py` (7 scoped tools reading/proposing against live PostgreSQL + atomic write executors for user confirm, SePay webhook event, and Admin HITL approval)
- Create: `backend/harness.py` (native Gemini Function Calling multi-step loop preserving `thoughtSignature`, tool trace recording to `ai_tool_logs`, real `usageMetadata` token accounting, structured UI cards return, clean fallback)
- Modify: `backend/api/main.py` (add `/api/ai/chat`, `/api/ai/kb/sync`, `/api/ai/kb/status`, `/api/ai/actions/{id}`, `/api/ai/actions/{id}/confirm`, `/api/ai/actions/{id}/admin-decision`, `/api/ai/events/sepay-paid`, keep `/api/ai/recommend` backward-compatible!)
- Test: `backend/tests/test_harness_guardrails.py`

**Interfaces:**
- Consumes: `db.*`, `hybrid_rag.*`, `ai_service.api_key`, `ai_service.model_name`
- Produces: `harness.run_agent_turn(...) -> dict`, `harness_tools.confirm_action(...) -> dict`, `harness_tools.handle_sepay_paid_event(...) -> dict`, `harness_tools.admin_decide_action(...) -> dict`

- [ ] **Step 1:** Write `backend/tests/test_harness_guardrails.py` covering deposit pricing tiers, all 6 HITL guardrail triggers, guest permission blocking, prompt injection sanitization, atomic booking execution on SePay event (both direct-execute and HITL-hold paths), idempotent duplicate webhook handling, and HITL admin approve/reject.
- [ ] **Step 2:** Implement `backend/guardrails.py`.
- [ ] **Step 3:** Implement `backend/harness_tools.py` with all 7 tools + atomic `FOR UPDATE` booking writer + SePay event executor + HITL decision executor.
- [ ] **Step 4:** Implement `backend/harness.py` with native Gemini Function Calling loop (`max_steps=5`, `thoughtSignature` preservation, `usageMetadata` extraction, rich `cards` & `tool_traces` payload) and wire all endpoints in `backend/api/main.py` (keeping `/api/ai/recommend` working cleanly for legacy tests!).
- [ ] **Step 5:** Run `pytest backend/tests/ -v` and confirm 100% PASS.

---

### Task 4: PHP Integration — SePay Webhook Event Dispatch, Harness Proxy, Admin HITL Controller & P0 Bug Fixes
**Files:**
- Modify: `app/Services/AiService.php` (add `chat()`, `actionStatus()`, `confirmAction()`, `kbStatus()`, `syncKb()`, `dispatchSepayEvent()`, `adminDecideAction()`, and include combos + user context; allow guest read-only chat!)
- Modify: `app/Services/SepayService.php` (recognize `AIDEP...` references, forward verified payment events to `AiService::dispatchSepayEvent()`, wire `PaymentService::decrementStockForOrder()` on order completion)
- Modify: `app/Services/PaymentService.php` (fix `markPaymentPaid()` `order_id` bug, add idempotency guard to `decrementStockForOrder()`)
- Modify: `app/Controllers/ApiController.php` (add `aiChat()`, `aiActionStatus()`, `aiActionConfirm()`, `adminSepaySimulateWebhook()` when `APP_DEBUG=1`; fix `booking()` IDOR, fix `createBooking()` deposit formula, add CSRF checks on mutating API routes while keeping existing tests passing)
- Create: `app/Controllers/Admin/AiApprovalController.php` (Admin HITL queue, approve/reject actions, KB status & sync trigger, tool audit log viewer)
- Modify: `app/Controllers/Admin/MenuController.php` (fix `$_FILES['image']` upload bug + `Database::lastId()` audit bug)
- Modify: `app/Controllers/Admin/SettingController.php` (preserve existing `image_path`)
- Modify: `app/Controllers/Admin/OrderController.php` (call idempotent `PaymentService::decrementStockForOrder()` on `completed`)
- Modify: `app/Controllers/BookingController.php` (fix `autoSelectTables()` multi-table merge)
- Modify: `public/index.php` and `api/index.php` (register new web/admin/API routes)

- [ ] **Step 1:** Apply P0 bug fixes in `PaymentService.php`, `Admin/MenuController.php`, `Admin/SettingController.php`, `Admin/OrderController.php`, `BookingController.php`, `ApiController.php`.
- [ ] **Step 2:** Extend `SepayService.php` so `AIDEP...` bank transfers trigger `AiService::dispatchSepayEvent()` idempotently.
- [ ] **Step 3:** Extend `AiService.php` and `ApiController.php` with Harness chat, guest read-only mode, action polling, user 1-click confirm, and debug-only Admin SePay webhook simulator (going through real `SepayService::handleIpn()`).
- [ ] **Step 4:** Implement `Admin/AiApprovalController.php` and register routes in `public/index.php` and `api/index.php`.
- [ ] **Step 5:** Run `php tools/run_core_tests.php` and `php tools/run_extra_tests.php` inside Docker to verify zero regressions!

---

### Task 5: Prominent Global Chat-First UI, Interactive Harness Cards & Admin HITL Views
**Files:**
- Create: `app/Views/partials/ai-widget.php` (prominent floating AI launcher button + slide-over Agent Drawer included globally in `layouts/main.php`)
- Create: `app/Views/admin/ai/approvals.php` (Admin HITL approval queue + tool trace viewer + Contextual KB sync dashboard)
- Modify: `app/Views/layouts/main.php` (include `partials/ai-widget.php`, load `ai-harness.js`)
- Modify: `app/Views/layouts/partials/header.php` (highlight `Trợ lý AI` CTA prominently in nav/actions)
- Modify: `app/Views/home/index.php` (add prominent chat-first quick-ask CTA bar in Hero/top section)
- Modify: `app/Views/layouts/admin.php` (add `Duyệt AI & KB` nav item with live pending count badge)
- Modify: `app/Views/ai/index.php` (upgrade `/ai` full page to Harness Agent interface with capability badges, quick action prompts, tool trace display, interactive cards)
- Create: `public/assets/js/ai-harness.js` (unified Harness client powering both `/ai` and global floating drawer: renders tool-trace pills, dish/combo cards, 1-click confirm cards, live VietQR cards with 3s SePay status polling, HITL status cards, and Admin demo simulate-webhook button when `APP_DEBUG=1` + admin logged in)
- Modify: `public/assets/css/site.css` and `public/assets/css/admin.css` (polish floating FAB, slide-over drawer, tool-trace pills, QR card, HITL badges using `tokens.css`)

- [ ] **Step 1:** Build `app/Views/partials/ai-widget.php` and wire into `layouts/main.php`, `header.php`, and `home/index.php`.
- [ ] **Step 2:** Upgrade `app/Views/ai/index.php` and build `public/assets/js/ai-harness.js` + CSS styles in `site.css`.
- [ ] **Step 3:** Build `app/Views/admin/ai/approvals.php`, wire sidebar link + pending badge in `layouts/admin.php`, and add admin styles in `admin.css`.

---

### Task 6: Comprehensive End-to-End Verification & Browser Audit
**Files:**
- Create: `tools/run_harness_e2e.php` (full live E2E test script against Docker app + FastAPI + PostgreSQL + real Gemini)
- Modify: `README.md` & `DEPLOY.md` (document new Contextual Retrieval RAG, Agentic Harness, SePay event flow, HITL approval queue, and `DATABASE_URL` env on `backend`)

- [ ] **Step 1:** Run `pytest backend/tests/ -v` inside Docker `backend`.
- [ ] **Step 2:** Run `php tools/run_core_tests.php` (24/24) and `php tools/run_extra_tests.php` (28/28) inside Docker `app`.
- [ ] **Step 3:** Run `php tools/run_harness_e2e.php` verifying: live KB sync, guest RAG policy/allergy query, authenticated Gemini Tool Calling booking + VietQR quote, SePay webhook → auto DB reservation write, HITL large-party escalation → Admin approve → DB write, P0 regressions.
- [ ] **Step 4:** Verify live UI visually in browser (homepage floating button & drawer, `/ai` Harness chat + QR card, `/admin/ai-approvals` HITL queue) and confirm zero JS/network errors.
- [ ] **Step 5:** Verify `git status` shows ONLY clean project changes (`.docker-local/` and `.env` remain completely hidden).

---

## Self-Review Results (Pre-Execution Audit)
1. **Spec coverage:** Every user requirement mapped cleanly:
   - Reference KB chatbot Contextual Retrieval (`contextualizer.py` + `bm25.py` + `retriever.py`) → Task 2
   - Dynamic + static KB catalog (`menu_items`, `combos`, booking/deposit/cancel policy, opening hours, payment guide, allergy FAQ) → Task 2
   - Gemini Embedding 2 vector embeddings persisted in PostgreSQL (`pgvector` + JSONB fallback) → Tasks 1 & 2
   - Agentic Harness with finite scoped tools reading live DB & logs → Task 3
   - VietQR with custom deposit logic + SePay webhook firing event to AI Harness for gated DB `WRITE` → Tasks 3 & 4
   - HITL Admin Approval Guardrails → Tasks 3, 4 & 5
   - Prominent site-wide Chatbot button & floating drawer → Task 5
   - Zero mockups, live PostgreSQL & real `.env`, clean git separation → Tasks 1–6
2. **Type & Interface consistency:** Checked across `db.py` → `hybrid_rag.py` → `harness_tools.py` → `harness.py` → `ApiController.php` → `ai-harness.js`.
3. **Backward compatibility:** Preserved `/api/ai/recommend` response contract (`success`, `answer`, `model`, `fallback`, `fallback_reason`, `retrieval`, `retrieval_error`, `constraints`, `latency_ms`) so all 24 core tests + 28 extra tests + 9 `test_rag.py` tests keep passing untouched!
4. **Gotcha caught in self-review:** Remember `tools/run_core_tests.php` calls `POST /api/ai/recommend` WITHOUT an `X-CSRF-Token` header! So we MUST check `tools/run_core_tests.php` before touching CSRF on `/api/ai/recommend` so we don't break existing TC-05..TC-08! Let's inspect `tools/run_core_tests.php` quickly when we get to Task 4!
