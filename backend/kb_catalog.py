"""Canonical Knowledge Base catalog generator for R&A Restaurant.

Combines:
1. Live database entities (menu_items + recipes/stock, combos + combo_items, zones + tables)
2. Structured operational policy & FAQ Markdown documents (booking/deposit/cancel,
   opening hours, VietQR/SePay payment guide, allergy/dietary FAQ, AI HITL guardrails).

Zero mockups: all dishes, prices, combos, recipes, and table capacities are read live
from PostgreSQL.
"""

from __future__ import annotations

import hashlib
import re
from typing import Any

import db

# ---------------------------------------------------------------------------
# Allergen / dietary inference from actual dish recipes & descriptions
# ---------------------------------------------------------------------------

_SEAFOOD_TERMS = (
    "hải sản", "tôm", "cua", "ghẹ", "mực", "nghêu", "sò", "ốc", "hàu",
    "bạch tuộc", "cá ", "cá,", "cá lóc", "cá hồi", "cá tầm", "cá lăng",
    "cá bống", "nước mắm", "mắm tôm", "mắm ruốc", "bào ngư",
)
_SHELLFISH_TERMS = ("tôm", "cua", "ghẹ", "mực", "nghêu", "sò", "ốc", "hàu", "bào ngư", "hải sản")
_MEAT_TERMS = (
    "thịt", "bò", "heo", "lợn", "gà", "vịt", "dê", "sườn", "chả", "nem",
    "lạp xưởng", "xúc xích", "ba chỉ", "nạm", "gầu", "bắp bò", "xương bò", "xương heo",
)
_BEEF_TERMS = ("bò", "bắp bò", "nạm", "gầu", "xương bò", "thịt bò")
_PORK_TERMS = ("heo", "lợn", "sườn", "ba chỉ", "chả lụa", "giò", "mỡ hành", "thịt băm")
_SPICY_TERMS = ("cay", "ớt", "sa tế", "tiêu xanh", "lẩu thái", "bún bò huế")
_NUT_TERMS = ("đậu phộng", "lạc", "mè", "vừng", "hạt điều")


def sha256_hex(text: str) -> str:
    return hashlib.sha256(str(text or "").encode("utf-8")).hexdigest()


def analyze_dietary_profile(name: str, description: str, category: str, ingredients: list[str]) -> dict[str, Any]:
    blob = f"{name} {description} {category} {' '.join(ingredients)}".lower()
    has_shellfish = any(t in blob for t in _SHELLFISH_TERMS)
    has_seafood = has_shellfish or any(t in blob for t in _SEAFOOD_TERMS)
    has_beef = any(t in blob for t in _BEEF_TERMS)
    has_pork = any(t in blob for t in _PORK_TERMS)
    has_meat = has_beef or has_pork or any(t in blob for t in _MEAT_TERMS)
    is_spicy = any(t in blob for t in _SPICY_TERMS) and "không cay" not in blob
    has_nuts = any(t in blob for t in _NUT_TERMS)
    is_drink = any(k in category.lower() for k in ("đồ uống", "nước", "trà", "cà phê"))
    is_vegetarian = (not has_meat and not has_seafood and not is_drink) or ("chay" in blob and not has_meat and not has_shellfish)

    allergens: list[str] = []
    if has_shellfish:
        allergens.append("hải sản / giáp xác")
    elif has_seafood:
        allergens.append("cá / nước mắm")
    if has_nuts:
        allergens.append("đậu phộng / mè")

    tags: list[str] = []
    if is_vegetarian:
        tags.append("ăn chay")
    if not is_spicy:
        tags.append("không cay")
    else:
        tags.append("có vị cay")
    if not has_seafood:
        tags.append("không hải sản")
    if not has_beef:
        tags.append("không thịt bò")
    if not has_pork:
        tags.append("không thịt heo")

    return {
        "has_seafood": has_seafood,
        "has_shellfish": has_shellfish,
        "has_meat": has_meat,
        "has_beef": has_beef,
        "has_pork": has_pork,
        "is_spicy": is_spicy,
        "has_nuts": has_nuts,
        "is_vegetarian": is_vegetarian,
        "is_drink": is_drink,
        "allergens": allergens,
        "dietary_tags": tags,
    }


def split_markdown_sections(markdown: str, fallback_title: str) -> list[dict[str, Any]]:
    """Split a Markdown document by ## headings into coherent sections."""
    lines = markdown.strip().splitlines()
    sections: list[dict[str, Any]] = []
    current_title = fallback_title
    buf: list[str] = []

    for line in lines:
        m = re.match(r"^##\s+(.+)$", line.strip())
        if m:
            body = "\n".join(buf).strip()
            if body:
                sections.append({"section_title": current_title, "content": body})
            current_title = m.group(1).strip()
            buf = []
        else:
            buf.append(line)

    tail = "\n".join(buf).strip()
    if tail:
        sections.append({"section_title": current_title, "content": tail})

    if not sections:
        sections.append({"section_title": fallback_title, "content": markdown.strip()})
    return sections


def _static_policy_documents(zones: list[dict[str, Any]], tables: list[dict[str, Any]]) -> list[dict[str, Any]]:
    """Build structured operational policy, opening-hours, payment, allergy FAQ & guardrail docs."""
    zone_lines = []
    for z in zones:
        z_tables = [t for t in tables if t.get("zone_id") == z["id"]]
        total_seats = sum(int(t.get("capacity") or 0) for t in z_tables)
        caps = sorted({int(t.get("capacity") or 0) for t in z_tables})
        cap_str = ", ".join(f"{c} ghế" for c in caps) if caps else "linh hoạt"
        z_label = "Phòng VIP (Private room)" if z["name"].lower() == "private room" else z["name"]
        zone_lines.append(
            f"- **{z_label}**: {z.get('description') or 'Không gian nhà hàng R&A'} "
            f"({len(z_tables)} bàn, tổng sức chứa {total_seats} khách; cỡ bàn: {cap_str})."
        )
    zones_md = "\n".join(zone_lines) if zone_lines else "- Khu vực Trong nhà, Ban công và Phòng VIP (Private room)."

    total_all_seats = sum(int(t.get("capacity") or 0) for t in tables)

    return [
        {
            "id": "policy:booking-deposit",
            "doc_type": "policy",
            "source_table": None,
            "source_id": None,
            "title": "Chính sách Đặt bàn, Đặt tiệc, Tiền cọc & Hủy bàn",
            "category": "Chính sách Đặt bàn",
            "metadata": {"slug": "booking-deposit", "canonical": True},
            "content_markdown": (
                "## 1. Hình thức đặt bàn thường và đặt tiệc\n"
                "Nhà hàng R&A hỗ trợ 2 hình thức đặt chỗ trực tuyến hoặc trực tiếp qua Trợ lý AI:\n"
                "- **Đặt bàn thường (table)**: Phù hợp nhóm nhỏ từ 1 đến 5 khách dùng bữa hàng ngày.\n"
                "- **Đặt tiệc / đoàn đông (party)**: Phù hợp sinh nhật, liên hoan, tiếp khách, họp mặt gia đình từ 6 khách trở lên hoặc có đặt trước Combo.\n"
                "- Thời lượng mỗi lượt đặt bàn tiêu chuẩn là 2 giờ (có thể chọn khung giờ từ 10:00 đến 21:30).\n"
                "- Nếu số khách vượt sức chứa 1 bàn đơn, hệ thống tự động đề xuất ghép các bàn trống liền kề trong cùng khu vực.\n\n"
                "## 2. Biểu phí đặt cọc tự động theo quy mô và khung giờ\n"
                "Để đảm bảo giữ bàn và chuẩn bị nguyên liệu tươi, nhà hàng áp dụng biểu phí đặt cọc minh bạch:\n"
                "- **Bàn thường 1–3 khách (mọi khung giờ) và 4–5 khách ngoài giờ cao điểm cuối tuần**: Miễn đặt cọc (**0 VND**).\n"
                "- **Bàn thường 4–5 khách vào khung giờ cao điểm tối cuối tuần (Thứ 6 – Chủ Nhật, 18:00 – 20:30)**: Đặt cọc giữ chỗ **100,000 VND**.\n"
                "- **Đặt tiệc hoặc nhóm từ 6 khách trở lên**: **40,000 VND / khách**, tối thiểu **200,000 VND**, tối đa **500,000 VND**.\n"
                "- **Phụ thu giữ chỗ giờ cao điểm tối cuối tuần (T6–CN 18:00–20:30) cho nhóm từ 6 khách**: Cộng thêm **100,000 VND** (tổng tối đa **600,000 VND**).\n"
                "- **Khu vực Phòng VIP (Private room)**: Không phụ thu phí phòng, áp dụng tiền cọc tối thiểu **500,000 VND** để khóa phòng riêng (khấu trừ 100% vào hóa đơn).\n"
                "- **Đặt trước Combo tiệc**: Tối thiểu **20% giá trị combo** (hoặc theo mức cọc số khách/Phòng VIP, lấy mức cao hơn, tối đa **1,000,000 VND**).\n"
                "- Khi đặt bàn cần xác minh **Họ tên và Số điện thoại liên hệ hợp lệ** (10 số Việt Nam) để nhà hàng xác nhận và liên hệ khi cần.\n"
                "- Toàn bộ tiền cọc sẽ được khấu trừ 100% vào hóa đơn thanh toán cuối bữa ăn.\n\n"
                "## 3. Chính sách giữ bàn, đổi giờ và hủy đặt chỗ\n"
                "- Nhà hàng giữ bàn tối đa **15 phút** kể từ giờ hẹn; nếu đến trễ vui lòng báo trước cho lễ tân hoặc nhắn Trợ lý AI.\n"
                "- **Hủy trước giờ hẹn từ 24 giờ trở lên**: Hoàn lại **100%** tiền cọc.\n"
                "- **Hủy trước giờ hẹn từ 6 đến dưới 24 giờ**: Bảo lưu 100% tiền cọc trong 30 ngày cho lần đặt kế tiếp, hoặc hoàn 50% tiền cọc.\n"
                "- **Hủy sát giờ (dưới 6 giờ) hoặc không đến (no-show)**: Tiền cọc không được hoàn lại do bếp đã chuẩn bị nguyên liệu.\n"
                "- Đơn đã nhận bàn (`seated`) hoặc đã hoàn thành (`completed`) không thể hủy trực tuyến.\n"
                "- Mọi yêu cầu hủy đơn đã đóng tiền cọc (`deposit_paid > 0`) sẽ được chuyển sang Quản trị viên duyệt hoàn cọc (Human-in-the-Loop)."
            ),
        },
        {
            "id": "policy:opening-hours",
            "doc_type": "hours",
            "source_table": None,
            "source_id": None,
            "title": "Giờ mở cửa, Không gian khu vực & Tiện ích nhà hàng R&A",
            "category": "Thông tin Nhà hàng",
            "metadata": {"slug": "opening-hours", "canonical": True, "total_seats": total_all_seats},
            "content_markdown": (
                "## 1. Giờ mở cửa và khung giờ cao điểm\n"
                "- **Giờ mở cửa**: **10:00 – 22:00** tất cả các ngày trong tuần (Thứ 2 đến Chủ Nhật, bao gồm ngày lễ).\n"
                "- **Nhận khách và gọi món cuối (Last order)**: **21:15**.\n"
                "- **Khung giờ cao điểm**: Bữa trưa **11:30 – 13:30** và bữa tối **18:00 – 20:30** (đặc biệt Thứ 6, Thứ 7, Chủ Nhật nên đặt bàn trước tối thiểu 2–4 giờ).\n\n"
                "## 2. Không gian, khu vực và sức chứa hiện tại\n"
                f"Tổng sức chứa toàn nhà hàng hiện có **{len(tables)} bàn** ({total_all_seats} khách), chia thành các khu vực:\n"
                f"{zones_md}\n\n"
                "## 3. Tiện ích đi kèm và dịch vụ tiệc\n"
                "- Miễn phí ghế ăn trẻ em, Wi-Fi tốc độ cao và khu vực gửi xe máy/ô tô.\n"
                "- Hỗ trợ xuất hóa đơn VAT điện tử cho tiệc công ty/doanh nghiệp (vui lòng ghi chú khi đặt tiệc để Quản trị viên xác nhận).\n"
                "- Nhu cầu trang trí sinh nhật, bao phòng riêng, đặt thực đơn riêng hoặc mang rượu ngoài cần được Quản lý phê duyệt trước (áp dụng quy trình Human-in-the-Loop)."
            ),
        },
        {
            "id": "policy:payment-sepay",
            "doc_type": "payment",
            "source_table": None,
            "source_id": None,
            "title": "Hướng dẫn Thanh toán VietQR & Đối soát Tự động SePay",
            "category": "Thanh toán & VietQR",
            "metadata": {"slug": "payment-sepay", "canonical": True},
            "content_markdown": (
                "## 1. Quy trình đặt cọc qua mã VietQR và SePay tự động\n"
                "- Khi đặt tiệc hoặc đặt bàn có tiền cọc qua Trợ lý AI hoặc trang Đặt bàn, hệ thống tự động tạo **mã VietQR** hiển thị đúng số tiền và nội dung chuyển khoản.\n"
                "- Khách mở ứng dụng ngân hàng bất kỳ, quét mã VietQR và **giữ nguyên nội dung chuyển khoản** (chứa mã đối soát dạng `AIDEP...` hoặc `DEP...`).\n"
                "- Ngay khi giao dịch thành công, cổng **SePay Webhook** sẽ gửi thông báo biến động số dư (xác thực chữ ký API Key / HMAC-SHA256) về hệ thống R&A trong vòng **5 – 15 giây**.\n"
                "- Hệ thống tự động đối soát, ghi nhận thanh toán chống trùng lặp (`sepay_webhook_logs`) và kích hoạt Trợ lý AI xác nhận đặt bàn chính thức vào cơ sở dữ liệu.\n\n"
                "## 2. Thanh toán tại quầy và xử lý sự cố chuyển khoản\n"
                "- Ngoài VietQR/SePay, khách hàng có thể thanh toán hóa đơn bữa ăn tại quầy bằng tiền mặt, chuyển khoản ngân hàng hoặc quét QR.\n"
                "- Nếu khách chuyển khoản thiếu số tiền cọc hoặc ghi sai nội dung mã `AIDEP...`/`DEP...`, giao dịch vẫn được lưu log đối soát; vui lòng liên hệ lễ tân kèm ảnh biên lai để xác nhận thủ công.\n"
                "- Hệ thống đảm bảo tính idempotent (chống cộng tiền 2 lần) nếu ngân hàng gửi lại cùng một sự kiện giao dịch."
            ),
        },
        {
            "id": "policy:allergy-faq",
            "doc_type": "faq",
            "source_table": None,
            "source_id": None,
            "title": "FAQ Dị ứng Thực phẩm, Ăn chay & Khẩu vị Đặc biệt",
            "category": "FAQ Dị ứng & Khẩu vị",
            "metadata": {"slug": "allergy-faq", "canonical": True},
            "content_markdown": (
                "## 1. Dị ứng hải sản và giáp xác (tôm, cua, ghẹ, mực, nghêu, sò, hàu)\n"
                "- Các món hải sản, lẩu Thái, gỏi ngó sen tôm thịt, nem hải sản và nước chấm truyền thống tại R&A có thể chứa tôm, cua, mực, nghêu, sò, hàu hoặc nước mắm.\n"
                "- Khi khách báo dị ứng hải sản/giáp xác, Trợ lý AI sẽ tự động lọc bỏ toàn bộ món có thành phần hải sản từ công thức định lượng thực tế (`menu_item_ingredients`) và ưu tiên các món thịt gà, thịt bò, thịt heo, rau củ.\n"
                "- Khách dị ứng nước mắm có thể ghi chú \"không dùng nước mắm, đổi sang nước tương/muối tiêu\" để bếp chế biến riêng.\n\n"
                "## 2. Thực đơn ăn chay, kiêng thịt bò/heo và món cho trẻ nhỏ / người lớn tuổi\n"
                "- **Ăn chay**: Nhà hàng có các món rau xào, đậu hũ, nấm, gỏi/salad chay và cháo thanh đạm (không thịt, không hải sản).\n"
                "- **Kiêng thịt bò hoặc thịt heo**: Hệ thống tự động loại trừ các món có nguyên liệu bò hoặc heo theo đúng công thức món ăn.\n"
                "- **Trẻ nhỏ & khách không ăn cay**: Bếp có thể điều chỉnh tách ớt/sa tế ra chén riêng; các món hấp, nướng mật ong, cháo, canh thanh, cơm chiên và gà quay rất phù hợp cho trẻ nhỏ và người lớn tuổi.\n\n"
                "## 3. Dị ứng đậu phộng, mè, gluten và lưu ý chế biến chéo\n"
                "- Một số món gỏi, bún trộn và nước chấm có sử dụng đậu phộng rang hoặc mè — khách dị ứng hạt vui lòng thông báo trước để bếp không rắc hạt.\n"
                "- Lưu ý an toàn: Bếp nhà hàng R&A chế biến đa dạng món Việt trên cùng khu bếp nên có thể tồn tại nguy cơ nhiễm chéo vi lượng (cross-contamination); với trường hợp sốc phản vệ/dị ứng nặng, vui lòng thông báo trực tiếp cho quản lý khi đặt bàn."
            ),
        },
        {
            "id": "policy:ai-guardrails-hitl",
            "doc_type": "policy",
            "source_table": None,
            "source_id": None,
            "title": "Quyền hạn Trợ lý AI & Cơ chế Phê duyệt Quản trị viên (Human-in-the-Loop)",
            "category": "Chính sách AI & Guardrails",
            "metadata": {"slug": "ai-guardrails-hitl", "canonical": True},
            "content_markdown": (
                "## 1. Các quyền tự động hữu hạn của Trợ lý AI R&A\n"
                "Trợ lý AI R&A hoạt động theo mô hình Agentic Harness với quyền hạn phân tầng rõ ràng:\n"
                "- **Quyền Đọc (READ)**: Tra cứu Kho Tri thức (Contextual Hybrid RAG), truy vấn thực đơn/combo/tồn kho thực tế, kiểm tra lịch bàn trống và đọc lịch sử đặt bàn của chính người dùng đang đăng nhập.\n"
                "- **Quyền Đề xuất & Tạo mã cọc (PROPOSE)**: Tính báo giá cọc minh bạch và sinh mã VietQR.\n"
                "- **Quyền Ghi dữ liệu có điều kiện (GATED WRITE)**: Chỉ được phép ghi đơn đặt bàn vào cơ sở dữ liệu khi (a) bàn thường miễn cọc được khách bấm nút Xác nhận trực tiếp, hoặc (b) nhận sự kiện thanh toán hợp lệ từ SePay Webhook, và không vi phạm bất kỳ quy tắc Guardrail nào.\n\n"
                "## 2. Các trường hợp Guardrail bắt buộc Quản trị viên duyệt (Human-in-the-Loop)\n"
                "Hệ thống tự động chuyển yêu cầu sang hàng đợi phê duyệt của Quản trị viên (`/admin/ai-approvals`) nếu rơi vào một trong các trường hợp rủi ro cao:\n"
                "- Đoàn đông từ **12 khách trở lên**.\n"
                "- Yêu cầu đặt **Phòng VIP**.\n"
                "- Cần **ghép từ 3 bàn trở lên** trong cùng khung giờ.\n"
                "- Tiền cọc cao từ **600,000 VND trở lên** hoặc đặt **Combo phân khúc VIP**.\n"
                "- Có yêu cầu đặc biệt về **giảm giá, chiết khấu, mang rượu ngoài, trang trí sự kiện, bao phòng hoặc hợp đồng/xuất VAT**.\n"
                "- Yêu cầu **hủy đặt bàn đã đóng tiền cọc** (cần quản trị viên duyệt hoàn cọc/bảo lưu)."
            ),
        },
    ]


def build_live_catalog() -> list[dict[str, Any]]:
    """Read live menu items, combos, recipes, stock, zones & tables from PostgreSQL
    and combine with structured policy documents into canonical KB documents."""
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
                   i.name AS ingredient_name, i.unit, i.stock_qty, i.min_stock, i.expiry_date
            FROM menu_item_ingredients mii
            JOIN ingredients i ON i.id = mii.ingredient_id
            ORDER BY mii.menu_item_id, i.name
            """
        ).fetchall()

        combo_rows = conn.execute(
            """
            SELECT id, code, name, segment, price, min_people, max_people,
                   description, style, occasion, image_path
            FROM combos
            WHERE is_active = 1
            ORDER BY sort_order, id
            """
        ).fetchall()

        combo_item_rows = conn.execute(
            """
            SELECT ci.combo_id, COALESCE(m.name, ci.item_name) AS dish_name,
                   ci.quantity, ci.note
            FROM combo_items ci
            LEFT JOIN menu_items m ON m.id = ci.menu_item_id
            ORDER BY ci.combo_id, ci.sort_order, ci.id
            """
        ).fetchall()

        zones = conn.execute("SELECT id, name, description FROM zones WHERE is_active = 1 ORDER BY id").fetchall()
        tables = conn.execute(
            "SELECT id, zone_id, table_no, capacity, location FROM tables WHERE is_active = 1 ORDER BY zone_id, table_no"
        ).fetchall()

    recipes_by_item: dict[int, list[dict[str, Any]]] = {}
    for r in recipe_rows:
        recipes_by_item.setdefault(int(r["menu_item_id"]), []).append(dict(r))

    items_by_combo: dict[int, list[dict[str, Any]]] = {}
    for ci in combo_item_rows:
        items_by_combo.setdefault(int(ci["combo_id"]), []).append(dict(ci))

    docs: list[dict[str, Any]] = []

    # 1. Operational policies, hours, payment guide, allergy FAQ & guardrails
    for pdoc in _static_policy_documents(zones, tables):
        pdoc["content_hash"] = sha256_hex(pdoc["title"] + "\n" + pdoc["content_markdown"])
        docs.append(pdoc)

    # 2. Live menu items (enriched with real recipe ingredients & stock availability)
    for row in menu_rows:
        mid = int(row["id"])
        name = str(row["name"]).strip()
        category = str(row["category_name"] or "Thực đơn").strip()
        price = float(row["price"] or 0)
        desc = str(row["description"] or "").strip()
        prep = row.get("prep_time")
        recipes = recipes_by_item.get(mid, [])
        ing_names = [str(r["ingredient_name"]) for r in recipes]

        # Compute max portions from live inventory
        if recipes:
            portions_list = [
                int(float(r["stock_qty"] or 0) // float(r["qty_needed"]))
                for r in recipes
                if float(r["qty_needed"] or 0) > 0
            ]
            max_portions = min(portions_list) if portions_list else 50
            in_stock = max_portions > 0
        else:
            max_portions = 50
            in_stock = True

        profile = analyze_dietary_profile(name, desc, category, ing_names)
        ing_line = f"Nguyên liệu định lượng: {', '.join(ing_names)}." if ing_names else ""
        allergen_line = (
            f"Lưu ý dị ứng: chứa {', '.join(profile['allergens'])}."
            if profile["allergens"]
            else "Lưu ý dị ứng: không chứa hải sản giáp xác hay hạt phổ biến."
        )
        prep_line = f"Thời gian chế biến dự kiến: ~{int(prep)} phút." if prep else ""
        stock_line = (
            f"Tình trạng kho: Còn phục vụ (ước tính đủ {min(max_portions, 99)}+ phần)."
            if in_stock
            else "Tình trạng kho: Tạm hết nguyên liệu."
        )
        body_parts = [
            f"Món: {name} | Nhóm: {category} | Giá: {int(round(price)):,} VND.",
            desc,
            ing_line,
            allergen_line,
            f"Phù hợp chế độ: {', '.join(profile['dietary_tags'])}.",
            prep_line,
            stock_line,
        ]
        markdown = "\n".join(p for p in body_parts if p)
        docs.append(
            {
                "id": f"menu:item:{mid}",
                "doc_type": "menu_item",
                "source_table": "menu_items",
                "source_id": mid,
                "title": name,
                "category": f"Thực đơn · {category}",
                "content_markdown": markdown,
                "metadata": {
                    "menu_item_id": mid,
                    "code": row.get("code"),
                    "price": price,
                    "category_name": category,
                    "image_path": row.get("image_path"),
                    "prep_time": prep,
                    "ingredients": ing_names,
                    "in_stock": in_stock,
                    "max_portions": max_portions,
                    **profile,
                },
                "content_hash": sha256_hex(f"{name}|{price}|{category}|{markdown}"),
            }
        )

    # 3. Live combos (with full dish list, people range, occasion & segment)
    segment_labels = {"medium": "Tầm trung", "premium": "Cao cấp", "vip": "VIP"}
    for row in combo_rows:
        cid = int(row["id"])
        code = str(row["code"] or f"COMBO{cid:02d}").strip()
        name = str(row["name"]).strip()
        segment = str(row["segment"] or "medium")
        price = float(row["price"] or 0)
        min_p = int(row["min_people"] or 1)
        max_p = int(row["max_people"] or 10)
        desc = str(row["description"] or "").strip()
        style = str(row["style"] or "").strip()
        occasion = str(row["occasion"] or "").strip()
        dishes = items_by_combo.get(cid, [])
        dish_list_str = ", ".join(
            f"{d['dish_name']}" + (f" x{d['quantity']}" if int(d.get("quantity") or 1) > 1 else "")
            for d in dishes
        )
        profile = analyze_dietary_profile(name, f"{desc} {dish_list_str}", "Combo", [d["dish_name"] for d in dishes])

        body_parts = [
            f"Combo: {code} — {name} | Phân khúc: {segment_labels.get(segment, segment)} | Giá: {int(round(price)):,} VND.",
            f"Phù hợp {min_p}–{max_p} người (~{int(round(price / max(1, max_p))):,} VND/người).",
            f"Phong cách: {style}. Dịp phù hợp: {occasion}." if (style or occasion) else "",
            desc,
            f"Các món trong combo: {dish_list_str}." if dish_list_str else "",
            (
                f"Lưu ý dị ứng combo: có thành phần {', '.join(profile['allergens'])}."
                if profile["allergens"]
                else "Lưu ý dị ứng combo: không có hải sản giáp xác."
            ),
        ]
        markdown = "\n".join(p for p in body_parts if p)
        docs.append(
            {
                "id": f"combo:{cid}",
                "doc_type": "combo",
                "source_table": "combos",
                "source_id": cid,
                "title": f"{code} — {name}",
                "category": f"Combo · {segment_labels.get(segment, segment)}",
                "content_markdown": markdown,
                "metadata": {
                    "combo_id": cid,
                    "code": code,
                    "name": name,
                    "segment": segment,
                    "price": price,
                    "min_people": min_p,
                    "max_people": max_p,
                    "occasion": occasion,
                    "style": style,
                    "image_path": row.get("image_path"),
                    "dishes": [d["dish_name"] for d in dishes],
                    **profile,
                },
                "content_hash": sha256_hex(f"{code}|{name}|{price}|{markdown}"),
            }
        )

    return docs
