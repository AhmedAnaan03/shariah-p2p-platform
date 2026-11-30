import json

import numpy as np
import pandas as pd
import pytest

from app import create_app
from ml import dataset as d
from ml import evaluate, model as model_store, phrases, pipelines


@pytest.fixture
def app():
    return create_app({"TESTING": True})


@pytest.fixture
def client(app):
    """A fake HTTP client: sends requests to the app without starting a server."""
    return app.test_client()


# --- A small trained model, for the PB-22 and PB-23 tests ------------------------------
#
# Training on the real 777,399 loans would make the suite useless in CI, so these fixtures
# build a few thousand synthetic applications whose default risk really does depend on the
# features, train the same pipeline the real run trains, and save it the same way. That
# exercises the whole save/load/score/explain path in seconds, without the 300 MB Parquet
# file. The separate tests in test_model_artifact.py check the real committed model.

FIXTURE_FEATURE_SET = "self_declared"
FIXTURE_FEATURES = d.FEATURE_SETS[FIXTURE_FEATURE_SET]


def synthetic_applications(rows=3000, seed=0):
    """Applications whose chance of default genuinely depends on the features.

    The relationship is deliberately simple and monotonic - more debt and a bigger request
    raise the risk, a longer job history lowers it - so a test can assert that the model
    learned the direction a human would expect.
    """
    rng = np.random.default_rng(seed)
    X = pd.DataFrame(
        {
            "term_months": rng.choice([36.0, 60.0], rows, p=[0.7, 0.3]),
            "purpose_group": pd.Series(
                rng.choice(["personal", "business", "education"], rows, p=[0.8, 0.15, 0.05]), dtype="string"
            ),
            "loan_to_income": rng.uniform(0.02, 1.2, rows),
            "repayment_burden": rng.uniform(0.005, 0.5, rows),
            "dti": rng.uniform(0, 45, rows),
            "emp_length_years": rng.integers(0, 11, rows).astype("float64"),
            "home_ownership": pd.Series(
                rng.choice(["RENT", "MORTGAGE", "OWN", "OTHER"], rows, p=[0.45, 0.4, 0.13, 0.02]), dtype="string"
            ),
            "open_acc": rng.integers(1, 25, rows).astype("float64"),
            "delinq_2yrs": rng.poisson(0.3, rows).astype("float64"),
            "pub_rec": rng.poisson(0.15, rows).astype("float64"),
        }
    )
    X.loc[rng.random(rows) < 0.06, "emp_length_years"] = np.nan  # the real data has gaps here
    # The intercept is set so that roughly 15% default, as in the real population: the whole
    # point of the class-weighting and calibration tests is that the classes are imbalanced.
    risk = (
        -4.4
        + 1.8 * X["loan_to_income"]
        + 0.045 * X["dti"]
        + 0.9 * X["repayment_burden"]
        - 0.06 * X["emp_length_years"].fillna(2.0)
        + 0.5 * X["delinq_2yrs"]
        + 0.6 * X["pub_rec"]
        + 0.012 * (X["term_months"] - 36)
    )
    y = (rng.random(rows) < 1 / (1 + np.exp(-risk))).astype("int8")
    return X[list(FIXTURE_FEATURES)], y


@pytest.fixture(scope="session")
def synthetic_data():
    return synthetic_applications()


@pytest.fixture(scope="session")
def models_root(tmp_path_factory):
    """The temporary folder the synthetic model is saved into."""
    return tmp_path_factory.mktemp("models")


@pytest.fixture(scope="session")
def trained_model(synthetic_data, models_root):
    """A model trained, calibrated and saved exactly as `python -m ml.train` saves one."""
    X, y = synthetic_data
    split = evaluate.split_holdout(X, y, fraction=0.25, seed=42)
    pos_weight = pipelines.positive_weight(split.y_dev)
    params = {"n_estimators": 60, "max_depth": 3, "learning_rate": 0.1}

    # Out-of-fold predictions, as the real run collects them, so the calibrator, the
    # threshold and the cut-offs all come from development data the model did not see.
    out_of_fold = np.full(len(split.y_dev), np.nan)
    for train_rows, test_rows in evaluate.folds(split.y_dev, n_splits=3, seed=42):
        fold = pipelines.build("xgboost", FIXTURE_FEATURES, "class_weight", pos_weight, params)
        fold.fit(split.X_dev.iloc[train_rows], split.y_dev[train_rows])
        out_of_fold[test_rows] = fold.predict_proba(split.X_dev.iloc[test_rows])[:, 1]

    fitted = pipelines.build("xgboost", FIXTURE_FEATURES, "class_weight", pos_weight, params)
    fitted.fit(split.X_dev, split.y_dev)
    calibrator = model_store.fit_calibrator(out_of_fold, split.y_dev)
    calibrated = model_store.CalibratedPipeline(fitted, calibrator)
    dev_calibrated = np.clip(calibrator.predict(out_of_fold), 0.0, 1.0)

    threshold = evaluate.best_f1_threshold(split.y_dev, dev_calibrated)
    cutoffs = evaluate.grade_cutoffs(dev_calibrated)
    root = models_root
    model_store.save(
        calibrated,
        {
            "model": "xgboost",
            "model_label": "XGBoost",
            "feature_set": FIXTURE_FEATURE_SET,
            "features": list(FIXTURE_FEATURES),
            "balance": "class_weight",
            "hyperparameters": params,
            "decision_threshold": threshold,
            "grade_cutoffs": list(cutoffs),
            "grade_bands": evaluate.grade_bands(cutoffs),
            "grade_shares": list(evaluate.GRADE_SHARES),
            "phrases": phrases.phrase_map(FIXTURE_FEATURES),
            "direction_wording": {f: True for f in FIXTURE_FEATURES if f not in d.CATEGORICAL_FEATURES},
            "metrics": {},
            "training": {"mode": "synthetic fixture"},
        },
        version="9.9.9",
        root=root,
    )
    return model_store.load("9.9.9", root), split


@pytest.fixture(scope="session")
def parity_applicants():
    """The four applicants both test suites share (tests/fixtures/feature_parity.json)."""
    from pathlib import Path

    fixture = json.loads((Path(__file__).parent / "fixtures" / "feature_parity.json").read_text())
    return [applicant["application"] for applicant in fixture["applicants"]]
