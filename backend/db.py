"""Lightweight PostgreSQL helper for the FastAPI Contextual RAG & Agentic Harness.

Reads either DATABASE_URL / DB_URL or DB_HOST/DB_PORT/DB_NAME/DB_USER/DB_PASS
(matching app/Core/Database.php). Supports optional pgvector detection so the
same code runs on pgvector-enabled PostgreSQL and standard PostgreSQL alike.
"""

from __future__ import annotations

import contextlib
import logging
import os
from pathlib import Path
from typing import Any, Iterator

import psycopg
from psycopg.rows import dict_row

logger = logging.getLogger("rma_db")

_pgvector_available: bool | None = None
_pgvector_dim: int | None = None
_schema_ensured = False


def _env(name: str, default: str = "") -> str:
    value = os.getenv(name, "").strip().strip('"').strip("'").strip()
    return value or default


def db_configured() -> bool:
    return bool(_env("DATABASE_URL") or _env("DB_URL") or _env("DB_HOST"))


def connection_kwargs() -> dict[str, Any]:
    url = _env("DATABASE_URL") or _env("DB_URL")
    host_env = _env("DB_HOST")
    if not url and host_env.lower().startswith(("postgres://", "postgresql://")):
        url = host_env
    if url:
        return {"conninfo": url, "row_factory": dict_row, "connect_timeout": 8}

    kwargs: dict[str, Any] = {
        "host": host_env or "127.0.0.1",
        "port": int(_env("DB_PORT", "5432")),
        "dbname": _env("DB_NAME", "restaurant_management_ai"),
        "user": _env("DB_USER", "demo"),
        "password": _env("DB_PASS", "demo1234"),
        "row_factory": dict_row,
        "connect_timeout": 8,
    }
    sslmode = _env("DB_SSLMODE")
    if sslmode:
        kwargs["sslmode"] = sslmode
    return kwargs


def get_conn(autocommit: bool = False) -> psycopg.Connection[dict[str, Any]]:
    kwargs = connection_kwargs()
    if "conninfo" in kwargs:
        conn = psycopg.connect(
            kwargs["conninfo"],
            row_factory=dict_row,
            connect_timeout=kwargs["connect_timeout"],
            autocommit=autocommit,
        )
    else:
        conn = psycopg.connect(autocommit=autocommit, **kwargs)
    return conn


@contextlib.contextmanager
def transaction() -> Iterator[psycopg.Connection[dict[str, Any]]]:
    conn = get_conn(autocommit=False)
    try:
        yield conn
        conn.commit()
    except Exception:
        conn.rollback()
        raise
    finally:
        conn.close()


def has_pgvector(force_refresh: bool = False) -> bool:
    global _pgvector_available
    if _pgvector_available is not None and not force_refresh:
        return _pgvector_available
    try:
        with get_conn(autocommit=True) as conn:
            row = conn.execute(
                """
                SELECT EXISTS (
                    SELECT 1 FROM information_schema.columns
                    WHERE table_name = 'kb_chunks' AND column_name = 'embedding_vec'
                ) AS ok
                """
            ).fetchone()
            _pgvector_available = bool(row and row.get("ok"))
    except Exception as exc:
        logger.warning("pgvector check failed: %s", exc)
        _pgvector_available = False
    return _pgvector_available


def pgvector_dim() -> int:
    """Dimension of kb_chunks.embedding_vec (0 when pgvector is not available)."""
    return _pgvector_dim or 0


def _sync_vector_dim(conn: psycopg.Connection[dict[str, Any]]) -> None:
    """Resize kb_chunks.embedding_vec to the embedding model's dimension.

    The column was created as vector(768) for gemini-embedding-2; voyage-4-lite
    returns 1024 dimensions.  Old vectors cannot be converted, so the column is
    re-created empty and the next knowledge-base sync re-embeds every chunk.
    """
    global _pgvector_dim
    import rag  # local import: rag does not depend on db

    row = conn.execute(
        """
        SELECT a.atttypmod AS dim
        FROM pg_attribute a
        WHERE a.attrelid = to_regclass('kb_chunks') AND a.attname = 'embedding_vec' AND NOT a.attisdropped
        """
    ).fetchone()
    if not row:
        _pgvector_dim = None
        return
    current = int(row.get("dim") or 0)
    target = rag.embedding_dim()
    if current == target:
        _pgvector_dim = current
        return
    if target > 2000:
        # pgvector HNSW indexes support at most 2,000 dimensions; use JSONB cosine instead.
        _pgvector_dim = current
        return
    try:
        conn.execute("DROP INDEX IF EXISTS idx_kb_chunks_vec_hnsw")
        conn.execute("ALTER TABLE kb_chunks DROP COLUMN embedding_vec")
        conn.execute(f"ALTER TABLE kb_chunks ADD COLUMN embedding_vec vector({int(target)})")
        conn.execute(
            "CREATE INDEX IF NOT EXISTS idx_kb_chunks_vec_hnsw ON kb_chunks USING hnsw (embedding_vec vector_cosine_ops)"
        )
        _pgvector_dim = target
        logger.info("Resized kb_chunks.embedding_vec from %s to %s dimensions", current, target)
    except Exception as exc:
        logger.warning("Could not resize kb_chunks.embedding_vec to %s: %s", target, exc)
        _pgvector_dim = current


def ensure_harness_schema(force: bool = False) -> bool:
    """Idempotently apply the Harness & Contextual RAG migration if needed."""
    global _schema_ensured
    if _schema_ensured and not force:
        return True
    migration_path = Path(__file__).resolve().parents[1] / "database" / "migrations" / "20261217_ai_harness_rag.sql"
    if not migration_path.is_file():
        return False
    sql = migration_path.read_text(encoding="utf-8")
    try:
        with get_conn(autocommit=True) as conn:
            conn.execute(sql)
            _sync_vector_dim(conn)
        _schema_ensured = True
        has_pgvector(force_refresh=True)
        return True
    except Exception as exc:
        logger.warning("ensure_harness_schema failed: %s", exc)
        return False


def format_vector_literal(vec: list[float]) -> str:
    return "[" + ",".join(f"{float(v):.6f}" for v in vec) + "]"
