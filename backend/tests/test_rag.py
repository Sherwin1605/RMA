"""Tests for vector retrieval. Gemini is replaced by a fake embedding endpoint."""

from __future__ import annotations

import hashlib
import math
import sys
from pathlib import Path

import pytest

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

import ai_service  # noqa: E402
import rag  # noqa: E402

MENU = [
    {"id": 1, "title": "Phở bò tái", "price": 55000, "tags": ["Món chính"], "content": "Nước dùng xương bò, bánh phở, thịt bò tái."},
    {"id": 2, "title": "Gỏi cuốn tôm", "price": 45000, "tags": ["Khai vị"], "content": "Bánh tráng cuốn tôm, bún, rau sống."},
    {"id": 3, "title": "Đậu hũ sốt cà chay", "price": 50000, "tags": ["Món chay"], "content": "Đậu hũ non sốt cà chua, món chay thanh đạm."},
    {"id": 4, "title": "Trà đào cam sả", "price": 35000, "tags": ["Đồ uống"], "content": "Trà đào mát lạnh."},
]


def fake_vector(text: str, dim: int = 64) -> list[float]:
    """Bag of words hashed into a vector: shared words -> higher cosine."""
    body = text.split("query:")[-1] if "query:" in text else text
    vec = [0.0] * dim
    for word in ai_service._strip_accents(body.lower()).split():
        word = word.strip(".,|:")
        if len(word) > 1:
            vec[int(hashlib.md5(word.encode()).hexdigest(), 16) % dim] += 1.0
    norm = math.sqrt(sum(x * x for x in vec)) or 1.0
    return [x / norm for x in vec]


class FakeGemini:
    def __init__(self, fail_models: dict[str, int] | None = None):
        self.calls: list[tuple[str, int]] = []
        self.fail_models = fail_models or {}

    def __call__(self, url, payload, key, timeout):
        model = url.split("/models/")[1].split(":")[0]
        self.calls.append((model, len(payload["requests"])))
        assert len(payload["requests"]) <= 100
        if model in self.fail_models:
            raise rag.EmbeddingError(f"HTTP {self.fail_models[model]}: model not found", self.fail_models[model])
        for entry in payload["requests"]:
            assert entry["model"] == f"models/{model}"
            assert ("taskType" in entry) == (not model.startswith("gemini-embedding-2"))
        return {"embeddings": [{"values": fake_vector(r["content"]["parts"][0]["text"])} for r in payload["requests"]]}


@pytest.fixture(autouse=True)
def isolated_cache(tmp_path, monkeypatch):
    monkeypatch.setenv("RAG_CACHE_FILE", str(tmp_path / "vectors.json"))
    monkeypatch.delenv("GEMINI_EMBEDDING_MODEL", raising=False)
    rag._vectors.clear()
    monkeypatch.setattr(rag, "_vectors_loaded", False)
    yield


def test_one_chunk_per_dish():
    text = rag.chunk_text(MENU[0])
    assert text.startswith("title: Phở bò tái | text: ")
    assert "55,000 VND" in text and "Món chính" in text and "xương bò" in text


def test_semantic_ranking_and_cache(monkeypatch):
    fake = FakeGemini()
    monkeypatch.setattr(rag, "_post", fake)
    scores = rag.semantic_scores("món chay đậu hũ", MENU, "k")
    assert max(range(len(MENU)), key=lambda i: scores[i]) == 2
    # second question: dishes come from the cache, only the question is embedded
    fake.calls.clear()
    rag.semantic_scores("phở bò", MENU, "k")
    assert fake.calls == [("gemini-embedding-2", 1)]


def test_cache_survives_cold_start(monkeypatch):
    fake = FakeGemini()
    monkeypatch.setattr(rag, "_post", fake)
    rag.semantic_scores("phở", MENU, "k")
    rag._vectors.clear()
    monkeypatch.setattr(rag, "_vectors_loaded", False)  # new instance, same /tmp
    fake.calls.clear()
    rag.semantic_scores("phở", MENU, "k")
    assert fake.calls == [("gemini-embedding-2", 1)]


def test_batches_of_100(monkeypatch):
    fake = FakeGemini()
    monkeypatch.setattr(rag, "_post", fake)
    menu = [{"id": i, "title": f"Món {i}", "price": 1000 * i, "tags": [], "content": f"mô tả {i}"} for i in range(1, 231)]
    rag.semantic_scores("món 5", menu, "k")
    assert sorted(n for _, n in fake.calls) == [1, 30, 100, 100]


def test_fallback_embedding_model(monkeypatch):
    fake = FakeGemini(fail_models={"gemini-embedding-2": 404})
    monkeypatch.setattr(rag, "_post", fake)
    scores = rag.semantic_scores("gỏi cuốn tôm", MENU, "k")
    assert max(range(len(MENU)), key=lambda i: scores[i]) == 1
    assert {m for m, _ in fake.calls} == {"gemini-embedding-2", "gemini-embedding-001"}


def test_retrieve_falls_back_to_keywords(monkeypatch):
    monkeypatch.setattr(rag, "_post", FakeGemini(fail_models={"gemini-embedding-2": 500}))
    ranked, method, error = ai_service._retrieve("gỏi cuốn tôm", MENU, "k")
    assert method == "keyword" and "500" in error
    assert ranked[0]["id"] == 2


def test_retrieve_uses_embeddings_and_keeps_drink_rule(monkeypatch):
    monkeypatch.setattr(rag, "_post", FakeGemini())
    ranked, method, error = ai_service._retrieve("món chay", MENU, "k")
    assert method == "embedding" and error is None
    assert ranked[0]["id"] == 3
    assert ranked[-1]["id"] == 4  # drinks pushed down when not asked for


def test_recommend_sends_retrieved_dishes_to_gemini(monkeypatch):
    monkeypatch.setattr(rag, "_post", FakeGemini())
    monkeypatch.setenv("GEMINI_API_KEY", "test-key")
    monkeypatch.setenv("RAG_TOP_K", "5")
    seen = {}

    def fake_generate(system, contents, key, model, timeout=30):
        seen["prompt"] = contents[-1]["parts"][0]["text"]
        return "- Đậu hũ sốt cà chay | 50,000 VND"

    monkeypatch.setattr(ai_service, "_generate", fake_generate)
    out = ai_service.recommend("gợi ý món chay", menu=MENU)
    assert out["retrieval"] == "embedding" and out["fallback"] is False
    menu_block = seen["prompt"].split("\n\n")[0]
    assert "Phở bò tái" not in menu_block  # filtered out by the vegetarian constraint
    assert menu_block.index("Đậu hũ sốt cà chay") < menu_block.index("Trà đào cam sả")


def test_recommend_reports_keyword_fallback(monkeypatch):
    monkeypatch.setattr(rag, "_post", FakeGemini(fail_models={"gemini-embedding-2": 503}))
    monkeypatch.setenv("GEMINI_API_KEY", "test-key")
    monkeypatch.setattr(ai_service, "_generate", lambda *a, **k: "- Phở bò tái | 55,000 VND")
    out = ai_service.recommend("cho tôi phở bò", menu=MENU)
    assert out["retrieval"] == "keyword" and "503" in out["retrieval_error"]
    assert out["fallback"] is False
