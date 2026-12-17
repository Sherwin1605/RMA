"""Tests for Contextual Retrieval, Vietnamese BM25 + RRF, and live PostgreSQL KB delta sync."""

from __future__ import annotations

import sys
from pathlib import Path

import pytest

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

import contextualizer  # noqa: E402
import db  # noqa: E402
import hybrid_rag  # noqa: E402
import kb_catalog  # noqa: E402


def _db_ready() -> bool:
    try:
        with db.get_conn(autocommit=True) as conn:
            conn.execute("SELECT 1").fetchone()
        return True
    except Exception:
        return False


def test_contextualizer_validator_accepts_good_two_line_output():
    doc = {
        "id": "policy:booking-deposit",
        "title": "Chính sách Đặt bàn & Hủy bàn",
        "category": "Chính sách",
        "content_markdown": "## 3. Hủy bàn\nHủy trước 24 giờ hoàn 100% cọc.",
    }
    chunk = {"section_title": "3. Hủy bàn", "content": "Hủy trước 24 giờ hoàn 100% cọc."}
    good = (
        "Quy định hoàn tiền đặt cọc 100% khi khách hủy trước 24 giờ trong chính sách đặt bàn nhà hàng R&A.\n"
        "Từ khóa: hoàn cọc, đổi lịch ăn, cancellation policy, deposit refund"
    )
    errs, kws = contextualizer.validate_context_output(good, chunk, doc, [chunk])
    assert errs == []
    assert len(kws) == 4


def test_contextualizer_validator_rejects_bad_prefix_and_invented_numbers():
    doc = {
        "id": "policy:opening-hours",
        "title": "Giờ mở cửa",
        "category": "Thông tin",
        "content_markdown": "Mở cửa từ 10:00 đến 22:00 hàng ngày.",
    }
    chunk = {"section_title": "Giờ mở cửa", "content": "Mở cửa từ 10:00 đến 22:00 hàng ngày."}
    bad = (
        "Đoạn này nói nhà hàng mở 24 giờ và giảm 50% cho nhóm 99 khách.\n"
        "Từ khóa: mở cửa 24h, opening hours"
    )
    errs, _ = contextualizer.validate_context_output(bad, chunk, doc, [chunk])
    assert any("Đoạn/Phần" in e for e in errs)
    assert any("con số không có trong tài liệu" in e for e in errs)
    assert any("từ khóa chứa chữ số" in e for e in errs)


def test_vietnamese_bm25_ranks_policy_and_allergy_chunks():
    chunks = [
        {
            "chunk_id": "policy:allergy-faq#0",
            "doc_title": "FAQ Dị ứng Thực phẩm",
            "section_title": "Dị ứng hải sản và giáp xác",
            "embedding_text": "dị ứng hải sản tôm cua ghẹ mực nước mắm shellfish allergy",
        },
        {
            "chunk_id": "policy:opening-hours#0",
            "doc_title": "Giờ mở cửa",
            "section_title": "Giờ phục vụ",
            "embedding_text": "nhà hàng mở cửa từ 10:00 đến 22:00 hàng ngày opening hours",
        },
        {
            "chunk_id": "policy:payment-sepay#0",
            "doc_title": "Hướng dẫn Thanh toán VietQR",
            "section_title": "Thanh toán SePay",
            "embedding_text": "quét mã VietQR chuyển khoản nội dung AIDEP đối soát tự động SePay webhook",
        },
    ]
    ranked = hybrid_rag.bm25_rank("khách bị dị ứng tôm cua hải sản thì sao", chunks)
    assert ranked and ranked[0][0] == "policy:allergy-faq#0"

    ranked_pay = hybrid_rag.bm25_rank("cách quét mã VietQR chuyển khoản SePay", chunks)
    assert ranked_pay and ranked_pay[0][0] == "policy:payment-sepay#0"


def test_rrf_fusion_boosts_chunks_found_by_both_bm25_and_vector():
    bm25 = [("c1", 1, 5.0), ("c2", 2, 3.0)]
    vec = [("c2", 1, 0.82), ("c3", 2, 0.70)]
    fused = hybrid_rag.rrf_fuse(bm25, vec, rrf_k=40)
    assert fused[0]["chunk_id"] == "c2"  # top-2 BM25 + top-1 Vector wins via RRF


@pytest.mark.skipif(not _db_ready(), reason="PostgreSQL not reachable")
def test_live_catalog_includes_menu_combos_and_policies():
    docs = kb_catalog.build_live_catalog()
    types = {d["doc_type"] for d in docs}
    assert {"menu_item", "combo", "policy", "hours", "payment", "faq"}.issubset(types)
    menu_docs = [d for d in docs if d["doc_type"] == "menu_item"]
    combo_docs = [d for d in docs if d["doc_type"] == "combo"]
    assert len(menu_docs) >= 90
    assert len(combo_docs) >= 12
    # Menu items carry live recipe ingredients & stock metadata
    assert any(d["metadata"].get("ingredients") for d in menu_docs)


def _policy_docs(n: int) -> list:
    doc = {"id": "policy:test", "doc_type": "policy", "title": "Chính sách thử", "category": "Chính sách"}
    chunks = [
        {"chunk_id": f"policy:test#{i}", "doc_id": "policy:test", "chunk_index": i,
         "section_title": f"Mục {i}", "content": f"Nội dung mục {i}."}
        for i in range(n)
    ]
    return [(doc, chunks)]


def test_llm_context_respects_time_budget(monkeypatch):
    """Chunks not reached within the budget are left pending (no cache key) for the next sync."""
    import time

    calls = []

    def slow_llm(doc, chunks, idx, key, model=None, timeout=18.0):
        calls.append(idx)
        time.sleep(0.4)
        return "Ngữ cảnh.\nTừ khóa: a, b, c", "OK"

    monkeypatch.setattr(contextualizer.ai_service, "api_key", lambda: "k")
    monkeypatch.setattr(contextualizer, "contextualize_chunk_llm", slow_llm)
    t0 = time.perf_counter()
    out = contextualizer.resolve_contexts_for_documents(
        _policy_docs(12), cached_by_key={}, use_llm=True, max_workers=3, budget_seconds=2.5
    )
    elapsed = time.perf_counter() - t0
    stats = out["stats"]
    assert elapsed < 3.5
    assert stats["llm_ok"] + stats["pending"] == 12
    assert stats["llm_ok"] >= 3 and stats["pending"] >= 1
    pending = [r for r in out["by_chunk_id"].values() if r["context_status"] == "PENDING_BUDGET"]
    assert pending and all(r["context_cache_key"] == "" and r["context_summary"] for r in pending)


def test_llm_context_without_budget_runs_all(monkeypatch):
    monkeypatch.setattr(contextualizer.ai_service, "api_key", lambda: "k")
    monkeypatch.setattr(
        contextualizer, "contextualize_chunk_llm",
        lambda doc, chunks, idx, key, model=None, timeout=18.0: ("Ngữ cảnh.\nTừ khóa: a", "OK"),
    )
    out = contextualizer.resolve_contexts_for_documents(_policy_docs(5), cached_by_key={}, use_llm=True)
    assert out["stats"]["llm_ok"] == 5 and out["stats"]["pending"] == 0
