"""Model training: compares the simple methods with the ML models and saves the best one.

Run in the ml folder:   python -m src.train

Evaluation goes by time (rolling origin): the model is always trained on the past and tested
on the next 60 days. This is repeated 3 times and averaged.
There is no random split, because then the model would learn by "seeing the future".

Metrics (for forecasts made 7 days ahead, in units):
  MAE   mean absolute error (how many units it misses by per day)
  WAPE  total error / total sales (in %; the lower the better)
  bias  total (forecast - actual) / total sales; positive = over-forecast, negative = under-forecast
"""
from __future__ import annotations

from pathlib import Path

import joblib
import numpy as np
import pandas as pd
from sklearn.ensemble import HistGradientBoostingRegressor, RandomForestRegressor

from .data import ML_DIR, load_daily_sales, load_products, load_promotions
from .features import BASELINES, FEATURES, HORIZON, MIN_HISTORY_DAYS, build_features

MODEL_PATH = ML_DIR / "models" / "forecast_model.joblib"
SEED = 42


def metrics(actual, predicted) -> dict:
    y = np.asarray(actual, float)
    p = np.asarray(predicted, float)
    err = p - y
    total = y.sum() or 1.0
    return {"mae": np.abs(err).mean(), "wape": np.abs(err).sum() / total, "bias": err.sum() / total}


def get_models() -> dict:
    return {
        "Random Forest": RandomForestRegressor(
            n_estimators=300, min_samples_leaf=20, max_features=0.5, n_jobs=-1, random_state=SEED,
        ),
        "Gradient Boosting": HistGradientBoostingRegressor(
            learning_rate=0.03, max_iter=300, min_samples_leaf=40, random_state=SEED,
        ),
    }


def predict_units(model, rows: pd.DataFrame, features: list[str] = FEATURES) -> np.ndarray:
    """The model predicts a ratio; multiplied by the level it becomes units. Sales cannot be negative.

    features: the feature list the model was trained with (an older model file may have fewer features).
    """
    return np.clip(model.predict(rows[features]), 0, None) * rows["level"].to_numpy()


def time_folds(df: pd.DataFrame, n_folds: int = 3, fold_days: int = 60):
    """Each round: train on everything before the test block, measure on the test block."""
    end = df["date"].max()
    for k in range(n_folds, 0, -1):
        test_start = end - pd.Timedelta(days=fold_days * k - 1)
        test_end = end - pd.Timedelta(days=fold_days * (k - 1))
        train = df["date"] < test_start
        test = (df["date"] >= test_start) & (df["date"] <= test_end)
        yield n_folds - k + 1, train, test


def main() -> None:
    sales = load_daily_sales()
    products = load_products()
    promotions = load_promotions()
    df, product_ids = build_features(sales, products, promotions=promotions)
    # The first 35 days have missing features (not enough history), so they are not used for training
    df = df.dropna(subset=["lag_28", "roll_std_28"]).reset_index(drop=True)
    if df.empty:
        raise SystemExit(f"Not enough data to train: at least {MIN_HISTORY_DAYS} days of sales are needed.")

    print(f"Training table: {len(df):,} rows, {len(product_ids)} products, "
          f"{df['date'].min().date()} - {df['date'].max().date()}, "
          f"{int(df['on_promo'].sum()):,} campaign days")

    rows = []
    for fold, train, test in time_folds(df):
        y_test = df.loc[test, "units_sold"]
        for name, column in BASELINES.items():
            rows.append({"model": name, "kind": "simple", "fold": fold, **metrics(y_test, df.loc[test, column])})
        for name, model in get_models().items():
            model.fit(df.loc[train, FEATURES], df.loc[train, "target_ratio"])
            pred = predict_units(model, df.loc[test])
            rows.append({"model": name, "kind": "ml", "fold": fold, **metrics(y_test, pred)})
        print(f"  round {fold}: train {train.sum():,} rows, test {test.sum():,} rows")

    summary = (
        pd.DataFrame(rows)
        .groupby(["model", "kind"], as_index=False)[["mae", "wape", "bias"]].mean()
        .sort_values("wape")
    )
    show = summary.assign(wape=lambda s: (100 * s.wape).round(1), bias=lambda s: (100 * s.bias).round(1),
                          mae=lambda s: s.mae.round(2))
    print(f"\nForecast error {HORIZON} days ahead (average of 3 rounds, wape and bias in %):")
    print(show.to_string(index=False))

    # Retrain the best ML model on all data and save it
    best = summary[summary.kind == "ml"].iloc[0]["model"]
    model = get_models()[best]
    model.fit(df[FEATURES], df["target_ratio"])

    MODEL_PATH.parent.mkdir(parents=True, exist_ok=True)
    joblib.dump({
        "model": model,
        "model_name": best,
        "features": FEATURES,
        "product_ids": product_ids,
        "trained_until": str(df["date"].max().date()),
        "metrics": show.to_dict(orient="records"),
    }, MODEL_PATH)
    print(f"\nBest model ({best}) saved: {MODEL_PATH}")


if __name__ == "__main__":
    main()
