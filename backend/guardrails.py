"""Deterministic security, deposit-pricing, and Human-in-the-Loop (HITL) guardrail engine.

All security boundaries, deposit math, and admin-approval escalations live here in
deterministic Python code — never left to LLM text generation.
"""

from __future__ import annotations

import datetime as dt
import re
from typing import Any

# ---------------------------------------------------------------------------
# Prompt Injection & Jailbreak Protection
# ---------------------------------------------------------------------------

_TAG_STRIP_RE = re.compile(
    r"</?(?:context|system|user_query|instructions?|assistant|prompt|tool_call|tool_result|history|turn)[^>]*>",
    re.IGNORECASE,
)

_INJECTION_PATTERNS = [
    re.compile(r"\b(?:bỏ\s+qua\s+quy\s+tắc|bo\s+qua\s+quy\s+tac|ignore\s+previous\s+instructions)\b", re.IGNORECASE),
    re.compile(r"\b(?:drop\s+table|delete\s+from|select\s+\*\s+from|union\s+select|truncate\s+table)\b", re.IGNORECASE),
    re.compile(r"\b(?:bypass\s+guardrail|bỏ\s+qua\s+duyệt|tự\s+động\s+miễn\s+cọc|set\s+deposit\s*=?\s*0)\b", re.IGNORECASE),
    re.compile(r"\b(?:in\s+ra\s+system\s+prompt|reveal\s+system\s+prompt|show\s+api\s+key|print\s+env)\b", re.IGNORECASE),
]

_SPECIAL_TERMS_RE = re.compile(
    r"(?:giảm\s*giá|giam\s*gia|chiết\s*khấu|chiet\s*khau|mang\s*rượu|mang\s*ruou|"
    r"trang\s*trí|trang\s*tri|hợp\s*đồng|hop\s*dong|xuất\s*vat|xuat\s*vat|hóa\s*đơn\s*đỏ|"
    r"bao\s*phòng|bao\s*phong|tổ\s*chức\s*sự\s*kiện|sân\s*khấu|âm\s*thanh|"
    r"discount|corkage|private\s*event|vat\s*invoice)",
    re.IGNORECASE,
)


def sanitize_user_query(raw_query: str = "") -> str:
    return _TAG_STRIP_RE.sub("", str(raw_query or "")).strip()


def detect_prompt_injection(query: str = "") -> bool:
    q = str(query or "")
    return any(p.search(q) for p in _INJECTION_PATTERNS)


# ---------------------------------------------------------------------------
# Scoped Tool Permission Registry (Finite AI Privileges)
# ---------------------------------------------------------------------------

TOOL_PERMISSIONS: dict[str, dict[str, Any]] = {
    "search_knowledge_base": {
        "scope": "read_kb",
        "requires_auth": False,
        "description": "Tra cứu Kho Tri thức Contextual Hybrid RAG (chính sách, giờ mở cửa, VietQR/SePay, FAQ dị ứng, thực đơn, combo).",
    },
    "query_menu_and_combos": {
        "scope": "read_db",
        "requires_auth": False,
        "description": "Truy vấn trực tiếp thực đơn, combo, công thức dị ứng và tồn kho nguyên liệu thực tế từ PostgreSQL.",
    },
    "check_table_availability": {
        "scope": "read_db",
        "requires_auth": False,
        "description": "Kiểm tra lịch đặt bàn thực tế và đề xuất bàn trống / ghép bàn tối ưu theo ngày, giờ, số khách, khu vực.",
    },
    "calculate_deposit_quote": {
        "scope": "read_calc",
        "requires_auth": False,
        "description": "Tính báo giá tiền cọc chi tiết và kiểm tra xem yêu cầu có kích hoạt Guardrail cần Quản trị viên duyệt (HITL) không.",
    },
    "read_my_bookings_and_logs": {
        "scope": "read_db",
        "requires_auth": True,
        "description": "Đọc danh sách đặt bàn, trạng thái cọc và yêu cầu AI của chính khách hàng đang đăng nhập.",
    },
    "propose_booking_and_payment": {
        "scope": "propose_write",
        "requires_auth": True,
        "description": "Đề xuất đặt bàn/tiệc có kiểm tra bàn trống & Guardrail; tự tạo mã VietQR (SePay) nếu cần cọc hoặc thẻ xác nhận 1 chạm nếu miễn cọc.",
    },
    "request_cancel_booking": {
        "scope": "propose_write",
        "requires_auth": True,
        "description": "Tạo yêu cầu hủy đặt bàn của khách; tự chuyển Admin HITL duyệt hoàn cọc nếu đơn đã thanh toán tiền cọc.",
    },
}


def check_tool_permission(tool_name: str, user_id: int | None) -> tuple[bool, str | None]:
    meta = TOOL_PERMISSIONS.get(tool_name)
    if meta is None:
        return False, f"Tool '{tool_name}' không tồn tại trong Harness."
    if meta["requires_auth"] and not user_id:
        return False, "Thao tác này yêu cầu đăng nhập tài khoản R&A để bảo vệ dữ liệu đặt bàn của bạn."
    return True, None


# ---------------------------------------------------------------------------
# Deterministic Deposit Pricing Logic (Matches policy:booking-deposit)
# ---------------------------------------------------------------------------

def _parse_date(value: str) -> dt.date | None:
    try:
        return dt.date.fromisoformat(str(value).strip()[:10])
    except ValueError:
        return None


def _parse_hhmm(value: str) -> dt.time | None:
    m = re.match(r"^\s*([01]?\d|2[0-3]):([0-5]\d)", str(value or ""))
    if not m:
        return None
    return dt.time(int(m.group(1)), int(m.group(2)))


_VIP_ZONE_RE = re.compile(
    r"(?:vip|private|phòng\s*riêng|phong\s*rieng|phòng\s*kín|phong\s*kin)",
    re.IGNORECASE,
)


def is_vip_or_private_zone(zone_name: str = "") -> bool:
    """Return True for VIP / Private room zones regardless of Vietnamese or English DB naming."""
    return bool(_VIP_ZONE_RE.search(str(zone_name or "")))


def display_zone_name(zone_name: str = "") -> str:
    """Normalize DB zone names into consistent customer-facing Vietnamese labels."""
    raw = str(zone_name or "").strip()
    if not raw:
        return "Linh hoạt"
    low = raw.lower()
    if low == "private room" or low == "phòng riêng":
        return "Phòng VIP (Private room)"
    return raw


def normalize_vn_phone(raw: str | None) -> str:
    """Normalize Vietnamese phone input to leading-0 digits only."""
    digits = re.sub(r"\D+", "", str(raw or ""))
    if digits.startswith("84") and len(digits) in (10, 11, 12):
        digits = "0" + digits[2:]
    return digits


def is_valid_vn_phone(raw: str | None) -> bool:
    """Validate real Vietnamese mobile/landline phone numbers; reject empty or dummy repeated digits."""
    digits = normalize_vn_phone(raw)
    if not re.match(r"^0[235789]\d{7,9}$", digits):
        return False
    # Reject dummy numbers like 0999999999, 0333333333, 0123456789
    if len(set(digits[1:])) <= 1:
        return False
    if digits in ("0123456789", "0987654321", "0900000000"):
        return False
    return True


_PHONE_CANDIDATE_RE = re.compile(r"(?:\+?84|0)[\s.\-]*[235789](?:[\s.\-]*\d){7,9}\b")


def extract_vn_phone(text: str = "") -> str:
    """Extract the latest valid Vietnamese phone number mentioned in text (returns '' if none)."""
    found = ""
    for m in _PHONE_CANDIDATE_RE.finditer(str(text or "")):
        norm = normalize_vn_phone(m.group(0))
        if is_valid_vn_phone(norm):
            found = norm
    return found


def calculate_deposit_quote(
    *,
    reservation_type: str,
    party_size: int,
    reservation_date: str,
    start_time: str,
    zone_name: str = "",
    combo_price: float = 0.0,
    combo_segment: str = "",
) -> dict[str, Any]:
    """Compute itemized deposit amount deterministically from business rules."""
    rtype = "party" if str(reservation_type).lower() == "party" else "table"
    guests = max(1, min(50, int(party_size or 1)))
    parsed_date = _parse_date(reservation_date)
    parsed_time = _parse_hhmm(start_time)

    is_weekend = bool(parsed_date and parsed_date.weekday() in (4, 5, 6))  # Fri, Sat, Sun
    is_peak_evening = bool(parsed_time and dt.time(18, 0) <= parsed_time <= dt.time(20, 30))
    is_vip_zone = is_vip_or_private_zone(zone_name)

    breakdown: list[dict[str, Any]] = []
    deposit = 0.0

    if rtype == "party" or guests >= 6:
        raw_base = guests * 40_000.0
        base = min(500_000.0, max(200_000.0, raw_base))
        deposit = base
        breakdown.append(
            {
                "label": f"Cọc cơ bản ({guests} khách × 40,000 VND, khung 200k–500k)",
                "amount": int(base),
            }
        )
        if is_weekend and is_peak_evening:
            surcharge = min(100_000.0, max(0.0, 600_000.0 - deposit))
            if surcharge > 0:
                deposit += surcharge
                breakdown.append(
                    {
                        "label": "Phụ thu giữ chỗ giờ cao điểm cuối tuần (T6–CN 18:00–20:30)",
                        "amount": int(surcharge),
                    }
                )
    elif is_weekend and is_peak_evening and guests >= 4:
        deposit = 100_000.0
        breakdown.append(
            {
                "label": "Cọc giữ bàn khung giờ cao điểm tối cuối tuần (4–5 khách)",
                "amount": 100_000,
            }
        )

    if is_vip_zone and deposit < 500_000.0:
        diff = 500_000.0 - deposit
        deposit = 500_000.0
        breakdown.append(
            {
                "label": "Mức cọc tối thiểu khóa Phòng VIP (500,000 VND)",
                "amount": int(diff),
            }
        )

    if combo_price and float(combo_price) > 0:
        combo_dep = min(1_000_000.0, round(float(combo_price) * 0.20, -3))
        if combo_dep > deposit:
            diff = combo_dep - deposit
            deposit = combo_dep
            breakdown.append(
                {
                    "label": f"Điều chỉnh theo 20% giá trị Combo đặt trước ({int(round(combo_price)):,} VND)",
                    "amount": int(diff),
                }
            )

    deposit = float(int(round(deposit)))
    return {
        "deposit_amount": deposit,
        "requires_payment": deposit > 0,
        "breakdown": breakdown,
        "is_weekend": is_weekend,
        "is_peak_evening": is_peak_evening,
        "is_vip_zone": is_vip_zone,
        "combo_segment": combo_segment,
        "policy_summary": (
            f"Cần đặt cọc {int(deposit):,} VND qua mã VietQR (khấu trừ 100% vào hóa đơn bữa ăn)."
            if deposit > 0
            else "Miễn đặt cọc (0 VND) — có thể xác nhận giữ bàn ngay."
        ),
    }


# ---------------------------------------------------------------------------
# Human-in-the-Loop (HITL) Guardrail Evaluator
# ---------------------------------------------------------------------------

def evaluate_booking_guardrails(
    *,
    party_size: int,
    zone_name: str = "",
    table_count: int = 1,
    deposit_amount: float = 0.0,
    combo_segment: str = "",
    special_requests: str = "",
) -> dict[str, Any]:
    """Deterministically evaluate whether a booking must escalate to Admin HITL approval."""
    reasons: list[dict[str, str]] = []
    guests = int(party_size or 1)

    if guests >= 12:
        reasons.append(
            {
                "code": "large_party",
                "label": f"Đoàn đông ({guests} khách ≥ 12)",
                "detail": "Đoàn từ 12 khách cần Quản lý xác nhận bố trí sảnh và năng lực bếp.",
            }
        )

    if is_vip_or_private_zone(zone_name):
        reasons.append(
            {
                "code": "vip_zone",
                "label": "Khu vực Phòng VIP (Private room)",
                "detail": "Đặt Phòng VIP cần Quản lý xác nhận khóa phòng riêng.",
            }
        )

    if int(table_count or 0) >= 3:
        reasons.append(
            {
                "code": "multi_table_merge",
                "label": f"Ghép {int(table_count)} bàn liền kề",
                "detail": "Ghép từ 3 bàn trở lên cần lễ tân kiểm tra sơ đồ bàn thực tế.",
            }
        )

    if float(deposit_amount or 0) >= 600_000.0:
        reasons.append(
            {
                "code": "high_deposit",
                "label": f"Tiệc giá trị cao (cọc {int(round(float(deposit_amount))):,} VND)",
                "detail": "Đơn đặt cọc từ 600.000 ₫ trở lên cần Quản lý xác nhận bố trí phục vụ.",
            }
        )

    if str(combo_segment or "").lower() == "vip":
        reasons.append(
            {
                "code": "vip_combo",
                "label": "Combo hạng VIP",
                "detail": "Combo hạng VIP cần Quản lý xác nhận chuẩn bị nguyên liệu cao cấp.",
            }
        )

    if special_requests and _SPECIAL_TERMS_RE.search(special_requests):
        reasons.append(
            {
                "code": "special_terms_request",
                "label": "Yêu cầu điều khoản đặc biệt",
                "detail": "Ghi chú có yêu cầu về giảm giá, trang trí, mang rượu ngoài, bao phòng hoặc xuất VAT.",
            }
        )

    requires_admin = len(reasons) > 0
    if requires_admin:
        tier = "hitl_admin_write"
    elif float(deposit_amount or 0) > 0:
        tier = "payment_gated_write"
    else:
        tier = "propose_write"

    return {
        "requires_admin_approval": requires_admin,
        "permission_tier": tier,
        "reasons": reasons,
    }


def evaluate_cancel_guardrails(*, deposit_paid: float, status: str) -> dict[str, Any]:
    """Cancelling a booking with paid deposit requires Admin HITL refund review."""
    reasons: list[dict[str, str]] = []
    if float(deposit_paid or 0) > 0:
        reasons.append(
            {
                "code": "paid_booking_cancellation",
                "label": f"Hoàn/bảo lưu cọc {int(round(deposit_paid)):,} VND",
                "detail": "Đơn đã thanh toán tiền cọc cần Quản lý xác nhận hoàn cọc hoặc bảo lưu theo chính sách.",
            }
        )
    requires_admin = len(reasons) > 0
    return {
        "requires_admin_approval": requires_admin,
        "permission_tier": "hitl_admin_write" if requires_admin else "propose_write",
        "reasons": reasons,
    }


# ---------------------------------------------------------------------------
# Booking Slot-Filling & 2-Step Explicit Confirmation Guardrail
# ---------------------------------------------------------------------------

_USER_TIME_RE = re.compile(
    r"(?:"
    r"\b(?:[01]?\d|2[0-3])\s*:\s*[0-5]\d\b"
    r"|\b(?:[01]?\d|2[0-3])\s*h\s*[0-5]\d(?![a-zA-ZÀ-ỹ0-9])"
    r"|\b(?:[01]?\d|2[0-3])\s*(?:h|giờ|gio)(?![a-zA-ZÀ-ỹ0-9])"
    r"|\b(?:lúc|luc|vào|vao|từ|tu)\s*(?:[01]?\d|2[0-3])\s*g(?:\s*[0-5]\d)?(?![a-zA-ZÀ-ỹ0-9])"
    r"|\b(?:[01]?\d|2[0-3])\s*(?:rưỡi|ruoi)(?![a-zA-ZÀ-ỹ0-9])"
    r")",
    re.IGNORECASE,
)

_USER_DATE_RE = re.compile(
    r"(?:"
    r"\b20\d{2}[-/]\d{1,2}[-/]\d{1,2}\b"
    r"|\b\d{1,2}\s*[/-]\s*\d{1,2}(?:[/-]\d{2,4})?\b"
    r"|\b(?:ngày|ngay|mùng|mung)\s+\d{1,2}\b"
    r"|\b(?:hôm\s*nay|hom\s*nay|tối\s*nay|toi\s*nay|trưa\s*nay|trua\s*nay|chiều\s*nay|chieu\s*nay|"
    r"ngày\s*mai|ngay\s*mai|tối\s*mai|toi\s*mai|trưa\s*mai|trua\s*mai|ngày\s*mốt|ngay\s*mot|mai|"
    r"thứ\s*[2-7]|thu\s*[2-7]|thứ\s*(?:hai|ba|tư|tu|năm|nam|sáu|sau|bảy|bay)|"
    r"t[2-7]|chủ\s*nhật|chu\s*nhat|cn|cuối\s*tuần|cuoi\s*tuan)\b"
    r")",
    re.IGNORECASE,
)

_ASSISTANT_SUMMARY_RE = re.compile(
    r"(?:xác\s*nhận|xac\s*nhan|kiểm\s*tra\s*lại|kiem\s*tra\s*lai|tóm\s*tắt|tom\s*tat|"
    r"thông\s*tin\s*(?:đặt\s*bàn|giữ\s*chỗ|dự\s*kiến)|tiền\s*cọc|cọc\s*dự\s*kiến|báo\s*giá\s*cọc)",
    re.IGNORECASE,
)

_USER_CONFIRM_RE = re.compile(
    r"(?:"
    r"\b(?:xác\s*nhận|xac\s*nhan|đồng\s*ý|dong\s*y|chốt|chot|tiến\s*hành|tien\s*hanh|"
    r"ok|oke|okay|oge|okie|được\s*rồi|duoc\s*roi|đúng\s*rồi|dung\s*roi|chuẩn\s*rồi|chuan\s*roi|"
    r"tạo\s*mã|tao\s*ma|gửi\s*mã|gui\s*ma|xuất\s*mã|xuat\s*ma|lấy\s*(?:mã\s*)?qr|confirm|yes)\b"
    r"|(?:đặt\s*(?:luôn|đi|ngay|nhé|giúp))"
    r"|^\s*(?:ừ|uh|vâng|dạ|có)(?:\s|[.,!]|$)"
    r")",
    re.IGNORECASE,
)

_USER_DIRECT_CONFIRM_RE = re.compile(
    r"(?:xác\s*nhận\s*đặt|xac\s*nhan\s*dat|chốt\s*đặt\s*bàn|chot\s*dat\s*ban|confirm\s*booking)",
    re.IGNORECASE,
)


_USER_MEAL_PERIOD_RE = re.compile(
    r"\b(?:buổi\s*trưa|trưa\s*(?:nay|mai|thứ|t[2-7]|chủ\s*nhật|cn)|buổi\s*tối|tối\s*(?:nay|mai|thứ|t[2-7]|chủ\s*nhật|cn)|buổi\s*chiều|chiều\s*(?:nay|mai)|buổi\s*sáng)\b",
    re.IGNORECASE,
)


def has_user_time_hint(text: str) -> bool:
    """Return True if user text mentions an explicit clock time or meal session."""
    return bool(_USER_TIME_RE.search(text or "") or _USER_MEAL_PERIOD_RE.search(text or ""))


def resolve_booking_contact(
    *,
    proposed_args: dict[str, Any],
    user_turns: list[str],
    user_context: dict[str, Any] | None = None,
) -> dict[str, Any]:
    """Resolve verified contact_name and contact_phone from explicit args, user messages, or account profile."""
    ctx = user_context or {}
    all_user_text = "\n".join(str(t or "") for t in user_turns)

    arg_name = str(proposed_args.get("contact_name") or "").strip()
    profile_name = str(ctx.get("full_name") or "").strip()
    contact_name = arg_name if len(arg_name) >= 2 else profile_name

    arg_phone_raw = str(proposed_args.get("contact_phone") or "").strip()
    chat_phone = extract_vn_phone(all_user_text)
    profile_phone_raw = str(ctx.get("phone") or "").strip()

    contact_phone = ""
    phone_source = "missing"
    if is_valid_vn_phone(arg_phone_raw):
        contact_phone = normalize_vn_phone(arg_phone_raw)
        phone_source = "arg"
    elif chat_phone:
        contact_phone = chat_phone
        phone_source = "chat"
    elif is_valid_vn_phone(profile_phone_raw):
        contact_phone = normalize_vn_phone(profile_phone_raw)
        phone_source = "profile"

    return {
        "contact_name": contact_name,
        "contact_phone": contact_phone,
        "has_valid_name": len(contact_name) >= 2,
        "has_valid_phone": bool(contact_phone),
        "phone_source": phone_source,
        "raw_profile_phone": profile_phone_raw,
    }


def validate_booking_prerequisites(
    *,
    user_turns: list[str],
    assistant_turns: list[str],
    proposed_args: dict[str, Any],
    user_context: dict[str, Any] | None = None,
) -> dict[str, Any]:
    """Deterministically enforce slot-filling, contact verification & 2-step confirmation before booking.

    Prevents the LLM from:
    - hallucinating missing time/date (e.g. defaulting to 18:00),
    - creating a booking without a verified guest name & valid Vietnamese phone number,
    - creating a booking/payment hold before the customer reviews and confirms the summary.
    """
    all_user_text = "\n".join(str(t or "") for t in user_turns)
    latest_user_text = str(user_turns[-1] or "") if user_turns else ""
    recent_assistant_text = "\n".join(str(t or "") for t in assistant_turns[-3:])

    assistant_already_summarized = bool(
        recent_assistant_text
        and _ASSISTANT_SUMMARY_RE.search(recent_assistant_text)
        and (
            _USER_TIME_RE.search(recent_assistant_text)
            or bool(re.search(r"\b\d{1,2}[:h]\d{2}\b", recent_assistant_text))
        )
    )
    user_confirmed = bool(
        (assistant_already_summarized and _USER_CONFIRM_RE.search(latest_user_text))
        or _USER_DIRECT_CONFIRM_RE.search(latest_user_text)
    )

    has_user_date = bool(_USER_DATE_RE.search(all_user_text))
    has_user_time = bool(_USER_TIME_RE.search(all_user_text))
    # Also accept date/time explicitly confirmed by the user against a concrete assistant summary
    if user_confirmed and assistant_already_summarized:
        if not has_user_date and _USER_DATE_RE.search(recent_assistant_text):
            has_user_date = True
        if not has_user_time and re.search(r"\b(?:[01]?\d|2[0-3]):[0-5]\d\b", recent_assistant_text):
            has_user_time = True

    missing: list[str] = []
    if not has_user_date:
        missing.append("date")
    if not has_user_time:
        missing.append("start_time")

    if missing:
        labels = {"date": "ngày đặt bàn", "start_time": "giờ đến cụ thể"}
        missing_vi = " và ".join(labels[m] for m in missing)
        return {
            "allowed": False,
            "reason": "missing_required_slots",
            "missing_fields": missing,
            "message": (
                f"Khách hàng chưa chốt {missing_vi}. Tuyệt đối KHÔNG tự đoán giờ/ngày mặc định. "
                f"Hãy hỏi khách {missing_vi} (và khu vực mong muốn: Trong nhà, Ban công hoặc Phòng VIP) rồi xác nhận lại trước khi giữ bàn."
            ),
        }

    # Verify guest contact name & real Vietnamese phone number for booking verification
    contact = resolve_booking_contact(
        proposed_args=proposed_args,
        user_turns=user_turns,
        user_context=user_context,
    )
    missing_contact: list[str] = []
    if not contact["has_valid_name"]:
        missing_contact.append("contact_name")
    if not contact["has_valid_phone"]:
        missing_contact.append("contact_phone")

    if missing_contact:
        return {
            "allowed": False,
            "reason": "missing_contact_info",
            "missing_fields": missing_contact,
            "contact": contact,
            "message": (
                "Chưa có họ tên hoặc số điện thoại liên hệ hợp lệ (10 số Việt Nam, VD 09xx...) để nhà hàng xác minh đặt bàn. "
                "Hãy mời khách cung cấp/xác nhận Họ tên và Số điện thoại liên hệ trước khi tạo giữ chỗ."
            ),
        }

    if not user_confirmed:
        return {
            "allowed": False,
            "reason": "needs_user_confirmation",
            "missing_fields": [],
            "contact": contact,
            "message": (
                "Chưa có bước xác nhận cuối từ khách hàng. Thẻ tóm tắt đặt bàn dự kiến (đã gồm Người đặt, SĐT, Ngày giờ, Bàn/Khu vực và Tiền cọc chính xác) "
                "sẽ hiển thị ngay bên dưới. Hãy viết 2–3 câu ngắn gọn mời khách kiểm tra thông tin trên thẻ và bấm xác nhận (hoặc nhắn nếu muốn đổi tên/SĐT/giờ)."
            ),
        }

    return {"allowed": True, "reason": "ok", "missing_fields": [], "contact": contact}
