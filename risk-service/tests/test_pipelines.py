"""Tests for how the model's input is prepared (PB-21, ml/pipelines.py).

Small hand-made frames, so every expected answer can be checked by eye and the suite runs in
CI without the 300 MB Parquet file.
"""

import numpy as np
import pandas as pd
import pytest
from imblearn.over_sampling import SMOTENC
from sklearn.preprocessing import StandardScaler

from ml import dataset as d
from ml import pipelines


def frame(rows=40, missing_employment=False, purposes=None):
    """A small valid feature frame covering the self-declared set."""
    rng = np.random.default_rng(0)
    purposes = purposes or ["personal", "business", "education"]
    data = {
        "term_months": rng.choice([36.0, 60.0], rows),
        "purpose_group": pd.Series([purposes[i % len(purposes)] for i in range(rows)], dtype="string"),
        "loan_to_income": rng.uniform(0.05, 0.9, rows),
        "repayment_burden": rng.uniform(0.01, 0.4, rows),
        "dti": rng.uniform(0, 40, rows),
        "emp_length_years": rng.integers(0, 11, rows).astype("float64"),
        "home_ownership": pd.Series(["RENT", "OWN", "MORTGAGE", "OTHER"] * (rows // 4), dtype="string"),
        "open_acc": rng.integers(1, 20, rows).astype("float64"),
        "delinq_2yrs": rng.integers(0, 3, rows).astype("float64"),
        "pub_rec": rng.integers(0, 2, rows).astype("float64"),
    }
    out = pd.DataFrame(data)
    if missing_employment:
        out.loc[[0, 1], "emp_length_years"] = np.nan
    return out[list(d.FEATURE_SETS["self_declared"])]


def labels(rows=40, seed=0):
    """A label with both classes present, so a model can be fitted."""
    y = np.zeros(rows, dtype="int8")
    y[:: 4] = 1
    return y


FEATURES = d.FEATURE_SETS["self_declared"]


# --- Imputation -----------------------------------------------------------------------


def test_missing_employment_length_is_filled_and_flagged():
    """TC-21-01: a blank numeric value takes the median and gains a "was missing" column."""
    X = frame(missing_employment=True)
    out = pipelines.imputer(FEATURES).fit_transform(X)

    assert "missingindicator_emp_length_years" in out.columns
    assert out["missingindicator_emp_length_years"].tolist()[:2] == [1.0, 1.0]
    assert out["missingindicator_emp_length_years"].sum() == 2
    assert not out["emp_length_years"].isna().any()
    assert out.loc[0, "emp_length_years"] == X["emp_length_years"].median()


def test_no_indicator_column_when_nothing_is_missing():
    """TC-21-02: a complete column gains no extra column, so nothing constant is fed in."""
    out = pipelines.imputer(FEATURES).fit_transform(frame())

    assert not [c for c in out.columns if c.startswith("missingindicator_")]


def test_a_blank_category_becomes_its_own_value():
    """TC-21-03: a missing category is "unknown", not the most common answer."""
    X = frame()
    X.loc[0, "home_ownership"] = pd.NA
    out = pipelines.imputer(FEATURES).fit_transform(X)

    assert out.loc[0, "home_ownership"] == "unknown"


# --- Encoding -------------------------------------------------------------------------


def test_term_months_stays_one_numeric_column():
    """TC-21-04: term is a number, not a 36/60 category (the PB-13 note on issue #21)."""
    pipeline = pipelines.build("xgboost", FEATURES, "class_weight", 5.6, {"n_estimators": 5})
    pipeline.fit(frame(), labels())
    encoded = pipelines.preprocessor(pipeline).transform(frame())

    assert "term_months" in encoded.columns
    assert [c for c in encoded.columns if c.startswith("term_months_")] == []


def test_a_tenure_outside_the_training_range_still_scores():
    """TC-21-05: a 12-month request (outside LendingClub's 36/60) is scored, not rejected."""
    pipeline = pipelines.build("xgboost", FEATURES, "class_weight", 5.6, {"n_estimators": 5})
    pipeline.fit(frame(), labels())

    unusual = frame(rows=4)
    unusual["term_months"] = 12.0
    proba = pipeline.predict_proba(unusual)[:, 1]

    assert proba.shape == (4,)
    assert ((proba >= 0) & (proba <= 1)).all()


def test_an_unseen_category_becomes_all_zeros_instead_of_an_error():
    """TC-21-06: an invalid or new category scores without crashing the service."""
    pipeline = pipelines.build("xgboost", FEATURES, "class_weight", 5.6, {"n_estimators": 5})
    pipeline.fit(frame(purposes=["personal", "business"]), labels())

    surprise = frame(rows=4, purposes=["education"])
    encoded = pipelines.preprocessor(pipeline).transform(surprise)
    purpose_columns = [c for c in encoded.columns if c.startswith("purpose_group_")]

    assert encoded[purpose_columns].to_numpy().sum() == 0
    assert pipeline.predict_proba(surprise).shape == (4, 2)


def test_an_application_with_an_answer_the_map_does_not_know_still_scores():
    """TC-21-15: ml/dataset.py turns an unmapped purpose or housing answer into a missing
    category; the pipeline has to score it as "unknown", not crash the service."""
    application = {
        "amount_requested": 50000, "tenure_months": 36, "purpose": "mystery",
        "monthly_income": 20000, "monthly_debt_repayments": 2000, "employment_years": 5,
        "housing": "houseboat", "open_credit_lines": 3, "late_payments_2y": 0, "public_records": 0,
    }
    unmapped = d.platform_features([application])
    assert pd.isna(unmapped.iloc[0]["purpose_group"])  # the gap this test is about

    pipeline = pipelines.build("xgboost", FEATURES, "class_weight", 5.6, {"n_estimators": 5})
    pipeline.fit(frame(), labels())
    proba = pipeline.predict_proba(unmapped)[:, 1]

    assert 0 <= proba[0] <= 1


def test_only_logistic_regression_scales_its_inputs():
    """TC-21-07: scaling is applied where it matters and nowhere else."""
    def scaler_of(model_name):
        pipeline = pipelines.build(model_name, FEATURES, "class_weight", 5.6, _tiny(model_name))
        pipeline.fit(frame(), labels())
        return pipeline.named_steps["encode"].named_transformers_["numeric"]

    assert isinstance(scaler_of("logistic_regression"), StandardScaler)
    assert not isinstance(scaler_of("random_forest"), StandardScaler)
    assert not isinstance(scaler_of("xgboost"), StandardScaler)


# --- Imbalance ------------------------------------------------------------------------


def test_smote_is_in_the_pipeline_but_never_runs_when_predicting():
    """TC-21-08: resampling happens inside training only, so no synthetic row is ever scored."""
    pipeline = pipelines.build("xgboost", FEATURES, "smote", 5.6, {"n_estimators": 5})
    assert isinstance(pipeline.named_steps["smote"], SMOTENC)

    pipeline.fit(frame(), labels())
    rows = frame(rows=8)

    assert len(pipeline.predict_proba(rows)) == len(rows)
    assert "smote" not in dict(pipelines.preprocessor(pipeline).steps)


def test_class_weights_are_set_only_for_the_class_weight_strategy():
    """TC-21-09: the two strategies are alternatives; using both would over-correct."""
    weighted = pipelines.estimator("xgboost", "class_weight", 5.6)
    resampled = pipelines.estimator("xgboost", "smote", 5.6)

    assert weighted.get_params()["scale_pos_weight"] == 5.6
    assert resampled.get_params()["scale_pos_weight"] == 1.0
    assert pipelines.estimator("random_forest", "class_weight", 5.6).class_weight == "balanced_subsample"
    assert pipelines.estimator("random_forest", "smote", 5.6).class_weight is None


@pytest.mark.parametrize(
    "y, expected",
    [
        ([0] * 84 + [1] * 16, 84 / 16),  # valid: roughly the real 5.25 : 1 imbalance
        ([0, 1], 1.0),  # valid: perfectly balanced
        ([0, 0, 0], 1.0),  # blank case: no defaults at all, so no weighting
    ],
)
def test_positive_weight_counts_non_defaults_per_default(y, expected):
    """TC-21-10: the weight is non-defaults per default, and never divides by zero."""
    assert pipelines.positive_weight(y) == pytest.approx(expected)


def test_xgboost_never_asks_for_the_gpu():
    """TC-21-11: the training PC has an AMD GPU, which XGBoost cannot use."""
    assert pipelines.estimator("xgboost", "class_weight", 5.6).get_params()["device"] == "cpu"


def test_an_unknown_model_or_strategy_is_refused():
    """TC-21-12: an invalid name fails loudly rather than silently training the wrong thing."""
    with pytest.raises(ValueError, match="unknown model"):
        pipelines.estimator("neural_net", "class_weight", 5.6)
    with pytest.raises(ValueError, match="unknown balance"):
        pipelines.build("xgboost", FEATURES, "oversample", 5.6)


# --- Shape of the comparison ----------------------------------------------------------


def test_every_feature_set_builds_every_model_under_every_strategy():
    """TC-21-13: all nine combinations, both strategies, build and fit."""
    y = labels()
    for feature_set, features in d.FEATURE_SETS.items():
        X = _frame_for(features)
        for model_name in pipelines.MODEL_NAMES:
            for balance in pipelines.BALANCE_STRATEGIES:
                pipeline = pipelines.build(model_name, features, balance, 5.6, _tiny(model_name))
                pipeline.fit(X, y)
                assert pipeline.predict_proba(X).shape == (len(X), 2), (feature_set, model_name, balance)


def test_the_search_spaces_cover_every_model():
    """TC-21-14: no model can be tuned with an empty or missing search space."""
    for model_name in pipelines.MODEL_NAMES:
        assert pipelines.SEARCH_SPACES[model_name]
        assert pipelines.SEARCH_SIZES[model_name] >= 1
        assert pipelines.BASELINE_PARAMS[model_name]


def _tiny(model_name):
    """Hyperparameters small enough to fit in a test."""
    return {"n_estimators": 5} if model_name in {"random_forest", "xgboost"} else {}


def _frame_for(features):
    """A frame holding exactly `features`, filling in the bureau-only ones."""
    X = frame()
    rng = np.random.default_rng(1)
    for name in features:
        if name not in X.columns:
            X[name] = rng.uniform(1, 700, len(X))
    return X[list(features)]


# --- the monotone constraint (PB-66) ------------------------------------------------------


def _amount_data(rows=3000, seed=0):
    """Risk falls with the amount except for a band of risky small loans, as in the SBA data."""
    rng = np.random.default_rng(seed)
    X = pd.DataFrame({"sector": rng.choice(["retail", "health"], rows).astype(object),
                      "amount_usd": rng.uniform(1_000, 200_000, rows), "employees": rng.poisson(5, rows).astype(float)})
    X["sector"] = X["sector"].astype("string")
    risk = 0.4 - 0.25 * X["amount_usd"] / 200_000 + 0.4 * X["amount_usd"].between(5_000, 6_000)
    y = (rng.random(rows) < risk).astype(int).to_numpy()
    return X, y


@pytest.mark.parametrize("model_name", ["random_forest", "xgboost"])
def test_a_monotone_constraint_on_amount_means_larger_is_never_riskier(model_name):
    X, y = _amount_data()
    features = ("sector", "amount_usd", "employees")
    params = {"n_estimators": 30, "max_depth": 6}
    pipeline = pipelines.build(model_name, features, "class_weight", 3.0, params, monotone={"amount_usd": -1})
    pipeline.fit(X, y)
    grid = pd.DataFrame({"sector": pd.Series(["retail"] * 60, dtype="string"),
                         "amount_usd": np.linspace(500, 250_000, 60), "employees": 5.0})
    proba = pipeline.predict_proba(grid)[:, 1]
    assert (np.diff(proba) <= 1e-9).all()
    unconstrained = pipelines.build(model_name, features, "class_weight", 3.0, params).fit(X, y)
    assert (np.diff(unconstrained.predict_proba(grid)[:, 1]) > 1e-9).any()  # the spike, learned without it


def test_the_forest_keeps_its_named_constraint_and_refuses_an_unknown_column():
    forest = pipelines.estimator("random_forest", "class_weight", 3.0, {"n_estimators": 5}, monotone={"amount_usd": -1})
    assert isinstance(forest, pipelines.NamedMonotonicForest)
    X, y = _amount_data(500)
    forest.fit(X[["amount_usd", "employees"]], y)
    assert forest.get_params()["monotonic_cst"] == {"amount_usd": -1}  # put back after fitting
    with pytest.raises(ValueError, match="unknown columns"):
        pipelines.estimator("random_forest", "class_weight", 3.0, {"n_estimators": 5},
                            monotone={"amount": -1}).fit(X[["amount_usd", "employees"]], y)


def test_without_a_constraint_the_models_are_built_exactly_as_before():
    forest = pipelines.estimator("random_forest", "class_weight", 3.0)
    booster = pipelines.estimator("xgboost", "class_weight", 3.0)
    assert type(forest) is pipelines.RandomForestClassifier and forest.monotonic_cst is None
    assert booster.get_params()["monotone_constraints"] is None
    assert pipelines.estimator("xgboost", "class_weight", 3.0, monotone={"amount_usd": -1}).get_params()[
        "monotone_constraints"] == {"amount_usd": -1}

