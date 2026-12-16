"""Smart ordering: turns a forecast into an order quantity.

The old rule was "7 days of sales + 20% extra - stock". It had two problems:
  1. Every product got the same 20% extra. For something like bread that spoils in a day,
     extra stock = waste; for something like pasta that never spoils, too little = empty shelves.
  2. It always suggested 7 days' worth. For a product with a 1-day shelf life, 6 days of it go in the bin.

New calculation:
  order = expected sales until the next delivery + safety stock - stock on hand

  - How many days to cover: until the next delivery (delivery interval), but never longer than
    the product's shelf life. The forecast covers 7 days; longer periods repeat the 7-day forecast.
  - Safety stock = z x forecast error x sqrt(number of days). The more the forecast misses,
    the more safety stock.
  - z comes from "what share of demand do we want to serve from stock?" (service level):
      non-perishable: 95%. Leftovers do not spoil and wait on the shelf; ordering too little loses sales.
      perishable:     waste cost is balanced against the profit of a lost sale (the newsvendor
                      problem). Details in service_level().

The purchase price comes from the product card. If missing, COST_RATIO x sale price is assumed.
"""
from __future__ import annotations

from math import ceil, sqrt
from statistics import NormalDist

import numpy as np

COST_RATIO = 0.60          # no purchase price: sale price x 0.60 (i.e. 40% margin)
PERISHABLE_DAYS = 7        # a product with a shelf life of 7 days or less counts as "perishable"
NON_PERISHABLE_SERVICE = 0.95
MIN_SERVICE = 0.50         # even for perishables, never order below expected sales
MAX_SERVICE = 0.95
DEFAULT_COVER_DAYS = 7     # when the delivery interval is unknown
MAX_COVER_DAYS = 28        # order at most 4 weeks' worth


def unit_cost(price: float, purchase_price=None) -> float:
    """Purchase price. Uses the product card value if entered, otherwise assumes 60% of the sale price."""
    if has_purchase_price(purchase_price):
        return float(purchase_price)
    return float(price) * COST_RATIO


def has_purchase_price(purchase_price) -> bool:
    """Is a purchase price entered? (not empty and not NaN)"""
    return purchase_price is not None and purchase_price == purchase_price and float(purchase_price) >= 0


def is_perishable(shelf_life_days) -> bool:
    return shelf_life_days is not None and 0 < shelf_life_days <= PERISHABLE_DAYS


def service_level(price: float, shelf_life_days, cover: int, cost: float | None = None) -> float:
    """What share of demand should be served from stock? (0.95 = 95%)

    Perishable product (the newsvendor problem):
      one unit too few  -> a sale is lost, loss = margin
      one unit too many -> it may be wasted, loss = purchase price x chance of being wasted
      best ratio = margin / (margin + purchase price x chance of being wasted)
    Chance of being wasted: leftovers can still sell in the next delivery period.
    For bread with a 1-day shelf life every leftover is thrown away (share = 1); for milk with a
    4-day shelf life delivered every 2 days, half of the leftovers sell next period (share = 2/4).

    cost: purchase price. If not given, 60% of the sale price is assumed.
    """
    if not is_perishable(shelf_life_days):
        return NON_PERISHABLE_SERVICE
    if price <= 0:
        return MIN_SERVICE
    if cost is None:
        cost = unit_cost(price)
    margin = price - cost
    if margin <= 0:
        # Sold at a loss: buying extra brings no benefit
        return MIN_SERVICE
    waste_share = min(1.0, cover / shelf_life_days)
    return float(np.clip(margin / (margin + cost * waste_share), MIN_SERVICE, MAX_SERVICE))


def z_score(service: float) -> float:
    """Turns a service level into a normal distribution factor (0.95 -> 1.645, 0.50 -> 0)."""
    return NormalDist().inv_cdf(min(max(service, 0.001), 0.999))


def forecast_error_std(daily_sales) -> float:
    """Standard deviation of the daily forecast error (units).

    For every day in the last 8 weeks, an "average of the same weekday over the previous 4 weeks"
    forecast is made and compared with actual sales. With short history the square root of sales
    is used (for random sales, a day with mean m has a deviation of about sqrt(m)).
    """
    y = np.asarray(daily_sales, float)
    if len(y) < 35:
        return float(sqrt(y.mean())) if len(y) else 0.0
    errors = []
    for t in range(max(28, len(y) - 56), len(y)):
        guess = np.mean([y[t - 7 * w] for w in range(1, 5)])
        errors.append(y[t] - guess)
    return float(np.std(errors))


def cover_days(delivery_every, shelf_life_days) -> int:
    """How many days of sales the order should cover."""
    days = int(delivery_every) if delivery_every else DEFAULT_COVER_DAYS
    if shelf_life_days:
        days = min(days, int(shelf_life_days))
    return max(1, min(days, MAX_COVER_DAYS))


def extend_forecast(daily_forecast, days: int) -> np.ndarray:
    """Extends the forecast to the wanted number of days: the 7-day forecast repeats week by week."""
    f = np.asarray(daily_forecast, float)
    return np.resize(f, days) if f.size else np.zeros(days)


def order_quantity(daily_forecast, current_stock: float, sigma: float, service: float) -> dict:
    """Order quantity = expected sales + safety stock - stock on hand (never negative)."""
    f = np.asarray(daily_forecast, float)
    expected = float(f.sum())
    safety = max(0.0, z_score(service) * sigma * sqrt(len(f)))
    target = expected + safety
    return {
        "expected_sales": round(expected, 2),
        "safety_stock": round(safety, 2),
        "target_stock": round(target, 2),
        "suggested_order": max(0, ceil(target - current_stock - 1e-9)),
    }
