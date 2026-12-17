"""Vector retrieval for the menu advisor (RAG).

Chunking: one menu item = one chunk ("title: <tên món> | text: <nhóm, giá, mô tả>").
Dishes are short, so they are never split by length and there is no overlap.

Retrieval: the question and every chunk are embedded with Voyage AI
``voyage-4-lite`` (1024 dimensions by default; ``input_type`` = query/document)
and ranked by cosine similarity.  The model is chosen with ``EMBEDDING_MODEL``:
names starting with ``voyage`` use the Voyage API (``VOYAGE_API_KEY``), other
names (e.g. ``gemini-embedding-001``) use the Gemini API (``GEMINI_API_KEY``).  Chunk vectors are cached by the hash of their text, in memory and in
a JSON file under /tmp, so a warm serverless instance only embeds dishes that
are new or whose text changed.  Missing vectors are fetched in batches (one
HTTP call per 128 dishes for Voyage, 100 for Gemini).

When the key is missing or the embedding call fails, callers fall back to the
keyword ranking so the advisor keeps working.
"""

from __future__ import annotations

import hashlib
import json
import math
import os
import re
import tempfile
import threading
import time
import urllib.error
import urllib.request
from pathlib import Path
from typing import Any

KNOWLEDGE_PATH = Path(__file__).resolve().parent / "knowledge.json"
_API_BASE = "https://generativelanguage.googleapis.com/v1beta"
_VOYAGE_URL = "https://api.voyageai.com/v1/embeddings"
_BATCH_LIMIT = 100  # Gemini batchEmbedContents accepts at most 100 requests per call
_VOYAGE_BATCH_LIMIT = 128  # Voyage allows 1,000 texts / 1M tokens per call; keep requests small
_VOYAGE_DIMS = (256, 512, 1024, 2048)

_cache: list[dict[str, Any]] | None = None
_vectors: dict[str, list[float]] = {}
_vectors_loaded = False
_lock = threading.Lock()


class EmbeddingError(RuntimeError):
    def __init__(self, message: str, status: int | None = None) -> None:
        super().__init__(message)
        self.status = status


# --------------------------------------------------------------------------
# Configuration
# --------------------------------------------------------------------------

def _env(name: str, default: str = "") -> str:
    value = os.getenv(name, "").strip().strip('"').strip("'").strip()
    return value or default


def embedding_model() -> str:
    return _env("EMBEDDING_MODEL", "voyage-4-lite")


def embedding_fallback_model() -> str:
    """Optional second model, tried only when the first one is missing/unsupported.

    Empty by default: vectors from different models cannot be compared, so a
    fallback model is only useful when every vector is re-embedded with it.
    """
    return _env("EMBEDDING_FALLBACK_MODEL")


def provider(model: str) -> str:
    return "voyage" if model.lower().startswith("voyage") else "gemini"


def embedding_dim() -> int:
    try:
        dim = max(128, min(3072, int(_env("EMBEDDING_DIM", "1024"))))
    except ValueError:
        dim = 1024
    if provider(embedding_model()) == "voyage" and dim not in _VOYAGE_DIMS:
        dim = 1024  # voyage-4 models only return 256 / 512 / 1024 / 2048 dimensions
    return dim


def api_key_for(model: str) -> str:
    if provider(model) == "voyage":
        return _env("VOYAGE_API_KEY")
    return _env("GEMINI_API_KEY") or _env("GOOGLE_API_KEY")


def embedding_configured() -> bool:
    """True when the key for the main embedding model is set."""
    return bool(api_key_for(embedding_model()))


def _models() -> list[str]:
    """Main model, then the optional fallback, skipping models without a key."""
    return [m for m in dict.fromkeys([embedding_model(), embedding_fallback_model()]) if m and api_key_for(m)]


def _cache_file() -> Path:
    return Path(_env("RAG_CACHE_FILE", str(Path(tempfile.gettempdir()) / "rma_menu_vectors.json")))


def _load_knowledge() -> list[dict[str, Any]]:
    global _cache
    if _cache is None:
        _cache = json.loads(KNOWLEDGE_PATH.read_text(encoding="utf-8"))
    return _cache


# --------------------------------------------------------------------------
# Chunking
# --------------------------------------------------------------------------

def chunk_text(item: dict[str, Any]) -> str:
    """Text of the single chunk that represents one dish."""
    title = re.sub(r"\s+", " ", str(item.get("title") or "")).strip() or "none"
    tags = ", ".join(str(t) for t in (item.get("tags") or []) if t)
    parts = []
    if tags:
        parts.append(f"Nhóm: {tags}.")
    price = item.get("price")
    if price:
        parts.append(f"Giá: {int(float(price)):,} VND.")
    desc = re.sub(r"\s+", " ", str(item.get("content") or "")).strip()
    if desc:
        parts.append(desc)
    return f"title: {title} | text: {' '.join(parts) or title}"


def query_text(query: str) -> str:
    clean = re.sub(r"\s+", " ", query).strip()
    return f"task: search result | query: {clean}"


# --------------------------------------------------------------------------
# Embedding API (Voyage AI or Gemini)
# --------------------------------------------------------------------------

def _post(url: str, payload: dict[str, Any], headers: dict[str, str], timeout: float) -> dict[str, Any]:
    request = urllib.request.Request(
        url,
        data=json.dumps(payload, ensure_ascii=False).encode("utf-8"),
        headers={"Content-Type": "application/json", **headers},
        method="POST",
    )
    try:
        with urllib.request.urlopen(request, timeout=timeout) as response:
            return json.loads(response.read().decode("utf-8"))
    except urllib.error.HTTPError as exc:
        body = ""
        try:
            body = exc.read().decode("utf-8", "replace")
            parsed = json.loads(body)
            err = parsed.get("error")
            # Gemini: {"error": {"message": ...}}; Voyage: {"detail": ...}
            body = (err.get("message") if isinstance(err, dict) else err) or parsed.get("detail") or body
        except Exception:
            pass
        raise EmbeddingError(f"HTTP {exc.code}: {str(body)[:300]}", exc.code) from exc
    except urllib.error.URLError as exc:
        raise EmbeddingError(f"network error: {exc.reason}") from exc
    except TimeoutError as exc:
        raise EmbeddingError("timeout") from exc


def _gemini_entry(model: str, text: str, kind: str) -> dict[str, Any]:
    if model.startswith("gemini-embedding-2"):
        # gemini-embedding-2 takes no taskType; it reads the task from text prefixes.
        text = query_text(text) if kind == "query" else text
    entry: dict[str, Any] = {
        "model": f"models/{model}",
        "content": {"parts": [{"text": text}]},
        "outputDimensionality": embedding_dim(),
    }
    if not model.startswith("gemini-embedding-2"):
        entry["taskType"] = "RETRIEVAL_QUERY" if kind == "query" else "RETRIEVAL_DOCUMENT"
    return entry


def _embed_request(texts: list[str], model: str, kind: str, key: str, timeout: float) -> list[list[float]]:
    """One HTTP call that embeds ``texts`` with ``model``; returns raw vectors in order."""
    if provider(model) == "voyage":
        payload = {
            "model": model,
            "input": texts,
            "input_type": "query" if kind == "query" else "document",
            "output_dimension": embedding_dim(),
        }
        data = _post(_VOYAGE_URL, payload, {"Authorization": f"Bearer {key}"}, timeout)
        rows = sorted(data.get("data") or [], key=lambda r: int(r.get("index", 0)))
        return [r.get("embedding") or [] for r in rows]
    url = f"{_API_BASE}/models/{model}:batchEmbedContents"
    payload = {"requests": [_gemini_entry(model, t, kind) for t in texts]}
    data = _post(url, payload, {"x-goog-api-key": key}, timeout)
    return [e.get("values") or [] for e in data.get("embeddings") or []]


def _normalize(vector: list[float]) -> list[float]:
    norm = math.sqrt(sum(x * x for x in vector))
    return [x / norm for x in vector] if norm else vector


def estimate_tokens(text: str) -> int:
    """Rough token count for rate-limit planning (Vietnamese ≈ 2.5 characters per token)."""
    return max(1, int(len(text) / 2.5) + 1)


def _max_batch_tokens() -> int:
    # Voyage without a payment method: 3 requests/min and 10K tokens/min.
    try:
        return max(500, int(_env("VOYAGE_MAX_BATCH_TOKENS", "6000")))
    except ValueError:
        return 6000


def split_batches(texts: list[str], model: str) -> list[list[str]]:
    """Group texts into request-sized batches (count limit, plus a token cap for Voyage)."""
    if provider(model) != "voyage":
        return [texts[i:i + _BATCH_LIMIT] for i in range(0, len(texts), _BATCH_LIMIT)]
    cap = _max_batch_tokens()
    batches: list[list[str]] = []
    current: list[str] = []
    used = 0
    for text in texts:
        cost = estimate_tokens(text)
        if current and (used + cost > cap or len(current) >= _VOYAGE_BATCH_LIMIT):
            batches.append(current)
            current, used = [], 0
        current.append(text)
        used += cost
    if current:
        batches.append(current)
    return batches


def embed_prefix(
    texts: list[str], model: str, timeout: float, kind: str = "document"
) -> tuple[list[list[float]], EmbeddingError | None]:
    """Embed batch after batch and stop at the first error or when time runs out.

    Returns the vectors of the texts embedded so far (a prefix of ``texts``) and the
    error that stopped it, so callers can keep partial progress under rate limits.
    """
    key = api_key_for(model)
    if not key:
        return [], EmbeddingError(f"missing API key for {model}")
    vectors: list[list[float]] = []
    deadline = time.perf_counter() + timeout
    for chunk in split_batches(texts, model):
        remaining = deadline - time.perf_counter()
        if remaining <= 0.5:
            return vectors, EmbeddingError("timeout")
        try:
            got = _embed_request(chunk, model, kind, key, remaining)
        except EmbeddingError as exc:
            return vectors, exc
        if len(got) != len(chunk) or any(not v for v in got):
            return vectors, EmbeddingError("embedding response is missing vectors")
        vectors.extend(_normalize([float(x) for x in v]) for v in got)
    return vectors, None


def _embed_batch(texts: list[str], model: str, timeout: float, kind: str = "document") -> list[list[float]]:
    """Embed all texts with ``model`` (kind = "query" or "document"); L2-normalized vectors."""
    vectors, error = embed_prefix(texts, model, timeout, kind)
    if error is not None:
        raise error
    return vectors


def _model_unavailable(exc: EmbeddingError) -> bool:
    """True when another embedding model might work (model missing or unsupported)."""
    msg = str(exc).lower()
    return exc.status in (400, 404) and "api key" not in msg and "api_key" not in msg


# --------------------------------------------------------------------------
# Vector cache (memory + /tmp)
# --------------------------------------------------------------------------

def _cache_key(model: str, text: str) -> str:
    return hashlib.sha1(f"{model}|{embedding_dim()}|{text}".encode("utf-8")).hexdigest()


def _load_vector_file() -> None:
    global _vectors_loaded
    if _vectors_loaded:
        return
    _vectors_loaded = True
    try:
        data = json.loads(_cache_file().read_text(encoding="utf-8"))
        if isinstance(data, dict):
            _vectors.update({k: v for k, v in data.items() if isinstance(v, list)})
    except Exception:
        pass


def _save_vector_file() -> None:
    try:
        path = _cache_file()
        tmp = path.with_suffix(".tmp")
        tmp.write_text(json.dumps(_vectors), encoding="utf-8")
        tmp.replace(path)
    except Exception:
        pass  # read-only disk: the in-memory cache still works


def _document_vectors(texts: list[str], model: str, timeout: float) -> list[list[float]]:
    with _lock:
        _load_vector_file()
        missing = [t for t in dict.fromkeys(texts) if _cache_key(model, t) not in _vectors]
    if missing:
        fresh, error = embed_prefix(missing, model, timeout, "document")
        if fresh:
            # Keep partial progress: under Voyage's free-tier limits the next question
            # only has to embed the dishes that are still missing.
            with _lock:
                for text, vector in zip(missing, fresh):
                    _vectors[_cache_key(model, text)] = vector
                _save_vector_file()
        if error is not None:
            raise error
    return [_vectors[_cache_key(model, t)] for t in texts]


# --------------------------------------------------------------------------
# Retrieval
# --------------------------------------------------------------------------

def cosine(a: list[float], b: list[float]) -> float:
    if len(a) != len(b) or not a:
        return 0.0
    dot = sum(x * y for x, y in zip(a, b))
    na = math.sqrt(sum(x * x for x in a))
    nb = math.sqrt(sum(y * y for y in b))
    return dot / (na * nb) if na and nb else 0.0


def semantic_scores(query: str, items: list[dict[str, Any]], timeout: float = 8.0) -> list[float]:
    """Cosine similarity between the question and each dish, in the order of ``items``.

    Tries EMBEDDING_MODEL, then EMBEDDING_FALLBACK_MODEL (if set) when the first
    model is missing.  Question and dishes always use the same model, because vectors
    from different models are not comparable.  Raises EmbeddingError on failure;
    callers then rank by keywords.
    """
    if not items:
        return []
    texts = [chunk_text(i) for i in items]
    deadline = time.perf_counter() + timeout
    errors = []
    models = _models()
    if not models:
        raise EmbeddingError(f"missing API key for {embedding_model()}")
    for model in models:
        remaining = deadline - time.perf_counter()
        if remaining <= 1:
            errors.append(f"{model}: skipped (time budget used up)")
            break
        try:
            q_vector = _embed_batch([re.sub(r"\s+", " ", query).strip()], model, remaining, "query")[0]
            doc_vectors = _document_vectors(texts, model, max(1.0, deadline - time.perf_counter()))
            return [cosine(q_vector, v) for v in doc_vectors]
        except EmbeddingError as exc:
            errors.append(f"{model}: {exc}")
            if not _model_unavailable(exc):
                break
    raise EmbeddingError(" | ".join(errors))


def _tokenize(text: str) -> list[str]:
    return re.findall(r"\w+", text.lower(), flags=re.UNICODE)


def _keyword_scores(query: str, items: list[dict[str, Any]]) -> dict[str, float]:
    tokens = set(_tokenize(query))
    scores: dict[str, float] = {}
    for item in items:
        haystack = set(_tokenize(f"{item.get('title', '')} {item.get('content', '')} {' '.join(item.get('tags', []))}"))
        if tokens:
            scores[str(item["id"])] = len(tokens & haystack) / len(tokens)
    return scores


def retrieve(query: str, top_k: int = 3, items: list[dict[str, Any]] | None = None) -> list[dict[str, Any]]:
    """Return the top-k dishes for a query: cosine on embeddings, keyword overlap as fallback."""
    items = items if items is not None else _load_knowledge()
    if not items:
        return []
    if embedding_configured():
        try:
            scores = semantic_scores(query, items)
            order = sorted(range(len(items)), key=lambda i: scores[i], reverse=True)
            return [items[i] for i in order[:max(1, top_k)]]
        except Exception:
            pass
    scores_kw = _keyword_scores(query, items)
    ranked = sorted(scores_kw.items(), key=lambda pair: pair[1], reverse=True)[: max(1, top_k)]
    by_id = {str(item["id"]): item for item in items}
    return [by_id[item_id] for item_id, _ in ranked if item_id in by_id]


def status() -> dict[str, Any]:
    """Small diagnostics block for /api/health."""
    return {
        "embedding_model": embedding_model(),
        "embedding_fallback_model": embedding_fallback_model(),
        "embedding_dim": embedding_dim(),
        "embedding_provider": provider(embedding_model()),
        "embedding_key_configured": embedding_configured(),
        "cached_vectors": len(_vectors),
    }
