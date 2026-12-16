"""Preprocessing: builds the model's features from the daily sales table.

The forecast horizon is 7 days, so every feature based on past sales lags by at least 7 days:
the forecast for day d uses only sales known up to day d-7. That way the model can forecast
all of the next 7 days today.
Calendar info (weekday, month, holiday) and campaigns are known in advance, so they are used freely.
"""
from __future__ import annotations

import pandas as pd

from .data import promo_days

HORIZON = 7  # how many days ahead are forecast

# Public holidays and the days just before them. The same list is in DemoDataSeeder.php.
HOLIDAYS = pd.to_datetime([
    # Eid al-Fitr (Ramazan Bayramı) 2026
    "2026-03-17", "2026-03-18", "2026-03-19", "2026-03-20",
    # Eid al-Adha (Kurban Bayramı) 2026
    "2026-05-24", "2026-05-25", "2026-05-26", "2026-05-27",
])

# Products sell in very different amounts (60 loaves of bread a day, 2 boxes of Turkish delight).
# So instead of units the model learns a "ratio": how many times the product's normal level
# (the last 28 days' average) will sell that day. After predicting, the ratio is multiplied
# by the level again to get units.
RATIO_OF = ["lag_7", "lag_14", "lag_21", "lag_28", "dow_mean_4", "roll_mean_7", "roll_std_28"]

FEATURES = [
    # Past sales (as a ratio of the level): same weekday 1-4 weeks ago, average of the same
    # weekday over the last 4 weeks, last 7 days' average, and volatility
    *[f"{c}_ratio" for c in RATIO_OF],
    # The product's normal level (average of the last 28 days, units)
    "roll_mean_28",
    # Calendar
    "dow", "month", "day_of_year", "is_weekend", "is_holiday",
    # Campaign: is there a campaign that day, price as a share of normal (1 = no discount, 0.8 = 20% off)
    "on_promo", "price_ratio",
    # Product info
    "shelf_life_days", "price", "product_code",
]

# Simple methods the model is compared against (to see whether the model really helps)
BASELINES = {
    "Same day last week": "lag_7",
    "Same weekday, 4-week average": "dow_mean_4",
    "Last 28 days average": "roll_mean_28",
}

# Minimum days of history needed for a row to have all its features
MIN_HISTORY_DAYS = 28 + HORIZON


def build_features(sales: pd.DataFrame, products: pd.DataFrame, product_ids: list[int] | None = None,
                   promotions: pd.DataFrame | None = None):
    """Returns the feature table and the list of products the model knows.

    sales     : date, product_id, units_sold (units_sold can be empty for future days)
    products  : product_id, shelf_life_days, price
    product_ids: when predicting, pass the product list from training; leave empty when training.
    promotions: result of data.load_promotions(); if empty, no campaigns are assumed.
    """
    df = sales.merge(products[["product_id", "shelf_life_days", "price"]], on="product_id", how="left")
    df = df.sort_values(["product_id", "date"]).reset_index(drop=True)
    g = df.groupby("product_id", sort=False)["units_sold"]

    for lag in (7, 14, 21, 28):
        df[f"lag_{lag}"] = g.shift(lag)
    df["dow_mean_4"] = df[["lag_7", "lag_14", "lag_21", "lag_28"]].mean(axis=1)

    # Rolling averages also start 7 days back
    shifted = g.shift(HORIZON)
    by_product = shifted.groupby(df["product_id"], sort=False)
    df["roll_mean_7"] = by_product.transform(lambda s: s.rolling(7, min_periods=7).mean())
    df["roll_mean_28"] = by_product.transform(lambda s: s.rolling(28, min_periods=28).mean())
    df["roll_std_28"] = by_product.transform(lambda s: s.rolling(28, min_periods=28).std())

    # Level and ratios (+0.5 avoids dividing by zero for products that never sell)
    df["level"] = df["roll_mean_28"] + 0.5
    for c in RATIO_OF:
        df[f"{c}_ratio"] = df[c] / df["level"]
    df["target_ratio"] = df["units_sold"] / df["level"]  # the value the model learns

    d = df["date"].dt
    df["dow"] = d.dayofweek  # 0 = Monday
    df["month"] = d.month
    df["day_of_year"] = d.dayofyear
    df["is_weekend"] = (d.dayofweek >= 5).astype(int)
    df["is_holiday"] = df["date"].isin(HOLIDAYS).astype(int)

    # Campaign days
    df = add_promotions(df, promotions)

    # 0 if no shelf life is entered (unknown / does not spoil)
    df["shelf_life_days"] = df["shelf_life_days"].fillna(0)
    df["price"] = df["price"].astype(float)

    # The product id is given to the model as a number code; the model learns each product's own level.
    if product_ids is None:
        product_ids = sorted(df["product_id"].unique().tolist())
    df["product_code"] = pd.Categorical(df["product_id"], categories=product_ids).codes

    return df, product_ids


def add_promotions(df: pd.DataFrame, promotions: pd.DataFrame | None) -> pd.DataFrame:
    """Adds the on_promo and price_ratio columns (a day without a campaign: 0 and 1)."""
    df = df.drop(columns=["on_promo", "price_ratio"], errors="ignore")
    days = promo_days(promotions) if promotions is not None else promo_days(pd.DataFrame())
    if days.empty:
        df["on_promo"] = 0
        df["price_ratio"] = 1.0
        return df
    df = df.merge(days, on=["date", "product_id"], how="left")
    df["on_promo"] = df["on_promo"].fillna(0).astype(int)
    df["price_ratio"] = df["price_ratio"].fillna(1.0).astype(float)
    return df
