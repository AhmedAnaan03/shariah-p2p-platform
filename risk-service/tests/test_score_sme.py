"""Tests for POST /score/sme and the two model families (PB-67).

The success cases use the committed business-loan model (models/sme/v1.0.0) with features
built the way the web app builds them (`RiskFeatures::forSme`); the shared fixture
`fixtures/sme_feature_parity.json` checks the two sides build the same ones.
"""

import json
import logging
import shutil
from pathlib import Path

import pytest

from app import create_app
from app.score import KEY_HEADER, TOP_FACTORS
from ml.sme import dataset as sd
from ml.sme import score as sme_score
from ml import model as model_store
from ml.version import SME_MODEL_DIR, SME_VERSION, VERSION

KEY = "test-secret-not-a-real-one"
PARITY = json.loads((Path(__file__).parent / "fixtures" / "sme_feature_parity.json").read_text())
LC_PARITY = json.loads((Path(__file__).parent / "fixtures" / "feature_parity.json").read_text())
RETAIL = {"sector": "retail", "new_business": 0, "amount_usd": 500_000 / 15.42, "employees": 5, "franchise": 0}


@pytest.fixture(scope="module")
def scorer():
    return create_app({"TESTING": True, "RISK_SERVICE_KEY": KEY}).test_client()


def post(client, features, path="/score/sme", key=KEY):
    headers = {KEY_HEADER: key} if key is not None else {}
    return client.post(path, json={"features": features}, headers=headers)


def with_feature(name, value):
    return {**RETAIL, name: value}


# --- scoring ---------------------------------------------------------------------------------


@pytest.mark.parametrize("request_", PARITY["requests"], ids=[r["name"] for r in PARITY["requests"]])
def test_each_shared_request_scores_as_score_requests_scores_it(scorer, request_):
    """The web app's features, sent to /score/sme, give exactly what `score_requests` gives
    for the same request's own fields: the endpoint goes through the PB-66 scoring rule."""
    body = post(scorer, request_["expected_features"]).get_json()
    model = model_store.load(SME_VERSION, SME_MODEL_DIR)
    expected = sme_score.score_requests(model, [request_["request"]], limit=TOP_FACTORS)[0]

    assert body["grade"] == expected["grade"]
    assert body["probability_of_default"] == expected["probability_of_default"]
    assert body["flagged"] == expected["flagged"]
    assert [f["feature"] for f in body["top_factors"]] == [f["feature"] for f in expected["top_factors"]]
    assert [f["direction"] for f in body["top_factors"]] == [f["direction"] for f in expected["top_factors"]]


def test_the_answer_names_the_family_and_the_model_version(scorer):
    body = post(scorer, RETAIL).get_json()
    assert body["model_family"] == "sme"
    assert body["model_version"] == SME_VERSION
    assert {"probability_of_default", "grade", "flagged", "top_factors", "out_of_range", "indicative"} <= set(body)


def test_a_common_sector_inside_the_range_is_not_indicative(scorer):
    body = post(scorer, RETAIL).get_json()
    assert (body["grade"], body["probability_of_default"]) == ("D", 0.2073)  # PB-66's worked example
    assert body["indicative"] == []
    assert body["out_of_range"] == []


def test_an_amount_below_the_training_range_is_indicative_with_the_mvr_threshold(scorer):
    body = post(scorer, with_feature("amount_usd", 100_000 / 15.42)).get_json()
    assert body["indicative"] == [{"code": "below_training_range", "min_amount_mvr": 123_360}]
    assert [f["feature"] for f in body["out_of_range"]] == ["amount_usd"]


def test_the_smallest_amount_in_range_is_not_indicative(scorer):
    body = post(scorer, with_feature("amount_usd", 123_360 / 15.42)).get_json()
    assert body["indicative"] == []


@pytest.mark.parametrize("sector", sd.POOLED_SECTORS)
def test_a_pooled_sector_is_not_assessed_and_indicative(scorer, sector):
    body = post(scorer, with_feature("sector", sector)).get_json()
    assert body["indicative"] == [{"code": "sector_not_assessed"}]
    factor = body["top_factors"][-1]
    assert (factor["feature"], factor["direction"], factor["value"]) == ("sector", "not_assessed", sector)
    assert factor["phrase"] == sme_score.NEUTRAL_SECTOR_PHRASE
    # The range flag names the request's own sector, not the model's pooled group.
    assert [(f["feature"], f["value"]) for f in body["out_of_range"]] == [("sector", sector)]


def test_a_pooled_sector_gets_the_sector_neutral_grade(scorer):
    """PB-66: fisheries at MVR 100,000, established, 5 employees: C (0.135), with both notices."""
    body = post(scorer, {**RETAIL, "sector": "fisheries", "amount_usd": 100_000 / 15.42}).get_json()
    assert (body["grade"], body["probability_of_default"]) == ("C", 0.1354)
    assert [r["code"] for r in body["indicative"]] == ["below_training_range", "sector_not_assessed"]


# --- validation ------------------------------------------------------------------------------


@pytest.mark.parametrize(
    "name, value, message",
    [
        ("sector", "space_mining", "Must be one of the platform's sectors."),
        ("sector", "less_common", "Must be one of the platform's sectors."),
        ("sector", "", "This feature is required."),
        ("new_business", 2, "Must be between 0 and 1."),
        ("new_business", True, "Must be a whole number."),
        ("amount_usd", -1, "Must be between 0 and 10000000."),
        ("amount_usd", "32425", "Must be a number."),
        ("employees", 1.5, "Must be a whole number."),
        ("employees", None, "This feature is required."),
        ("franchise", "yes", "Must be a whole number."),
    ],
)
def test_an_invalid_feature_gets_422_naming_the_field(scorer, name, value, message):
    response = post(scorer, with_feature(name, value))
    assert response.status_code == 422
    assert response.get_json()["errors"] == {name: [message]}


def test_a_missing_and_an_extra_feature_are_both_reported(scorer):
    features = {k: v for k, v in RETAIL.items() if k != "employees"} | {"urban": 1}
    errors = post(scorer, features).get_json()["errors"]
    assert set(errors) == {"employees", "urban"}


def test_individual_features_are_refused_by_the_sme_endpoint(scorer):
    response = post(scorer, LC_PARITY["applicants"][0]["expected_features"])
    assert response.status_code == 422


def test_a_missing_or_wrong_key_gets_401(scorer):
    assert post(scorer, RETAIL, key=None).status_code == 401
    assert post(scorer, RETAIL, key="wrong").status_code == 401


# --- the families are independent ------------------------------------------------------------


@pytest.fixture(scope="module")
def without_sme(tmp_path_factory):
    """The service with the SME model's folder missing."""
    empty = tmp_path_factory.mktemp("no-sme-model")
    return create_app({"TESTING": True, "RISK_SERVICE_KEY": KEY, "SME_MODEL_ROOT": empty})


def test_individuals_are_still_scored_when_the_sme_model_is_missing(without_sme, scorer):
    client = without_sme.test_client()
    for applicant in LC_PARITY["applicants"]:
        alone = post(client, applicant["expected_features"], path="/score")
        assert alone.status_code == 200
        # Exactly what the service with both models answers.
        assert alone.get_json() == post(scorer, applicant["expected_features"], path="/score").get_json()


def test_sme_requests_get_503_when_the_sme_model_is_missing(without_sme):
    response = post(without_sme.test_client(), RETAIL)
    assert response.status_code == 503
    assert response.get_json()["message"] == "The business risk model could not be loaded."


def test_a_missing_sme_model_is_logged_at_startup(tmp_path, caplog):
    with caplog.at_level(logging.ERROR):
        create_app({"TESTING": True, "SME_MODEL_ROOT": tmp_path})
    assert any("The sme model" in r.getMessage() for r in caplog.records)


def test_health_reports_both_families(scorer, without_sme):
    assert scorer.get("/health").get_json()["models"] == {
        "individual": {"version": VERSION, "loaded": True},
        "sme": {"version": SME_VERSION, "loaded": True},
    }
    models = without_sme.test_client().get("/health").get_json()["models"]
    assert models["individual"]["loaded"] is True and models["sme"]["loaded"] is False


def test_the_sme_model_is_picked_up_once_it_is_back(tmp_path):
    app = create_app({"TESTING": True, "RISK_SERVICE_KEY": KEY, "SME_MODEL_ROOT": tmp_path})
    assert post(app.test_client(), RETAIL).status_code == 503
    shutil.copytree(SME_MODEL_DIR / f"v{SME_VERSION}", tmp_path / f"v{SME_VERSION}")
    assert post(app.test_client(), RETAIL).status_code == 200


# --- grades come from each model's own metadata ---------------------------------------------


def test_the_grade_and_threshold_come_from_the_models_metadata(tmp_path):
    """A copy of the SME model with other cut-offs and threshold grades by those, not by any
    value written in code."""
    folder = tmp_path / f"v{SME_VERSION}"
    shutil.copytree(SME_MODEL_DIR / f"v{SME_VERSION}", folder)
    metadata = json.loads((folder / "metadata.json").read_text())
    metadata["grade_cutoffs"] = [0.01, 0.02, 0.03, 0.04]
    metadata["decision_threshold"] = 0.9
    (folder / "metadata.json").write_text(json.dumps(metadata))

    body = post(create_app({"TESTING": True, "RISK_SERVICE_KEY": KEY, "SME_MODEL_ROOT": tmp_path}).test_client(), RETAIL).get_json()
    assert body["probability_of_default"] == 0.2073
    assert body["grade"] == "E"
    assert body["flagged"] is False
