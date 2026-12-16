"""Batch (lot) based waste risk.

The old calculation treated all stock as if it arrived on the same day: "stock on hand - what can
be sold during the shelf life". But stock is made of batches that arrived on different days.
Milk delivered 3 days ago spoils before milk delivered yesterday.

New calculation:
  1. Each stock-in record (in) is a batch: arrival day + quantity.
     Expiry day = arrival day + shelf life (it can no longer be sold on that day).
  2. Past sales and waste are taken from the batches first-in, first-out (FIFO):
     the oldest batch runs out first. That gives how much of each batch is left today.
  3. Future days are stepped through one by one: each day, expired batches are set aside
     (waste risk), then that day's forecast sales are taken from the oldest batch.
  4. Whatever cannot be sold before the expiry day = that batch's waste risk.
"""
from __future__ import annotations

from datetime import timedelta

import pandas as pd

MAX_SIM_DAYS = 400  # look at most this many days ahead


def current_batches(movements: pd.DataFrame, shelf_life_days: int) -> list[dict]:
    """Batches left on hand today (oldest to newest).

    movements: date, type ('in' / 'sale' / 'waste'), quantity
    Within a day, stock in is handled before stock out.
    """
    if movements.empty:
        return []
    m = movements.copy()
    m["date"] = pd.to_datetime(m["date"])
    m["order"] = (m["type"] != "in").astype(int)  # stock in first
    m = m.sort_values(["date", "order"], kind="stable")

    batches: list[dict] = []
    for row in m.itertuples():
        qty = float(row.quantity)
        if row.type == "in":
            batches.append({"arrived_on": row.date, "expires_on": row.date + timedelta(days=int(shelf_life_days)),
                            "quantity": qty})
        else:
            _take(batches, qty)
    return [b for b in batches if b["quantity"] > 1e-9]


def _take(batches: list[dict], qty: float) -> float:
    """Takes qty starting from the oldest batch; returns the amount that could be covered."""
    taken = 0.0
    for b in batches:
        if qty - taken <= 1e-9:
            break
        use = min(b["quantity"], qty - taken)
        b["quantity"] -= use
        taken += use
    batches[:] = [b for b in batches if b["quantity"] > 1e-9]
    return taken


def simulate(batches: list[dict], daily_forecast, first_day) -> list[dict]:
    """Uses up the batches with sales over the coming days; calculates the waste risk per batch.

    daily_forecast: forecast daily sales starting at first_day (the list repeats if longer is needed).
    The returned list has, per batch: arrived_on, expires_on, quantity (on hand today), units_at_risk.
    """
    first_day = pd.Timestamp(first_day)
    result = [{**b, "start_quantity": b["quantity"], "units_at_risk": 0.0} for b in batches]
    open_batches = list(result)
    forecast = [float(x) for x in daily_forecast] or [0.0]

    last_expiry = max((b["expires_on"] for b in result), default=first_day)
    days = min(MAX_SIM_DAYS, max(1, (last_expiry - first_day).days + 1))
    for i in range(days):
        day = first_day + timedelta(days=i)
        # 1) Batches that expire today (or already expired) cannot be sold
        for b in open_batches:
            if b["expires_on"] <= day:
                b["units_at_risk"] = b["quantity"]
                b["quantity"] = 0.0
        open_batches = [b for b in open_batches if b["quantity"] > 1e-9]
        if not open_batches:
            break
        # 2) The day's forecast sales come out of the oldest batch
        _take(open_batches, forecast[i % len(forecast)])

    return [{
        "arrived_on": str(b["arrived_on"].date()),
        "expires_on": str(b["expires_on"].date()),
        "quantity": round(b["start_quantity"], 2),
        "units_at_risk": round(b["units_at_risk"], 2),
    } for b in result]
