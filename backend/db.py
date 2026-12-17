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
        _schema_ensured = True
        has_pgvector(force_refresh=True)
        return True
    except Exception as exc:
        logger.warning("ensure_harness_schema failed: %s", exc)
        return False


def format_vector_literal(vec: list[float]) -> str:
    return "[" + ",".join(f"{float(v):.6f}" for v in vec) + "]"
