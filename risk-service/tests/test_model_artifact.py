"""Tests for the saved model and for scoring with it (PB-22, ml/model.py).

Two kinds of test here:

- tests against the small model the fixtures train, which check the save, load, score and
  explain path without needing the dataset;
- tests against the **model committed in this repository**, which check that the artifact the
  Flask service will actually load is present, small enough to live in git, loadable with the
  pinned library versions, and able to score the applicants in the shared parity fixture.

The second group is why this file matters in CI: CI runs on Linux, the developer trains on
Windows and the service runs on a Mac, so a model that only loads on the machine that made it
fails here rather than in front of a borrower.
"""

import json

import numpy as np
import pytest

from ml import dataset as d
from ml import evaluate, model as model_store, phrases
from ml.version import MAX_ARTIFACT_BYTES, METADATA_FILE, PIPELINE_FILE, VERSION, bundled_version, version_dir

COMMITTED = pytest.mark.skipif(
    bundled_version() is None,
    reason="no model is committed yet; `python -m ml.train --full` writes one (PB-22)",
)


# --- Saving and loading ---------------------------------------------------------------


def test_a_saved_model_carries_everything_needed_to_read_a_score(trained_model):
    """TC-22-10: the pipeline, threshold, cut-offs and wording are saved together."""
    model, _ = trained_model

    assert model.version == "9.9.9"
    assert model.features == d.FEATURE_SETS["self_declared"]
    assert 0 < model.threshold < 1
    assert evaluate.check_cutoffs(model.cutoffs)
    assert set(model.phrases) == set(model.features)
    assert model.metadata["created_at"].endswith("+00:00")


def test_the_training_only_steps_are_left_out_of_the_saved_file(trained_model, synthetic_data, tmp_path):
    """TC-22-11: a fitted SMOTE step holds a copy of the training data, so it is dropped.

    Predictions must be identical either way: imbalanced-learn already skips samplers when
    predicting, so removing them changes the file size and nothing else."""
    from ml import pipelines

    X, y = synthetic_data
    with_sampler = pipelines.build(
        "xgboost", d.FEATURE_SETS["self_declared"], "smote", 5.6, {"n_estimators": 20, "max_depth": 3}
    )
    with_sampler.fit(X.head(1500), y[:1500])
    stripped = model_store.deployable(with_sampler)

    assert "smote" in dict(with_sampler.steps)
    assert "smote" not in dict(stripped.steps)
    np.testing.assert_allclose(
        with_sampler.predict_proba(X.tail(100)), stripped.predict_proba(X.tail(100))
    )


def test_a_model_too_big_to_commit_is_refused(trained_model, tmp_path, monkeypatch):
    """TC-22-12: PB-22 needs a model the Flask service can load from a clone, so a large
    artifact fails at save time instead of being pushed."""
    model, _ = trained_model
    monkeypatch.setattr(model_store, "MAX_ARTIFACT_BYTES", 100)  # 100 bytes: nothing fits

    with pytest.raises(ValueError, match="over the"):
        model_store.save(model.pipeline, dict(model.metadata), version="0.0.1", root=tmp_path)


def test_the_benchmark_feature_set_can_never_be_saved_as_the_production_model(trained_model, tmp_path):
    """TC-22-13: the full set needs FICO, which no Maldivian borrower can supply."""
    model, _ = trained_model
    metadata = dict(model.metadata, feature_set="full", features=list(d.FEATURE_SETS["full"]))

    with pytest.raises(ValueError, match="benchmark only"):
        model_store.save(model.pipeline, metadata, version="0.0.1", root=tmp_path)


def test_saving_refuses_cutoffs_that_would_leave_an_impossible_grade(trained_model, tmp_path):
    """TC-22-14: bad cut-offs are caught before they are written next to a model."""
    model, _ = trained_model
    metadata = dict(model.metadata, grade_cutoffs=[0.3, 0.2, 0.1, 0.05])

    with pytest.raises(ValueError, match="must increase"):
        model_store.save(model.pipeline, metadata, version="0.0.1", root=tmp_path)


def test_loading_a_version_that_was_never_trained_says_so(tmp_path):
    """TC-22-15: a missing model is a clear error, not an empty object that scores zeros."""
    with pytest.raises(FileNotFoundError, match="no model version"):
        model_store.load("0.0.0", tmp_path)


# --- Scoring --------------------------------------------------------------------------


def test_scoring_returns_exactly_what_the_risk_scores_table_stores(trained_model):
    """TC-22-16: probability, grade A-E, top factors and the model version."""
    model, split = trained_model

    scores = model_store.score(model, split.X_holdout.head(25))

    assert len(scores) == 25
    for score in scores:
        assert 0 <= score["probability_of_default"] <= 1
        assert round(score["probability_of_default"], 4) == score["probability_of_default"]  # decimal(5,4)
        assert score["grade"] in evaluate.GRADES
        assert score["model_version"] == model.version
        assert isinstance(score["flagged"], bool)
        assert len(score["top_factors"]) == 3
    json.dumps(scores)  # the whole payload has to be storable as JSON


def test_the_grade_always_follows_from_the_probability_and_the_saved_cutoffs(trained_model):
    """TC-22-17: nothing else can change a grade, so the same score always grades the same."""
    model, split = trained_model

    scores = model_store.score(model, split.X_holdout.head(200), explain_scores=False)
    probabilities = [s["probability_of_default"] for s in scores]

    expected = evaluate.assign_grades(probabilities, model.cutoffs)
    assert [s["grade"] for s in scores] == list(expected)


def test_extra_columns_are_ignored_so_the_web_app_can_send_what_it_likes(trained_model):
    """TC-22-18: the web app sends the self-declared ten; the model takes the columns it needs."""
    model, split = trained_model
    everything = split.X_holdout.head(5).copy()
    everything["fico_score"] = 700.0  # a column this model was not trained on
    everything["something_new"] = 1

    scores = model_store.score(model, everything, explain_scores=False)

    assert len(scores) == 5


def test_an_application_can_be_scored_straight_from_the_web_app_field_names(trained_model, parity_applicants):
    """TC-22-19: the four shared parity applicants score end to end, through the same
    build_features() the model was trained with."""
    model, _ = trained_model

    scores = model_store.score_applications(model, parity_applicants)

    assert len(scores) == len(parity_applicants)
    for score in scores:
        assert score["grade"] in evaluate.GRADES
        assert 0 <= score["probability_of_default"] <= 1
        assert all(f["phrase"] for f in score["top_factors"])


def test_calibration_makes_the_probabilities_honest(trained_model):
    """TC-22-20: the raw scores are inflated by the class weighting; calibration brings them
    back to real default rates, which is what `probability_of_default` promises."""
    model, split = trained_model
    calibrated = model.pipeline.predict_proba(split.X_holdout)[:, 1]
    raw = model.pipeline.raw_proba(split.X_holdout)
    actual = split.y_holdout.mean()

    assert abs(calibrated.mean() - actual) < abs(raw.mean() - actual)
    assert evaluate.brier(split.y_holdout, calibrated) < evaluate.brier(split.y_holdout, raw)


def test_calibration_never_reverses_two_applicants(trained_model):
    """TC-22-21: an isotonic curve only ever increases, so no applicant can overtake another.

    It can give two different raw scores the same calibrated probability, which costs a
    little AUC - that is the price of honest numbers, and the holdout table reports the AUC
    on both scales so the cost is visible rather than hidden."""
    model, split = trained_model
    raw = model.pipeline.raw_proba(split.X_holdout)
    calibrated = model.pipeline.predict_proba(split.X_holdout)[:, 1]

    in_score_order = np.argsort(raw, kind="stable")
    steps = np.diff(calibrated[in_score_order])
    assert (steps >= -1e-12).all(), "calibration reordered two applicants"

    # Ties cost AUC, but only a little; a large drop would mean the curve is too coarse.
    assert evaluate.auc(split.y_holdout, calibrated) >= evaluate.auc(split.y_holdout, raw) - 0.01


def test_a_score_out_of_the_range_seen_in_training_still_gets_a_probability(trained_model):
    """TC-22-27: the calibration curve clips rather than failing, so an unusual application
    is scored instead of erroring."""
    model, _ = trained_model

    assert 0 <= float(model.pipeline.calibrator.predict([0.0])[0]) <= 1
    assert 0 <= float(model.pipeline.calibrator.predict([1.0])[0]) <= 1


# --- The model committed in this repository -------------------------------------------


@COMMITTED
def test_the_committed_model_is_small_enough_to_live_in_git():
    """TC-22-22: under 20 MB, so a clone of the repository can score without a download."""
    size = (version_dir() / PIPELINE_FILE).stat().st_size

    assert size <= MAX_ARTIFACT_BYTES, f"{size / 1e6:.1f} MB"


@COMMITTED
def test_the_committed_model_loads_with_the_pinned_libraries():
    """TC-22-23: runs in CI on Linux, so a model that only loads on Windows fails here."""
    model = model_store.load()

    assert model.version == VERSION
    assert model.feature_set in ("deployable", "self_declared")
    assert len(model.features) >= 7
    assert evaluate.check_cutoffs(model.cutoffs)


@COMMITTED
def test_the_committed_model_metadata_records_how_it_was_trained():
    """TC-22-24: every score is traceable to the data and settings that produced it."""
    metadata = json.loads((version_dir() / METADATA_FILE).read_text(encoding="utf-8"))

    assert metadata["training"]["mode"] == "full"
    assert metadata["training"]["seed"] and metadata["training"]["folds"]
    assert metadata["training"]["holdout_rows"] > 0
    assert metadata["metrics"]["holdout"]["auc"] > 0.5
    assert metadata["training"]["libraries"]["scikit-learn"]


@COMMITTED
def test_the_committed_model_has_wording_for_every_feature_it_uses():
    """TC-23-21: the phrase map is versioned with the model, so an old score stays readable."""
    model = model_store.load()

    assert set(model.phrases) == set(model.features)
    for feature, entry in model.phrases.items():
        text = " ".join([entry["label"], entry["phrase"], entry["raises"], entry["lowers"]]).lower()
        for word in phrases.FORBIDDEN_WORDS:
            assert word not in text, f"{feature} wording contains {word!r}"


@COMMITTED
def test_the_committed_model_scores_the_shared_parity_applicants(parity_applicants):
    """TC-22-25: the real artifact scores the same four applicants the web app's tests use."""
    model = model_store.load()

    scores = model_store.score_applications(model, parity_applicants)

    assert len(scores) == len(parity_applicants)
    for score in scores:
        assert score["grade"] in evaluate.GRADES
        assert 0 <= score["probability_of_default"] <= 1
        assert score["model_version"] == VERSION
        assert len(score["top_factors"]) == 3
    json.dumps(scores)


@COMMITTED
def test_the_committed_model_gives_the_same_score_twice():
    """TC-22-26: scoring is deterministic, so a campaign rescored later does not drift."""
    model = model_store.load()
    applications = [
        {
            "amount_requested": 120000, "tenure_months": 36, "purpose": "start_up",
            "monthly_income": 25000, "monthly_debt_repayments": 4000, "employment_years": 3,
            "housing": "rent", "open_credit_lines": 4, "late_payments_2y": 1, "public_records": 0,
        }
    ]

    first = model_store.score_applications(model, applications)
    again = model_store.score_applications(model, applications)

    assert first == again
