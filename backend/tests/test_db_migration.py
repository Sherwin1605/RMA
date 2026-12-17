"""Integration tests for Harness & Contextual RAG PostgreSQL schema migration."""

from __future__ import annotations

import sys
from pathlib import Path

import pytest

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

import db  # noqa: E402


def _db_ready() -> bool:
    try:
        with db.get_conn(autocommit=True) as conn:
            conn.execute("SELECT 1").fetchone()
        return True
    except Exception:
        return False


@pytest.mark.skipif(not _db_ready(), reason="PostgreSQL not reachable in unit test env")
def test_migration_is_idempotent_and_creates_all_tables():
    assert db.ensure_harness_schema(force=True) is True
    assert db.ensure_harness_schema(force=True) is True
    with db.get_conn(autocommit=True) as conn:
        rows = conn.execute(
            """
            SELECT table_name FROM information_schema.tables
            WHERE table_schema = 'public'
              AND table_name IN ('kb_documents', 'kb_chunks', 'ai_action_requests', 'ai_tool_logs')
            """
        ).fetchall()
        found = {r["table_name"] for r in rows}
        assert found == {"kb_documents", "kb_chunks", "ai_action_requests", "ai_tool_logs"}
        col = conn.execute(
            """
            SELECT column_name FROM information_schema.columns
            WHERE table_name = 'ai_messages' AND column_name = 'metadata'
            """
        ).fetchone()
        assert col is not None
    assert db.has_pgvector(force_refresh=True) is True
