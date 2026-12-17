"""PostgreSQL-backed Contextual Hybrid RAG engine (Vietnamese BM25 + Voyage voyage-4-lite Cosine + RRF + Sibling Expansion).

Pure-Python Vietnamese BM25 + dense vector + RRF hybrid retriever with zero heavy
dependencies so it stays fast and Vercel-serverless friendly:
- Pure-Python Okapi BM25 with Vietnamese accent normalization, stopwords, compound bigrams,
  and 2x heading boost.
- Persistent 1024-dim L2-normalized voyage-4-lite vectors stored in PostgreSQL `kb_chunks`
  (native pgvector HNSW cosine when available, automatic JSONB cosine fallback otherwise),
  plus legacy `menu_embeddings` synchronization.
- Weighted Reciprocal Rank Fusion (RRF): 1.2 / (40 + bm25_rank) + 1.0 / (40 + vec_rank) + sim bonus.
- Sibling chunk expansion for multi-section policy documents.
"""

from __future__ import annotations

import json
import logging
import math
import os
import re
import threading
import time
import unicodedata
from collections import Counter, OrderedDict
from typing import Any

import ai_service
import contextualizer
import db
import kb_catalog
import rag

logger = logging.getLogger("rma_hybrid_rag")

VIETNAMESE_STOPWORDS = {
    "la", "va", "cua", "co", "duoc", "cho", "trong", "khi", "neu", "thi", "ma",
    "toi", "ban", "minh", "chung", "ta", "cac", "nhung", "mot", "nhu", "the",
    "nao", "bao", "nhieu", "gi", "o", "dau", "tai", "sao", "voi", "ve", "den",
    "tu", "ra", "vao", "len", "xuong", "qua", "lai", "da", "dang", "se", "can",
    "phai", "muon", "hoi", "xin", "chao", "oi", "nhe", "nha", "nay", "kia",
    "do", "day", "ay", "viec", "lam", "dung", "su",
}

_QUERY_VEC_CACHE: OrderedDict[str, list[float]] = OrderedDict()
_QUERY_CACHE_LOCK = threading.Lock()
_QUERY_CACHE_MAX = 256


# ---------------------------------------------------------------------------
# Vietnamese BM25 (accent-stripped + compound bigrams + 2x heading boost)
# ---------------------------------------------------------------------------

def normalize_vi_text(text: str = "") -> str:
    decomposed = unicodedata.normalize("NFD", str(text or "").lower())
    stripped = "".join(ch for ch in decomposed if unicodedata.category(ch) != "Mn")
    stripped = stripped.replace("đ", "d")
    stripped = re.sub(r"[^a-z0-9\s]", " ", stripped)
    return re.sub(r"\s+", " ", stripped).strip()


def vietnamese_bm25_tokenize(text: str, heading: str = "") -> list[str]:
    norm = normalize_vi_text(text)
    all_tokens = [w for w in norm.split(" ") if len(w) >= 2]
    filtered = [w for w in all_tokens if w not in VIETNAMESE_STOPWORDS]
    effective = list(filtered if filtered else all_tokens)

    # Multi-syllable Vietnamese compound bigrams (e.g. "dat_ban", "hai_san", "hoan_coc")
    for idx in range(len(all_tokens) - 1):
        effective.append(f"{all_tokens[idx]}_{all_tokens[idx + 1]}")

    if heading:
        h_norm = normalize_vi_text(heading)
        h_tokens = [w for w in h_norm.split(" ") if len(w) >= 2 and w not in VIETNAMESE_STOPWORDS]
        effective.extend(h_tokens * 2)
        for idx in range(len(h_tokens) - 1):
            effective.extend([f"{h_tokens[idx]}_{h_tokens[idx + 1]}"] * 2)

    return effective


def bm25_rank(
    query: str,
    chunks: list[dict[str, Any]],
    k1: float = 1.5,
    b: float = 0.75,
    top_k: int = 25,
) -> list[tuple[str, int, float]]:
    """Compute Okapi BM25 ranking over contextualized chunks. Returns [(chunk_id, rank_1based, score)]."""
    q_tokens = vietnamese_bm25_tokenize(query)
    if not q_tokens or not chunks:
        return []

    doc_tokens: list[list[str]] = []
    df: Counter[str] = Counter()
    for ch in chunks:
        heading = f"{ch.get('doc_title', '')} {ch.get('section_title', '')}".strip()
        toks = vietnamese_bm25_tokenize(str(ch.get("embedding_text") or ch.get("content") or ""), heading=heading)
        doc_tokens.append(toks)
        for t in set(toks):
            df[t] += 1

    n_docs = len(chunks)
    avgdl = (sum(len(t) for t in doc_tokens) / n_docs) or 1.0
    q_unique = list(dict.fromkeys(q_tokens))

    scored: list[tuple[str, float]] = []
    for ch, toks in zip(chunks, doc_tokens):
        if not toks:
            continue
        tf = Counter(toks)
        dl = len(toks)
        score = 0.0
        for qt in q_unique:
            f = tf.get(qt, 0)
            if f == 0:
                continue
            n_q = df.get(qt, 0)
            idf = math.log(1.0 + (n_docs - n_q + 0.5) / (n_q + 0.5))
            denom = f + k1 * (1.0 - b + b * (dl / avgdl))
            score += idf * (f * (k1 + 1.0)) / denom
        if score > 0:
            scored.append((str(ch["chunk_id"]), round(score, 6)))

    scored.sort(key=lambda pair: (-pair[1], pair[0]))
    return [(cid, rank, sc) for rank, (cid, sc) in enumerate(scored[:top_k], start=1)]


# ---------------------------------------------------------------------------
# Embedding helper with fallback & LRU query cache
# ---------------------------------------------------------------------------

def _llm_budget() -> float:
    """Seconds the KB sync may spend on LLM contextual headers (KB_SYNC_LLM_BUDGET)."""
    try:
        return max(0.0, float(os.getenv("KB_SYNC_LLM_BUDGET", "20").strip() or 20))
    except ValueError:
        return 20.0


def _embed_texts_with_fallback(
    texts: list[str],
    is_query: bool = False,
    timeout: float = 35.0,
    batch_size: int | None = None,
) -> tuple[list[list[float]], str]:
    """Embed texts with EMBEDDING_MODEL (voyage-4-lite), retrying 429s and trying
    EMBEDDING_FALLBACK_MODEL (if set) when the main model is unavailable."""
    if not texts:
        return [], rag.embedding_model()
    kind = "query" if is_query else "document"
    errors: list[str] = []
    models = rag._models()
    if not models:
        raise rag.EmbeddingError(f"missing API key for {rag.embedding_model()}")
    deadline = time.perf_counter() + timeout
    for model in models:
        # Voyage free tier without a card is 3 requests/min, so send large batches.
        size = batch_size or (128 if rag.provider(model) == "voyage" else 15)
        vectors: list[list[float]] = []
        try:
            for start in range(0, len(texts), size):
                if start > 0:
                    time.sleep(1.2)  # stay comfortably inside free-tier TPM/RPM
                batch = texts[start : start + size]
                for attempt in range(4):
                    remaining = deadline - time.perf_counter()
                    if remaining <= 1:
                        raise rag.EmbeddingError("timeout")
                    try:
                        vecs = rag._embed_batch(batch, model, remaining, kind)
                        vectors.extend(vecs)
                        break
                    except rag.EmbeddingError as exc:
                        wait = 10.0 * (attempt + 1)
                        if exc.status == 429 and attempt < 3 and not is_query and deadline - time.perf_counter() > wait + 3:
                            time.sleep(wait)
                            continue
                        raise
            return vectors, model
        except rag.EmbeddingError as exc:
            errors.append(f"{model}: {exc}")
            if not (rag._model_unavailable(exc) or exc.status == 429):
                break
    raise rag.EmbeddingError(" | ".join(errors))


def embed_query_cached(query: str) -> tuple[list[float], str]:
    cache_k = f"{rag.embedding_model()}|{rag.embedding_dim()}|{query.strip().lower()}"
    with _QUERY_CACHE_LOCK:
        if cache_k in _QUERY_VEC_CACHE:
            _QUERY_VEC_CACHE.move_to_end(cache_k)
            return list(_QUERY_VEC_CACHE[cache_k]), rag.embedding_model()
    vecs, model_used = _embed_texts_with_fallback([query], is_query=True, timeout=10.0)
    vec = vecs[0]
    with _QUERY_CACHE_LOCK:
        _QUERY_VEC_CACHE[cache_k] = vec
        _QUERY_VEC_CACHE.move_to_end(cache_k)
        while len(_QUERY_VEC_CACHE) > _QUERY_CACHE_MAX:
            _QUERY_VEC_CACHE.popitem(last=False)
    return vec, model_used


# ---------------------------------------------------------------------------
# Delta Sync Pipeline (Live PostgreSQL -> Contextual Retrieval -> Embeddings)
# ---------------------------------------------------------------------------

def sync_knowledge_base(
    use_llm_context: bool = True,
    contextualize_menu_with_llm: bool = False,
    force_reembed: bool = False,
    llm_budget_seconds: float | None = None,
) -> dict[str, Any]:
    """Build canonical KB from live DB + policies, enrich via Contextual Retrieval,
    embed changed chunks with voyage-4-lite, and persist into PostgreSQL."""
    t0 = time.perf_counter()
    db.ensure_harness_schema()
    use_pgvec = db.has_pgvector()

    docs = kb_catalog.build_live_catalog()
    docs_with_chunks: list[tuple[dict[str, Any], list[dict[str, Any]]]] = []
    for doc in docs:
        if doc["doc_type"] in ("menu_item", "combo"):
            chunks = [
                {
                    "chunk_id": f"{doc['id']}#0",
                    "doc_id": doc["id"],
                    "chunk_index": 0,
                    "section_title": doc["title"],
                    "content": doc["content_markdown"],
                }
            ]
        else:
            raw_sections = kb_catalog.split_markdown_sections(doc["content_markdown"], doc["title"])
            chunks = [
                {
                    "chunk_id": f"{doc['id']}#{idx}",
                    "doc_id": doc["id"],
                    "chunk_index": idx,
                    "section_title": sec["section_title"],
                    "content": sec["content"],
                }
                for idx, sec in enumerate(raw_sections)
            ]
        docs_with_chunks.append((doc, chunks))

    # Load existing cached contexts & embeddings from PostgreSQL for SHA-256 delta sync
    existing_ctx_cache: dict[str, tuple[str, str]] = {}
    existing_emb_by_id: dict[str, dict[str, Any]] = {}
    with db.get_conn(autocommit=True) as conn:
        for row in conn.execute(
            """
            SELECT chunk_id, context_cache_key, context_summary, context_status,
                   content_hash, embedding_model, embedding_dim, embedding_json
            FROM kb_chunks
            """
        ).fetchall():
            if row.get("context_cache_key") and row.get("context_summary"):
                existing_ctx_cache[str(row["context_cache_key"])] = (
                    str(row["context_summary"]),
                    str(row["context_status"] or "OK"),
                )
            existing_emb_by_id[str(row["chunk_id"])] = dict(row)

    ctx_out = contextualizer.resolve_contexts_for_documents(
        docs_with_chunks,
        cached_by_key=existing_ctx_cache,
        use_llm=use_llm_context,
        contextualize_menu_with_llm=contextualize_menu_with_llm,
        budget_seconds=llm_budget_seconds if llm_budget_seconds is not None else _llm_budget(),
    )
    ctx_by_id = ctx_out["by_chunk_id"]

    # Prepare chunk records & determine which chunks need fresh embeddings
    prepared_chunks: list[dict[str, Any]] = []
    need_embed_indices: list[int] = []
    target_model = rag.embedding_model()
    target_dim = rag.embedding_dim()

    for doc, chunks in docs_with_chunks:
        for ch in chunks:
            cid = ch["chunk_id"]
            cinfo = ctx_by_id.get(cid, {})
            ctx_summary = cinfo.get("context_summary", "")
            ctx_status = cinfo.get("context_status", "STRUCTURED_OK")
            ctx_cache_key = cinfo.get("context_cache_key")

            emb_text = contextualizer.build_contextual_embedding_text(
                category=str(doc["category"]),
                doc_title=str(doc["title"]),
                section_title=str(ch["section_title"]),
                content=str(ch["content"]),
                context_summary=ctx_summary,
            )
            emb_hash = kb_catalog.sha256_hex(f"{target_model}|{target_dim}|{emb_text}")

            prev = existing_emb_by_id.get(cid)
            reused_vec = None
            reused_model = None
            if (
                not force_reembed
                and prev is not None
                and prev.get("content_hash") == emb_hash
                and prev.get("embedding_json")
                and int(prev.get("embedding_dim") or 0) == target_dim
            ):
                reused_vec = prev["embedding_json"]
                reused_model = prev.get("embedding_model") or target_model

            rec = {
                "chunk_id": cid,
                "doc_id": doc["id"],
                "doc_type": doc["doc_type"],
                "source_id": doc.get("source_id"),
                "chunk_index": ch["chunk_index"],
                "section_title": ch["section_title"],
                "content": ch["content"],
                "context_summary": ctx_summary,
                "context_status": ctx_status,
                "context_cache_key": ctx_cache_key,
                "embedding_text": emb_text,
                "content_hash": emb_hash,
                "embedding_json": reused_vec,
                "embedding_model": reused_model,
                "embedding_dim": target_dim,
            }
            if reused_vec is None:
                need_embed_indices.append(len(prepared_chunks))
            prepared_chunks.append(rec)

    embedded_now = 0
    embed_error: str | None = None
    model_used = target_model
    if need_embed_indices and rag.embedding_configured():
        try:
            texts_to_embed = [prepared_chunks[i]["embedding_text"] for i in need_embed_indices]
            vectors, model_used = _embed_texts_with_fallback(texts_to_embed, is_query=False, timeout=25.0)
            for idx, vec in zip(need_embed_indices, vectors):
                prepared_chunks[idx]["embedding_json"] = vec
                prepared_chunks[idx]["embedding_model"] = model_used
                prepared_chunks[idx]["embedding_dim"] = len(vec)
            embedded_now = len(vectors)
        except Exception as exc:
            embed_error = str(exc)[:300]
            logger.warning("KB embedding sync failed (BM25 still indexed): %s", embed_error)

    active_doc_ids = [d["id"] for d in docs]
    active_chunk_ids = [c["chunk_id"] for c in prepared_chunks]

    with db.transaction() as conn:
        for doc in docs:
            conn.execute(
                """
                INSERT INTO kb_documents (
                    id, doc_type, source_table, source_id, title, category,
                    content_markdown, metadata, content_hash, is_active
                )
                VALUES (%s, %s, %s, %s, %s, %s, %s, %s::jsonb, %s, 1)
                ON CONFLICT (id) DO UPDATE SET
                    doc_type = EXCLUDED.doc_type,
                    source_table = EXCLUDED.source_table,
                    source_id = EXCLUDED.source_id,
                    title = EXCLUDED.title,
                    category = EXCLUDED.category,
                    content_markdown = EXCLUDED.content_markdown,
                    metadata = EXCLUDED.metadata,
                    content_hash = EXCLUDED.content_hash,
                    is_active = 1,
                    updated_at = CURRENT_TIMESTAMP
                """,
                (
                    doc["id"],
                    doc["doc_type"],
                    doc.get("source_table"),
                    doc.get("source_id"),
                    doc["title"],
                    doc["category"],
                    doc["content_markdown"],
                    json.dumps(doc.get("metadata") or {}, ensure_ascii=False),
                    doc["content_hash"],
                ),
            )

        if active_doc_ids:
            conn.execute("DELETE FROM kb_documents WHERE NOT (id = ANY(%s))", (active_doc_ids,))

        for ch in prepared_chunks:
            vec_json = json.dumps(ch["embedding_json"]) if ch["embedding_json"] is not None else None
            if use_pgvec and ch["embedding_json"] is not None and len(ch["embedding_json"]) == db.pgvector_dim():
                vec_lit = db.format_vector_literal(ch["embedding_json"])
                conn.execute(
                    """
                    INSERT INTO kb_chunks (
                        chunk_id, doc_id, chunk_index, section_title, content,
                        context_summary, context_status, context_cache_key,
                        embedding_text, embedding_model, embedding_dim,
                        embedding_json, embedding_vec, content_hash
                    )
                    VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s::jsonb, %s::vector, %s)
                    ON CONFLICT (chunk_id) DO UPDATE SET
                        doc_id = EXCLUDED.doc_id,
                        chunk_index = EXCLUDED.chunk_index,
                        section_title = EXCLUDED.section_title,
                        content = EXCLUDED.content,
                        context_summary = EXCLUDED.context_summary,
                        context_status = EXCLUDED.context_status,
                        context_cache_key = EXCLUDED.context_cache_key,
                        embedding_text = EXCLUDED.embedding_text,
                        embedding_model = EXCLUDED.embedding_model,
                        embedding_dim = EXCLUDED.embedding_dim,
                        embedding_json = EXCLUDED.embedding_json,
                        embedding_vec = EXCLUDED.embedding_vec,
                        content_hash = EXCLUDED.content_hash,
                        updated_at = CURRENT_TIMESTAMP
                    """,
                    (
                        ch["chunk_id"], ch["doc_id"], ch["chunk_index"], ch["section_title"],
                        ch["content"], ch["context_summary"], ch["context_status"], ch["context_cache_key"],
                        ch["embedding_text"], ch["embedding_model"], ch["embedding_dim"],
                        vec_json, vec_lit, ch["content_hash"],
                    ),
                )
            else:
                conn.execute(
                    """
                    INSERT INTO kb_chunks (
                        chunk_id, doc_id, chunk_index, section_title, content,
                        context_summary, context_status, context_cache_key,
                        embedding_text, embedding_model, embedding_dim,
                        embedding_json, content_hash
                    )
                    VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s::jsonb, %s)
                    ON CONFLICT (chunk_id) DO UPDATE SET
                        doc_id = EXCLUDED.doc_id,
                        chunk_index = EXCLUDED.chunk_index,
                        section_title = EXCLUDED.section_title,
                        content = EXCLUDED.content,
                        context_summary = EXCLUDED.context_summary,
                        context_status = EXCLUDED.context_status,
                        context_cache_key = EXCLUDED.context_cache_key,
                        embedding_text = EXCLUDED.embedding_text,
                        embedding_model = EXCLUDED.embedding_model,
                        embedding_dim = EXCLUDED.embedding_dim,
                        embedding_json = EXCLUDED.embedding_json,
                        content_hash = EXCLUDED.content_hash,
                        updated_at = CURRENT_TIMESTAMP
                    """,
                    (
                        ch["chunk_id"], ch["doc_id"], ch["chunk_index"], ch["section_title"],
                        ch["content"], ch["context_summary"], ch["context_status"], ch["context_cache_key"],
                        ch["embedding_text"], ch["embedding_model"], ch["embedding_dim"],
                        vec_json, ch["content_hash"],
                    ),
                )

            # Mirror menu_item embeddings into legacy `menu_embeddings` table as well
            if ch["doc_type"] == "menu_item" and ch["source_id"] is not None and vec_json is not None:
                conn.execute(
                    """
                    INSERT INTO menu_embeddings (menu_item_id, model, content, embedding)
                    VALUES (%s, %s, %s, %s::jsonb)
                    ON CONFLICT (menu_item_id) DO UPDATE SET
                        model = EXCLUDED.model,
                        content = EXCLUDED.content,
                        embedding = EXCLUDED.embedding,
                        updated_at = CURRENT_TIMESTAMP
                    """,
                    (int(ch["source_id"]), ch["embedding_model"] or model_used, ch["embedding_text"], vec_json),
                )

        if active_chunk_ids:
            conn.execute("DELETE FROM kb_chunks WHERE NOT (chunk_id = ANY(%s))", (active_chunk_ids,))

    elapsed_ms = int((time.perf_counter() - t0) * 1000)
    return {
        "docs_total": len(docs),
        "chunks_total": len(prepared_chunks),
        "chunks_embedded": embedded_now,
        "chunks_reused": len(prepared_chunks) - len(need_embed_indices),
        "embedding_model": model_used,
        "embedding_dim": target_dim,
        "pgvector_enabled": use_pgvec,
        "contextual_stats": ctx_out["stats"],
        "llm_pending": int(ctx_out["stats"].get("pending", 0)),
        "embed_error": embed_error,
        "latency_ms": elapsed_ms,
    }


# ---------------------------------------------------------------------------
# Hybrid Retrieval (BM25 + pgvector/JSONB Cosine + Weighted RRF + Sibling Expansion)
# ---------------------------------------------------------------------------

def rrf_fuse(
    bm25_ranked: list[tuple[str, int, float]],
    vec_ranked: list[tuple[str, int, float]],
    rrf_k: int = 40,
    bm25_weight: float = 1.2,
    vec_weight: float = 1.0,
) -> list[dict[str, Any]]:
    bm25_map = {cid: (rank, score) for cid, rank, score in bm25_ranked}
    vec_map = {cid: (rank, sim) for cid, rank, sim in vec_ranked}
    all_cids = list(dict.fromkeys([*bm25_map.keys(), *vec_map.keys()]))

    fused: list[dict[str, Any]] = []
    for cid in all_cids:
        b_rank, b_score = bm25_map.get(cid, (None, 0.0))
        v_rank, v_sim = vec_map.get(cid, (None, 0.0))
        b_part = bm25_weight / (rrf_k + b_rank) if b_rank else 0.0
        v_part = vec_weight / (rrf_k + v_rank) if v_rank else 0.0
        sim_bonus = v_sim * 0.015 if v_sim > 0.35 else 0.0
        rrf_score = b_part + v_part + sim_bonus
        if rrf_score > 0:
            fused.append(
                {
                    "chunk_id": cid,
                    "rrf_score": round(rrf_score, 6),
                    "bm25_rank": b_rank,
                    "bm25_score": b_score,
                    "vector_rank": v_rank,
                    "vector_sim": round(float(v_sim), 4),
                }
            )
    fused.sort(key=lambda r: (-r["rrf_score"], r["chunk_id"]))
    return fused


def hybrid_search(
    query: str,
    top_k: int = 8,
    doc_types: list[str] | None = None,
    expand_siblings: bool = True,
    max_sibling_chars: int = 3200,
) -> dict[str, Any]:
    """Run Contextual Hybrid Retrieval (Vietnamese BM25 + Vector Cosine + RRF + Sibling Expansion)."""
    t0 = time.perf_counter()
    db.ensure_harness_schema()
    use_pgvec = db.has_pgvector()

    where_sql = "WHERE d.is_active = 1"
    params: list[Any] = []
    if doc_types:
        where_sql += " AND d.doc_type = ANY(%s)"
        params.append(list(doc_types))

    with db.get_conn(autocommit=True) as conn:
        rows = conn.execute(
            f"""
            SELECT c.chunk_id, c.doc_id, c.chunk_index, c.section_title, c.content,
                   c.context_summary, c.context_status, c.embedding_text,
                   c.embedding_json, c.embedding_model,
                   d.doc_type, d.title AS doc_title, d.category, d.metadata AS doc_metadata
            FROM kb_chunks c
            JOIN kb_documents d ON d.id = c.doc_id
            {where_sql}
            ORDER BY c.doc_id, c.chunk_index
            """,
            params,
        ).fetchall()

        if not rows:
            # Auto-bootstrap KB on first call if table is empty
            sync_knowledge_base(use_llm_context=False)
            rows = conn.execute(
                f"""
                SELECT c.chunk_id, c.doc_id, c.chunk_index, c.section_title, c.content,
                       c.context_summary, c.context_status, c.embedding_text,
                       c.embedding_json, c.embedding_model,
                       d.doc_type, d.title AS doc_title, d.category, d.metadata AS doc_metadata
                FROM kb_chunks c
                JOIN kb_documents d ON d.id = c.doc_id
                {where_sql}
                ORDER BY c.doc_id, c.chunk_index
                """,
                params,
            ).fetchall()

        chunks_by_id = {str(r["chunk_id"]): dict(r) for r in rows}
        all_chunks = list(chunks_by_id.values())

        # 1. Vietnamese BM25 ranking
        bm25_ranked = bm25_rank(query, all_chunks, top_k=25)

        # 2. Vector Cosine ranking (pgvector HNSW when available, JSONB fallback otherwise)
        vec_ranked: list[tuple[str, int, float]] = []
        retrieval_mode = "bm25_only"
        embed_error: str | None = None
        if rag.embedding_configured() and all_chunks:
            try:
                q_vec, _ = embed_query_cached(query)
                if use_pgvec and len(q_vec) == db.pgvector_dim():
                    vec_lit = db.format_vector_literal(q_vec)
                    vec_params: list[Any] = [vec_lit]
                    vec_where = "WHERE d.is_active = 1 AND c.embedding_vec IS NOT NULL"
                    if doc_types:
                        vec_where += " AND d.doc_type = ANY(%s)"
                        vec_params.append(list(doc_types))
                    vec_params.append(vec_lit)
                    vec_rows = conn.execute(
                        f"""
                        SELECT c.chunk_id, (1 - (c.embedding_vec <=> %s::vector)) AS sim
                        FROM kb_chunks c
                        JOIN kb_documents d ON d.id = c.doc_id
                        {vec_where}
                        ORDER BY c.embedding_vec <=> %s::vector
                        LIMIT 25
                        """,
                        vec_params,
                    ).fetchall()
                    vec_ranked = [
                        (str(r["chunk_id"]), idx, float(r["sim"] or 0.0))
                        for idx, r in enumerate(vec_rows, start=1)
                        if float(r["sim"] or 0.0) > 0.25
                    ]
                    retrieval_mode = "hybrid_pgvector_bm25_rrf"
                else:
                    scored_v = []
                    for ch in all_chunks:
                        v = ch.get("embedding_json")
                        if isinstance(v, list) and len(v) == len(q_vec):
                            sim = rag.cosine(q_vec, v)
                            if sim > 0.25:
                                scored_v.append((str(ch["chunk_id"]), sim))
                    scored_v.sort(key=lambda p: (-p[1], p[0]))
                    vec_ranked = [(cid, idx, sim) for idx, (cid, sim) in enumerate(scored_v[:25], start=1)]
                    retrieval_mode = "hybrid_jsonb_bm25_rrf"
            except Exception as exc:
                embed_error = str(exc)[:250]
                logger.warning("Vector search error; falling back to BM25: %s", embed_error)

    fused = rrf_fuse(bm25_ranked, vec_ranked, rrf_k=40)
    top_hits = fused[: max(1, top_k)]
    selected_ids = {h["chunk_id"] for h in top_hits}

    results: list[dict[str, Any]] = []
    for h in top_hits:
        ch = chunks_by_id[h["chunk_id"]]
        results.append(
            {
                "chunk_id": ch["chunk_id"],
                "doc_id": ch["doc_id"],
                "doc_type": ch["doc_type"],
                "doc_title": ch["doc_title"],
                "category": ch["category"],
                "section_title": ch["section_title"],
                "content": ch["content"],
                "context_summary": ch["context_summary"],
                "metadata": ch.get("doc_metadata") or {},
                "rrf_score": h["rrf_score"],
                "bm25_rank": h["bm25_rank"],
                "vector_rank": h["vector_rank"],
                "vector_sim": h["vector_sim"],
            }
        )

    # 3. Sibling chunk expansion for multi-section policy/FAQ docs
    siblings: list[dict[str, Any]] = []
    if expand_siblings and results:
        used_chars = 0
        seen_docs: set[str] = set()
        for hit in results[:3]:
            if hit["doc_type"] in ("menu_item", "combo") or hit["doc_id"] in seen_docs:
                continue
            seen_docs.add(hit["doc_id"])
            doc_chunks = [c for c in all_chunks if c["doc_id"] == hit["doc_id"]]
            for sc in doc_chunks:
                if sc["chunk_id"] in selected_ids:
                    continue
                content = str(sc.get("content") or "")
                if used_chars + len(content) > max_sibling_chars:
                    break
                siblings.append(
                    {
                        "chunk_id": sc["chunk_id"],
                        "doc_id": sc["doc_id"],
                        "doc_title": sc["doc_title"],
                        "section_title": sc["section_title"],
                        "content": content,
                    }
                )
                selected_ids.add(sc["chunk_id"])
                used_chars += len(content)

    return {
        "query": query,
        "mode": retrieval_mode,
        "embed_error": embed_error,
        "results": results,
        "siblings": siblings,
        "latency_ms": int((time.perf_counter() - t0) * 1000),
    }


def kb_status() -> dict[str, Any]:
    """Return live PostgreSQL Knowledge Base & Contextual Embedding diagnostics."""
    db.ensure_harness_schema()
    use_pgvec = db.has_pgvector()
    with db.get_conn(autocommit=True) as conn:
        by_type = conn.execute(
            "SELECT doc_type, COUNT(*) AS cnt FROM kb_documents WHERE is_active = 1 GROUP BY doc_type ORDER BY doc_type"
        ).fetchall()
        chunk_stats = conn.execute(
            """
            SELECT COUNT(*) AS total_chunks,
                   COUNT(*) FILTER (WHERE embedding_json IS NOT NULL) AS embedded_chunks,
                   COUNT(*) FILTER (WHERE context_summary <> '') AS contextualized_chunks,
                   COUNT(*) FILTER (WHERE context_status LIKE 'OK%' OR context_status LIKE 'CACHED:OK%') AS llm_context_chunks,
                   MAX(updated_at) AS last_synced_at
            FROM kb_chunks
            """
        ).fetchone() or {}
        legacy_count = conn.execute("SELECT COUNT(*) AS cnt FROM menu_embeddings").fetchone() or {"cnt": 0}

    return {
        "docs_by_type": {str(r["doc_type"]): int(r["cnt"]) for r in by_type},
        "docs_total": sum(int(r["cnt"]) for r in by_type),
        "chunks_total": int(chunk_stats.get("total_chunks") or 0),
        "embedded_chunks": int(chunk_stats.get("embedded_chunks") or 0),
        "contextualized_chunks": int(chunk_stats.get("contextualized_chunks") or 0),
        "llm_context_chunks": int(chunk_stats.get("llm_context_chunks") or 0),
        "menu_embeddings_count": int(legacy_count.get("cnt") or 0),
        "embedding_model": rag.embedding_model(),
        "embedding_fallback_model": rag.embedding_fallback_model(),
        "embedding_dim": rag.embedding_dim(),
        "pgvector_enabled": use_pgvec,
        "last_synced_at": str(chunk_stats["last_synced_at"]) if chunk_stats.get("last_synced_at") else None,
    }
