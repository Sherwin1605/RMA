"""Tiny retrieval helper for the menu advisor.

The backend tries Gemini embeddings when GEMINI_API_KEY is configured.  When it
is not (or the embedding call fails), it falls back to keyword overlap so the
demo still works offline.
"""

from __future__ import annotations

import json
import math
import os
import re
import urllib.error
import urllib.request
from pathlib import Path
from typing import Any

KNOWLEDGE_PATH = Path(__file__).resolve().parent / "knowledge.json"
_EMBED_MODEL = os.getenv("GEMINI_EMBEDDING_MODEL", "gemini-embedding-2")
_API_BASE = "https://generativelanguage.googleapis.com/v1beta"

_cache: list[dict[str, Any]] | None = None
_embeddings: dict[str, list[float]] | None = None


def _load_knowledge() -> list[dict[str, Any]]:
    global _cache
    if _cache is None:
        _cache = json.loads(KNOWLEDGE_PATH.read_text(encoding="utf-8"))
    return _cache


def _cosine(a: list[float], b: list[float]) -> float:
    if len(a) != len(b) or not a:
        return 0.0
    dot = sum(x * y for x, y in zip(a, b))
    na = math.sqrt(sum(x * x for x in a))
    nb = math.sqrt(sum(y * y for y in b))
    return dot / (na * nb) if na and nb else 0.0


def _embed(text: str, api_key: str, task: str = "RETRIEVAL_DOCUMENT") -> list[float]:
    url = f"{_API_BASE}/models/{_EMBED_MODEL}:embedContent"
    payload = {
        "content": {"parts": [{"text": text}]},
        "taskType": task,
    }
    request = urllib.request.Request(
        url,
        data=json.dumps(payload).encode("utf-8"),
        headers={"Content-Type": "application/json", "x-goog-api-key": api_key},
        method="POST",
    )
    with urllib.request.urlopen(request, timeout=30) as response:
        data = json.loads(response.read().decode("utf-8"))
    return data["embedding"]["values"]


def _tokenize(text: str) -> list[str]:
    return re.findall(r"\w+", text.lower(), flags=re.UNICODE)


def _keyword_scores(query: str, items: list[dict[str, Any]] | None = None) -> dict[str, float]:
    tokens = set(_tokenize(query))
    scores: dict[str, float] = {}
    for item in (items or _load_knowledge()):
        haystack = set(_tokenize(f"{item.get('title', '')} {item.get('content', '')} {' '.join(item.get('tags', []))}"))
        if tokens:
            scores[str(item["id"])] = len(tokens & haystack) / len(tokens)
    return scores


def retrieve(query: str, top_k: int = 3, items: list[dict[str, Any]] | None = None) -> list[dict[str, Any]]:
    """Return the most relevant menu/knowledge items for a query.

    When ``items`` is supplied (live menu from PHP/test), use keyword retrieval
    so the AI never falls back to the static knowledge catalog.
    """
    if items is None:
        items = _load_knowledge()
        use_embeddings = True
    else:
        use_embeddings = False
    if not items:
        return []

    api_key = (os.getenv("GEMINI_API_KEY", "") or os.getenv("GOOGLE_API_KEY", "")).strip()
    if api_key and use_embeddings:
        global _embeddings
        try:
            if _embeddings is None:
                _embeddings = {}
                for item in items:
                    _embeddings[str(item["id"])] = _embed(
                        f"{item.get('title', '')}. {item.get('content', '')} {' '.join(item.get('tags', []))}",
                        api_key,
                    )
            query_vector = _embed(query, api_key, "RETRIEVAL_QUERY")
            scored = [
                (_cosine(query_vector, vector), item)
                for item in items
                for vector in [_embeddings[str(item["id"])]]
            ]
            scored.sort(key=lambda pair: pair[0], reverse=True)
            return [item for _, item in scored[:max(1, top_k)]]
        except Exception:
            # Fall through to keyword search; never fail the recommendation because
            # of an embedding outage.
            pass

    scores = _keyword_scores(query, items)
    ranked = sorted(scores.items(), key=lambda pair: pair[1], reverse=True)[: max(1, top_k)]
    by_id = {str(item["id"]): item for item in items}
    return [by_id[item_id] for item_id, _ in ranked if item_id in by_id]
