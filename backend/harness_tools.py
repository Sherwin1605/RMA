"""Scoped tools and gated atomic DB write executors for the R&A Agentic Harness.

Security model:
- Read tools (`read_kb`, `read_db`, `read_calc`) NEVER mutate business data.
- Propose tools (`propose_write`) ONLY create `ai_action_requests` state records and
  VietQR payment payloads — they NEVER write directly to `reservations`.
- Real writes to `reservations` / `invoices` / `payments` ONLY occur via three
  deterministic gates:
    1. `confirm_action()`           -> low-risk 0-deposit non-HITL user confirmation
    2. `handle_sepay_paid_event()`  -> verified SePay IPN webhook (non-HITL)
    3. `admin_decide_action()`      -> authenticated Admin HITL approval
"""

from __future__ import annotations

import datetime as dt
import json
import os
import re
import secrets
import time
import urllib.parse
from typing import Any

import db
import guardrails
import hybrid_rag
import kb_catalog


def _env(name: str, default: str = "") -> str:
    value = os.getenv(name, "").strip().strip('"').strip("'").strip()
    return value or default


def _today_vn() -> dt.date:
    tz = dt.timezone(dt.timedelta(hours=7))
    return dt.datetime.now(tz).date()


def _now_vn() -> dt.datetime:
    tz = dt.timezone(dt.timedelta(hours=7))
    return dt.datetime.now(tz)


def _vietqr_bank_account() -> dict[str, str]:
    return {
        "bank": _env("VIETQR_BANK", "BIDV"),
        "account": _env("VIETQR_ACCOUNT", "96247RMA"),
        "holder": _env("VIETQR_HOLDER", "R&A"),
    }


def build_vietqr_url(amount: float, reference: str) -> dict[str, Any]:
    bank = _vietqr_bank_account()
    params = {
        "bank": bank["bank"],
        "acc": bank["account"],
        "template": "qronly",
        "showinfo": "false",
        "amount": str(int(round(amount))),
        "des": reference,
    }
    if bank["holder"]:
        params["holder"] = bank["holder"]
    qr_url = "https://vietqr.app/img?" + urllib.parse.urlencode(params, quote_via=urllib.parse.quote)
    return {
        "mode": "qr",
        "qr_url": qr_url,
        "bank": bank["bank"],
        "account": bank["account"],
        "holder": bank["holder"],
        "amount": int(round(amount)),
        "content": reference,
    }


def log_tool_execution(
    *,
    tool_name: str,
    permission_scope: str,
    arguments: dict[str, Any],
    result_summary: dict[str, Any],
    status: str = "ok",
    latency_ms: int = 0,
    conversation_id: int | None = None,
    user_id: int | None = None,
    action_request_id: int | None = None,
) -> None:
    try:
        with db.get_conn(autocommit=True) as conn:
            conn.execute(
                """
                INSERT INTO ai_tool_logs (
                    conversation_id, user_id, action_request_id, tool_name,
                    permission_scope, arguments, result_summary, status, latency_ms
                )
                VALUES (%s, %s, %s, %s, %s, %s::jsonb, %s::jsonb, %s, %s)
                """,
                (
                    conversation_id,
                    user_id,
                    action_request_id,
                    tool_name,
                    permission_scope,
                    json.dumps(arguments, ensure_ascii=False, default=str),
                    json.dumps(result_summary, ensure_ascii=False, default=str),
                    status,
                    int(latency_ms),
                ),
            )
    except Exception:
        pass


def _parse_hhmm(value: str) -> dt.time | None:
    if not value:
        return None
    parts = str(value).strip().split(":")
    if len(parts) < 2:
        return None
    try:
        h, m = int(parts[0]), int(parts[1])
        if 0 <= h <= 23 and 0 <= m <= 59:
            return dt.time(h, m)
    except ValueError:
        return None
    return None


def _compute_end_time(start_t: dt.time, end_time_str: str | None = None, duration_hours: float = 2.0) -> dt.time:
    if end_time_str:
        parsed = _parse_hhmm(end_time_str)
        if parsed and parsed > start_t:
            return parsed
    base = dt.datetime.combine(dt.date(2000, 1, 1), start_t)
    mins = max(60, min(240, int(round(float(duration_hours or 2.0) * 60))))
    end_dt = base + dt.timedelta(minutes=mins)
    if end_dt.date() > dt.date(2000, 1, 1) or end_dt.time() > dt.time(22, 0):
        return dt.time(22, 0)
    return end_dt.time()


def _select_optimal_tables(
    free_tables: list[dict[str, Any]],
    party_size: int,
    preferred_zone_id: int | None = None,
) -> list[dict[str, Any]]:
    """Find minimal-waste single table or minimal-count multi-table combination for party_size."""
    if not free_tables or party_size <= 0:
        return []

    def _solve_pool(pool: list[dict[str, Any]], *, prefer_non_vip: bool = False) -> list[dict[str, Any]]:
        if not pool:
            return []
        # 1. Best single table (prefer regular zones over VIP/Private room unless guest requested VIP)
        singles = [t for t in pool if int(t["capacity"]) >= party_size]
        if singles:
            singles.sort(
                key=lambda t: (
                    (1 if (prefer_non_vip and guardrails.is_vip_or_private_zone(str(t.get("zone_name") or ""))) else 0),
                    int(t["capacity"]),
                    str(t["table_no"]),
                )
            )
            return [singles[0]]
        # 2. Multi-table merge: greedy largest-first inside the same zone first (prefer non-VIP zones first)
        by_zone: dict[int, list[dict[str, Any]]] = {}
        for t in pool:
            by_zone.setdefault(int(t.get("zone_id") or 0), []).append(t)
        best_combo: list[dict[str, Any]] | None = None
        best_key: tuple[int, int, int] | None = None
        for z_tables in by_zone.values():
            ordered = sorted(z_tables, key=lambda t: (-int(t["capacity"]), str(t["table_no"])))
            picked: list[dict[str, Any]] = []
            cap = 0
            for t in ordered:
                picked.append(t)
                cap += int(t["capacity"])
                if cap >= party_size:
                    break
            if cap >= party_size:
                is_vip_z = 1 if (prefer_non_vip and guardrails.is_vip_or_private_zone(str(z_tables[0].get("zone_name") or ""))) else 0
                cand_key = (is_vip_z, len(picked), cap)
                if best_combo is None or (best_key is not None and cand_key < best_key):
                    best_combo = picked
                    best_key = cand_key
        if best_combo is not None:
            return best_combo
        # 3. Cross-zone merge as last resort (prefer non-VIP tables first)
        ordered_all = sorted(
            pool,
            key=lambda t: (
                (1 if (prefer_non_vip and guardrails.is_vip_or_private_zone(str(t.get("zone_name") or ""))) else 0),
                -int(t["capacity"]),
                str(t["table_no"]),
            ),
        )
        picked = []
        cap = 0
        for t in ordered_all:
            picked.append(t)
            cap += int(t["capacity"])
            if cap >= party_size:
                return picked
        return []

    if preferred_zone_id is not None:
        in_zone = [t for t in free_tables if int(t.get("zone_id") or 0) == preferred_zone_id]
        chosen = _solve_pool(in_zone, prefer_non_vip=False)
        if chosen:
            return chosen
    return _solve_pool(free_tables, prefer_non_vip=True)


def _format_date_vn(date_str: str) -> str:
    try:
        d = dt.date.fromisoformat(str(date_str)[:10])
        return d.strftime("%d/%m/%Y")
    except ValueError:
        return str(date_str)


def _match_zone(zones: list[dict[str, Any]], zone_name: str) -> dict[str, Any] | None:
    """Resolve Vietnamese/English zone aliases cleanly onto actual PostgreSQL `zones` rows."""
    raw = str(zone_name or "").strip()
    if not raw or not zones:
        return None
    qn = hybrid_rag.normalize_vi_text(raw)
    if not qn:
        return None

    # 1. Exact or substring match against DB zone name
    for z in zones:
        zn = hybrid_rag.normalize_vi_text(str(z.get("name") or ""))
        if zn and (qn == zn or qn in zn or zn in qn):
            return dict(z)

    # 2. VIP / Private room aliases -> DB zone with private/vip name or description
    if guardrails.is_vip_or_private_zone(raw):
        for z in zones:
            combined = f"{z.get('name') or ''} {z.get('description') or ''}"
            if guardrails.is_vip_or_private_zone(combined):
                return dict(z)

    # 3. Indoor / main hall aliases
    if any(k in qn for k in ("trong nha", "sanh chinh", "sanh", "indoor", "may lanh")):
        for z in zones:
            zn = hybrid_rag.normalize_vi_text(str(z.get("name") or ""))
            if "trong nha" in zn or "sanh" in zn:
                return dict(z)

    # 4. Balcony / outdoor aliases
    if any(k in qn for k in ("ban cong", "ngoai troi", "san vuon", "balcony", "outdoor", "thoang")):
        for z in zones:
            zn = hybrid_rag.normalize_vi_text(str(z.get("name") or ""))
            if "ban cong" in zn or "san vuon" in zn or "ngoai" in zn:
                return dict(z)

    return None


def _extract_table_nos_arg(args: dict[str, Any]) -> list[str]:
    explicit = str(args.get("table_no") or "").strip().upper()
    if explicit:
        found = re.findall(r"\bT\d{1,2}\b", explicit)
        if found:
            return list(dict.fromkeys(found))
        return [explicit]
    special = str(args.get("special_requests") or "")
    matches = re.findall(r"\b(?:bàn|ban)\s*(T\d{1,2})\b", special, re.IGNORECASE)
    if matches:
        return list(dict.fromkeys(m.upper() for m in matches))
    return []


def _find_free_tables(
    conn: Any,
    reservation_date: str,
    start_sql: str,
    end_sql: str,
    zone_name: str = "",
) -> dict[str, Any]:
    zones = [dict(z) for z in conn.execute("SELECT id, name, description FROM zones WHERE is_active = 1 ORDER BY id").fetchall()]
    preferred_zone = _match_zone(zones, zone_name)

    busy_rows = conn.execute(
        """
        SELECT DISTINCT rt.table_id, r.start_time, r.end_time, r.status, r.party_size
        FROM reservation_tables rt
        JOIN reservations r ON r.id = rt.reservation_id
        WHERE r.reservation_date = %s
          AND r.status NOT IN ('cancelled', 'no_show')
          AND r.start_time < %s AND r.end_time > %s
        """,
        (reservation_date, end_sql, start_sql),
    ).fetchall()
    busy_ids = {int(r["table_id"]) for r in busy_rows}

    all_tables = conn.execute(
        """
        SELECT t.id, t.zone_id, t.table_no, t.capacity, t.location, COALESCE(z.name, 'Trong nhà') AS zone_name
        FROM tables t
        LEFT JOIN zones z ON z.id = t.zone_id
        WHERE t.is_active = 1
        ORDER BY t.zone_id, t.capacity, t.table_no
        """
    ).fetchall()
    free_tables = [dict(t) for t in all_tables if int(t["id"]) not in busy_ids]

    return {
        "zones": zones,
        "preferred_zone": preferred_zone,
        "all_tables": [dict(t) for t in all_tables],
        "free_tables": free_tables,
        "busy_table_count": len(busy_ids),
        "busy_reservation_count": len(busy_rows),
    }


def _resolve_booking_plan(
    conn: Any,
    args: dict[str, Any],
    *,
    user_context: dict[str, Any] | None = None,
) -> dict[str, Any]:
    """SINGLE SOURCE OF TRUTH for table allocation, zone resolution, combo lookup, deposit quote & guardrails.

    Shared by `tool_calculate_deposit_quote`, `tool_preview_booking_summary`, and `tool_propose_booking_and_payment`
    so the quoted deposit, assigned table/zone, and HITL flags are mathematically guaranteed to be 100% identical.
    """
    date_str = str(args.get("date") or args.get("reservation_date") or "").strip()[:10]
    start_str = str(args.get("start_time") or "").strip()
    end_str = str(args.get("end_time") or "").strip()
    party_size = max(1, min(50, int(args.get("party_size") or 2)))
    requested_zone = str(args.get("zone_name") or "").strip()
    requested_table_nos = _extract_table_nos_arg(args)
    combo_code = str(args.get("combo_code") or "").strip()
    combo_id = int(args.get("combo_id") or 0)
    special_requests = str(args.get("special_requests") or "").strip()[:500]

    rtype = str(args.get("reservation_type") or ("party" if (party_size >= 6 or combo_code or combo_id > 0) else "table")).lower()
    if rtype not in ("table", "party"):
        rtype = "party" if party_size >= 6 else "table"

    try:
        parsed_date = dt.date.fromisoformat(date_str)
    except ValueError:
        return {"ok": False, "error": "Ngày đặt bàn không hợp lệ (cần dạng YYYY-MM-DD)."}
    if parsed_date < _today_vn():
        return {"ok": False, "error": f"Ngày {_format_date_vn(date_str)} đã ở trong quá khứ (hôm nay là {_format_date_vn(_today_vn().isoformat())})."}

    start_t = _parse_hhmm(start_str)
    if start_t is None or start_t < dt.time(10, 0) or start_t > dt.time(21, 15):
        return {"ok": False, "error": "Giờ đặt phải nằm trong khung mở cửa 10:00 – 21:15."}

    end_t = _compute_end_time(start_t, end_str or None, float(args.get("duration_hours") or 2.0))
    start_sql = start_t.strftime("%H:%M:%S")
    end_sql = end_t.strftime("%H:%M:%S")

    avail = _find_free_tables(conn, date_str, start_sql, end_sql, requested_zone)
    pref_zone = avail["preferred_zone"]
    pref_zone_id = int(pref_zone["id"]) if pref_zone else None

    # 1. Explicit table(s) requested (e.g., Bàn T03 or merged T12, T09) -> strictly honor them or merge in same zone when required!
    chosen_tables: list[dict[str, Any]] = []
    if requested_table_nos:
        all_by_no = {str(t["table_no"]).upper(): t for t in avail["all_tables"]}
        free_by_no = {str(t["table_no"]).upper(): t for t in avail["free_tables"]}
        missing_nos = [no for no in requested_table_nos if no not in all_by_no]
        if missing_nos:
            return {"ok": False, "error": f"Nhà hàng không có bàn mã {', '.join(missing_nos)}. Vui lòng chọn bàn khác từ danh sách bàn trống."}
        busy_nos = [no for no in requested_table_nos if no not in free_by_no]
        if busy_nos:
            first_t = all_by_no[busy_nos[0]]
            return {
                "ok": False,
                "error": f"Bàn {', '.join(busy_nos)} ({guardrails.display_zone_name(first_t['zone_name'])}) hiện đã có khách đặt khung {start_t.strftime('%H:%M')}–{end_t.strftime('%H:%M')} ngày {_format_date_vn(date_str)}.",
            }
        picked = [free_by_no[no] for no in requested_table_nos]
        anchor_zone_id = int(picked[0].get("zone_id") or 0) or None
        total_cap = sum(int(t["capacity"]) for t in picked)
        if total_cap < party_size:
            # If party_size exceeds every single table in that zone (merge genuinely required), extend with free tables in the SAME zone!
            same_zone_tables = [t for t in avail["all_tables"] if int(t.get("zone_id") or 0) == (anchor_zone_id or 0)]
            max_single_cap = max((int(t["capacity"]) for t in same_zone_tables), default=0)
            if party_size > max_single_cap:
                picked_ids = {int(t["id"]) for t in picked}
                extras = sorted(
                    [t for t in avail["free_tables"] if int(t.get("zone_id") or 0) == (anchor_zone_id or 0) and int(t["id"]) not in picked_ids],
                    key=lambda t: (int(t["capacity"]), str(t["table_no"])),
                )
                needed = party_size - total_cap
                fit_one = [t for t in extras if int(t["capacity"]) >= needed]
                if fit_one:
                    picked.append(fit_one[0])
                    total_cap += int(fit_one[0]["capacity"])
                else:
                    for t in sorted(extras, key=lambda x: (-int(x["capacity"]), str(x["table_no"]))):
                        picked.append(t)
                        total_cap += int(t["capacity"])
                        if total_cap >= party_size:
                            break
            if total_cap < party_size:
                return {
                    "ok": False,
                    "error": f"Bàn {', '.join(requested_table_nos)} chỉ có {sum(int(t['capacity']) for t in [free_by_no[n] for n in requested_table_nos])} chỗ, không đủ cho {party_size} khách. Bạn muốn chọn bàn lớn hơn hay ghép bàn cùng khu vực không?",
                }
        chosen_tables = picked
        resolved_zone_id = anchor_zone_id
        resolved_zone_raw = str(picked[0]["zone_name"])
    else:
        # 2. Explicit zone requested -> enforce zone strictly first; NEVER silently move VIP -> Trong nhà!
        if pref_zone_id is not None:
            in_zone = [t for t in avail["free_tables"] if int(t.get("zone_id") or 0) == pref_zone_id]
            chosen_tables = _select_optimal_tables(in_zone, party_size, pref_zone_id)
            if not chosen_tables:
                other_zones = sorted({guardrails.display_zone_name(str(t["zone_name"])) for t in avail["free_tables"]})
                alt_msg = f" Các khu vực khác còn bàn trống: {', '.join(other_zones)}." if other_zones else ""
                return {
                    "ok": False,
                    "error": (
                        f"Khu vực {guardrails.display_zone_name(str(pref_zone['name']))} hiện không còn đủ bàn trống cho {party_size} khách "
                        f"vào {start_t.strftime('%H:%M')}–{end_t.strftime('%H:%M')} ngày {_format_date_vn(date_str)}.{alt_msg}"
                    ),
                }
            resolved_zone_id = pref_zone_id
            resolved_zone_raw = str(pref_zone["name"])
        else:
            chosen_tables = _select_optimal_tables(avail["free_tables"], party_size, None)
            if not chosen_tables:
                return {
                    "ok": False,
                    "error": f"Rất tiếc khung giờ {start_t.strftime('%H:%M')}–{end_t.strftime('%H:%M')} ngày {_format_date_vn(date_str)} không còn đủ bàn trống cho {party_size} khách.",
                    "total_free_seats": sum(int(t["capacity"]) for t in avail["free_tables"]),
                }
            resolved_zone_id = int(chosen_tables[0]["zone_id"] or 0) or None
            resolved_zone_raw = str(chosen_tables[0]["zone_name"])

    resolved_zone_display = guardrails.display_zone_name(resolved_zone_raw)

    # 3. Resolve Combo (if requested)
    combo_obj: dict[str, Any] | None = None
    if combo_id > 0 or combo_code:
        c = (
            conn.execute("SELECT id, code, name, segment, price FROM combos WHERE id = %s AND is_active = 1", (combo_id,)).fetchone()
            if combo_id > 0
            else conn.execute("SELECT id, code, name, segment, price FROM combos WHERE UPPER(code) = UPPER(%s) AND is_active = 1", (combo_code,)).fetchone()
        )
        if c:
            combo_obj = dict(c)

    # 4. Deterministic Deposit Quote & Guardrails (identical inputs everywhere!)
    quote = guardrails.calculate_deposit_quote(
        reservation_type=rtype,
        party_size=party_size,
        reservation_date=date_str,
        start_time=start_t.strftime("%H:%M"),
        zone_name=resolved_zone_display,
        combo_price=float(combo_obj["price"]) if combo_obj else 0.0,
        combo_segment=str(combo_obj["segment"]) if combo_obj else "",
    )
    gr = guardrails.evaluate_booking_guardrails(
        party_size=party_size,
        zone_name=resolved_zone_display,
        table_count=len(chosen_tables),
        deposit_amount=quote["deposit_amount"],
        combo_segment=str(combo_obj["segment"]) if combo_obj else "",
        special_requests=special_requests,
    )

    # 5. Contact details (from args or logged-in account profile)
    contact = guardrails.resolve_booking_contact(
        proposed_args=args,
        user_turns=[],
        user_context=user_context,
    )

    return {
        "ok": True,
        "date_str": date_str,
        "start_t": start_t,
        "end_t": end_t,
        "start_time": start_t.strftime("%H:%M"),
        "end_time": end_t.strftime("%H:%M"),
        "party_size": party_size,
        "reservation_type": rtype,
        "zone_id": resolved_zone_id,
        "zone_raw": resolved_zone_raw,
        "zone_name": resolved_zone_display,
        "chosen_tables": chosen_tables,
        "table_ids": [int(t["id"]) for t in chosen_tables],
        "table_nos": [str(t["table_no"]) for t in chosen_tables],
        "total_capacity": sum(int(t["capacity"]) for t in chosen_tables),
        "combo_obj": combo_obj,
        "special_requests": special_requests,
        "quote": quote,
        "guardrails": gr,
        "contact_name": contact["contact_name"],
        "contact_phone": contact["contact_phone"],
        "has_valid_contact": contact["has_valid_name"] and contact["has_valid_phone"],
    }


def _ensure_customer_id(conn: Any, user_id: int) -> int:
    row = conn.execute("SELECT id FROM customers WHERE user_id = %s", (user_id,)).fetchone()
    if row is not None:
        return int(row["id"])
    u = conn.execute("SELECT email, phone FROM users WHERE id = %s", (user_id,)).fetchone()
    if u is None:
        raise ValueError("Không tìm thấy tài khoản người dùng.")
    ins = conn.execute(
        """
        INSERT INTO customers (user_id, phone, email, note)
        VALUES (%s, %s, %s, 'Tự tạo hồ sơ khách khi đặt bàn qua Trợ lý AI')
        RETURNING id
        """,
        (user_id, u.get("phone"), u.get("email")),
    ).fetchone()
    return int(ins["id"])


# ---------------------------------------------------------------------------
# Tool 1: search_knowledge_base (READ_KB)
# ---------------------------------------------------------------------------

def tool_search_knowledge_base(args: dict[str, Any]) -> dict[str, Any]:
    query = str(args.get("query") or "").strip()
    if not query:
        return {"ok": False, "error": "Thiếu từ khóa truy vấn."}
    top_k = max(1, min(10, int(args.get("top_k") or 6)))
    raw_types = args.get("doc_types")
    doc_types = [str(t) for t in raw_types] if isinstance(raw_types, list) and raw_types else None

    res = hybrid_rag.hybrid_search(query, top_k=top_k, doc_types=doc_types, expand_siblings=True)
    compact_hits = []
    for h in res["results"]:
        compact_hits.append(
            {
                "doc_id": h["doc_id"],
                "doc_type": h["doc_type"],
                "title": h["doc_title"],
                "section": h["section_title"],
                "category": h["category"],
                "rrf_score": h["rrf_score"],
                "vector_sim": h["vector_sim"],
                "content": h["content"][:900],
            }
        )
    compact_siblings = [
        {"doc_title": s["doc_title"], "section": s["section_title"], "content": s["content"][:700]}
        for s in res["siblings"][:3]
    ]
    return {
        "ok": True,
        "retrieval_mode": res["mode"],
        "hits_count": len(compact_hits),
        "hits": compact_hits,
        "siblings": compact_siblings,
        "latency_ms": res["latency_ms"],
    }


# ---------------------------------------------------------------------------
# Tool 2: query_menu_and_combos (Contextual Hybrid RAG + Live DB Stock/Dietary)
# ---------------------------------------------------------------------------

def tool_query_menu_and_combos(args: dict[str, Any], *, user_message: str = "") -> dict[str, Any]:
    keyword = str(args.get("keyword") or "").strip()
    semantic_input = str(args.get("query") or "").strip()
    max_price = float(args.get("max_price") or 0)
    party_size = int(args.get("party_size") or 0)
    dietary_raw = args.get("dietary") or []
    if isinstance(dietary_raw, str):
        dietary = [d.strip().lower() for d in dietary_raw.split(",") if d.strip()]
    else:
        dietary = [str(d).strip().lower() for d in dietary_raw if str(d).strip()]
    include_combos = bool(args.get("include_combos", True))
    limit = max(1, min(15, int(args.get("limit") or 10)))

    # Step 1: Run Contextual Hybrid RAG (Gemini Embedding 2 + pgvector cosine + Vietnamese BM25 + RRF)
    # over embedded menu_item & combo chunks so semantic intents ("món Việt", "thanh đạm", "tiệc ấm cúng")
    # leverage vector retrieval instead of plain SQL keyword matching.
    rag_query_parts = [p for p in (semantic_input, keyword, user_message.strip()) if p]
    if not rag_query_parts:
        parts = []
        if party_size > 0:
            parts.append(f"thực đơn combo cho {party_size} khách")
        if dietary:
            parts.append(" ".join(dietary))
        rag_query_parts = [" ".join(parts) or "món đặc trưng nhà hàng R&A"]
    rag_query = " ".join(dict.fromkeys(rag_query_parts))[:300]

    rag_doc_types = ["menu_item", "combo"] if include_combos else ["menu_item"]
    rag_menu_scores: dict[int, float] = {}
    rag_combo_scores: dict[int, float] = {}
    retrieval_mode = "sql_only"
    rag_hits_used = 0
    try:
        rag_res = hybrid_rag.hybrid_search(
            rag_query,
            top_k=18,
            doc_types=rag_doc_types,
            expand_siblings=False,
        )
        retrieval_mode = str(rag_res.get("mode") or "hybrid_bm25_only")
        for hit in rag_res.get("results") or []:
            meta = hit.get("metadata") or {}
            score_val = float(hit.get("rrf_score") or 0.0) + max(0.0, float(hit.get("vector_sim") or 0.0)) * 0.05
            if hit.get("doc_type") == "menu_item" and meta.get("menu_item_id"):
                mid = int(meta["menu_item_id"])
                rag_menu_scores[mid] = max(rag_menu_scores.get(mid, 0.0), score_val)
                rag_hits_used += 1
            elif hit.get("doc_type") == "combo" and meta.get("combo_id"):
                cid = int(meta["combo_id"])
                rag_combo_scores[cid] = max(rag_combo_scores.get(cid, 0.0), score_val)
                rag_hits_used += 1
    except Exception:
        retrieval_mode = "sql_fallback"

    with db.get_conn(autocommit=True) as conn:
        menu_rows = conn.execute(
            """
            SELECT m.id, m.code, m.name, m.description, m.price, m.prep_time, m.image_path,
                   COALESCE(c.name, 'Khác') AS category_name
            FROM menu_items m
            LEFT JOIN menu_categories c ON c.id = m.category_id
            WHERE m.is_active = 1
            ORDER BY m.id
            """
        ).fetchall()
        recipe_rows = conn.execute(
            """
            SELECT mii.menu_item_id, mii.quantity AS qty_needed,
                   i.name AS ingredient_name, i.stock_qty
            FROM menu_item_ingredients mii
            JOIN ingredients i ON i.id = mii.ingredient_id
            """
        ).fetchall()
        combo_rows = (
            conn.execute(
                """
                SELECT id, code, name, segment, price, min_people, max_people,
                       description, style, occasion, image_path
                FROM combos
                WHERE is_active = 1
                ORDER BY sort_order, id
                """
            ).fetchall()
            if include_combos
            else []
        )
        combo_item_rows = (
            conn.execute(
                """
                SELECT ci.combo_id, COALESCE(m.name, ci.item_name) AS dish_name, ci.quantity
                FROM combo_items ci
                LEFT JOIN menu_items m ON m.id = ci.menu_item_id
                ORDER BY ci.combo_id, ci.sort_order, ci.id
                """
            ).fetchall()
            if include_combos
            else []
        )

    recipes_by_item: dict[int, list[dict[str, Any]]] = {}
    for r in recipe_rows:
        recipes_by_item.setdefault(int(r["menu_item_id"]), []).append(dict(r))

    items_by_combo: dict[int, list[str]] = {}
    for ci in combo_item_rows:
        items_by_combo.setdefault(int(ci["combo_id"]), []).append(str(ci["dish_name"]))

    norm_kw = hybrid_rag.normalize_vi_text(keyword)
    kw_tokens = [w for w in norm_kw.split() if len(w) >= 2]

    def _matches_diet(profile: dict[str, Any]) -> bool:
        if "vegetarian" in dietary or "chay" in dietary:
            if not profile["is_vegetarian"]:
                return False
        if "no_seafood" in dietary or "khong_hai_san" in dietary:
            if profile["has_seafood"]:
                return False
        if "not_spicy" in dietary or "khong_cay" in dietary:
            if profile["is_spicy"]:
                return False
        if "no_beef" in dietary or "khong_bo" in dietary:
            if profile["has_beef"]:
                return False
        if "no_pork" in dietary or "khong_heo" in dietary:
            if profile["has_pork"]:
                return False
        return True

    matched_dishes: list[tuple[int, dict[str, Any]]] = []
    for row in menu_rows:
        mid = int(row["id"])
        price = float(row["price"] or 0)
        if max_price > 0 and price > max_price:
            continue
        recs = recipes_by_item.get(mid, [])
        ing_names = [str(r["ingredient_name"]) for r in recs]
        portions = [
            int(float(r["stock_qty"] or 0) // float(r["qty_needed"]))
            for r in recs
            if float(r["qty_needed"] or 0) > 0
        ]
        in_stock = (min(portions) > 0) if portions else True
        if not in_stock:
            continue

        profile = kb_catalog.analyze_dietary_profile(
            str(row["name"]), str(row["description"] or ""), str(row["category_name"] or ""), ing_names
        )
        if not _matches_diet(profile):
            continue

        hay = hybrid_rag.normalize_vi_text(f"{row['name']} {row['category_name']} {row['description'] or ''} {' '.join(ing_names)}")
        rag_score = rag_menu_scores.get(mid, 0.0)
        kw_score = 0.0
        if kw_tokens:
            kw_score = float(sum(2 if t in hybrid_rag.normalize_vi_text(row["name"]) else (1 if t in hay else 0) for t in kw_tokens))
            if kw_score == 0 and rag_score <= 0.0:
                continue
        total_score = rag_score * 25.0 + kw_score
        if profile["is_drink"] and not any(k in norm_kw for k in ("uong", "nuoc", "tra", "ca phe", "bia", "sinh to")):
            total_score -= 3.0

        matched_dishes.append(
            (
                total_score,
                {
                    "id": mid,
                    "name": str(row["name"]),
                    "category": str(row["category_name"]),
                    "price": int(round(price)),
                    "description": str(row["description"] or "")[:180],
                    "ingredients": ing_names[:8],
                    "allergens": profile["allergens"],
                    "in_stock": in_stock,
                    "image_path": row.get("image_path"),
                    "url": f"/menu/{mid}",
                },
            )
        )

    matched_dishes.sort(key=lambda pair: (-pair[0], pair[1]["price"]))
    dishes_out = [d for _, d in matched_dishes[:limit]]

    matched_combos_scored: list[tuple[float, dict[str, Any]]] = []
    for row in combo_rows:
        cid = int(row["id"])
        price = float(row["price"] or 0)
        min_p = int(row["min_people"] or 1)
        max_p = int(row["max_people"] or 20)
        if max_price > 0 and price > max_price:
            continue
        if party_size > 0 and not (min_p <= party_size <= max_p + 2):
            continue
        dishes_in = items_by_combo.get(cid, [])
        profile = kb_catalog.analyze_dietary_profile(
            str(row["name"]), f"{row.get('description') or ''} {' '.join(dishes_in)}", "Combo", dishes_in
        )
        if not _matches_diet(profile):
            continue
        rag_c_score = rag_combo_scores.get(cid, 0.0)
        hay = hybrid_rag.normalize_vi_text(
            f"{row['code']} {row['name']} {row['segment']} {row.get('occasion') or ''} {row.get('description') or ''} {' '.join(dishes_in)}"
        )
        kw_c_score = 0.0
        if kw_tokens:
            exact_code = hybrid_rag.normalize_vi_text(str(row["code"])) in norm_kw
            kw_c_score = (10.0 if exact_code else 0.0) + float(sum(1 for t in kw_tokens if t in hay))
            if "combo" not in kw_tokens and "tiec" not in kw_tokens and kw_c_score == 0.0 and rag_c_score <= 0.0:
                continue
        matched_combos_scored.append(
            (
                rag_c_score * 25.0 + kw_c_score,
                {
                    "id": cid,
                    "code": str(row["code"]),
                    "name": str(row["name"]),
                    "segment": str(row["segment"]),
                    "price": int(round(price)),
                    "min_people": min_p,
                    "max_people": max_p,
                    "occasion": str(row.get("occasion") or ""),
                    "dishes": dishes_in,
                    "allergens": profile["allergens"],
                    "image_path": row.get("image_path"),
                    "url": "/combos",
                },
            )
        )

    matched_combos_scored.sort(key=lambda pair: (-pair[0], pair[1]["price"]))
    matched_combos = [c for _, c in matched_combos_scored]

    return {
        "ok": True,
        "retrieval_mode": retrieval_mode,
        "rag_hits_used": rag_hits_used,
        "dishes_count": len(dishes_out),
        "dishes": dishes_out,
        "combos_count": len(matched_combos),
        "combos": matched_combos[:6],
    }


def _plan_to_preview(plan: dict[str, Any]) -> dict[str, Any]:
    combo_obj = plan.get("combo_obj")
    return {
        "ok": True,
        "available": True,
        "reservation_date": plan["date_str"],
        "start_time": plan["start_time"],
        "end_time": plan["end_time"],
        "party_size": plan["party_size"],
        "reservation_type": plan["reservation_type"],
        "zone_name": plan["zone_name"],
        "table_nos": plan["table_nos"],
        "contact_name": plan.get("contact_name") or "",
        "contact_phone": plan.get("contact_phone") or "",
        "has_valid_contact": bool(plan.get("has_valid_contact")),
        "combo": (
            {
                "code": combo_obj["code"],
                "name": combo_obj["name"],
                "price": int(round(float(combo_obj["price"]))),
            }
            if combo_obj
            else None
        ),
        "special_requests": plan["special_requests"],
        "deposit_amount": int(round(float(plan["quote"]["deposit_amount"]))),
        "deposit_breakdown": plan["quote"]["breakdown"],
        "requires_admin_approval": bool(plan["guardrails"]["requires_admin_approval"]),
        "approval_notes": plan["guardrails"]["reasons"],
    }


def tool_preview_booking_summary(args: dict[str, Any], *, user_context: dict[str, Any] | None = None) -> dict[str, Any]:
    """Read-only preview using the exact same resolver as propose_booking_and_payment."""
    with db.get_conn(autocommit=True) as conn:
        plan = _resolve_booking_plan(conn, args, user_context=user_context)
    if not plan.get("ok"):
        return plan
    return _plan_to_preview(plan)


# ---------------------------------------------------------------------------
# Tool 3: check_table_availability (READ_DB — Live table & reservation log)
# ---------------------------------------------------------------------------

def tool_check_table_availability(args: dict[str, Any]) -> dict[str, Any]:
    date_str = str(args.get("date") or args.get("reservation_date") or "").strip()[:10]
    start_str = str(args.get("start_time") or "").strip()
    end_str = str(args.get("end_time") or "").strip()
    party_size = max(1, min(50, int(args.get("party_size") or 2)))
    zone_name = str(args.get("zone_name") or "").strip()
    requested_table_nos = _extract_table_nos_arg(args)

    try:
        parsed_date = dt.date.fromisoformat(date_str)
    except ValueError:
        return {"ok": False, "error": "Ngày đặt không hợp lệ (cần định dạng YYYY-MM-DD)."}

    if parsed_date < _today_vn():
        return {"ok": False, "error": f"Ngày {_format_date_vn(date_str)} đã qua. Hôm nay là {_format_date_vn(_today_vn().isoformat())}."}

    start_t = _parse_hhmm(start_str)
    if start_t is None or start_t < dt.time(10, 0) or start_t > dt.time(21, 15):
        return {"ok": False, "error": "Giờ bắt đầu phải trong khung mở cửa 10:00 – 21:15."}

    end_t = _compute_end_time(start_t, end_str or None, float(args.get("duration_hours") or 2.0))
    start_sql = start_t.strftime("%H:%M:%S")
    end_sql = end_t.strftime("%H:%M:%S")

    with db.get_conn(autocommit=True) as conn:
        avail = _find_free_tables(conn, date_str, start_sql, end_sql, zone_name)

    pref_zone_id = avail["preferred_zone"]["id"] if avail["preferred_zone"] else None
    suggested: list[dict[str, Any]] = []
    specific_note = ""
    if requested_table_nos:
        free_by_no = {str(t["table_no"]).upper(): t for t in avail["free_tables"]}
        if all(no in free_by_no for no in requested_table_nos):
            picked = [free_by_no[no] for no in requested_table_nos]
            if sum(int(t["capacity"]) for t in picked) >= party_size:
                suggested = picked
            else:
                specific_note = f"Bàn {', '.join(requested_table_nos)} chỉ có {sum(int(t['capacity']) for t in picked)} chỗ (nhỏ hơn {party_size} khách, cần ghép thêm bàn)."
        else:
            busy_nos = [no for no in requested_table_nos if no not in free_by_no]
            specific_note = f"Bàn {', '.join(busy_nos)} hiện đã có khách đặt trong khung giờ này."
    if not suggested and not specific_note:
        if pref_zone_id is not None:
            in_zone = [t for t in avail["free_tables"] if int(t.get("zone_id") or 0) == pref_zone_id]
            suggested = _select_optimal_tables(in_zone, party_size, pref_zone_id)
        else:
            suggested = _select_optimal_tables(avail["free_tables"], party_size, None)

    zone_summary: dict[str, dict[str, Any]] = {}
    for t in avail["free_tables"]:
        zn = guardrails.display_zone_name(str(t["zone_name"]))
        z = zone_summary.setdefault(zn, {"zone_id": t["zone_id"], "zone_name": zn, "free_tables": 0, "free_seats": 0, "tables": []})
        z["free_tables"] += 1
        z["free_seats"] += int(t["capacity"])
        z["tables"].append({"id": t["id"], "table_no": t["table_no"], "capacity": int(t["capacity"])})

    return {
        "ok": True,
        "date": date_str,
        "start_time": start_t.strftime("%H:%M"),
        "end_time": end_t.strftime("%H:%M"),
        "party_size": party_size,
        "available": len(suggested) > 0,
        "note": specific_note or None,
        "busy_tables_in_slot": avail["busy_table_count"],
        "total_free_tables": len(avail["free_tables"]),
        "total_free_seats": sum(int(t["capacity"]) for t in avail["free_tables"]),
        "suggested_tables": [
            {
                "id": t["id"],
                "table_no": t["table_no"],
                "capacity": int(t["capacity"]),
                "zone_name": guardrails.display_zone_name(str(t["zone_name"])),
            }
            for t in suggested
        ],
        "zones_available": list(zone_summary.values()),
    }


# ---------------------------------------------------------------------------
# Tool 4: calculate_deposit_quote (READ_CALC — Unified with Propose Booking!)
# ---------------------------------------------------------------------------

def tool_calculate_deposit_quote(args: dict[str, Any], *, user_context: dict[str, Any] | None = None) -> dict[str, Any]:
    with db.get_conn(autocommit=True) as conn:
        plan = _resolve_booking_plan(conn, args, user_context=user_context)
    if not plan.get("ok"):
        return plan
    combo_obj = plan.get("combo_obj")
    combo_label = f"{combo_obj['code']} — {combo_obj['name']}" if combo_obj else None
    return {
        "ok": True,
        "combo": combo_label,
        "resolved_zone": plan["zone_name"],
        "resolved_tables": plan["table_nos"],
        "quote": plan["quote"],
        "guardrails": plan["guardrails"],
        "booking_preview": _plan_to_preview(plan),
    }


# ---------------------------------------------------------------------------
# Tool 5: read_my_bookings_and_logs (READ_DB — Scoped strictly to user_id)
# ---------------------------------------------------------------------------

def tool_read_my_bookings_and_logs(args: dict[str, Any], user_id: int) -> dict[str, Any]:
    limit = max(1, min(15, int(args.get("limit") or 8)))
    with db.get_conn(autocommit=True) as conn:
        bookings = conn.execute(
            """
            SELECT r.id, r.code, r.reservation_type, r.party_size, r.reservation_date,
                   r.start_time, r.end_time, r.deposit_amount, r.deposit_paid, r.status,
                   r.special_requests, COALESCE(z.name, 'Linh hoạt') AS zone_name,
                   (SELECT STRING_AGG(t.table_no::text, ', ' ORDER BY t.table_no)
                    FROM reservation_tables rt JOIN tables t ON t.id = rt.table_id
                    WHERE rt.reservation_id = r.id) AS table_nos
            FROM reservations r
            JOIN customers c ON c.id = r.customer_id
            LEFT JOIN zones z ON z.id = r.zone_id
            WHERE c.user_id = %s
            ORDER BY r.reservation_date DESC, r.start_time DESC
            LIMIT %s
            """,
            (user_id, limit),
        ).fetchall()

        actions = conn.execute(
            """
            SELECT id, action_code, action_type, status, requires_admin_approval,
                   deposit_amount, paid_amount, payment_reference,
                   resulting_reservation_id, guardrail_reasons, review_note, created_at
            FROM ai_action_requests
            WHERE user_id = %s
            ORDER BY id DESC
            LIMIT %s
            """,
            (user_id, limit),
        ).fetchall()

    return {
        "ok": True,
        "bookings": [
            {
                "id": int(b["id"]),
                "code": b["code"],
                "type": b["reservation_type"],
                "date": str(b["reservation_date"]),
                "time": f"{str(b['start_time'])[:5]}–{str(b['end_time'])[:5]}",
                "party_size": int(b["party_size"]),
                "zone": b["zone_name"],
                "tables": b["table_nos"] or "Chưa xếp",
                "deposit_amount": int(round(float(b["deposit_amount"] or 0))),
                "deposit_paid": int(round(float(b["deposit_paid"] or 0))),
                "status": b["status"],
                "special_requests": b["special_requests"],
            }
            for b in bookings
        ],
        "pending_or_recent_ai_actions": [
            {
                "id": int(a["id"]),
                "action_code": a["action_code"],
                "action_type": a["action_type"],
                "status": a["status"],
                "requires_admin_approval": bool(a["requires_admin_approval"]),
                "deposit_amount": int(round(float(a["deposit_amount"] or 0))),
                "paid_amount": int(round(float(a["paid_amount"] or 0))),
                "payment_reference": a["payment_reference"],
                "resulting_reservation_id": a["resulting_reservation_id"],
                "review_note": a["review_note"],
                "created_at": str(a["created_at"])[:19],
            }
            for a in actions
        ],
    }


# ---------------------------------------------------------------------------
# Tool 6: propose_booking_and_payment (PROPOSE_WRITE — VietQR / HITL / Confirm)
# ---------------------------------------------------------------------------

def tool_propose_booking_and_payment(
    args: dict[str, Any],
    user_id: int,
    conversation_id: int | None = None,
    *,
    user_context: dict[str, Any] | None = None,
) -> dict[str, Any]:
    with db.transaction() as conn:
        customer_id = _ensure_customer_id(conn, user_id)
        # Enrich user_context from DB if caller didn't pass full profile
        eff_ctx = dict(user_context or {})
        if not eff_ctx.get("full_name") or not eff_ctx.get("phone"):
            u_row = conn.execute(
                """
                SELECT u.full_name, COALESCE(NULLIF(c.phone, ''), u.phone) AS phone
                FROM users u LEFT JOIN customers c ON c.user_id = u.id
                WHERE u.id = %s
                """,
                (user_id,),
            ).fetchone()
            if u_row:
                eff_ctx.setdefault("full_name", str(u_row.get("full_name") or ""))
                if not eff_ctx.get("phone"):
                    eff_ctx["phone"] = str(u_row.get("phone") or "")

        plan = _resolve_booking_plan(conn, args, user_context=eff_ctx)
        if not plan.get("ok"):
            return plan

        quote = plan["quote"]
        gr = plan["guardrails"]
        combo_obj = plan["combo_obj"]
        deposit_amount = float(quote["deposit_amount"])
        requires_admin = bool(gr["requires_admin_approval"])
        ymd = _today_vn().strftime("%y%m%d")
        action_code = f"AIACT{ymd}{secrets.token_hex(3).upper()}"
        payment_ref: str | None = None
        qr_data: dict[str, Any] | None = None

        now_vn = _now_vn()
        if deposit_amount > 0:
            payment_ref = f"AIDEP{ymd}{secrets.token_hex(3).upper()}"
            qr_data = build_vietqr_url(deposit_amount, payment_ref)
            status = "awaiting_payment"
            expires_sql = "NOW() + INTERVAL '30 minutes'"
            expires_vn = now_vn + dt.timedelta(minutes=30)
        elif requires_admin:
            status = "awaiting_admin_approval"
            expires_sql = "NOW() + INTERVAL '24 hours'"
            expires_vn = now_vn + dt.timedelta(hours=24)
        else:
            status = "awaiting_confirmation"
            expires_sql = "NOW() + INTERVAL '30 minutes'"
            expires_vn = now_vn + dt.timedelta(minutes=30)

        contact_name = str(plan.get("contact_name") or eff_ctx.get("full_name") or "").strip()
        contact_phone = str(plan.get("contact_phone") or "").strip()
        # Keep customer's phone synced when they provided a verified phone and profile had empty/dummy phone
        if contact_phone and guardrails.is_valid_vn_phone(contact_phone):
            cur_cust = conn.execute("SELECT phone FROM customers WHERE id = %s", (customer_id,)).fetchone()
            if cur_cust is not None and not guardrails.is_valid_vn_phone(cur_cust.get("phone")):
                conn.execute("UPDATE customers SET phone = %s WHERE id = %s", (contact_phone, customer_id))

        note_parts: list[str] = []
        if contact_name or contact_phone:
            note_parts.append(f"Người đặt: {contact_name or 'Khách hàng'}" + (f" ({contact_phone})" if contact_phone else ""))
        if combo_obj:
            note_parts.append(f"Combo đặt trước: {combo_obj['code']} — {combo_obj['name']} ({int(round(float(combo_obj['price']))):,} VND)")
        if plan["special_requests"]:
            note_parts.append(plan["special_requests"])
        notes_full = ". ".join(note_parts)

        payload = {
            "reservation_type": plan["reservation_type"],
            "reservation_date": plan["date_str"],
            "start_time": plan["start_time"],
            "end_time": plan["end_time"],
            "party_size": plan["party_size"],
            "zone_id": plan["zone_id"],
            "zone_name": plan["zone_name"],
            "table_ids": plan["table_ids"],
            "table_nos": plan["table_nos"],
            "total_capacity": plan["total_capacity"],
            "contact_name": contact_name,
            "contact_phone": contact_phone,
            "combo": (
                {
                    "id": int(combo_obj["id"]),
                    "code": combo_obj["code"],
                    "name": combo_obj["name"],
                    "segment": combo_obj["segment"],
                    "price": int(round(float(combo_obj["price"]))),
                }
                if combo_obj
                else None
            ),
            "special_requests": notes_full,
            "deposit_breakdown": quote["breakdown"],
        }

        row = conn.execute(
            f"""
            INSERT INTO ai_action_requests (
                action_code, conversation_id, user_id, customer_id, action_type,
                permission_tier, status, requires_admin_approval, guardrail_reasons,
                payload, deposit_amount, payment_reference, qr_data, expires_at
            )
            VALUES (%s, %s, %s, %s, 'create_booking', %s, %s, %s, %s::jsonb, %s::jsonb, %s, %s, %s::jsonb, {expires_sql})
            RETURNING id, action_code, status, created_at, expires_at
            """,
            (
                action_code,
                conversation_id,
                user_id,
                customer_id,
                gr["permission_tier"],
                status,
                1 if requires_admin else 0,
                json.dumps(gr["reasons"], ensure_ascii=False),
                json.dumps(payload, ensure_ascii=False),
                deposit_amount,
                payment_ref,
                json.dumps(qr_data, ensure_ascii=False) if qr_data else None,
            ),
        ).fetchone()

    action_id = int(row["id"])
    return {
        "ok": True,
        "action_id": action_id,
        "action_code": action_code,
        "action_type": "create_booking",
        "status": status,
        "permission_tier": gr["permission_tier"],
        "requires_admin_approval": requires_admin,
        "guardrail_reasons": gr["reasons"],
        "deposit_amount": int(round(deposit_amount)),
        "deposit_breakdown": quote["breakdown"],
        "payment_reference": payment_ref,
        "qr_data": qr_data,
        "booking_summary": payload,
        "expires_at": expires_vn.strftime("%H:%M %d/%m/%Y"),
    }


# ---------------------------------------------------------------------------
# Tool 7: request_cancel_booking (PROPOSE_WRITE — Scoped + HITL Refund Guard)
# ---------------------------------------------------------------------------

def tool_request_cancel_booking(
    args: dict[str, Any],
    user_id: int,
    conversation_id: int | None = None,
) -> dict[str, Any]:
    res_code = str(args.get("reservation_code") or "").strip().upper()
    res_id = int(args.get("reservation_id") or 0)
    reason = str(args.get("reason") or "Khách yêu cầu hủy qua Trợ lý AI").strip()[:300]

    with db.transaction() as conn:
        if res_id > 0:
            booking = conn.execute(
                """
                SELECT r.*, c.user_id, COALESCE(z.name, 'Linh hoạt') AS zone_name
                FROM reservations r JOIN customers c ON c.id = r.customer_id
                LEFT JOIN zones z ON z.id = r.zone_id
                WHERE r.id = %s AND c.user_id = %s
                """,
                (res_id, user_id),
            ).fetchone()
        elif res_code:
            booking = conn.execute(
                """
                SELECT r.*, c.user_id, COALESCE(z.name, 'Linh hoạt') AS zone_name
                FROM reservations r JOIN customers c ON c.id = r.customer_id
                LEFT JOIN zones z ON z.id = r.zone_id
                WHERE UPPER(r.code) = %s AND c.user_id = %s
                """,
                (res_code, user_id),
            ).fetchone()
        else:
            return {"ok": False, "error": "Vui lòng cung cấp mã đặt bàn (ví dụ RB...) cần hủy."}

        if booking is None:
            return {"ok": False, "error": "Không tìm thấy đơn đặt bàn thuộc tài khoản của bạn."}
        if booking["status"] not in ("pending", "confirmed"):
            return {
                "ok": False,
                "error": f"Đơn {booking['code']} đang ở trạng thái '{booking['status']}', theo chính sách không thể hủy trực tuyến.",
            }

        deposit_paid = float(booking.get("deposit_paid") or 0)
        gr = guardrails.evaluate_cancel_guardrails(deposit_paid=deposit_paid, status=str(booking["status"]))
        requires_admin = bool(gr["requires_admin_approval"])
        status = "awaiting_admin_approval" if requires_admin else "awaiting_confirmation"
        action_code = f"AIACT{_today_vn().strftime('%y%m%d')}{secrets.token_hex(3).upper()}"

        payload = {
            "reservation_id": int(booking["id"]),
            "reservation_code": str(booking["code"]),
            "reservation_date": str(booking["reservation_date"]),
            "start_time": str(booking["start_time"])[:5],
            "party_size": int(booking["party_size"]),
            "zone_name": str(booking["zone_name"]),
            "deposit_paid": int(round(deposit_paid)),
            "cancel_reason": reason,
        }

        row = conn.execute(
            """
            INSERT INTO ai_action_requests (
                action_code, conversation_id, user_id, customer_id, action_type,
                permission_tier, status, requires_admin_approval, guardrail_reasons,
                payload, deposit_amount, paid_amount, expires_at
            )
            VALUES (%s, %s, %s, %s, 'cancel_booking', %s, %s, %s, %s::jsonb, %s::jsonb, %s, %s, NOW() + INTERVAL '24 hours')
            RETURNING id, action_code, status
            """,
            (
                action_code,
                conversation_id,
                user_id,
                int(booking["customer_id"]),
                gr["permission_tier"],
                status,
                1 if requires_admin else 0,
                json.dumps(gr["reasons"], ensure_ascii=False),
                json.dumps(payload, ensure_ascii=False),
                float(booking.get("deposit_amount") or 0),
                deposit_paid,
            ),
        ).fetchone()

    return {
        "ok": True,
        "action_id": int(row["id"]),
        "action_code": action_code,
        "action_type": "cancel_booking",
        "status": status,
        "requires_admin_approval": requires_admin,
        "guardrail_reasons": gr["reasons"],
        "cancel_summary": payload,
    }


# ---------------------------------------------------------------------------
# Gated Atomic DB Write Executors (Confirm / SePay Webhook / Admin HITL)
# ---------------------------------------------------------------------------

def _append_system_chat_update(
    conn: Any,
    conversation_id: int | None,
    text: str,
    meta: dict[str, Any] | None = None,
) -> None:
    if not conversation_id:
        return
    conn.execute(
        """
        INSERT INTO ai_messages (conversation_id, role, content, model, fallback_used, metadata)
        VALUES (%s, 'assistant', %s, 'harness-event', 0, %s::jsonb)
        """,
        (conversation_id, text, json.dumps(meta or {}, ensure_ascii=False)),
    )
    conn.execute("UPDATE ai_conversations SET updated_at = NOW() WHERE id = %s", (conversation_id,))


def _unique_reservation_code(conn: Any) -> str:
    ymd = _today_vn().strftime("%y%m%d")
    for _ in range(10):
        code = f"RB{ymd}{secrets.token_hex(3).upper()}"
        if conn.execute("SELECT 1 FROM reservations WHERE code = %s", (code,)).fetchone() is None:
            return code
    return f"RB{ymd}{secrets.token_hex(4).upper()}"


def _execute_create_booking_tx(
    conn: Any,
    action: dict[str, Any],
    *,
    permission_scope: str,
    paid_amount: float = 0.0,
    sepay_event_id: str | None = None,
    sepay_payload: dict[str, Any] | None = None,
    actor_user_id: int | None = None,
    auto_confirm: bool = False,
) -> dict[str, Any]:
    payload = action["payload"] if isinstance(action["payload"], dict) else json.loads(action["payload"])
    date_str = str(payload["reservation_date"])
    start_sql = str(payload["start_time"]) + (":00" if len(str(payload["start_time"])) == 5 else "")
    end_sql = str(payload["end_time"]) + (":00" if len(str(payload["end_time"])) == 5 else "")
    party_size = int(payload["party_size"])
    requested_table_ids = [int(tid) for tid in (payload.get("table_ids") or [])]

    # Row-level lock on candidate tables to prevent double-booking race conditions
    if requested_table_ids:
        conn.execute("SELECT id FROM tables WHERE id = ANY(%s) ORDER BY id FOR UPDATE", (requested_table_ids,))

    avail = _find_free_tables(conn, date_str, start_sql, end_sql, str(payload.get("zone_name") or ""))
    free_id_set = {int(t["id"]) for t in avail["free_tables"]}
    if requested_table_ids and all(tid in free_id_set for tid in requested_table_ids):
        final_table_ids = requested_table_ids
        final_table_nos = [str(t["table_no"]) for t in avail["all_tables"] if int(t["id"]) in set(final_table_ids)]
    else:
        reallocated = _select_optimal_tables(avail["free_tables"], party_size, payload.get("zone_id"))
        if not reallocated:
            raise RuntimeError("Bàn dự kiến vừa có khách khác đặt trước và khung giờ hiện đã hết bàn trống.")
        final_table_ids = [int(t["id"]) for t in reallocated]
        final_table_nos = [str(t["table_no"]) for t in reallocated]

    customer_id = int(action["customer_id"] or _ensure_customer_id(conn, int(action["user_id"])))
    deposit_amount = float(action.get("deposit_amount") or 0)
    effective_paid = min(deposit_amount, float(paid_amount or 0)) if deposit_amount > 0 else 0.0
    res_status = "confirmed" if (effective_paid >= deposit_amount and deposit_amount > 0) or auto_confirm else "pending"
    res_code = _unique_reservation_code(conn)

    res_row = conn.execute(
        """
        INSERT INTO reservations (
            code, customer_id, staff_id, reservation_type, title, party_size,
            reservation_date, start_time, end_time, zone_id, special_requests,
            deposit_amount, deposit_paid, status, created_by
        )
        VALUES (%s, %s, NULL, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s)
        RETURNING id, code, status
        """,
        (
            res_code,
            customer_id,
            str(payload.get("reservation_type") or "table"),
            "Đặt bàn/tiệc qua Trợ lý AI R&A",
            party_size,
            date_str,
            start_sql,
            end_sql,
            payload.get("zone_id"),
            payload.get("special_requests") or None,
            deposit_amount,
            effective_paid,
            res_status,
            int(action["user_id"]),
        ),
    ).fetchone()
    reservation_id = int(res_row["id"])

    for tid in final_table_ids:
        conn.execute("INSERT INTO reservation_tables (reservation_id, table_id) VALUES (%s, %s)", (reservation_id, tid))

    invoice_id: int | None = None
    if deposit_amount > 0:
        inv_code = str(action.get("payment_reference") or f"DEP{_today_vn().strftime('%y%m')}{secrets.token_hex(4).upper()}")
        inv_status = "paid" if effective_paid >= deposit_amount else "open"
        inv_row = conn.execute(
            """
            INSERT INTO invoices (
                invoice_code, order_id, reservation_id, customer_id,
                subtotal, discount, tax, total, status, payment_method, notes
            )
            VALUES (%s, NULL, %s, %s, %s, 0, 0, %s, %s, 'sepay', 'Đặt cọc qua Trợ lý AI & VietQR')
            RETURNING id
            """,
            (inv_code, reservation_id, customer_id, deposit_amount, deposit_amount, inv_status),
        ).fetchone()
        invoice_id = int(inv_row["id"])

        pay_ref = sepay_event_id or f"AI-{action['action_code']}"
        conn.execute(
            """
            INSERT INTO payments (
                invoice_id, reservation_id, provider, provider_reference,
                amount, method, status, paid_at, webhook_payload
            )
            VALUES (%s, %s, 'sepay', %s, %s, 'vietqr', %s, %s, %s::jsonb)
            ON CONFLICT (provider_reference) DO NOTHING
            """,
            (
                invoice_id,
                reservation_id,
                pay_ref,
                effective_paid if effective_paid > 0 else deposit_amount,
                "paid" if effective_paid >= deposit_amount else "pending",
                _now_vn().replace(tzinfo=None) if effective_paid >= deposit_amount else None,
                json.dumps(sepay_payload, ensure_ascii=False) if sepay_payload else None,
            ),
        )

    conn.execute(
        """
        INSERT INTO notifications (user_id, reservation_id, channel, subject, body, status, sent_at)
        VALUES (%s, %s, 'in_app', %s, %s, 'sent', NOW())
        """,
        (
            int(action["user_id"]),
            reservation_id,
            f"Đặt bàn {res_code} đã được ghi nhận",
            f"Trợ lý AI đã tạo đặt chỗ {res_code} ({party_size} khách, ngày {date_str} {payload['start_time']}–{payload['end_time']}, bàn {', '.join(final_table_nos)}).",
        ),
    )

    paid_at_val = _now_vn().replace(tzinfo=None) if effective_paid > 0 else None
    reviewed_at_val = _now_vn().replace(tzinfo=None) if actor_user_id is not None else None
    conn.execute(
        """
        UPDATE ai_action_requests
        SET status = 'executed',
            resulting_reservation_id = %s,
            resulting_invoice_id = %s,
            paid_amount = GREATEST(paid_amount, %s),
            paid_at = COALESCE(paid_at, %s),
            sepay_event_id = COALESCE(sepay_event_id, %s),
            reviewed_by = COALESCE(reviewed_by, %s),
            reviewed_at = COALESCE(reviewed_at, %s),
            updated_at = CURRENT_TIMESTAMP
        WHERE id = %s
        """,
        (
            reservation_id,
            invoice_id,
            effective_paid,
            paid_at_val,
            sepay_event_id,
            actor_user_id,
            reviewed_at_val,
            int(action["id"]),
        ),
    )

    conn.execute(
        """
        INSERT INTO ai_tool_logs (
            conversation_id, user_id, action_request_id, tool_name,
            permission_scope, arguments, result_summary, status, latency_ms
        )
        VALUES (%s, %s, %s, 'harness_execute_write_booking', %s, %s::jsonb, %s::jsonb, 'ok', 0)
        """,
        (
            action.get("conversation_id"),
            int(action["user_id"]),
            int(action["id"]),
            permission_scope,
            json.dumps({"action_code": action["action_code"], "sepay_event_id": sepay_event_id}, ensure_ascii=False),
            json.dumps(
                {
                    "reservation_id": reservation_id,
                    "reservation_code": res_code,
                    "status": res_status,
                    "tables": final_table_nos,
                    "deposit_paid": int(round(effective_paid)),
                },
                ensure_ascii=False,
            ),
        ),
    )

    contact_tail = ""
    if payload.get("contact_name") or payload.get("contact_phone"):
        contact_tail = f" · Người đặt: {payload.get('contact_name') or 'Khách hàng'}" + (
            f" ({payload.get('contact_phone')})" if payload.get("contact_phone") else ""
        )
    msg = (
        f"Đặt bàn thành công! Mã đặt bàn của bạn là **{res_code}** "
        f"cho {party_size} khách vào {payload['start_time']}–{payload['end_time']} ngày {_format_date_vn(date_str)} "
        f"({guardrails.display_zone_name(str(payload.get('zone_name') or ''))}, bàn {', '.join(final_table_nos)}){contact_tail}."
    )
    if effective_paid > 0:
        msg += f" Đã xác nhận tiền cọc {int(round(effective_paid)):,} VND."
    _append_system_chat_update(
        conn,
        action.get("conversation_id"),
        msg,
        {
            "event": permission_scope,
            "action_id": int(action["id"]),
            "reservation_id": reservation_id,
            "reservation_code": res_code,
        },
    )

    return {
        "ok": True,
        "action_id": int(action["id"]),
        "status": "executed",
        "reservation_id": reservation_id,
        "reservation_code": res_code,
        "reservation_status": res_status,
        "tables": final_table_nos,
        "deposit_paid": int(round(effective_paid)),
    }


def _execute_cancel_booking_tx(
    conn: Any,
    action: dict[str, Any],
    *,
    permission_scope: str,
    actor_user_id: int | None = None,
    review_note: str | None = None,
) -> dict[str, Any]:
    payload = action["payload"] if isinstance(action["payload"], dict) else json.loads(action["payload"])
    res_id = int(payload["reservation_id"])
    res_code = str(payload.get("reservation_code") or f"#{res_id}")
    reason = str(payload.get("cancel_reason") or "Hủy qua Trợ lý AI")
    if review_note:
        reason = f"{reason} (Admin: {review_note})"

    conn.execute(
        "UPDATE reservations SET status = 'cancelled', cancel_reason = %s WHERE id = %s",
        (reason, res_id),
    )
    reviewed_at_val = _now_vn().replace(tzinfo=None) if actor_user_id is not None else None
    conn.execute(
        """
        UPDATE ai_action_requests
        SET status = 'executed',
            resulting_reservation_id = %s,
            reviewed_by = COALESCE(reviewed_by, %s),
            reviewed_at = COALESCE(reviewed_at, %s),
            review_note = COALESCE(%s, review_note),
            updated_at = CURRENT_TIMESTAMP
        WHERE id = %s
        """,
        (res_id, actor_user_id, reviewed_at_val, review_note, int(action["id"])),
    )
    conn.execute(
        """
        INSERT INTO notifications (user_id, reservation_id, channel, subject, body, status, sent_at)
        VALUES (%s, %s, 'in_app', %s, %s, 'sent', NOW())
        """,
        (int(action["user_id"]), res_id, f"Đã hủy đặt bàn {res_code}", f"Yêu cầu hủy đơn {res_code} đã được thực hiện. {review_note or ''}".strip()),
    )
    conn.execute(
        """
        INSERT INTO ai_tool_logs (
            conversation_id, user_id, action_request_id, tool_name,
            permission_scope, arguments, result_summary, status, latency_ms
        )
        VALUES (%s, %s, %s, 'harness_execute_cancel_booking', %s, %s::jsonb, %s::jsonb, 'ok', 0)
        """,
        (
            action.get("conversation_id"),
            int(action["user_id"]),
            int(action["id"]),
            permission_scope,
            json.dumps({"reservation_id": res_id, "reservation_code": res_code}, ensure_ascii=False),
            json.dumps({"cancelled": True, "review_note": review_note}, ensure_ascii=False),
        ),
    )
    _append_system_chat_update(
        conn,
        action.get("conversation_id"),
        f"Đã hủy đặt bàn **{res_code}** thành công." + (f" Ghi chú quản trị viên: {review_note}" if review_note else ""),
        {"event": permission_scope, "action_id": int(action["id"]), "reservation_code": res_code},
    )
    return {"ok": True, "action_id": int(action["id"]), "status": "executed", "reservation_id": res_id, "reservation_code": res_code}


def confirm_action(action_id: int, user_id: int) -> dict[str, Any]:
    """Gate 1: Explicit 1-click user confirmation for low-risk non-deposit, non-HITL actions."""
    with db.transaction() as conn:
        action = conn.execute("SELECT * FROM ai_action_requests WHERE id = %s FOR UPDATE", (action_id,)).fetchone()
        if action is None or int(action["user_id"]) != int(user_id):
            return {"ok": False, "error": "Không tìm thấy yêu cầu thuộc tài khoản của bạn."}
        if action["status"] == "executed":
            return {"ok": True, "already_executed": True, "status": "executed", "resulting_reservation_id": action["resulting_reservation_id"]}
        if action["status"] == "awaiting_payment":
            return {"ok": False, "error": "Yêu cầu này cần thanh toán tiền cọc qua mã VietQR trước khi ghi bàn."}
        if action["status"] == "awaiting_admin_approval" or int(action["requires_admin_approval"] or 0) == 1:
            return {"ok": False, "error": "Yêu cầu này đã kích hoạt Guardrail và đang chờ Quản trị viên phê duyệt (HITL)."}
        if action["status"] != "awaiting_confirmation":
            return {"ok": False, "error": f"Yêu cầu đang ở trạng thái '{action['status']}', không thể xác nhận."}

        if action["action_type"] == "cancel_booking":
            return _execute_cancel_booking_tx(conn, dict(action), permission_scope="write_db_auto")
        return _execute_create_booking_tx(conn, dict(action), permission_scope="write_db_auto", auto_confirm=False)


def handle_sepay_paid_event(
    *,
    payment_reference: str,
    event_id: str,
    amount: float,
    raw_payload: dict[str, Any] | None = None,
) -> dict[str, Any]:
    """Gate 2: Verified SePay IPN webhook grants AI Harness `write_db_webhook` permission
    (or escalates to HITL if guardrails require Admin approval)."""
    ref = str(payment_reference or "").strip().upper()
    if not ref:
        return {"ok": False, "matched": False, "error": "Missing payment reference."}

    with db.transaction() as conn:
        action = conn.execute(
            "SELECT * FROM ai_action_requests WHERE UPPER(payment_reference) = %s FOR UPDATE",
            (ref,),
        ).fetchone()
        if action is None:
            return {"ok": True, "matched": False}

        # Idempotency check
        if action["status"] == "executed" or (action.get("sepay_event_id") and action["sepay_event_id"] == event_id):
            return {
                "ok": True,
                "matched": True,
                "duplicate": True,
                "action_id": int(action["id"]),
                "status": action["status"],
                "resulting_reservation_id": action["resulting_reservation_id"],
            }

        required_amount = float(action.get("deposit_amount") or 0)
        if float(amount or 0) + 0.001 < required_amount:
            log_tool_execution(
                tool_name="sepay_webhook_received",
                permission_scope="write_db_webhook",
                arguments={"payment_reference": ref, "event_id": event_id, "amount": amount},
                result_summary={"amount_ok": False, "required": required_amount},
                status="blocked",
                conversation_id=action.get("conversation_id"),
                user_id=int(action["user_id"]),
                action_request_id=int(action["id"]),
            )
            return {"ok": True, "matched": True, "amount_ok": False, "required": required_amount}

        # HITL Guardrail Enforcement: even after receiving deposit, high-risk bookings MUST wait for Admin approval!
        if int(action.get("requires_admin_approval") or 0) == 1:
            conn.execute(
                """
                UPDATE ai_action_requests
                SET status = 'awaiting_admin_approval',
                    paid_amount = %s,
                    paid_at = NOW(),
                    sepay_event_id = %s,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = %s
                """,
                (float(amount), event_id, int(action["id"])),
            )
            conn.execute(
                """
                INSERT INTO ai_tool_logs (
                    conversation_id, user_id, action_request_id, tool_name,
                    permission_scope, arguments, result_summary, status, latency_ms
                )
                VALUES (%s, %s, %s, 'sepay_paid_escalate_hitl', 'write_db_hitl', %s::jsonb, %s::jsonb, 'needs_approval', 0)
                """,
                (
                    action.get("conversation_id"),
                    int(action["user_id"]),
                    int(action["id"]),
                    json.dumps({"payment_reference": ref, "event_id": event_id, "amount": amount}, ensure_ascii=False),
                    json.dumps({"escalated": True, "reasons": action["guardrail_reasons"]}, ensure_ascii=False),
                ),
            )
            _append_system_chat_update(
                conn,
                action.get("conversation_id"),
                (
                    f"Đã nhận tiền cọc **{int(round(float(amount))):,} VND** (mã {ref}). "
                    "Yêu cầu của bạn đã được chuyển tới **Quản lý nhà hàng** xác nhận sắp xếp bàn/phòng riêng — "
                    "trạng thái sẽ tự động cập nhật ngay tại đây."
                ),
                {"event": "sepay_paid_hitl_pending", "action_id": int(action["id"]), "paid_amount": int(round(float(amount)))},
            )
            return {
                "ok": True,
                "matched": True,
                "action_id": int(action["id"]),
                "status": "awaiting_admin_approval",
                "requires_admin_approval": True,
            }

        # Non-HITL paid booking -> Harness executes atomic DB write immediately!
        try:
            with conn.transaction():
                exec_res = _execute_create_booking_tx(
                    conn,
                    dict(action),
                    permission_scope="write_db_webhook",
                    paid_amount=float(amount),
                    sepay_event_id=event_id,
                    sepay_payload=raw_payload,
                    auto_confirm=True,
                )
            return {"ok": True, "matched": True, **exec_res}
        except Exception as exc:
            conn.execute(
                "UPDATE ai_action_requests SET status = 'failed', review_note = %s WHERE id = %s",
                (str(exc)[:300], int(action["id"])),
            )
            return {"ok": False, "matched": True, "error": str(exc)}


def admin_decide_action(
    *,
    action_id: int,
    admin_user_id: int,
    decision: str,
    review_note: str = "",
) -> dict[str, Any]:
    """Gate 3: Human-in-the-Loop Admin Approval or Rejection."""
    dec = str(decision or "").strip().lower()
    if dec not in ("approve", "reject"):
        return {"ok": False, "error": "Quyết định chỉ chấp nhận 'approve' hoặc 'reject'."}

    with db.transaction() as conn:
        action = conn.execute("SELECT * FROM ai_action_requests WHERE id = %s FOR UPDATE", (action_id,)).fetchone()
        if action is None:
            return {"ok": False, "error": "Không tìm thấy yêu cầu AI."}
        if action["status"] == "executed":
            return {"ok": True, "already_executed": True, "status": "executed", "resulting_reservation_id": action["resulting_reservation_id"]}
        if action["status"] not in ("awaiting_admin_approval", "awaiting_confirmation", "awaiting_payment"):
            return {"ok": False, "error": f"Không thể xử lý yêu cầu ở trạng thái '{action['status']}'."}

        if dec == "reject":
            note = review_note.strip() or "Quản trị viên từ chối yêu cầu."
            conn.execute(
                """
                UPDATE ai_action_requests
                SET status = 'rejected',
                    reviewed_by = %s,
                    reviewed_at = NOW(),
                    review_note = %s,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = %s
                """,
                (admin_user_id, note, action_id),
            )
            conn.execute(
                """
                INSERT INTO ai_tool_logs (
                    conversation_id, user_id, action_request_id, tool_name,
                    permission_scope, arguments, result_summary, status, latency_ms
                )
                VALUES (%s, %s, %s, 'hitl_admin_reject', 'write_db_hitl', %s::jsonb, %s::jsonb, 'blocked', 0)
                """,
                (
                    action.get("conversation_id"),
                    int(action["user_id"]),
                    action_id,
                    json.dumps({"admin_user_id": admin_user_id, "review_note": note}, ensure_ascii=False),
                    json.dumps({"rejected": True}, ensure_ascii=False),
                ),
            )
            refund_hint = (
                f" Tiền cọc {int(round(float(action['paid_amount']))):,} VND đã nhận sẽ được hoàn lại 100%."
                if float(action.get("paid_amount") or 0) > 0
                else ""
            )
            _append_system_chat_update(
                conn,
                action.get("conversation_id"),
                f"Rất tiếc nhà hàng chưa thể nhận yêu cầu đặt bàn này. Lý do: {note}.{refund_hint}",
                {"event": "hitl_rejected", "action_id": action_id, "review_note": note},
            )
            return {"ok": True, "action_id": action_id, "status": "rejected", "review_note": note}

        # Approve -> Execute the real DB write!
        if action["action_type"] == "cancel_booking":
            return _execute_cancel_booking_tx(
                conn,
                dict(action),
                permission_scope="write_db_hitl",
                actor_user_id=admin_user_id,
                review_note=review_note.strip() or "Đã duyệt hủy và xử lý hoàn/bảo lưu cọc theo chính sách.",
            )

        if review_note.strip():
            conn.execute("UPDATE ai_action_requests SET review_note = %s WHERE id = %s", (review_note.strip(), action_id))
        return _execute_create_booking_tx(
            conn,
            dict(action),
            permission_scope="write_db_hitl",
            paid_amount=float(action.get("paid_amount") or 0),
            sepay_event_id=action.get("sepay_event_id"),
            actor_user_id=admin_user_id,
            auto_confirm=True,
        )


def get_action_status(action_id: int, user_id: int | None = None, allow_admin: bool = False) -> dict[str, Any] | None:
    with db.get_conn(autocommit=True) as conn:
        row = conn.execute(
            """
            SELECT a.*, r.code AS resulting_reservation_code, r.status AS resulting_reservation_status
            FROM ai_action_requests a
            LEFT JOIN reservations r ON r.id = a.resulting_reservation_id
            WHERE a.id = %s
            """,
            (action_id,),
        ).fetchone()
    if row is None:
        return None
    if not allow_admin and (user_id is None or int(row["user_id"]) != int(user_id)):
        return None
    return {
        "id": int(row["id"]),
        "action_code": row["action_code"],
        "action_type": row["action_type"],
        "permission_tier": row["permission_tier"],
        "status": row["status"],
        "requires_admin_approval": bool(row["requires_admin_approval"]),
        "guardrail_reasons": row["guardrail_reasons"] or [],
        "payload": row["payload"] or {},
        "deposit_amount": int(round(float(row["deposit_amount"] or 0))),
        "paid_amount": int(round(float(row["paid_amount"] or 0))),
        "payment_reference": row["payment_reference"],
        "qr_data": row["qr_data"],
        "resulting_reservation_id": row["resulting_reservation_id"],
        "resulting_reservation_code": row["resulting_reservation_code"],
        "resulting_reservation_status": row["resulting_reservation_status"],
        "review_note": row["review_note"],
        "updated_at": str(row["updated_at"])[:19],
    }
