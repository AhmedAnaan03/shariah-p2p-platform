"""Tests for sector-neutral scoring of pooled sectors (`ml/sme/score.py`, PB-66).

The weights are tested on their own; the scoring is tested on the committed business-loan
model, the one PB-67 will call.
"""

import json

import numpy as np
import pytest

from ml import model as model_store
from ml import phrases
from ml.sme import dataset as sd
from ml.sme import score as sme_score
from ml.sme import train as sme_train
from ml.version import METADATA_FILE

FOLDER = sme_train.MODEL_DIR / f"v{sme_train.VERSION}"
COMMITTED = pytest.mark.skipif(
    not (FOLDER / METADATA_FILE).exists(), reason="the business-loan model is not trained yet: python -m ml.sme.train --full"
)
COMMON = [s for s in sd.PLATFORM_SECTORS if s not in sd.POOLED_SECTORS]
POOLED_REQUESTS = ["fisheries", "agriculture", "gambling_adult_entertainment", None, "space_mining"]


@pytest.fixture(scope="module")
def model():
    return model_store.load(sme_train.VERSION, sme_train.MODEL_DIR)


def _request(**changes):
    base = {"sector": "retail", "years_operating": 6, "amount_requested": 500_000, "employees": 5, "is_franchise": False}
    return {**base, **changes}


# --- the weights ---------------------------------------------------------------------------


def test_weights_are_each_common_sectors_share_and_sum_to_one():
    sectors = ["retail"] * 60 + ["tourism"] * 30 + ["education"] * 10 + ["less_common"] * 5
    assert sme_score.neutral_sector_weights(sectors) == pytest.approx({"retail": 0.6, "tourism": 0.3, "education": 0.1})
    assert list(sme_score.neutral_sector_weights(sectors)) == ["retail", "tourism", "education"]  # largest first


def test_weights_leave_out_pooled_missing_and_unknown_sectors():
    weights = sme_score.neutral_sector_weights(["retail", "fisheries", "agriculture", None, "space_mining", "less_common"])
    assert weights == {"retail": 1.0}


def test_the_rule_names_the_pooled_sectors_and_the_phrase():
    rule = sme_score.neutral_sector_rule(["retail", "tourism"])
    assert rule["applies_to"] == [*sd.POOLED_SECTORS, "unknown or missing"]
    assert rule["phrase"] == "Sector not assessed: too few comparable loans in the training data."
    assert not any(word in json.dumps(rule).lower() for word in phrases.FORBIDDEN_WORDS)


# --- the committed model ---------------------------------------------------------------------


@COMMITTED
def test_the_metadata_records_the_rule_and_weights_over_every_common_sector(model):
    rule = model.metadata["pooled_sector_scoring"]
    assert set(rule["weights"]) == set(COMMON)
    assert sum(rule["weights"].values()) == pytest.approx(1.0, abs=1e-12)
    assert rule["phrase"] == sme_score.NEUTRAL_SECTOR_PHRASE


@COMMITTED
@pytest.mark.parametrize("amount", [100_000, 500_000])
def test_pooled_sectors_get_the_weighted_average_over_common_sectors(model, amount):
    pooled = [_request(sector=s, amount_requested=amount) for s in POOLED_REQUESTS]
    proba = sme_score.probabilities(model, sd.platform_features(pooled, model.feature_set))
    # Computed independently: each common sector scored as itself, averaged with the saved weights.
    weights = model.metadata["pooled_sector_scoring"]["weights"]
    each = model_store.probabilities(
        model, sd.platform_features([_request(sector=s, amount_requested=amount) for s in weights], model.feature_set)
    )
    expected = float(each @ np.array(list(weights.values())))
    assert proba == pytest.approx([expected] * len(POOLED_REQUESTS), abs=1e-12)

    scored = sme_score.score_requests(model, pooled[:2], explain_scores=False)
    assert scored[0] == scored[1]  # a fishing and an agriculture request with the same inputs
    assert scored[0]["probability_of_default"] == round(expected, 4)


@COMMITTED
def test_common_sectors_are_scored_exactly_as_before(model):
    requests = [_request(sector=s, amount_requested=a) for s in COMMON for a in (10_000, 500_000, 2_000_000)]
    assert sme_score.score_requests(model, requests) == model_store.score(
        model, sd.platform_features(requests, model.feature_set)
    )


@COMMITTED
def test_the_pooled_explanation_never_says_the_sector_raises_or_lowers(model):
    scored = sme_score.score_requests(model, [_request(sector="fisheries"), _request(sector=None)], limit=3)
    for result in scored:
        sector = [f for f in result["top_factors"] if f["feature"] == "sector"]
        assert len(sector) == 1 and sector[0]["direction"] == "not_assessed"
        assert sector[0]["phrase"] == "Sector not assessed: too few comparable loans in the training data."
        others = [f for f in result["top_factors"] if f["feature"] != "sector"]
        assert len(others) == 3 and all(f["direction"] in ("raises", "lowers") for f in others)
        json.dumps(result)  # what the web app would store
    assert scored[0]["top_factors"][-1]["value"] == "fisheries" and scored[1]["top_factors"][-1]["value"] is None


@COMMITTED
def test_a_pooled_grade_follows_the_cutoffs_and_the_threshold(model):
    result = sme_score.score_requests(model, [_request(sector="fisheries")], explain_scores=False)[0]
    p = result["probability_of_default"]
    cutoffs = model.cutoffs
    assert result["grade"] == "ABCDE"[sum(p >= c for c in cutoffs)]
    assert result["flagged"] == (p >= model.threshold)
    assert result["top_factors"] is None
