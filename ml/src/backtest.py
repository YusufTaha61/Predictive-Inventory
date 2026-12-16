"""Ordering simulation: "is ordering by habit or by forecast cheaper?"

Run in the ml folder:   python -m src.backtest

The last 180 days are replayed. Each product keeps the same sales, shelf life, delivery days
and starting stock; only the ORDER QUANTITY changes:

  Habit               the shop's current method: look at the last 2 weeks' average and order
                      a bit extra (the shop in the demo data orders this way too)
  Old rule            the app's first rule: 7-day forecast + 20% extra - stock
  Smart (simple)      decision.py, forecast = average of the same weekday over the last 4 weeks
  Smart (ML)          decision.py, forecast = Random Forest model

To keep it fair:
  - the model is trained only on data from BEFORE the simulation period (it cannot see the future)
  - the forecast for day d uses only sales known up to day d-7 (features.py)

Costs (₺):
  waste cost       = spoiled units x purchase price
  lost margin      = units not sold because stock ran out x (sale price - purchase price)
  total cost       = waste cost + lost margin

Limitation: true demand is unknown, so recorded sales are taken as demand. On days when stock
ran out in the past, true demand was higher, so lost sales look slightly low for every method.
"""
from __future__ import annotations

import matplotlib

matplotlib.use("Agg")  # draws to a file without opening a window
import matplotlib.pyplot as plt
import numpy as np
import pandas as pd

from . import decision
from .data import ML_DIR, load_daily_sales, load_delivery_every, load_products, load_promotions
from .features import FEATURES, build_features
from .train import get_models, predict_units

REPORTS_DIR = ML_DIR / "reports"
REPLAY_DAYS = 180   # number of most recent days simulated
VAL_DAYS = 60       # days before the simulation used to measure the forecast error

HABIT = "Habit"
OLD_RULE = "Old rule (7 days + 20%)"
SMART_SIMPLE = "Smart order (simple forecast)"
SMART_ML = "Smart order (ML)"
POLICIES = [HABIT, OLD_RULE, SMART_SIMPLE, SMART_ML]


def simulate(demand, shelf_life, delivery_every: int, order_fn, initial_stock: int):
    """Tracks stock day by day. The oldest batch sells first; a batch past its shelf life becomes waste.

    order_fn(t, stock) -> the order placed on the evening of day t; it arrives the next morning.
                          stock: stock still sellable tomorrow morning (what spoils tomorrow is not counted).
    Orders are only placed on delivery days (every delivery_every days).
    If shelf_life is None the product does not spoil.
    Returns, for every day: (sold, waste, morning stock).
    """
    n = len(demand)
    life = shelf_life or 10_000
    batches = [[int(initial_stock), life]]   # [quantity, last sellable day + 1]
    arriving = 0
    sold, waste, stock_start = np.zeros(n, int), np.zeros(n, int), np.zeros(n, int)
    for t in range(n):
        if arriving > 0:
            batches.append([arriving, t + life])
            arriving = 0
        waste[t] = sum(q for q, end in batches if end <= t)
        batches = [b for b in batches if b[1] > t]
        stock = sum(q for q, _ in batches)
        stock_start[t] = stock
        sold[t] = left = min(int(demand[t]), stock)
        for b in batches:
            take = min(b[0], left)
            b[0] -= take
            left -= take
        batches = [b for b in batches if b[0] > 0]
        if t % delivery_every == 0:
            usable = sum(q for q, end in batches if end > t + 1)
            arriving = max(0, int(order_fn(t, usable)))
    return sold, waste, stock_start


def upcoming(F, t: int, days: int) -> np.ndarray:
    """Forecast for the `days` days after day t (t+1, t+2, ...).

    Only 7 days ahead is a real forecast; beyond that, the forecast for the same weekday a week earlier is used.
    """
    out = []
    for k in range(1, days + 1):
        idx = t + k
        while idx > t + 7 or idx >= len(F):
            idx -= 7
        out.append(F[max(idx, 0)])
    return np.array(out)


def habit_rule(sales_before, demand, expires_soon: bool, delivery_every: int):
    """The shop's habit (like the shop owner in DemoDataSeeder.php).

    Short shelf life (under 90 days): last 14 days' average x delivery interval x 1.15
                                      - half the stock (they don't count the shelf exactly)
    Long shelf life                 : when stock drops below 5 days of sales, order 3 weeks' worth
    """
    history = list(sales_before[-14:])

    def rule(t, stock):
        recent = (history + list(demand[: t + 1]))[-14:]
        avg = float(np.mean(recent)) if recent else 0.0
        if expires_soon:
            return round(avg * delivery_every * 1.15 - stock * 0.5)
        return round(avg * 21 - stock) if stock < avg * 5 else 0

    return rule


def main() -> None:
    sales = load_daily_sales()
    products = load_products().set_index("product_id")
    promotions = load_promotions()
    delivery = load_delivery_every()
    df, _ = build_features(sales, products.reset_index(), promotions=promotions)
    df = df.dropna(subset=["lag_28", "roll_std_28"])

    end = df["date"].max()
    t0 = end - pd.Timedelta(days=REPLAY_DAYS - 1)
    v0 = t0 - pd.Timedelta(days=VAL_DAYS)
    print(f"Simulation: {t0.date()} - {end.date()} ({REPLAY_DAYS} days)")

    # 1) Forecast error (for safety stock): model trained on data before the validation period
    model = get_models()["Random Forest"]
    before_val = df[df["date"] < v0]
    model.fit(before_val[FEATURES], before_val["target_ratio"])
    val = df[(df["date"] >= v0) & (df["date"] < t0)].copy()
    val["pred"] = predict_units(model, val)
    sigma_ml = (val["units_sold"] - val["pred"]).groupby(val["product_id"]).std().fillna(0)
    sigma_simple = (val["units_sold"] - val["dow_mean_4"]).groupby(val["product_id"]).std().fillna(0)

    # 2) Simulation forecasts: model trained on all data before the simulation
    model = get_models()["Random Forest"]
    before = df[df["date"] < t0]
    model.fit(before[FEATURES], before["target_ratio"])
    window = df[df["date"] >= t0].copy()
    window["pred"] = predict_units(model, window)

    rows = []
    for pid, g in window.groupby("product_id"):
        g = g.sort_values("date")
        p = products.loc[pid]
        shelf = None if pd.isna(p["shelf_life_days"]) else int(p["shelf_life_days"])
        price = float(p["price"])
        cost = decision.unit_cost(price, p["purchase_price"])
        perishable = decision.is_perishable(shelf)
        every = delivery.get(int(pid), decision.DEFAULT_COVER_DAYS)
        days = decision.cover_days(every, shelf)
        service = decision.service_level(price, shelf, days, cost)
        demand = g["units_sold"].to_numpy()
        F_ml, F_simple = g["pred"].to_numpy(), g["dow_mean_4"].to_numpy()
        past = sales[(sales["product_id"] == pid) & (sales["date"] < t0)]["units_sold"].to_numpy()
        start_stock = int(round(np.mean(past[-14:]) * every)) if len(past) else 0

        def smart(F, sigma):
            return lambda t, stock: decision.order_quantity(upcoming(F, t, days), stock, sigma, service)["suggested_order"]

        rules = {
            HABIT: habit_rule(past, demand, shelf is not None and shelf < 90, every),
            OLD_RULE: lambda t, stock: int(np.ceil(upcoming(F_ml, t, 7).sum() * 1.2 - stock)),
            SMART_SIMPLE: smart(F_simple, sigma_simple.get(pid, 0.0)),
            SMART_ML: smart(F_ml, sigma_ml.get(pid, 0.0)),
        }
        for name, rule in rules.items():
            sold, waste, stock_start = simulate(demand, shelf, every, rule, start_stock)
            rows.append({
                "policy": name, "product_id": int(pid), "product": p["name"], "perishable": perishable,
                "demand": demand.sum(), "sold": sold.sum(), "waste": waste.sum(),
                "waste_cost": waste.sum() * cost, "lost_margin": (demand.sum() - sold.sum()) * (price - cost),
                "avg_stock_value": stock_start.mean() * cost,
            })

    res = pd.DataFrame(rows)
    res["total_cost"] = res["waste_cost"] + res["lost_margin"]

    def summarize(frame: pd.DataFrame) -> pd.DataFrame:
        s = frame.groupby("policy").agg(
            demand=("demand", "sum"), sold=("sold", "sum"), waste=("waste", "sum"),
            waste_cost=("waste_cost", "sum"), lost_margin=("lost_margin", "sum"),
            total_cost=("total_cost", "sum"), avg_stock_value=("avg_stock_value", "sum"),
        ).loc[POLICIES]
        s["waste_pct"] = 100 * s["waste"] / (s["sold"] + s["waste"])
        s["lost_sales_pct"] = 100 * (s["demand"] - s["sold"]) / s["demand"]
        s["saving_vs_habit_pct"] = 100 * (1 - s["total_cost"] / s.loc[HABIT, "total_cost"])
        return s.reset_index()

    overall = summarize(res)
    REPORTS_DIR.mkdir(exist_ok=True)
    overall.round(2).to_csv(REPORTS_DIR / "policy_comparison.csv", index=False)
    res.round(2).to_csv(REPORTS_DIR / "policy_by_product.csv", index=False)

    cols = ["policy", "waste_pct", "lost_sales_pct", "waste_cost", "lost_margin", "total_cost", "saving_vs_habit_pct"]
    pd.set_option("display.width", 200)
    print("\nAll products (waste and lost sales %, costs ₺):")
    print(overall[cols].round(1).to_string(index=False))
    print("\nPerishable products only (shelf life of 7 days or less):")
    print(summarize(res[res["perishable"]])[cols].round(1).to_string(index=False))

    # Chart: where the money goes with each method.
    # The old rule is left out of the chart: its cost is more than 10x the others and would make the bars unreadable
    # (its result is in the table above and in the CSV file).
    chart = overall.set_index("policy").loc[[HABIT, SMART_SIMPLE, SMART_ML]]
    labels = ["Habit", "Smart order\n(simple forecast)", "Smart order\n(ML)"]
    fig, ax = plt.subplots(figsize=(8, 4.8))
    ax.bar(labels, chart["waste_cost"], color="#C77D0A", label="Waste cost")
    ax.bar(labels, chart["lost_margin"], bottom=chart["waste_cost"], color="#1F3A5F", label="Lost margin (out of stock)")
    for i, total in enumerate(chart["total_cost"]):
        ax.text(i, total, f"₺{total:,.0f}", ha="center", va="bottom", fontsize=9)
    ax.set_ylabel(f"Cost over the last {REPLAY_DAYS} days (₺)")
    ax.set_title("Ordering methods compared on the same sales")
    ax.legend()
    fig.tight_layout()
    fig.savefig(REPORTS_DIR / "policy_comparison.png", dpi=150)
    plt.close(fig)
    print(f"\nResults saved: {REPORTS_DIR}")


if __name__ == "__main__":
    main()
