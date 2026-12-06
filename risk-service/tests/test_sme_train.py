"""Tests for the business-loan model's training run and the shared pieces it added (PB-66).

The last test runs the whole of `python -m ml.sme.train` on a synthetic SBA file with tiny
search spaces, so the path from CSV to saved model and results folder is checked in CI
without the 179 MB download.
"""

import json

import numpy as np
import pandas as pd
import pytest

from ml import evaluate, pipelines, ranges, reporting
from ml import model as model_store
from ml.sme import dataset as sd
from ml.sme import score as sme_score
from ml.sme import train as sme_train
from ml.version import MODEL_DIR as LC_MODEL_DIR

import sba_synthetic

# --- evaluate: the additions --------------------------------------------------------------


def test_hanley_mcneil_reproduces_the_pb22_intervals():
    # PB-22's report: business loans 0.582 (0.552 - 0.612), whole holdout 0.6248 (0.621 - 0.629).
    low, high = evaluate.hanley_mcneil(0.5820, 499, 1448)
    assert (round(low, 3), round(high, 3)) == (0.552, 0.612)
    low, high = evaluate.hanley_mcneil(0.6248, 23622, 131858)
    assert (round(low, 3), round(high, 3)) == (0.621, 0.629)


def test_auc_interval_contains_the_auc_and_narrows_with_more_loans():
    rng = np.random.default_rng(0)
    widths = []
    for rows in (500, 20_000):
        y = (rng.random(rows) < 0.2).astype(int)
        proba = np.clip(0.2 + 0.1 * y + rng.normal(0, 0.1, rows), 0, 1)
        low, high = evaluate.auc_interval(y, proba)
        assert low < evaluate.auc(y, proba) < high
        widths.append(high - low)
    assert widths[1] < widths[0]


def test_auc_interval_is_nan_with_one_class():
    assert all(np.isnan(v) for v in evaluate.auc_interval([0, 0, 0], [0.1, 0.2, 0.3]))


def test_split_and_folds_stratify_on_strata_when_given():
    rng = np.random.default_rng(1)
    years = rng.choice([2001, 2005], 4000, p=[0.5, 0.5])
    y = (rng.random(4000) < np.where(years == 2005, 0.4, 0.1)).astype(int)
    X = pd.DataFrame({"x": rng.random(4000)})
    labels = sme_train.strata(years, y)
    split = evaluate.split_holdout(X, y, 0.2, 42, strata=labels)
    held_years = years[split.X_holdout.index]
    for year in (2001, 2005):  # each year's default rate is the same in both halves
        dev_rate = y[split.X_dev.index][years[split.X_dev.index] == year].mean()
        assert abs(y[split.X_holdout.index][held_years == year].mean() - dev_rate) < 0.01
    for train_rows, test_rows in evaluate.folds(y, 5, 42, strata=labels):
        assert abs((years[test_rows] == 2005).mean() - (years == 2005).mean()) < 0.01


def test_split_without_strata_is_unchanged():
    X = pd.DataFrame({"x": np.arange(1000)})
    y = (np.arange(1000) % 6 == 0).astype(int)
    assert evaluate.split_holdout(X, y, 0.2, 42).X_holdout.index.tolist() == evaluate.split_holdout(
        X, y, 0.2, 42, strata=None
    ).X_holdout.index.tolist()


def test_run_log_title_defaults_to_the_lendingclub_one(tmp_path):
    common = dict(
        mode="full", command="x", started=pd.Timestamp("2026-12-06 10:00"), finished=pd.Timestamp("2026-12-06 11:00"),
        stage_seconds={"load": 1.0}, data={"a": 1}, machine={"m": 1}, libraries={"l": "1"}, settings={"s": 1}, outputs=["o"],
    )
    reporting.run_log(tmp_path / "a.md", **common)
    reporting.run_log(tmp_path / "b.md", **common, title="Training run log (PB-66, business-loan model)")
    assert (tmp_path / "a.md").read_text(encoding="utf-8").startswith("# Training run log (PB-21 to PB-23)")
    assert (tmp_path / "b.md").read_text(encoding="utf-8").startswith("# Training run log (PB-66")


# --- the run's own pieces -----------------------------------------------------------------


def test_fixed_cutoffs_are_the_lendingclub_models():
    lc = json.loads((LC_MODEL_DIR / "v1.0.0" / "metadata.json").read_text(encoding="utf-8"))
    assert tuple(lc["grade_cutoffs"]) == sme_train.FIXED_CUTOFFS == (0.100, 0.135, 0.170, 0.240)


def test_strata_combine_year_and_default():
    assert sme_train.strata([2001, 2001, 2005], [0, 1, 1]).tolist() == [4002, 4003, 4011]


def test_divide_keeps_the_stress_years_out_of_development_and_holdout():
    rng = np.random.default_rng(2)
    years = rng.choice(list(range(2001, 2008)), 3000)
    y = (rng.random(3000) < 0.2).astype(int)
    X = pd.DataFrame({"x": rng.random(3000)})
    parts = sme_train.divide(X, y, years, 0.2, 5, 42)
    split = parts["split"]
    assert set(parts["dev_years"]) <= set(sd.DEVELOPMENT_YEARS)
    assert set(parts["holdout_years"]) <= set(sd.DEVELOPMENT_YEARS)
    assert set(parts["stress_years"]) == set(sd.STRESS_YEARS)
    early = np.isin(years, sd.DEVELOPMENT_YEARS).sum()
    assert len(split.X_dev) + len(split.X_holdout) == early
    assert len(split.X_holdout) == pytest.approx(0.2 * early, abs=2)
    assert len(parts["X_stress"]) == 3000 - early
    assert set(split.X_dev.index).isdisjoint(split.X_holdout.index)
    tested = np.concatenate([test for _, test in parts["folds"]])
    assert sorted(tested.tolist()) == list(range(len(split.X_dev)))  # every development loan tested once


@pytest.mark.parametrize(
    "shares, expected",
    [([0.2, 0.25, 0.25, 0.2, 0.1], []), ([0.01, 0.3, 0.3, 0.29, 0.1], ["A holds 1.0%"]), ([0.0, 0.0, 0.0, 0.0, 1.0], 5)],
)
def test_grade_balance_flags_nearly_empty_and_overfull_grades(shares, expected):
    table = pd.DataFrame({"grade": list("ABCDE"), "share of loans": shares})
    flags = sme_train.grade_balance(table)
    assert (len(flags) == expected) if isinstance(expected, int) else (flags == expected)


class _Fixed:
    """Stands in for a fitted pipeline: returns the probabilities it was given."""

    def __init__(self, proba):
        self.proba = np.asarray(proba)

    def predict_proba(self, X):
        return np.column_stack([1 - self.proba, self.proba])


def test_stress_test_reports_ranking_by_year_and_the_level_shift():
    rng = np.random.default_rng(3)
    years = np.repeat([2006, 2007], 2000)
    proba = rng.uniform(0.02, 0.4, 4000)
    y = (rng.random(4000) < np.clip(proba * 2, 0, 1)).astype(int)  # twice the predicted rate
    X = pd.DataFrame({"a": np.zeros(4000)})
    result = sme_train.stress_test(_Fixed(proba), X, y, years, ["a"], 0.2, sme_train.FIXED_CUTOFFS)
    assert result["by_year"]["approval year"].tolist() == [2006, 2007]
    assert result["grades rise"]
    assert result["metrics"]["auc low"] < result["metrics"]["auc"] < result["metrics"]["auc high"]
    shift = result["level shift"]
    assert shift["observed minus predicted"] == pytest.approx(shift["observed default rate"] - shift["mean predicted"])
    assert shift["observed minus predicted"] > 0.1
    assert "mean predicted" in result["grades"].columns


def test_lendingclub_comparison_quotes_the_committed_models_business_auc():
    holdout = {"loans": 1000, "defaults": 200, "auc": 0.67}
    stress = {"loans": 2000, "defaults": 700, "auc": 0.64, "auc low": 0.62, "auc high": 0.66}
    table = sme_train.lendingclub_comparison(holdout_metrics=holdout, stress_metrics=stress, holdout_interval=(0.63, 0.71))
    lc = table.iloc[0]
    assert lc["loans"] == 1947 and lc["auc"] == pytest.approx(0.582, abs=0.001)
    assert (round(lc["auc low"], 3), round(lc["auc high"], 3)) == (0.552, 0.612)
    assert table["auc"].tolist()[1:] == [0.67, 0.64]


def test_arguments_point_at_the_sme_folders():
    full = sme_train.parse_args(["--full"])
    assert full.out == sme_train.REPORTS and full.model_dir == sme_train.MODEL_DIR and full.scale == 1.0
    assert sme_train.REPORTS.parts[-2:] == ("reports", "sme")
    assert sme_train.MODEL_DIR.parts[-2:] == ("models", "sme")
    sample = sme_train.parse_args(["--sample", "0.1"])
    assert sample.out == sme_train.REPORTS / "sample-run" and sample.model_dir == sample.out / "model"


@pytest.mark.parametrize("argv", [[], ["--full", "--sample", "0.1"], ["--sample", "0"], ["--sample", "1.5"]])
def test_invalid_arguments_are_refused(argv):
    with pytest.raises(SystemExit):
        sme_train.parse_args(argv)


# --- the whole run, end to end ------------------------------------------------------------


@pytest.fixture
def tiny_search(monkeypatch):
    """Search spaces small enough for the whole run to take seconds."""
    monkeypatch.setattr(pipelines, "BASELINE_PARAMS", {
        "logistic_regression": {"C": 1.0},
        "random_forest": {"n_estimators": 10, "max_depth": 4, "min_samples_leaf": 20, "max_features": "sqrt"},
        "xgboost": {"n_estimators": 20, "max_depth": 2, "learning_rate": 0.1},
    })
    monkeypatch.setattr(pipelines, "SEARCH_SPACES", {
        "logistic_regression": {"C": [0.1, 1.0]},
        "random_forest": {"n_estimators": [10], "max_depth": [3, 4], "min_samples_leaf": [20]},
        "xgboost": {"n_estimators": [20], "max_depth": [2, 3], "learning_rate": [0.1]},
    })
    monkeypatch.setattr(pipelines, "SEARCH_SIZES", {"logistic_regression": 1, "random_forest": 1, "xgboost": 1})


def test_the_whole_run_trains_saves_and_reports(tmp_path, tiny_search):
    data = sba_synthetic.write(tmp_path / "sba.csv", rows=2500, seed=4)
    out, models = tmp_path / "reports", tmp_path / "models"
    code = sme_train.main(
        ["--full", "--data", str(data), "--out", str(out), "--model-dir", str(models), "--folds", "3", "--no-figures", "--quiet"]
    )
    assert code == 0

    model = model_store.load("1.0.0", models)
    metadata = model.metadata
    assert metadata["feature_set"] in sd.PRODUCTION_FEATURE_SETS
    assert set(model.features) <= set(sd.FEATURE_SETS["deployable"]) and "urban" not in model.features
    assert tuple(metadata["grade_cutoffs"]) == sme_train.FIXED_CUTOFFS
    assert metadata["currency"]["mvr_per_usd"] == 15.42
    assert metadata["training"]["monotone_constraints"] == {} == sme_train.MONOTONE
    pooling = metadata["training"]["sector_pooling"]
    assert pooling["into"] == sd.POOLED_SECTOR and pooling["members"][:-1] == list(sd.POOLED_SECTORS)
    assert 0 <= pooling["default_rate"] <= 1
    assert set(metadata["training"]["excluded_lenders"]) == set(sd.EXCLUDED_LENDERS)
    assert metadata["training"]["stress_rows"] > 0 and metadata["training"]["holdout_rows"] > 0
    assert set(metadata["metrics"]) == {"cross_validation", "primary_holdout", "stress_test"}
    assert isinstance(metadata["metrics"]["stress_test"]["grades_rise"], bool)
    assert set(metadata["phrases"]) == set(model.features)
    assert (models / "v1.0.0" / "training_ranges.json").exists()

    # The saved model scores a platform request end to end.
    request = {"sector": "tourism", "years_operating": 1, "amount_requested": 500_000, "employees": 3, "is_franchise": False}
    scored = model_store.score(model, sd.platform_features([request], metadata["feature_set"]))[0]
    assert scored["grade"] in evaluate.GRADES and 0 <= scored["probability_of_default"] <= 1
    # A pooled sector is scored as less_common and flagged as rare by the saved ranges.
    fishing = sd.platform_features([{**request, "sector": "fisheries"}], metadata["feature_set"]).iloc[0]
    assert fishing["sector"] == sd.POOLED_SECTOR
    saved = ranges.load("1.0.0", models)
    assert any(f["feature"] == "sector" and "rare sector" in f["reason"] for f in ranges.check({"sector": fishing["sector"]}, saved))
    # ...and scored sector-neutral, with the rule and weights the run saved.
    assert set(metadata["pooled_sector_scoring"]["weights"]) <= set(sd.PLATFORM_SECTORS) - set(sd.POOLED_SECTORS)
    neutral = sme_score.score_requests(model, [{**request, "sector": "fisheries"}])[0]
    assert neutral["top_factors"][-1]["direction"] == sme_score.NOT_ASSESSED

    for name in [
        "term-leak.md", "population-by-year.md", "leakage-audit.md", "features.md", "sectors-development.md",
        "model-comparison.md", "imbalance-comparison.md", "tuning-results.md", "feature-set-gap.md",
        "confusion-matrices.md", "holdout-metrics.md", "grade-bands-holdout.md", "grade-bands-development.md",
        "calibration-holdout.md", "stress-test.md", "stress-test-by-year.md", "grade-bands-stress.md",
        "shap-global.md", "shap-full-benchmark.md", "lendingclub-comparison.md", "recommendation.md",
        "run-log.md", "progress.json", "progress.html", "amount-spike-breakdown.md", "excluded-lenders.md",
        "amount-curve.md", "amount-curve-by-size.md",
    ]:
        assert (out / name).exists(), name
    assert "urban" in (out / "shap-full-benchmark.md").read_text(encoding="utf-8")
    assert "different populations" in (out / "lendingclub-comparison.md").read_text(encoding="utf-8")
    by_year = (out / "stress-test-by-year.md").read_text(encoding="utf-8")
    assert "| 2006 |" in by_year and "2,006" not in by_year  # years print as years, not counts


def test_sector_pooling_keeps_each_sector_and_adds_the_pooled_group():
    detail = ["retail"] * 900 + ["fisheries"] * 6 + ["agriculture"] * 4 + [None] * 2 + ["education"] * 88
    y = np.array([0] * 900 + [1] * 6 + [0] * 4 + [1, 0] + [0] * 88)
    rows, group = sme_train.sector_pooling(detail, y)
    assert set(rows["sector"]) >= {"retail", "fisheries", "agriculture", "(unknown or missing)", "education"}
    last = rows.iloc[-1]
    assert last["sector"].startswith("less_common") and last["loans"] == 12 and group["loans"] == 12
    assert group["default_rate"] == pytest.approx(7 / 12)
    assert rows.set_index("sector").loc["fisheries", "pooled as less_common"]
    assert not rows.set_index("sector").loc["education", "pooled as less_common"]

