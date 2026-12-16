"""Forecast: sales forecast for one product over the next 7 days.

The method is chosen automatically on every request:
  ml                 the model knows this product and there are at least 35 days of history
  seasonal_average   at least 28 days of history: average of the same weekday over the last 4 weeks
  history_average    less history (new product): average of the available days
  no_data            no movements at all: no forecast possible

Campaigns: the ML model accounts for campaigns itself (on_promo, price_ratio).
The simple methods take the average from non-campaign days, then multiply campaign days
by the uplift measured in this product's past campaigns (30% if there are few past campaigns).

Features are built with the same code as in training (features.build_features),
so training and prediction cannot drift apart.
"""
from __future__ import annotations

import joblib
import numpy as np
import pandas as pd

from . import batches as batch_calc
from . import decision
from .data import load_daily_sales, load_delivery_every, load_products, load_promotions, load_stock_movements
from .features import FEATURES, HORIZON, MIN_HISTORY_DAYS, add_promotions, build_features
from .train import predict_units


DEFAULT_PROMO_UPLIFT = 1.3  # few past campaigns: assume 30% more sales on a campaign day
MIN_PROMO_DAYS = 3          # minimum past campaign days needed to measure the uplift
MAX_PROMO_UPLIFT = 3.0      # the measured uplift is capped at 3x


def load_bundle(path) -> dict:
    return joblib.load(path)


def _forecast_ml(bundle, sales, products, promotions, future_days) -> np.ndarray:
    future = pd.DataFrame({"date": future_days, "product_id": sales["product_id"].iloc[0], "units_sold": np.nan})
    frame = pd.concat([sales, future], ignore_index=True)
    feats, _ = build_features(frame, products, product_ids=bundle["product_ids"], promotions=promotions)
    feats = feats[feats["date"].isin(future_days)]
    return predict_units(bundle["model"], feats, bundle.get("features", FEATURES))


def _forecast_seasonal(history: pd.Series, future_days) -> np.ndarray:
    """history: sales of non-campaign days only."""
    out = []
    for day in future_days:
        same_weekday = [history.get(day - pd.Timedelta(weeks=w)) for w in range(1, 5)]
        same_weekday = [v for v in same_weekday if v is not None]
        out.append(np.mean(same_weekday) if same_weekday else history.mean())
    return np.array(out)


def promo_uplift(sales: pd.DataFrame) -> tuple[float, bool]:
    """How many times more sells on a campaign day? (multiplier, measured for this product?)"""
    promo = sales["on_promo"] == 1
    base = sales.loc[~promo, "units_sold"].mean() if (~promo).any() else 0.0
    if promo.sum() >= MIN_PROMO_DAYS and base > 0:
        ratio = sales.loc[promo, "units_sold"].mean() / base
        return float(np.clip(ratio, 1.0, MAX_PROMO_UPLIFT)), True
    return DEFAULT_PROMO_UPLIFT, False


def _apply_promotions(sales, future_promo: np.ndarray, values: np.ndarray, warnings: list[str]) -> np.ndarray:
    """Only for the simple methods: raises the forecast on campaign days."""
    if not future_promo.any():
        return values
    uplift, measured = promo_uplift(sales)
    source = "measured from this product's past campaigns" if measured else "default, few past campaigns"
    warnings.append(f"forecast raised x{uplift:.2f} on campaign days ({source})")
    return np.where(future_promo, values * uplift, values)


def forecast(bundle: dict | None, product_id: int) -> dict:
    products = load_products(product_id)
    if products.empty:
        raise LookupError(f"product not found: {product_id}")

    sales = load_daily_sales(product_id)
    if sales.empty:
        return {"product_id": product_id, "method": "no_data", "forecast": [], "total_next_7_days": None,
                "warnings": ["this product has no movements, so no forecast can be made"]}

    last_day = sales["date"].max()
    future_days = pd.date_range(last_day + pd.Timedelta(days=1), periods=HORIZON, freq="D")
    n_days = len(sales)

    # Campaign info for past and future days
    promotions = load_promotions(product_id)
    sales = add_promotions(sales, promotions)
    future = add_promotions(pd.DataFrame({"date": future_days, "product_id": product_id}), promotions)
    future_promo = future["on_promo"].to_numpy() == 1
    known = bundle is not None and product_id in bundle["product_ids"]
    warnings = []

    if known and n_days >= MIN_HISTORY_DAYS:
        method, values = "ml", _forecast_ml(bundle, sales[["date", "product_id", "units_sold"]], products,
                                            promotions, future_days)
    else:
        if bundle is None:
            warnings.append("the model has not been trained yet (python -m src.train)")
        elif not known and n_days >= MIN_HISTORY_DAYS:
            warnings.append("product was added after training: a simple average is used until the model is retrained")
        # The average comes from non-campaign days (all days if every day had a campaign)
        regular = sales[sales["on_promo"] == 0]
        if regular.empty:
            regular = sales
        history = regular.set_index("date")["units_sold"]
        if n_days >= 28:
            method, values = "seasonal_average", _forecast_seasonal(history, future_days)
        else:
            warnings.append(f"only {n_days} days of history, the forecast is their average")
            method, values = "history_average", np.full(HORIZON, history.mean())
        values = _apply_promotions(sales, future_promo, values, warnings)

    return {
        "product_id": product_id,
        "method": method,
        "forecast": [{"date": str(d.date()), "units": round(float(v), 2), "on_promo": bool(p)}
                     for d, v, p in zip(future_days, values, future_promo)],
        "total_next_7_days": round(float(np.sum(values)), 2),
        "warnings": warnings,
    }


def order_suggestion(bundle: dict | None, product_id: int, current_stock: float) -> dict:
    """How many to order? = expected sales until delivery + safety stock - stock on hand

    Details are in decision.py: safety stock depends on the forecast error and on whether
    the product is perishable, and an order never covers more than the shelf life.
    """
    fc = forecast(bundle, product_id)
    if fc["total_next_7_days"] is None:
        return {"product_id": product_id, "method": fc["method"], "suggested_order": None,
                "warnings": fc["warnings"]}

    product = load_products(product_id).iloc[0]
    shelf = None if pd.isna(product["shelf_life_days"]) else int(product["shelf_life_days"])
    price = float(product["price"])
    purchase = product["purchase_price"]
    cost = decision.unit_cost(price, purchase)
    warnings = list(fc["warnings"])
    if not decision.has_purchase_price(purchase):
        warnings.append("no purchase price entered, 60% of the sale price was assumed")

    every = load_delivery_every(product_id).get(product_id)
    if every is None:
        warnings.append(f"delivery interval unknown (few stock-in records in the last 90 days), "
                        f"{decision.DEFAULT_COVER_DAYS} days assumed")
    days = decision.cover_days(every, shelf)
    daily = decision.extend_forecast([d["units"] for d in fc["forecast"]], days)
    sigma = decision.forecast_error_std(load_daily_sales(product_id)["units_sold"])
    service = decision.service_level(price, shelf, days, cost)
    order = decision.order_quantity(daily, current_stock, sigma, service)

    return {
        "product_id": product_id,
        "method": fc["method"],
        "delivery_every_days": every,
        "cover_days": days,
        "service_level": round(service, 2),
        "unit_cost": round(cost, 2),
        "cost_is_estimated": not decision.has_purchase_price(purchase),
        "expected_sales": order["expected_sales"],
        "safety_stock": order["safety_stock"],
        "current_stock": current_stock,
        "suggested_order": order["suggested_order"],
        "warnings": warnings,
    }


def _risk_level(at_risk: float, stock: float) -> str:
    ratio = at_risk / stock if stock > 0 else 0
    if ratio == 0:
        return "none"
    if ratio < 0.1:
        return "low"
    if ratio < 0.3:
        return "medium"
    return "high"


def waste_risk(bundle: dict | None, product_id: int, current_stock: float, shelf_life_days: int) -> dict:
    """How much will go to waste?

    First the batch-based calculation is tried (batches.py): stock is split into batches that
    arrived on different days, and each batch is checked for whether it sells before it expires.
    If the stock found from the movements does not match the stock Laravel sends (for example
    when stock went negative), it falls back to the simple calculation: stock on hand - what can
    be sold during the shelf life.
    """
    fc = forecast(bundle, product_id)
    if fc["total_next_7_days"] is None:
        return {"product_id": product_id, "method": fc["method"], "units_at_risk": None,
                "risk_level": None, "batches": [], "warnings": fc["warnings"]}

    daily = [d["units"] for d in fc["forecast"]]
    warnings = list(fc["warnings"])

    lots = batch_calc.current_batches(load_stock_movements(product_id), shelf_life_days)
    if lots and abs(sum(b["quantity"] for b in lots) - current_stock) < 0.5:
        first_day = fc["forecast"][0]["date"]
        details = batch_calc.simulate(lots, daily, first_day)
        at_risk = sum(b["units_at_risk"] for b in details)
        calc = "batches"
    else:
        if current_stock > 0:
            warnings.append("batch data does not match the stock, waste risk was calculated with the simple method")
        if shelf_life_days <= len(daily):
            sellable = sum(daily[:shelf_life_days])
        else:
            sellable = sum(daily) / len(daily) * shelf_life_days
        at_risk = max(0.0, current_stock - sellable)
        details = []
        calc = "simple"

    return {
        "product_id": product_id,
        "method": fc["method"],
        "calculation": calc,
        "current_stock": current_stock,
        "shelf_life_days": shelf_life_days,
        "sellable_before_expiry": round(max(0.0, current_stock - at_risk), 2),
        "units_at_risk": round(at_risk, 2),
        "risk_level": _risk_level(at_risk, current_stock),
        "batches": details,
        "warnings": warnings,
    }
