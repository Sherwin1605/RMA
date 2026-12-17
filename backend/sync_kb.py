#!/usr/bin/env python3
"""CLI utility to run Contextual Retrieval delta sync for the R&A Knowledge Base."""

from __future__ import annotations

import argparse
import json
import time
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

try:
    from dotenv import load_dotenv

    load_dotenv(Path(__file__).resolve().parent / ".env", override=False)
    load_dotenv(Path(__file__).resolve().parent / ".." / ".env", override=False)
except ImportError:
    pass

import hybrid_rag  # noqa: E402


def main() -> None:
    parser = argparse.ArgumentParser(description="Sync R&A Knowledge Base with Contextual Retrieval & Voyage embeddings")
    parser.add_argument("--no-llm-context", action="store_true", help="Use deterministic contextual headers only")
    parser.add_argument("--llm-menu", action="store_true", help="Also run LLM contextualizer on all individual menu items")
    parser.add_argument("--force-reembed", action="store_true", help="Re-embed all chunks ignoring hash cache")
    args = parser.parse_args()

    res = hybrid_rag.sync_knowledge_base(
        use_llm_context=not args.no_llm_context,
        contextualize_menu_with_llm=args.llm_menu,
        force_reembed=args.force_reembed,
        llm_budget_seconds=float("inf"),  # CLI has no request time limit
    )
    # Voyage free tier (3 RPM / 10K TPM) embeds about one batch per minute:
    # keep syncing until every chunk has a vector or no progress is made.
    while res.get("embed_pending") and res.get("chunks_embedded"):
        print(f"... {res['embed_pending']} chunk chưa có vector, chờ 65 giây rồi nhúng tiếp", flush=True)
        time.sleep(65)
        res = hybrid_rag.sync_knowledge_base(
            use_llm_context=not args.no_llm_context,
            contextualize_menu_with_llm=args.llm_menu,
            llm_budget_seconds=float("inf"),
        )
    print(json.dumps(res, ensure_ascii=False, indent=2))


if __name__ == "__main__":
    main()
