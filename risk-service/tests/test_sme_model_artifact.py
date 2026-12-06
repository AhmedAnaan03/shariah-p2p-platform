"""Tests for the committed business-loan model, `models/sme/v1.0.0/` (PB-66).

Like `test_model_artifact.py` for the LendingClub model, these load the files a clone actually
gets, so in CI (Linux) they prove the model trained on Windows loads with the pinned library
versions and scores a platform SME request.
"""

import json

import numpy as np
import pytest

from ml import evaluate, phrases, ranges
from ml import model as model_store
from ml.sme import dataset as sd
from ml.sme import train as sme_train
from ml.version import MAX_ARTIFACT_BYTES, METADATA_FILE, PIPELINE_FILE

ROOT = sme_train.MODEL_DIR
FOLDER = ROOT / f"v{sme_train.VERSION}"
COMMITTED = pytest.mark.skipif(
    not (FOLDER / METADATA_FILE).exists(), reason="the business-loan model is not trained yet: python -m ml.sme.train --full"
)


@pytest.fixture(scope="module")
def model():
    return model_store.load(sme_train.VERSION, ROOT)


def _request(**changes):
    base = {"sector": "retail", "years_operating": 6, "amount_requested": 750_000, "employees": 5, "is_franchise": False}
    return {**base, **changes}


@COMMITTED
def test_the_committed_model_is_small_enough_for_git():
    assert (FOLDER / PIPELINE_FILE).stat().st_size <= MAX_ARTIFACT_BYTES


@COMMITTED
def test_metadata_describes_a_platform_feature_set_with_the_fixed_cutoffs(model):
    metadata = model.metadata
    assert metadata["version"] == "1.0.0"
    assert metadata["feature_set"] in sd.PRODUCTION_FEATURE_SETS
    assert list(model.features) == list(sd.FEATURE_SETS[metadata["feature_set"]])
    assert tuple(metadata["grade_cutoffs"]) == sme_train.FIXED_CUTOFFS
    assert 0 < metadata["decision_threshold"] < 1
    assert metadata["currency"]["mvr_per_usd"] == sd.MVR_PER_USD
    assert metadata["metrics"]["primary_holdout"]["auc"] > 0.5
    assert metadata["metrics"]["stress_test"]["auc"] > 0.5
    assert metadata["training"]["mode"] == "full"
    assert metadata["training"]["development_years"] == list(sd.DEVELOPMENT_YEARS)


@COMMITTED
def test_the_phrase_map_covers_every_feature_without_forbidden_words(model):
    assert set(model.phrases) == set(model.features)
    text = json.dumps(model.phrases).lower()
    assert not any(word in text for word in phrases.FORBIDDEN_WORDS)


@COMMITTED
def test_the_committed_model_scores_platform_requests(model):
    requests = [_request(), _request(sector="tourism", years_operating=1, employees=1), _request(sector="unknown_sector")]
    results = model_store.score(model, sd.platform_features(requests, model.feature_set), limit=5)
    for result in results:
        assert result["grade"] in evaluate.GRADES
        assert 0 <= result["probability_of_default"] <= 1
        assert result["model_version"] == "1.0.0"
        assert {f["feature"] for f in result["top_factors"]} <= set(model.features)
    json.dumps(results)  # what the web app would store


@COMMITTED
def test_the_same_request_scores_the_same_twice(model):
    features = sd.platform_features([_request()], model.feature_set)
    assert model_store.score(model, features) == model_store.score(model, features)


@COMMITTED
def test_grades_follow_the_saved_cutoffs(model):
    requests = [_request(amount_requested=a, employees=e) for a in (20_000, 200_000, 1_500_000) for e in (0, 3, 40)]
    features = sd.platform_features(requests, model.feature_set)
    proba = model_store.probabilities(model, features)
    scored = model_store.score(model, features, explain_scores=False)
    assert [s["grade"] for s in scored] == list(evaluate.assign_grades(proba, model.cutoffs))


@COMMITTED
def test_training_ranges_flag_the_platforms_smallest_requests():
    saved = ranges.load(sme_train.VERSION, ROOT)
    assert saved is not None and "development" in saved["population"]
    smallest = sd.platform_features([_request(amount_requested=10_000)], "existing").iloc[0]  # MVR 10,000 = USD 649
    flags = ranges.check({"amount_usd": float(smallest["amount_usd"])}, saved)
    assert flags and flags[0]["feature"] == "amount_usd" and "Below" in flags[0]["reason"]


@COMMITTED
def test_the_production_model_is_a_different_artifact():
    assert FOLDER.resolve() != (model_store.MODEL_DIR / "v1.0.0").resolve()
    assert model_store.load().metadata["feature_set"] == "self_declared"


PLATFORM_AMOUNTS = [10_000, 25_000, 50_000, 77_000, 100_000, 250_000, 500_000, 1_000_000, 2_000_000]


@COMMITTED
def test_no_step_in_the_platform_range_moves_the_retail_example_more_than_one_grade(model):
    # No monotone constraint (PB-66, after review), so no guarantee of direction; instead, moving
    # to the next amount in the platform's range never jumps more than one grade.
    requests = [_request(amount_requested=a) for a in PLATFORM_AMOUNTS]
    grades = [r["grade"] for r in model_store.score(model, sd.platform_features(requests, model.feature_set), explain_scores=False)]
    steps = [abs(evaluate.GRADES.index(b) - evaluate.GRADES.index(a)) for a, b in zip(grades, grades[1:])]
    assert max(steps) <= 1, list(zip(PLATFORM_AMOUNTS, grades))
    assert model.metadata["training"]["monotone_constraints"] == {}


@COMMITTED
def test_pooled_sectors_score_alike_and_are_flagged_as_rare(model):
    saved = ranges.load(sme_train.VERSION, ROOT)
    for amount in (100_000, 500_000):
        requests = [_request(sector=s, amount_requested=amount) for s in ("fisheries", "agriculture", "tourism")]
        features = sd.platform_features(requests, model.feature_set)
        proba = model_store.probabilities(model, features)
        assert proba[0] == proba[1]  # fisheries and agriculture are both less_common to the model
        sector_flags = [[f for f in ranges.check(row, saved) if f["feature"] == "sector"]
                        for row in features.to_dict("records")]
        assert sector_flags[0] and sector_flags[1] and not sector_flags[2]
        assert "rare sector" in sector_flags[0][0]["reason"]


@COMMITTED
def test_the_model_was_trained_without_the_excluded_lenders(model):
    assert set(model.metadata["training"]["excluded_lenders"]) == set(sd.EXCLUDED_LENDERS)

