"""Forecast API (FastAPI). Start it in the ml folder:

    uvicorn src.api:app --reload --port 8001

Endpoints:
    GET  /health                  is the service up, which model is loaded
    GET  /forecast/{product_id}   the product's sales forecast for the next 7 days
    POST /reload                  loads the new model after retraining
    GET  /order-suggestion/{id}   how many units to order (?current_stock=)
    GET  /waste-risk/{id}         how much will go to waste (?current_stock=&shelf_life_days=)

Automatic docs: http://127.0.0.1:8001/docs

Note: this service only runs on your own machine (127.0.0.1) and is called by Laravel.
Laravel decides who may see which product.
"""
from __future__ import annotations

from fastapi import FastAPI, HTTPException, Query

from . import predict
from .train import MODEL_PATH

app = FastAPI(title="Predictive Inventory ML API", version="0.1.0")
_bundle: dict | None = None


def get_bundle() -> dict | None:
    """The model file loads on the first request; None if there is no file (simple methods are used)."""
    global _bundle
    if _bundle is None and MODEL_PATH.exists():
        _bundle = predict.load_bundle(MODEL_PATH)
    return _bundle


@app.get("/health")
def health():
    b = get_bundle()
    if b is None:
        return {"status": "ok", "model": None, "trained_until": None}
    return {"status": "ok", "model": b["model_name"], "trained_until": b["trained_until"], "metrics": b["metrics"]}


@app.get("/forecast/{product_id}")
def forecast(product_id: int):
    try:
        return predict.forecast(get_bundle(), product_id)
    except LookupError as exc:
        raise HTTPException(status_code=404, detail=str(exc)) from exc


@app.post("/reload")
def reload():
    global _bundle
    if not MODEL_PATH.exists():
        raise HTTPException(status_code=404, detail="no model file, run python -m src.train first")
    _bundle = predict.load_bundle(MODEL_PATH)
    return {"status": "reloaded", "model": _bundle["model_name"], "trained_until": _bundle["trained_until"]}



@app.get("/order-suggestion/{product_id}")
def get_order_suggestion(product_id: int, current_stock: float = Query(..., ge=0)):
    try:
        return predict.order_suggestion(get_bundle(), product_id, current_stock)
    except LookupError as exc:
        raise HTTPException(status_code=404, detail=str(exc)) from exc


@app.get("/waste-risk/{product_id}")
def get_waste_risk(product_id: int, current_stock: float = Query(..., ge=0),
                   shelf_life_days: int = Query(..., ge=1)):
    try:
        return predict.waste_risk(get_bundle(), product_id, current_stock, shelf_life_days)
    except LookupError as exc:
        raise HTTPException(status_code=404, detail=str(exc)) from exc