"""FastAPI entry point for the R&A Agentic Harness & Contextual Retrieval RAG service."""

from __future__ import annotations

import os
import sys
from pathlib import Path
from typing import Any

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from fastapi import FastAPI, Header, HTTPException
from pydantic import BaseModel, Field

try:
    from dotenv import load_dotenv
except ImportError:
    load_dotenv = None

if load_dotenv is not None:
    load_dotenv(Path(__file__).resolve().parents[1] / ".env", override=False)
    load_dotenv(Path(__file__).resolve().parents[1] / ".." / ".env", override=False)

import ai_service
import db
import harness
import harness_tools
import hybrid_rag
import rag

app = FastAPI(title="Restaurant Management & AI Harness", version="2.0.0")


def _require_internal_token(x_internal_token: str | None) -> None:
    expected = os.getenv("AI_INTERNAL_TOKEN", "").strip()
    if expected and x_internal_token != expected:
        raise HTTPException(status_code=401, detail="Invalid internal token")


class RecommendRequest(BaseModel):
    message: str = Field(..., min_length=1, max_length=2000)
    party_size: int | None = Field(default=None, ge=1, le=50)
    budget: float = Field(default=0, ge=0)
    dietary: str = Field(default="", max_length=500)
    conversation_id: int | None = None
    menu: list[dict[str, Any]] | None = None
    history: list[dict[str, Any]] | None = None


class HarnessChatRequest(BaseModel):
    message: str = Field(..., min_length=1, max_length=2000)
    conversation_id: int | None = None
    history: list[dict[str, Any]] | None = None
    user_context: dict[str, Any] | None = None


class KbSyncRequest(BaseModel):
    use_llm_context: bool = True
    contextualize_menu_with_llm: bool = False
    force_reembed: bool = False


class ActionConfirmRequest(BaseModel):
    user_id: int = Field(..., ge=1)


class AdminDecisionRequest(BaseModel):
    admin_user_id: int = Field(..., ge=1)
    decision: str = Field(..., pattern="^(approve|reject)$")
    review_note: str = Field(default="", max_length=500)


class SepayPaidEventRequest(BaseModel):
    payment_reference: str = Field(..., min_length=4, max_length=64)
    event_id: str = Field(..., min_length=1, max_length=120)
    amount: float = Field(..., ge=0)
    raw_payload: dict[str, Any] | None = None


@app.get("/api/health")
def health() -> dict[str, Any]:
    kb_diag = None
    if db.db_configured():
        try:
            kb_diag = hybrid_rag.kb_status()
        except Exception as exc:
            kb_diag = {"error": str(exc)[:200]}
    return {
        "success": True,
        "data": {
            "status": "ok",
            "service": "ai-harness",
            "model": ai_service.chat_model_name(),
            "deepseek_model": ai_service.deepseek_model_name(),
            "deepseek_configured": bool(ai_service.deepseek_api_key()),
            "gemini_model": ai_service.model_name(),
            "fallback_model": ai_service.fallback_model_name(),
            "gemini_configured": bool(ai_service.api_key()),
            "rag_embedding_model": os.getenv("GEMINI_EMBEDDING_MODEL", "gemini-embedding-2"),
            "db_configured": db.db_configured(),
            "pgvector_enabled": db.has_pgvector() if db.db_configured() else False,
            "rag": rag.status(),
            "kb": kb_diag,
            "internal_token_configured": bool(os.getenv("AI_INTERNAL_TOKEN", "").strip()),
            "running_on_vercel": bool(os.getenv("VERCEL")),
        },
    }


@app.post("/api/ai/probe")
def probe(x_internal_token: str | None = Header(default=None)) -> dict[str, Any]:
    _require_internal_token(x_internal_token)
    return {"success": True, "data": ai_service.probe()}


@app.post("/api/ai/recommend")
def recommend(payload: RecommendRequest, x_internal_token: str | None = Header(default=None)) -> dict[str, Any]:
    """Legacy menu advisor endpoint preserved 100% for backward compatibility & core tests."""
    _require_internal_token(x_internal_token)
    result = ai_service.recommend(
        payload.message,
        party_size=payload.party_size,
        budget=payload.budget,
        dietary=payload.dietary,
        conversation_id=payload.conversation_id,
        menu=payload.menu,
        history=payload.history,
    )
    return {"success": True, **result}


@app.post("/api/ai/chat")
def harness_chat(payload: HarnessChatRequest, x_internal_token: str | None = Header(default=None)) -> dict[str, Any]:
    """Agentic Harness chat endpoint with Contextual Hybrid RAG + Scoped Tools + VietQR + HITL."""
    _require_internal_token(x_internal_token)
    result = harness.run_agent_turn(
        message=payload.message,
        history=payload.history,
        user_context=payload.user_context,
        conversation_id=payload.conversation_id,
    )
    return {"success": True, **result}


@app.get("/api/ai/kb/status")
def kb_status(x_internal_token: str | None = Header(default=None)) -> dict[str, Any]:
    _require_internal_token(x_internal_token)
    return {"success": True, "data": hybrid_rag.kb_status()}


@app.post("/api/ai/kb/sync")
def kb_sync(payload: KbSyncRequest, x_internal_token: str | None = Header(default=None)) -> dict[str, Any]:
    _require_internal_token(x_internal_token)
    data = hybrid_rag.sync_knowledge_base(
        use_llm_context=payload.use_llm_context,
        contextualize_menu_with_llm=payload.contextualize_menu_with_llm,
        force_reembed=payload.force_reembed,
    )
    return {"success": True, "data": data}


@app.get("/api/ai/actions/{action_id}")
def action_status(
    action_id: int,
    user_id: int | None = None,
    allow_admin: bool = False,
    x_internal_token: str | None = Header(default=None),
) -> dict[str, Any]:
    _require_internal_token(x_internal_token)
    data = harness_tools.get_action_status(action_id, user_id=user_id, allow_admin=allow_admin)
    if data is None:
        raise HTTPException(status_code=404, detail="Action not found")
    return {"success": True, "data": data}


@app.post("/api/ai/actions/{action_id}/confirm")
def action_confirm(
    action_id: int,
    payload: ActionConfirmRequest,
    x_internal_token: str | None = Header(default=None),
) -> dict[str, Any]:
    _require_internal_token(x_internal_token)
    res = harness_tools.confirm_action(action_id, payload.user_id)
    if not res.get("ok"):
        raise HTTPException(status_code=409, detail=res.get("error") or "Cannot confirm action")
    return {"success": True, "data": res}


@app.post("/api/ai/actions/{action_id}/admin-decision")
def action_admin_decision(
    action_id: int,
    payload: AdminDecisionRequest,
    x_internal_token: str | None = Header(default=None),
) -> dict[str, Any]:
    _require_internal_token(x_internal_token)
    res = harness_tools.admin_decide_action(
        action_id=action_id,
        admin_user_id=payload.admin_user_id,
        decision=payload.decision,
        review_note=payload.review_note,
    )
    if not res.get("ok"):
        raise HTTPException(status_code=409, detail=res.get("error") or "Cannot process decision")
    return {"success": True, "data": res}


@app.post("/api/ai/events/sepay-paid")
def event_sepay_paid(
    payload: SepayPaidEventRequest,
    x_internal_token: str | None = Header(default=None),
) -> dict[str, Any]:
    """Webhook event endpoint called by PHP SepayService after verifying SePay IPN signature.
    Grants the AI Harness `write_db_webhook` permission to finalize the booking (or escalate to HITL)."""
    _require_internal_token(x_internal_token)
    res = harness_tools.handle_sepay_paid_event(
        payment_reference=payload.payment_reference,
        event_id=payload.event_id,
        amount=payload.amount,
        raw_payload=payload.raw_payload,
    )
    return {"success": bool(res.get("ok")), "data": res}
