"""Charts and tables: model comparison and feature importance (for the thesis and slides).

Run in the ml folder (the model must be trained first):   python -m src.report

Files produced (ml/reports/):
  model_comparison.csv / .png     each method's 7-days-ahead forecast error (WAPE, lower = better)
  feature_importance.csv / .png   which information does the model rely on most?

How feature importance is measured (permutation importance): the model is trained on all data
except the last 60 days and tested on the last 60 days. Then one feature's values are shuffled
and we look at how much the error grows. If the error grows a lot, the model relies on that feature.
"""
from __future__ import annotations

import matplotlib

matplotlib.use("Agg")  # draws to a file without opening a window
import joblib
import matplotlib.pyplot as plt
import pandas as pd
from sklearn.inspection import permutation_importance

from .data import ML_DIR, load_daily_sales, load_products, load_promotions
from .features import FEATURES, build_features
from .train import MODEL_PATH, SEED, get_models

REPORTS_DIR = ML_DIR / "reports"
TEST_DAYS = 60

# Readable feature names for the charts
FEATURE_NAMES = {
    "lag_7_ratio": "Same day last week",
    "lag_14_ratio": "Same day 2 weeks ago",
    "lag_21_ratio": "Same day 3 weeks ago",
    "lag_28_ratio": "Same day 4 weeks ago",
    "dow_mean_4_ratio": "Same weekday, 4-week avg.",
    "roll_mean_7_ratio": "Last 7 days average",
    "roll_std_28_ratio": "Sales volatility",
    "roll_mean_28": "Product's normal sales level",
    "dow": "Day of week",
    "month": "Month",
    "day_of_year": "Day of year (season)",
    "is_weekend": "Weekend",
    "is_holiday": "Public holiday",
    "on_promo": "Campaign day",
    "price_ratio": "Discount ratio",
    "shelf_life_days": "Shelf life",
    "price": "Price",
    "product_code": "Product",
}


def model_comparison(bundle: dict) -> None:
    """Saves the errors measured in training (bundle["metrics"]) as a table and a chart."""
    table = pd.DataFrame(bundle["metrics"]).sort_values("wape")
    table.to_csv(REPORTS_DIR / "model_comparison.csv", index=False)

    colors = ["#2E7D32" if kind == "ml" else "#9E9E9E" for kind in table["kind"]]
    fig, ax = plt.subplots(figsize=(8, 4.2))
    ax.barh(table["model"], table["wape"], color=colors)
    for y, value in enumerate(table["wape"]):
        ax.text(value, y, f" {value:.1f}%", va="center", fontsize=9)
    ax.set_xlim(0, table["wape"].max() * 1.15)  # leave room for the percentage labels on the right
    ax.invert_yaxis()  # best model on top
    ax.set_xlabel("WAPE: total error / total sales (%, lower = better)")
    ax.set_title("Forecast error 7 days ahead\ngreen: ML models, grey: simple methods", fontsize=11)
    fig.tight_layout()
    fig.savefig(REPORTS_DIR / "model_comparison.png", dpi=150)
    plt.close(fig)
    print("Model comparison:")
    print(table.to_string(index=False))


def feature_importance(bundle: dict) -> None:
    df, _ = build_features(load_daily_sales(), load_products(), promotions=load_promotions())
    df = df.dropna(subset=["lag_28", "roll_std_28"])
    test_start = df["date"].max() - pd.Timedelta(days=TEST_DAYS - 1)
    train, test = df[df["date"] < test_start], df[df["date"] >= test_start]

    model = get_models()[bundle["model_name"]]
    model.fit(train[FEATURES], train["target_ratio"])
    result = permutation_importance(model, test[FEATURES], test["target_ratio"], n_repeats=5,
                                    random_state=SEED, scoring="neg_mean_absolute_error", n_jobs=-1)
    table = pd.DataFrame({
        "feature": FEATURES,
        "name": [FEATURE_NAMES.get(f, f) for f in FEATURES],
        "importance": result.importances_mean,
    }).sort_values("importance", ascending=False)
    table["share_pct"] = 100 * table["importance"].clip(lower=0) / table["importance"].clip(lower=0).sum()
    table.round(4).to_csv(REPORTS_DIR / "feature_importance.csv", index=False)

    top = table.head(12).iloc[::-1]  # most important on top
    fig, ax = plt.subplots(figsize=(8, 5))
    ax.barh(top["name"], top["share_pct"], color="#2E7D32")
    ax.set_xlabel("Share of importance (%)")
    ax.set_title(f"{bundle['model_name']}: which information does the model rely on most?")
    fig.tight_layout()
    fig.savefig(REPORTS_DIR / "feature_importance.png", dpi=150)
    plt.close(fig)
    print("\nTop 5 features:")
    print(table.head(5)[["name", "share_pct"]].round(1).to_string(index=False))


def main() -> None:
    if not MODEL_PATH.exists():
        raise SystemExit("No model file. Train the model first: python -m src.train (or php artisan ml:train)")
    bundle = joblib.load(MODEL_PATH)
    REPORTS_DIR.mkdir(exist_ok=True)
    model_comparison(bundle)
    feature_importance(bundle)
    print(f"\nGrafikler kaydedildi: {REPORTS_DIR}")


if __name__ == "__main__":
    main()
