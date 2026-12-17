"""Gemini-backed menu recommendation with an offline rule-based fallback.

The service never exposes the API key to the browser.  The PHP app calls this
service server-side; the key is read only from GEMINI_API_KEY in the backend
environment (or the project .env when running locally).

Customers only type free text, so the number of guests, the budget and dietary
restrictions are read from the question itself (and from earlier turns of the
same conversation).  Explicit values sent by the caller still win, which keeps
the internal test harness working.
"""

from __future__ import annotations

import json
import logging
import os
import re
import sys
import time
import unicodedata
import urllib.error
import urllib.request
from pathlib import Path
from typing import Any

sys.path.insert(0, str(Path(__file__).resolve().parent))

import rag

logger = logging.getLogger("ai_service")
_API_BASE = "https://generativelanguage.googleapis.com/v1beta"


# --------------------------------------------------------------------------
# Configuration (read at call time so a redeploy with new env always applies)
# --------------------------------------------------------------------------

def _env(name: str, default: str = "") -> str:
    value = os.getenv(name, "")
    value = value.strip().strip('"').strip("'").strip()
    return value or default


def api_key() -> str:
    # GOOGLE_API_KEY is the name used by Google's own SDKs; accept it too.
    return _env("GEMINI_API_KEY") or _env("GOOGLE_API_KEY")


def model_name() -> str:
    return _env("GEMINI_MODEL", "gemini-3.5-flash-lite")


def fallback_model_name() -> str:
    return _env("GEMINI_FALLBACK_MODEL", "gemini-3.5-flash")


def deepseek_api_key() -> str:
    return _env("DEEPSEEK_API_KEY")


def deepseek_model_name() -> str:
    return _env("DEEPSEEK_MODEL", "deepseek-chat")


def deepseek_base_url() -> str:
    return _env("DEEPSEEK_BASE_URL", "https://api.deepseek.com").rstrip("/")


def chat_model_name() -> str:
    return deepseek_model_name() if deepseek_api_key() else model_name()


# --------------------------------------------------------------------------
# Gemini client
# --------------------------------------------------------------------------

class GeminiError(RuntimeError):
    def __init__(self, message: str, status: int | None = None) -> None:
        super().__init__(message)
        self.status = status


def _post_json(url: str, payload: dict[str, Any], key: str, timeout: float = 30) -> dict[str, Any]:
    request = urllib.request.Request(
        url,
        data=json.dumps(payload, ensure_ascii=False).encode("utf-8"),
        headers={"Content-Type": "application/json", "x-goog-api-key": key},
        method="POST",
    )
    try:
        with urllib.request.urlopen(request, timeout=timeout) as response:
            return json.loads(response.read().decode("utf-8"))
    except urllib.error.HTTPError as exc:
        body = ""
        try:
            body = exc.read().decode("utf-8", "replace")
            body = json.loads(body).get("error", {}).get("message", body)
        except Exception:
            pass
        raise GeminiError(f"HTTP {exc.code}: {str(body)[:300]}", exc.code) from exc
    except urllib.error.URLError as exc:
        raise GeminiError(f"network error: {exc.reason}") from exc
    except TimeoutError as exc:
        raise GeminiError("timeout") from exc


def _post_deepseek_json(payload: dict[str, Any], key: str, timeout: float = 30) -> dict[str, Any]:
    url = f"{deepseek_base_url()}/chat/completions"
    request = urllib.request.Request(
        url,
        data=json.dumps(payload, ensure_ascii=False).encode("utf-8"),
        headers={"Content-Type": "application/json", "Authorization": f"Bearer {key}"},
        method="POST",
    )
    try:
        with urllib.request.urlopen(request, timeout=timeout) as response:
            return json.loads(response.read().decode("utf-8"))
    except urllib.error.HTTPError as exc:
        body = ""
        try:
            body = exc.read().decode("utf-8", "replace")
            body = json.loads(body).get("error", {}).get("message", body)
        except Exception:
            pass
        raise GeminiError(f"DeepSeek HTTP {exc.code}: {str(body)[:300]}", exc.code) from exc
    except urllib.error.URLError as exc:
        raise GeminiError(f"DeepSeek network error: {exc.reason}") from exc
    except TimeoutError as exc:
        raise GeminiError("DeepSeek timeout") from exc


def _extract_text(data: dict[str, Any]) -> str:
    candidates = data.get("candidates") or []
    if not candidates:
        reason = (data.get("promptFeedback") or {}).get("blockReason")
        raise GeminiError(f"no candidates (blockReason={reason})")
    parts = (candidates[0].get("content") or {}).get("parts") or []
    text = "".join(str(p.get("text", "")) for p in parts if not p.get("thought"))
    text = text.strip()
    if not text:
        raise GeminiError(f"empty answer (finishReason={candidates[0].get('finishReason')})")
    return text


def _generate(system: str, contents: list[dict[str, Any]], key: str, model: str, timeout: float = 30) -> str:
    if model.startswith("deepseek") or (deepseek_api_key() and key == deepseek_api_key()):
        messages: list[dict[str, Any]] = [{"role": "system", "content": system}]
        for turn in contents:
            role = "assistant" if turn.get("role") == "model" else "user"
            text = "".join(str(p.get("text", "")) for p in (turn.get("parts") or []) if isinstance(p, dict))
            if text.strip():
                messages.append({"role": role, "content": text})
        data = _post_deepseek_json(
            {"model": model, "messages": messages, "temperature": 0.4, "max_tokens": 2048},
            key,
            timeout=timeout,
        )
        choices = data.get("choices") or []
        if not choices:
            raise GeminiError("DeepSeek returned no choices")
        text = str((choices[0].get("message") or {}).get("content") or "").strip()
        if not text:
            raise GeminiError("DeepSeek empty answer")
        return text

    url = f"{_API_BASE}/models/{model}:generateContent"
    payload: dict[str, Any] = {
        "systemInstruction": {"parts": [{"text": system}]},
        "contents": contents,
        "generationConfig": {"temperature": 0.4, "maxOutputTokens": 2048},
    }
    if model.startswith("gemini-3"):
        # Keep "thinking" short so it does not eat the output budget.
        payload["generationConfig"]["thinkingConfig"] = {"thinkingLevel": "low"}
    try:
        return _extract_text(_post_json(url, payload, key, timeout))
    except GeminiError as exc:
        if exc.status == 400 and "thinkingConfig" in payload["generationConfig"]:
            payload["generationConfig"].pop("thinkingConfig")
            return _extract_text(_post_json(url, payload, key, timeout))
        raise


def _time_budget() -> float:
    """Seconds the backend may spend on Gemini for one question (all models together).

    Must stay below the PHP caller's AI_TIMEOUT, otherwise PHP gives up first and
    the customer sees the "không kết nối được" fallback even though Gemini answered.
    """
    try:
        return max(5.0, float(_env("GEMINI_TIME_BUDGET", "35")))
    except ValueError:
        return 35.0


def probe() -> dict[str, Any]:
    """Send a one-word prompt to each configured chat model (DeepSeek & Gemini) and report results.

    Used by the diagnostics page; never returns any API key.
    """
    ds_key = deepseek_api_key()
    g_key = api_key()
    out: dict[str, Any] = {
        "deepseek_configured": bool(ds_key),
        "gemini_configured": bool(g_key),
        "chat_model": chat_model_name(),
        "models": [],
    }
    contents = [{"role": "user", "parts": [{"text": "Trả lời đúng một từ: OK"}]}]
    targets: list[tuple[str, str]] = []
    if ds_key:
        targets.append((deepseek_model_name(), ds_key))
    if g_key:
        for model in dict.fromkeys([model_name(), fallback_model_name()]):
            targets.append((model, g_key))
    for model, key in targets:
        started = time.perf_counter()
        entry: dict[str, Any] = {"model": model, "ok": False, "error": None}
        try:
            entry["answer"] = _generate("Bạn là trợ lý.", contents, key, model, timeout=20)[:40]
            entry["ok"] = True
        except Exception as exc:  # noqa: BLE001
            entry["error"] = str(exc)[:300]
        entry["latency_ms"] = int((time.perf_counter() - started) * 1000)
        out["models"].append(entry)
    return out


# --------------------------------------------------------------------------
# Reading constraints from free text
# --------------------------------------------------------------------------

def _strip_accents(text: str) -> str:
    text = unicodedata.normalize("NFD", text)
    text = "".join(ch for ch in text if unicodedata.category(ch) != "Mn")
    return text.replace("đ", "d").replace("Đ", "D")


def _parse_money(number: str, unit: str) -> float:
    unit = unit.strip().lower()
    raw = number.strip()
    if unit in ("trieu", "tr", "m"):
        return float(raw.replace(",", ".")) * 1_000_000
    if unit in ("k", "nghin", "ngan", "ng"):
        return float(raw.replace(",", ".")) * 1_000
    # Plain number with thousands separators, e.g. 1.000.000 or 200,000
    digits = re.sub(r"[.,\s]", "", raw)
    return float(digits) if digits else 0.0


_PARTY_RE = re.compile(r"(\d{1,3})\s*(?:nguoi|khach|ng\b|suat|phan an)")
_WORD_NUMBERS = {
    "mot": 1, "hai": 2, "ba": 3, "bon": 4, "tu": 4, "nam": 5, "sau": 6, "bay": 7,
    "tam": 8, "chin": 9, "muoi": 10,
}
_MONEY_RE = re.compile(
    r"(\d+(?:[.,]\d+)*)\s*(trieu|tr\b|k\b|nghin|ngan|d\b|vnd|dong)?"
    r"\s*(?:d\b|vnd|dong)?\s*(/\s*(?:nguoi|khach|ng\b|suat)|moi nguoi|mot nguoi|1 nguoi|\bmoi suat)?"
)


def parse_constraints(text: str) -> dict[str, Any]:
    """Read party size, budget and dietary needs from a Vietnamese question."""
    plain = re.sub(r"\s+", " ", _strip_accents(text.lower()))
    out: dict[str, Any] = {"party_size": 0, "budget_total": 0.0, "budget_per_person": 0.0, "dietary": []}

    match = _PARTY_RE.search(plain)
    if match:
        out["party_size"] = max(1, min(50, int(match.group(1))))
    else:
        match = re.search(r"\b(" + "|".join(_WORD_NUMBERS) + r")\s*(?:nguoi|khach)\b", plain)
        if match:
            out["party_size"] = _WORD_NUMBERS[match.group(1)]
        elif re.search(r"\b(mot minh|1 minh|di mot minh)\b", plain):
            out["party_size"] = 1
        elif re.search(r"\b(hai vo chong|2 vo chong|cap doi|hen ho)\b", plain):
            out["party_size"] = 2

    budget_scope = re.search(r"(ngan sach|tam|khoang|duoi|toi da|khong qua|it hon|co|chi|budget|tong)", plain)
    for m in _MONEY_RE.finditer(plain):
        number, unit, per = m.group(1), (m.group(2) or ""), m.group(3)
        # Skip the number that is the party size ("4 người").
        tail = plain[m.end(1):m.end(1) + 8]
        if re.match(r"\s*(nguoi|khach|ng\b|suat|mon|combo|phan|gio|h\b|tuoi|ban|lan)", tail):
            continue
        value = _parse_money(number, unit)
        if not unit and value < 10_000:
            continue  # "3 món", "2 combo", years etc.
        if value < 1_000 and unit not in ("trieu", "tr"):
            continue
        if not unit and not budget_scope and value < 50_000:
            continue
        if per:
            out["budget_per_person"] = value
        else:
            out["budget_total"] = value
        break

    diet = []
    if re.search(r"\b(chay|thuan chay|vegan|vegetarian|khong (an )?thit)\b", plain):
        diet.append("vegetarian")
    if re.search(r"khong (an |co |dung )?(hai san|seafood|tom|cua|muc)|di ung (hai san|tom|cua)", plain):
        diet.append("no_seafood")
    if re.search(r"khong (an )?cay|it cay|so cay|tre (nho|em|con)|em be", plain):
        diet.append("not_spicy")
    if re.search(r"(thich|an|muon) cay|cay nhieu", plain) and "not_spicy" not in diet:
        diet.append("spicy")
    if re.search(r"khong (an )?(bo|thit bo)", plain):
        diet.append("no_beef")
    if re.search(r"khong (an )?(heo|thit heo|lon|thit lon)", plain):
        diet.append("no_pork")
    out["dietary"] = diet
    return out


def _merge_constraints(
    message: str,
    history: list[dict[str, Any]] | None,
    party_size: int | None,
    budget: float,
    dietary: str,
) -> dict[str, Any]:
    """Current question wins over earlier turns; explicit caller values win over both."""
    merged: dict[str, Any] = {"party_size": 0, "budget_total": 0.0, "budget_per_person": 0.0, "dietary": []}
    user_turns = [str(h.get("content", "")) for h in (history or []) if h.get("role") == "user"]
    for text in user_turns + [message]:
        found = parse_constraints(text)
        if found["party_size"]:
            merged["party_size"] = found["party_size"]
        if found["budget_total"] or found["budget_per_person"]:
            merged["budget_total"] = found["budget_total"]
            merged["budget_per_person"] = found["budget_per_person"]
        for d in found["dietary"]:
            if d not in merged["dietary"]:
                merged["dietary"].append(d)

    merged["party_from_text"] = bool(merged["party_size"])
    if party_size:
        merged["party_size"] = int(party_size)
    if budget and budget > 0:
        merged["budget_total"] = float(budget)
        merged["budget_per_person"] = 0.0
    for d in parse_constraints(dietary or "")["dietary"] + _legacy_dietary(dietary):
        if d not in merged["dietary"]:
            merged["dietary"].append(d)

    party = merged["party_size"] or 0
    if merged["budget_per_person"] and not merged["budget_total"]:
        merged["budget_total"] = merged["budget_per_person"] * (party or 1)
    if merged["budget_total"] and not merged["budget_per_person"] and party:
        merged["budget_per_person"] = merged["budget_total"] / party
    return merged


def _legacy_dietary(value: str) -> list[str]:
    value = (value or "").strip().lower()
    return {
        "vegetarian": ["vegetarian"], "vegan": ["vegetarian"], "spicy": ["spicy"],
    }.get(value, [])


# --------------------------------------------------------------------------
# Menu filtering
# --------------------------------------------------------------------------

def _item_text(item: dict[str, Any]) -> str:
    return f"{item.get('title', '')} {item.get('content', '')} {' '.join(item.get('tags', []) or [])}".lower()


def _has_seafood(item: dict[str, Any]) -> bool:
    text = _item_text(item)
    return any(term in text for term in (
        "hải sản", "tôm", "cua", "ghẹ", "mực", "nhuyễn", "hàu", "ốc", "sò", "nghêu",
        "shellfish", "seafood", "prawn", "crab", "shrimp",
    ))


def _has_meat(item: dict[str, Any]) -> bool:
    text = _item_text(item)
    return any(term in text for term in (
        "bò", "gà", "heo", "lợn", "vịt", "cá ", "cá,", "sườn", "chả", "nem", "lạp xưởng",
        "thịt", "xúc xích", "hot dog", "sausage", "meat", "beef", "pork", "chicken",
    ))


def _fits_party(item: dict[str, Any], party_size: int) -> bool:
    """Áp dụng khung 'Phù hợp X–Y người' khi phần nội dung có ghi rõ."""
    if party_size <= 0:
        return True
    match = re.search(r"Phù hợp\s*(\d+)\s*[–\-]\s*(\d+)\s*người", str(item.get("content", "")), flags=re.IGNORECASE)
    if not match:
        return True
    return int(match.group(1)) <= party_size <= int(match.group(2))


def _is_safe(item: dict[str, Any], c: dict[str, Any]) -> bool:
    price = float(item.get("price") or 0)
    if c["budget_total"] and price > c["budget_total"]:
        return False
    if not _fits_party(item, c["party_size"]):
        return False
    diet = c["dietary"]
    if ("no_seafood" in diet or "vegetarian" in diet) and _has_seafood(item):
        return False
    if "vegetarian" in diet and _has_meat(item):
        return False
    text = _item_text(item)
    if "no_beef" in diet and re.search(r"\bbò\b", text):
        return False
    if "no_pork" in diet and re.search(r"\b(heo|lợn)\b", text):
        return False
    if "not_spicy" in diet and re.search(r"\bcay\b", text) and "không cay" not in text:
        return False
    return True


def _money(value: float) -> str:
    return f"{int(round(value)):,} VND"


def _describe_constraints(c: dict[str, Any]) -> str:
    parts = []
    if c["party_size"]:
        parts.append(f"{c['party_size']} khách")
    if c["budget_total"]:
        text = f"ngân sách khoảng {_money(c['budget_total'])}"
        if c["party_size"] and c["party_size"] > 1:
            text += f" (~{_money(c['budget_total'] / c['party_size'])}/người)"
        parts.append(text)
    labels = {
        "vegetarian": "ăn chay", "no_seafood": "không hải sản", "not_spicy": "không cay",
        "spicy": "thích cay", "no_beef": "không ăn bò", "no_pork": "không ăn heo",
    }
    parts += [labels[d] for d in c["dietary"] if d in labels]
    return ", ".join(parts)


# --------------------------------------------------------------------------
# Rule-based fallback (no LLM)
# --------------------------------------------------------------------------

_VAGUE = ("đồ ngon", "gợi ý", "menu", "đồ ăn", "ăn gì", "món gì", "món nào", "tư vấn")
_SPECIFIC = ("phở", "bún", "cơm", "bánh", "salad", "combo", "lẩu", "nướng", "gỏi", "chè", "trà", "cà phê",
             "nước", "bia", "tráng miệng", "khai vị", "chay", "gà", "bò", "cá", "tôm", "heo", "vịt", "lợn")


def _find_item_in_menu(message: str, items: list[dict[str, Any]]) -> dict[str, Any] | None:
    """Tìm món được nêu cụ thể trong câu hỏi, ưu tiên tên dài hơn."""
    normalized = re.sub(r"\s+", " ", message.lower()).strip()
    best: dict[str, Any] | None = None
    for item in items:
        title = re.sub(r"\s+", " ", str(item.get("title", ""))).strip().lower()
        if len(title) < 3:
            continue
        if title in normalized and (best is None or len(title) > len(str(best.get("title", "")))):
            best = item
    return best


def is_drink(item: dict[str, Any]) -> bool:
    text = _strip_accents(_item_text(item))
    return bool(re.search(r"do uong|nuoc uong|\bca phe\b|\btra\b|\bbia\b|sinh to|nuoc ep|soda", text))


def _keyword_score(message: str, item: dict[str, Any]) -> int:
    """Keyword overlap between the question and one dish (accent-insensitive), plus small rules."""
    plain = _strip_accents(message.lower())
    tokens = set(re.findall(r"\w+", plain)) - _STOPWORDS
    wants_drink = bool(re.search(r"uong|nuoc|tra|ca phe|bia|sinh to", plain))
    veg = bool(re.search(r"\bchay\b", plain))
    hay = set(re.findall(r"\w+", _strip_accents(_item_text(item))))
    title = set(re.findall(r"\w+", _strip_accents(str(item.get("title", "")).lower())))
    score = len(tokens & hay) + 2 * len(tokens & title)
    text = _item_text(item)
    if is_drink(item) and not wants_drink:
        score -= 3
    if veg and "chay" in text:
        score += 3
    return score


_STOPWORDS = {"cho", "toi", "minh", "nguoi", "khach", "goi", "y", "mon", "an", "gi", "nao", "co", "khong",
              "va", "voi", "la", "nhe", "a", "di", "muon", "can", "ngan", "sach", "khoang", "trieu", "k"}


def _rank(message: str, items: list[dict[str, Any]]) -> list[dict[str, Any]]:
    """Order items by keyword overlap with the question (fallback when embeddings fail)."""
    scored = [(-_keyword_score(message, item), index, item) for index, item in enumerate(items)]
    scored.sort(key=lambda t: (t[0], t[1]))
    return [item for _, _, item in scored]


def _rag_top_k() -> int:
    try:
        return max(5, int(_env("RAG_TOP_K", "40")))
    except ValueError:
        return 40


def _embedding_timeout() -> float:
    try:
        return max(2.0, float(_env("GEMINI_EMBEDDING_TIMEOUT", "8")))
    except ValueError:
        return 8.0


def _retrieve(message: str, items: list[dict[str, Any]], key: str) -> tuple[list[dict[str, Any]], str, str | None]:
    """Vector retrieval: rank dishes by cosine similarity to the question.

    The keyword rules (no drinks unless asked, vegetarian boost) are kept as a small
    adjustment so they still apply on top of the vectors.  Returns the top-k dishes,
    the method used ("embedding" or "keyword") and the embedding error, if any.
    """
    if not items:
        return [], "keyword", None
    try:
        sims = rag.semantic_scores(message, items, key, timeout=_embedding_timeout())
    except Exception as exc:  # noqa: BLE001 - retrieval must never fail the request
        logger.warning("Embedding retrieval failed, using keyword ranking: %s", exc)
        return _rank(message, items)[:80], "keyword", str(exc)[:300]
    scored = [
        (sims[i] + 0.03 * _keyword_score(message, item), i, item)
        for i, item in enumerate(items)
    ]
    scored.sort(key=lambda t: (-t[0], t[1]))
    return [item for _, _, item in scored[:_rag_top_k()]], "embedding", None


def _fallback(message: str, c: dict[str, Any], items: list[dict[str, Any]]) -> str:
    """Simple, dependency-free answer used when Gemini is unavailable."""
    safe = [item for item in items if _is_safe(item, c)]
    lower = message.lower()
    if not safe:
        if c["budget_total"]:
            return (f"Với {_describe_constraints(c)} hiện không có món/combo nào phù hợp. Bạn có thể tăng ngân sách, "
                    "giảm số khách hoặc bỏ bớt một yêu cầu để mình gợi ý phương án thay thế; hệ thống không gợi ý "
                    "món vượt ngân sách.")
        return "Chưa có món nào phù hợp với yêu cầu của bạn. Bạn nói rõ hơn món muốn ăn, ngân sách hoặc dị ứng nhé."

    vague = any(k in lower for k in _VAGUE)
    specific = any(k in lower for k in _SPECIFIC)
    if vague and not c["budget_total"] and not c["dietary"] and not c.get("party_from_text") and not specific:
        return ("Bạn có thể cho biết thêm số khách, ngân sách và khẩu vị (ví dụ: không cay, ăn chay, dị ứng hải sản) "
                "để mình gợi ý phù hợp hơn? Nếu chỉ cần gợi ý nhanh, hãy nói món bạn thích.")

    # Câu hỏi về một món cụ thể: trả lời về món đó thay vì liệt kê gợi ý chung.
    named = _find_item_in_menu(message, items)
    if named is not None and not vague:
        desc = str(named.get("content", "")).strip() or "Món này chưa có mô tả chi tiết."
        return (f"{named.get('title')} — {_money(float(named.get('price') or 0))}.\n{desc}\n"
                "Bạn muốn mình gợi ý thêm món ăn kèm hoặc đồ uống hợp với món này không?")

    ranked = _rank(message, safe)
    party = c["party_size"] or 0
    if party >= 4:
        combos = [i for i in ranked if "combo" in _item_text(i)]
        ranked = combos[:2] + [i for i in ranked if i not in combos[:2]]
    picks: list[dict[str, Any]] = []
    spent = 0.0
    for item in ranked:
        price = float(item.get("price") or 0)
        if c["budget_total"] and spent + price > c["budget_total"] and picks:
            continue
        picks.append(item)
        spent += price
        if len(picks) == 3:
            break

    summary = _describe_constraints(c)
    head = f"Với {summary}, mình gợi ý:" if summary else "Mình gợi ý:"
    lines = [head]
    total = 0.0
    for item in picks:
        price = float(item.get("price") or 0)
        total += price
        desc = str(item.get("content", "")).strip()
        desc = (desc[:150] + "…") if len(desc) > 150 else desc
        lines.append(f"- {item.get('title')}: {_money(price)}" + (f" — {desc}" if desc else ""))
    if len(picks) > 1:
        lines.append(f"Tổng tạm tính: {_money(total)}.")
    lines.append("Bạn muốn đổi món, thêm đồ uống hay điều chỉnh theo khẩu vị thì nhắn mình nhé.")
    return "\n".join(lines)


# --------------------------------------------------------------------------
# Main entry
# --------------------------------------------------------------------------

def _menu_lines(items: list[dict[str, Any]]) -> str:
    lines = []
    for item in items:
        tags = ", ".join(t for t in (item.get("tags") or []) if t)
        desc = re.sub(r"\s+", " ", str(item.get("content", ""))).strip()[:160]
        lines.append(f"- {item.get('title')} | {_money(float(item.get('price') or 0))} | {tags} | {desc}")
    return "\n".join(lines)


_SYSTEM = (
    "Bạn là trợ lý tư vấn thực đơn của nhà hàng R&A, trả lời bằng tiếng Việt, thân thiện, ngắn gọn.\n"
    "Quy tắc:\n"
    "1. Trả lời ĐÚNG câu hỏi mới nhất của khách (xem cả các lượt trước để hiểu ngữ cảnh).\n"
    "2. Chỉ dùng món, giá, mô tả trong THỰC ĐƠN bên dưới; không bịa món, giá hay thành phần. Viết tên món đúng như thực đơn.\n"
    "3. Khi khách cần gợi ý: đề xuất 2–3 phương án đánh nhãn 'Gợi ý 1:', 'Gợi ý 2:' (món hoặc combo), mỗi phương án ghi tên, giá dạng '120,000 VND' "
    "và lý do ngắn; tổng tiền không vượt ngân sách; đủ phần cho số khách; tôn trọng ăn chay/dị ứng/không cay.\n"
    "4. Nếu khách hỏi giá, thành phần hay một món cụ thể thì trả lời thẳng vào điều đó.\n"
    "5. Nếu khách chưa nêu rõ ngân sách, khẩu vị hoặc câu hỏi còn chung chung, LUÔN kết thúc bằng 1 câu hỏi lại ngắn gọn về ngân sách, số khách hoặc khẩu vị/dị ứng.\n"
    "6. Nếu câu hỏi ngoài phạm vi thực đơn (giờ mở cửa, địa chỉ, đặt bàn…), nói ngắn gọn là bạn chỉ tư vấn món ăn "
    "và mời khách dùng trang Đặt bàn hoặc liên hệ nhà hàng.\n"
    "Không dùng markdown phức tạp; dùng gạch đầu dòng '-' khi liệt kê."
)


def recommend(
    message: str,
    party_size: int | None = None,
    budget: float = 0,
    dietary: str = "",
    conversation_id: int | None = None,
    menu: list[dict[str, Any]] | None = None,
    history: list[dict[str, Any]] | None = None,
) -> dict[str, Any]:
    started = time.perf_counter()
    all_items = menu if menu is not None else rag._load_knowledge()
    c = _merge_constraints(message, history, party_size, budget, dietary)
    meta: dict[str, Any] = {"retrieval": None, "retrieval_error": None, "retrieved": 0}

    def result(answer: str, model: str, fallback: bool, reason: str | None = None) -> dict[str, Any]:
        return {
            "success": True,
            "answer": answer,
            "model": model,
            "fallback": fallback,
            "fallback_reason": reason,
            "constraints": c,
            "latency_ms": int((time.perf_counter() - started) * 1000),
            "prompt_tokens": None,
            "response_tokens": None,
            **meta,
        }

    # Hỏi giá một món cụ thể: trả lời trực tiếp từ menu live để không bao giờ dùng giá cũ.
    if menu is not None and re.search(r"giá|bao nhiêu|price", message, flags=re.IGNORECASE):
        item = _find_item_in_menu(message, all_items)
        if item is not None:
            price = float(item.get("price") or 0)
            return result(f"Giá của {item.get('title')} hiện là {_money(price)} theo thực đơn cập nhật.",
                          "menu-live-lookup", False)

    safe_all = [item for item in all_items if _is_safe(item, c)]
    if c["budget_total"] and len(safe_all) < 2:
        # Ràng buộc không thể đáp ứng: trả lời xác định, không cần LLM.
        return result(_fallback(message, c, all_items), "fallback-rule-based", True, "budget_infeasible")

    ds_key = deepseek_api_key()
    g_key = api_key()
    if not ds_key and not g_key:
        logger.warning("Neither DEEPSEEK_API_KEY nor GEMINI_API_KEY is set; using rule-based fallback")
        return result(_fallback(message, c, all_items), "fallback-rule-based", True, "no_api_key")

    # RAG: retrieve the dishes closest to the question using Gemini embeddings (keyword fallback if no Gemini key).
    deadline = time.perf_counter() + _time_budget()
    if g_key:
        ranked, meta["retrieval"], meta["retrieval_error"] = _retrieve(message, safe_all or all_items, g_key)
    else:
        ranked, meta["retrieval"], meta["retrieval_error"] = _rank_items(message, safe_all or all_items)[:14], "keyword", "no_gemini_key"
    meta["retrieved"] = len(ranked)
    summary = _describe_constraints(c) or "chưa nêu"
    contents: list[dict[str, Any]] = []
    for turn in (history or [])[-8:]:
        role = "model" if turn.get("role") == "assistant" else "user"
        text = str(turn.get("content", "")).strip()
        if text:
            contents.append({"role": role, "parts": [{"text": text[:1500]}]})
    contents.append({"role": "user", "parts": [{"text": (
        f"THỰC ĐƠN (các món liên quan nhất, đã lọc theo yêu cầu của khách; tên | giá | nhóm | mô tả):\n{_menu_lines(ranked)}\n\n"
        f"Yêu cầu đọc được từ hội thoại: {summary}.\n\n"
        f"Câu hỏi của khách: {message}"
    )}]})
    # Gemini requires the conversation to start with a user turn.
    while contents and contents[0]["role"] != "user":
        contents.pop(0)

    errors = []
    providers: list[tuple[str, str]] = []
    if ds_key:
        providers.append((deepseek_model_name(), ds_key))
    if g_key:
        for gm in dict.fromkeys([model_name(), fallback_model_name()]):
            providers.append((gm, g_key))

    for index, (model, prov_key) in enumerate(providers):
        remaining = deadline - time.perf_counter()
        if remaining < 3:
            errors.append(f"{model}: skipped (time budget used up)")
            break
        share = remaining * 0.65 if index < len(providers) - 1 else remaining
        try:
            answer = _generate(_SYSTEM, contents, prov_key, model, timeout=share)
            return result(answer, model, False)
        except Exception as exc:  # noqa: BLE001 - never fail the request because of the LLM
            logger.warning("Chat LLM request failed (model=%s): %s", model, exc)
            errors.append(f"{model}: {exc}")
    return result(_fallback(message, c, all_items), "fallback-rule-based", True,
                  "llm_error: " + " | ".join(errors)[:500])
