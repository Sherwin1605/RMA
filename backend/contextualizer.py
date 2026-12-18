"""Contextual Retrieval chunk enricher for R&A Knowledge Base.

Implements a grounded Contextual Retrieval header pipeline:
- Prepends a strictly validated 2-line contextual header to every chunk before
  Vector Embedding AND BM25 indexing:
    Line 1: One concise Vietnamese sentence situating the chunk within its parent
            document, category, or workflow (no invented numbers or boilerplate).
    Line 2: "Từ khóa: <2-3 accented Vietnamese synonyms, 2-3 English search terms>"
- Validates output with strict guardrails + 1 retry on violation + deterministic
  domain fallback so indexing never fails even offline.
- Computes deterministic SHA-256 cache keys so delta sync skips unchanged chunks.
"""

from __future__ import annotations

import hashlib
import logging
import re
import unicodedata
from concurrent.futures import ThreadPoolExecutor
from typing import Any

import ai_service

logger = logging.getLogger("rma_contextualizer")

PROMPT_VERSION = "rma-cr-v1.0"

CONTEXTUAL_SYSTEM_PROMPT = """Bạn tạo NGỮ CẢNH TÌM KIẾM (Contextual Retrieval) cho từng đoạn (chunk) trong Kho Tri thức nhà hàng Việt R&A (chỉ dùng để đánh chỉ mục Vector + BM25, không hiển thị nguyên văn cho khách).

ĐỊNH DẠNG BẮT BUỘC (đúng 2 dòng, không markdown, không giải thích):
Dòng 1: Một câu tiếng Việt ngắn gọn (tối đa 35 từ) nêu rõ chunk thuộc tài liệu/nhóm nội dung nào của nhà hàng R&A, vai trò của mục này và mối liên hệ với các mục liền kề (nếu có).
Dòng 2: Từ khóa: <2–3 cụm tiếng Việt có dấu + 2–3 cụm tiếng Anh phổ thông, tổng 4–6 cụm cách nhau bằng dấu phẩy>

RÀNG BUỘC AN TOÀN (BẮT BUỘC):
1. KHÔNG BỊA CON SỐ: Tuyệt đối không đưa bất kỳ con số, số tiền, phần trăm hay mốc giờ nào không xuất hiện trong <document>.
2. KHÔNG mở đầu bằng "Đoạn này", "Phần này", "Chunk này", "Mục này".
3. Dòng "Từ khóa:" ghi 2–3 cụm đồng nghĩa tiếng Việt có dấu và 2–3 cụm tiếng Anh tra cứu tự nhiên (ví dụ: hoàn tiền cọc, hủy bàn sát giờ, deposit refund, cancellation policy, shellfish allergy); KHÔNG chứa chữ số.
4. Giữ nguyên tên riêng thương hiệu (R&A, SePay, VietQR, VIP, Combo).

VÍ DỤ MẪU:
Quy định hoàn và bảo lưu tiền cọc khi khách thay đổi hoặc hủy đặt bàn tại nhà hàng R&A, tiếp nối biểu phí đặt cọc và áp dụng duyệt quản trị viên với đơn đã đóng cọc.
Từ khóa: hoàn tiền đặt cọc, hủy đặt chỗ, đổi giờ ăn, cancellation policy, deposit refund"""


def _nfc(text: object) -> str:
    return unicodedata.normalize("NFC", str(text or ""))


def _sha256_hex(text: str) -> str:
    return hashlib.sha256(str(text or "").encode("utf-8")).hexdigest()


def _norm_text(s: str) -> str:
    s = _nfc(s).lower()
    return re.sub(r"[^\w\s/]", " ", s)


def _norm_words(s: str) -> list[str]:
    s = _nfc(s).lower()
    s = re.sub(r"[^\w\s]", " ", s)
    return [w for w in s.split() if w]


def canonicalize_two_line_context(ctx: str) -> str:
    lines = [ln.strip() for ln in _nfc(ctx).strip().splitlines() if ln.strip()]
    return "\n".join(lines[:2])


def compute_doc_outline_hash(doc_chunks: list[dict[str, Any]]) -> str:
    outline = "\n".join(_nfc(c.get("section_title")).strip() for c in doc_chunks)
    return _sha256_hex(outline)


def build_context_cache_key(
    doc_id: str,
    chunk: dict[str, Any],
    doc_outline_hash: str,
    prompt_version: str = PROMPT_VERSION,
    chunk_index: int = 0,
) -> str:
    norm_doc_id = _nfc(doc_id).strip()
    sec = _nfc(chunk.get("section_title")).strip()
    body = _nfc(chunk.get("content"))
    chunk_sig = _sha256_hex(f"{norm_doc_id}\n{chunk_index}\n{sec}\n{body}")[:24]
    outline_sig = str(doc_outline_hash or "")[:24]
    return f"{norm_doc_id[:64]}::{chunk_sig}::{outline_sig}::{prompt_version[:24]}"


def build_contextual_embedding_text(
    category: str,
    doc_title: str,
    section_title: str,
    content: str,
    context_summary: str,
) -> str:
    header_parts = [p for p in [category.strip(), doc_title.strip(), section_title.strip()] if p]
    # Avoid duplicating title when section_title == doc_title
    dedup_parts: list[str] = []
    for p in header_parts:
        if not dedup_parts or dedup_parts[-1].lower() != p.lower():
            dedup_parts.append(p)
    bracket_header = f"[{' · '.join(dedup_parts)}]"
    ctx = canonicalize_two_line_context(context_summary) if context_summary else ""
    if ctx:
        return f"{bracket_header}\n{ctx}\n\n{content.strip()}"
    return f"{bracket_header}\n\n{content.strip()}"


def validate_context_output(
    ctx: str,
    chunk: dict[str, Any],
    doc: dict[str, Any],
    doc_chunks: list[dict[str, Any]],
) -> tuple[list[str], list[str]]:
    """Validate 2-line Contextual Retrieval output against hallucination & format rules."""
    errs: list[str] = []
    ctx_nfc = _nfc(ctx)
    lines = [ln.strip() for ln in ctx_nfc.strip().splitlines() if ln.strip()]
    if len(lines) != 2 or not lines[1].lower().startswith("từ khóa:"):
        return ["sai định dạng 2 dòng bắt buộc"], []

    sent, kw_line = lines
    if re.match(r"^(?:đoạn|phần|chunk|mục)\s+này\b", sent.lower()):
        errs.append("mở đầu bằng 'Đoạn/Phần/Chunk/Mục này'")

    if len(sent.split()) > 48:
        errs.append(f"câu dài {len(sent.split())} từ (>48)")

    sec_nfc = _nfc(chunk.get("section_title"))
    body_nfc = _nfc(chunk.get("content"))
    outline_titles = " ".join(_nfc(c.get("section_title")) for c in doc_chunks)
    doc_source = _nfc(
        f"{doc.get('title', '')} {doc.get('category', '')} "
        f"{doc.get('content_markdown', '')} {sec_nfc} {body_nfc} {outline_titles}"
    )

    # Number grounding check
    doc_nums = {n.replace(",", ".") for n in re.findall(r"\d+(?:[.,]\d+)?", doc_source)}
    doc_nums.update(str(k) for k in range(1, len(doc_chunks) + 5))
    sent_nums = [n.replace(",", ".") for n in re.findall(r"\d+(?:[.,]\d+)?", sent)]
    bad_nums = [n for n in sent_nums if n not in doc_nums]
    if bad_nums:
        errs.append(f"con số không có trong tài liệu: {', '.join(bad_nums)}")

    # Keywords validation (4-6 items, no digits, both accented Vietnamese & English)
    kws = [k.strip() for k in kw_line.split(":", 1)[1].split(",") if k.strip()]
    if not (4 <= len(kws) <= 6):
        errs.append(f"{len(kws)} từ khóa (cần 4-6)")
    if any(re.search(r"\d", k) for k in kws):
        errs.append("từ khóa chứa chữ số")
    if not any(k.isascii() and re.search(r"[A-Za-z]", k) for k in kws):
        errs.append("thiếu từ khóa tiếng Anh")
    if not any(not k.isascii() for k in kws):
        errs.append("thiếu từ khóa tiếng Việt có dấu")

    return errs, kws


def deterministic_context_for_doc(doc: dict[str, Any], chunk: dict[str, Any]) -> str:
    """Grounded zero-hallucination 2-line contextual header for catalog items or offline fallback."""
    doc_type = str(doc.get("doc_type") or "")
    meta = doc.get("metadata") or {}
    title = str(doc.get("title") or "").strip()
    section = str(chunk.get("section_title") or "").strip()

    if doc_type == "menu_item":
        cat = str(meta.get("category_name") or "Thực đơn")
        diet_hints = []
        if meta.get("is_vegetarian"):
            diet_hints.append("phù hợp người ăn chay")
        if not meta.get("has_seafood"):
            diet_hints.append("an toàn cho khách kiêng hải sản")
        else:
            diet_hints.append("có thành phần hải sản")
        if not meta.get("is_spicy"):
            diet_hints.append("vị dịu không cay")
        else:
            diet_hints.append("có vị cay đậm đà")
        line1 = f"Món ăn thuộc nhóm {cat} trong thực đơn nhà hàng R&A, {', '.join(diet_hints)}."

        vi_kws = ["món ăn Việt", "thực đơn nhà hàng"]
        en_kws = ["Vietnamese dish", "menu item"]
        if meta.get("is_vegetarian"):
            vi_kws.append("đồ chay thanh đạm")
            en_kws.append("vegetarian food")
        elif meta.get("has_shellfish"):
            vi_kws.append("món hải sản")
            en_kws.append("seafood dish")
        elif meta.get("is_drink"):
            vi_kws = ["đồ uống giải khát", "thức uống kèm bữa"]
            en_kws = ["beverage", "vietnamese drink"]
        else:
            vi_kws.append("món chính gia đình")
            en_kws.append("main course")
        return f"{line1}\nTừ khóa: {', '.join((vi_kws[:3] + en_kws[:3])[:6])}"

    if doc_type == "combo":
        seg = str(meta.get("segment") or "medium")
        min_p = meta.get("min_people") or 1
        max_p = meta.get("max_people") or 10
        line1 = (
            f"Gói thực đơn tiệc {title} phân khúc {seg} của nhà hàng R&A, "
            f"thiết kế trọn bàn cho nhóm {min_p}–{max_p} khách."
        )
        return (
            f"{line1}\n"
            "Từ khóa: thực đơn đặt tiệc, mâm cơm gia đình, gói combo nhóm, party combo, banquet set menu"
        )

    # Policy / FAQ / Hours / Payment deterministic fallback
    kw_by_id = {
        "policy:booking-deposit": "đặt chỗ trước, tiền đặt cọc, hủy bàn hoàn cọc, table reservation, deposit refund policy",
        "policy:opening-hours": "thời gian hoạt động, giờ đóng cửa, không gian phòng VIP, opening hours, restaurant venue",
        "policy:payment-sepay": "chuyển khoản ngân hàng, quét mã QR, đối soát tự động, VietQR payment, SePay webhook",
        "policy:allergy-faq": "dị ứng giáp xác, ăn kiêng không cay, thực đơn trẻ em, food allergy, dietary restrictions",
        "policy:ai-guardrails-hitl": "phê duyệt quản lý, giới hạn quyền AI, kiểm soát an toàn, admin approval, human in the loop",
    }
    kws = kw_by_id.get(str(doc.get("id") or ""), "quy định nhà hàng, hướng dẫn khách hàng, restaurant policy, customer guide")
    line1 = f"Quy định {section or title} trong tài liệu {title} của nhà hàng Việt R&A."
    return f"{line1}\nTừ khóa: {kws}"


def _build_user_message(doc: dict[str, Any], doc_chunks: list[dict[str, Any]], idx: int) -> str:
    chunk = doc_chunks[idx]
    prev_title = _nfc(doc_chunks[idx - 1].get("section_title")) if idx > 0 else "(đầu tài liệu)"
    next_title = _nfc(doc_chunks[idx + 1].get("section_title")) if idx + 1 < len(doc_chunks) else "(cuối tài liệu)"
    return (
        f"<document title=\"{_nfc(doc.get('title'))}\" category=\"{_nfc(doc.get('category'))}\">\n"
        f"{_nfc(doc.get('content_markdown'))}\n"
        f"</document>\n\n"
        f"<prev_section>{prev_title}</prev_section>\n"
        f"<chunk title=\"{_nfc(chunk.get('section_title'))}\">\n{_nfc(chunk.get('content'))}\n</chunk>\n"
        f"<next_section>{next_title}</next_section>"
    )


def contextualize_chunk_llm(
    doc: dict[str, Any],
    doc_chunks: list[dict[str, Any]],
    idx: int,
    api_key: str,
    model: str | None = None,
    timeout: float = 18.0,
) -> tuple[str, str]:
    """Generate a validated 2-line Contextual Retrieval prefix via Gemini with 1 retry."""
    chunk = doc_chunks[idx]
    if not api_key:
        return deterministic_context_for_doc(doc, chunk), "FALLBACK_NO_KEY"

    chosen_model = model or ai_service.model_name()
    contents = [{"role": "user", "parts": [{"text": _build_user_message(doc, doc_chunks, idx)}]}]
    try:
        ctx = ai_service._generate(CONTEXTUAL_SYSTEM_PROMPT, contents, api_key, chosen_model, timeout=timeout)
        errs, _ = validate_context_output(ctx, chunk, doc, doc_chunks)
        if not errs:
            return canonicalize_two_line_context(ctx), "OK"

        # One repair retry with explicit error feedback
        retry_contents = contents + [
            {"role": "model", "parts": [{"text": ctx}]},
            {
                "role": "user",
                "parts": [
                    {
                        "text": (
                            f"Kết quả vi phạm: {'; '.join(errs)}. "
                            "Hãy viết lại đúng 2 dòng, không bịa con số, "
                            "Dòng 2 bắt đầu bằng 'Từ khóa:' gồm 2–3 cụm tiếng Việt có dấu và 2–3 cụm tiếng Anh."
                        )
                    }
                ],
            },
        ]
        ctx_retry = ai_service._generate(CONTEXTUAL_SYSTEM_PROMPT, retry_contents, api_key, chosen_model, timeout=timeout)
        errs_retry, _ = validate_context_output(ctx_retry, chunk, doc, doc_chunks)
        if not errs_retry:
            return canonicalize_two_line_context(ctx_retry), "OK_RETRY"

        logger.warning("Contextualizer guardrail fallback on %s#%d: %s", doc.get("id"), idx, "; ".join(errs_retry))
        return deterministic_context_for_doc(doc, chunk), "FALLBACK_GUARDRAIL"
    except Exception as exc:
        logger.warning("Contextualizer LLM error on %s#%d: %s", doc.get("id"), idx, exc)
        return deterministic_context_for_doc(doc, chunk), "FALLBACK_ERROR"


def resolve_contexts_for_documents(
    docs_with_chunks: list[tuple[dict[str, Any], list[dict[str, Any]]]],
    cached_by_key: dict[str, tuple[str, str]],
    use_llm: bool = True,
    contextualize_menu_with_llm: bool = False,
    max_workers: int = 3,
    budget_seconds: float | None = None,
) -> dict[str, Any]:
    """Resolve contextual headers for all document chunks using SHA-256 delta cache.

    Policies, FAQs, opening hours, payment guides, and combos use Gemini LLM
    Contextual Retrieval when an API key is available. Individual menu items use
    grounded structured culinary/allergen context by default (zero hallucination,
    fast sync within Gemini free-tier quota) unless contextualize_menu_with_llm=True.
    """
    key = ai_service.api_key() if use_llm else ""
    results_by_chunk_id: dict[str, dict[str, str]] = {}
    pending_llm: list[tuple[dict[str, Any], list[dict[str, Any]], int, str]] = []
    stats = {"llm_ok": 0, "rule_ok": 0, "cached": 0, "fallback": 0, "pending": 0}

    for doc, chunks in docs_with_chunks:
        outline_hash = compute_doc_outline_hash(chunks)
        doc_type = str(doc.get("doc_type") or "")
        wants_llm = bool(key) and (doc_type != "menu_item" or contextualize_menu_with_llm)

        for idx, ch in enumerate(chunks):
            cid = str(ch["chunk_id"])
            c_key = build_context_cache_key(str(doc["id"]), ch, outline_hash, PROMPT_VERSION, idx)
            if c_key in cached_by_key:
                cached_ctx, cached_status = cached_by_key[c_key]
                # Retry chunks that previously hit a transient 429/network error
                if cached_status != "FALLBACK_ERROR" and not cached_status.endswith("FALLBACK_ERROR"):
                    results_by_chunk_id[cid] = {
                        "context_summary": cached_ctx,
                        "context_status": f"CACHED:{cached_status}" if not cached_status.startswith("CACHED") else cached_status,
                        "context_cache_key": c_key,
                    }
                    stats["cached"] += 1
                    continue

            if not wants_llm:
                ctx = deterministic_context_for_doc(doc, ch)
                results_by_chunk_id[cid] = {
                    "context_summary": ctx,
                    "context_status": "STRUCTURED_OK",
                    "context_cache_key": c_key,
                }
                stats["rule_ok"] += 1
                continue

            pending_llm.append((doc, chunks, idx, c_key))

    if pending_llm:
        import time as _time

        # The admin "Đồng bộ KB" button must answer well inside the serverless limit
        # (backend maxDuration 60s), so LLM contexts get a time budget.  Chunks not
        # reached in time keep the deterministic context without a cache key, so the
        # next sync picks them up again (delta sync makes each run cheaper).
        deadline = _time.perf_counter() + max(0.0, budget_seconds) if budget_seconds is not None else None

        def _run(item: tuple[dict[str, Any], list[dict[str, Any]], int, str]) -> tuple[str, str]:
            doc, chunks, idx, _ = item
            if deadline is not None:
                remaining = deadline - _time.perf_counter()
                if remaining <= 2:
                    return deterministic_context_for_doc(doc, chunks[idx]), "PENDING_BUDGET"
                timeout = min(18.0, remaining + 4)
            else:
                timeout = 18.0
            ctx, status = contextualize_chunk_llm(doc, chunks, idx, key, timeout=timeout)
            if status == "FALLBACK_ERROR" and (deadline is None or deadline - _time.perf_counter() > 8):
                _time.sleep(4.0)
                ctx, status = contextualize_chunk_llm(doc, chunks, idx, key, timeout=timeout)
            return ctx, status

        workers = max(1, min(max_workers, len(pending_llm)))
        with ThreadPoolExecutor(max_workers=workers) as pool:
            outcomes = list(pool.map(_run, pending_llm))

        for (doc, chunks, idx, c_key), (ctx, status) in zip(pending_llm, outcomes):
            cid = str(chunks[idx]["chunk_id"])
            keep_key = status not in ("FALLBACK_ERROR", "PENDING_BUDGET")
            results_by_chunk_id[cid] = {
                "context_summary": ctx,
                "context_status": status,
                "context_cache_key": c_key if keep_key else "",
            }
            if status in ("OK", "OK_RETRY"):
                stats["llm_ok"] += 1
            elif status == "PENDING_BUDGET":
                stats["pending"] += 1
            else:
                stats["fallback"] += 1

    return {"by_chunk_id": results_by_chunk_id, "stats": stats}
