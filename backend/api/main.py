"""FastAPI entry point for the menu advisor."""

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
    # Prefer backend/.env, then fall back to the project root .env (the PHP app
    # stores the same Gemini key there in the supplied deployment layout).
    load_dotenv(Path(__file__).resolve().parents[1] / ".env", override=False)
    load_dotenv(Path(__file__).resolve().parents[1] / ".." / ".env", override=False)

import ai_service

app = FastAPI(title="Restaurant Management & AI", version="1.0.0")


class RecommendRequest(BaseModel):
    message: str = Field(..., min_length=1, max_length=2000)
    # Optional: when omitted, the service reads guests/budget/diet from the text.
    party_size: int | None = Field(default=None, ge=1, le=50)
    budget: float = Field(default=0, ge=0)
    dietary: str = Field(default="", max_length=500)
    conversation_id: int | None = None
    menu: list[dict[str, Any]] | None = None
    history: list[dict[str, Any]] | None = None


@app.get("/api/health")
def health() -> dict[str, Any]:
    return {
        "success": True,
        "data": {
            "status": "ok",
            "service": "ai-advisor",
            "model": ai_service.model_name(),
            "fallback_model": ai_service.fallback_model_name(),
            "gemini_configured": bool(ai_service.api_key()),
            "rag": ai_service.rag.status(),
            "internal_token_configured": bool(os.getenv("AI_INTERNAL_TOKEN", "").strip()),
            "running_on_vercel": bool(os.getenv("VERCEL")),
        },
    }


@app.post("/api/ai/probe")
def probe(x_internal_token: str | None = Header(default=None)) -> dict[str, Any]:
    expected = os.getenv("AI_INTERNAL_TOKEN", "").strip()
    if expected and x_internal_token != expected:
        raise HTTPException(status_code=401, detail="Invalid internal token")
    return {"success": True, "data": ai_service.probe()}


@app.post("/api/ai/recommend")
def recommend(payload: RecommendRequest, x_internal_token: str | None = Header(default=None)) -> dict[str, Any]:
    expected = os.getenv("AI_INTERNAL_TOKEN", "").strip()
    if expected and x_internal_token != expected:
        raise HTTPException(status_code=401, detail="Invalid internal token")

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
