"""Tests for POST /score (PB-24).

The success cases use the real committed model (models/v1.0.0) and the four applicants of the
shared parity fixture: their `expected_features` are exactly what the web app's RiskFeatures
sends, so these tests score what production scores.
"""

import json
from pathlib import Path

import pytest

from app import create_app
from app.score import KEY_HEADER, TOP_FACTORS
from app.validation import RULES
from ml.version import VERSION

KEY = "test-secret-not-a-real-one"
FIXTURE = json.loads((Path(__file__).parent / "fixtures" / "feature_parity.json").read_text())
APPLICANTS = FIXTURE["applicants"]
VALID = APPLICANTS[0]["expected_features"]


@pytest.fixture(scope="module")
def scorer():
    app = create_app({"TESTING": True, "RISK_SERVICE_KEY": KEY, "MODEL_VERSION": VERSION})
    return app.test_client()


def post(client, body, key=KEY, **kwargs):
    headers = {KEY_HEADER: key} if key is not None else {}
    return client.post("/score", json=body, headers=headers, **kwargs)


def with_feature(name, value):
    return {"features": {**VALID, name: value}}


# --- success -----------------------------------------------------------------------------


@pytest.mark.parametrize("applicant", APPLICANTS, ids=[a["name"] for a in APPLICANTS])
def test_parity_applicants_are_scored(scorer, applicant):
    """TC-24-01: each shared applicant gets a probability, a grade, factors and the version."""
    response = post(scorer, {"features": applicant["expected_features"]})

    assert response.status_code == 200
    body = response.get_json()
    assert 0 <= body["probability_of_default"] <= 1
    assert body["grade"] in list("ABCDE")
    assert body["model_version"] == VERSION
    assert isinstance(body["flagged"], bool)
    assert 1 <= len(body["top_factors"]) <= TOP_FACTORS
    for factor in body["top_factors"]:
        assert factor["feature"] in RULES
        assert factor["direction"] in ("raises", "lowers")
        assert factor["label"] and factor["phrase"]
        assert 0 <= factor["share"] <= 1
    assert isinstance(body["out_of_range"], list)


def test_the_same_features_always_get_the_same_score(scorer):
    """TC-24-02"""
    first = post(scorer, {"features": VALID}).get_json()
    second = post(scorer, {"features": VALID}).get_json()
    assert first == second


def test_factors_are_biggest_first(scorer):
    """TC-24-03"""
    sizes = [f["size"] for f in post(scorer, {"features": VALID}).get_json()["top_factors"]]
    assert sizes == sorted(sizes, reverse=True)


def test_housing_and_repayment_burden_only_ever_get_the_neutral_phrase(scorer):
    """TC-24-04: the two features whose direction can't be read get their neutral sentence."""
    from ml.phrases import PHRASES

    for applicant in APPLICANTS:
        for factor in post(scorer, {"features": applicant["expected_features"]}).get_json()["top_factors"]:
            if factor["feature"] in ("home_ownership", "repayment_burden", "purpose_group"):
                assert factor["phrase"] == PHRASES[factor["feature"]].phrase


def test_a_12_month_request_is_flagged_as_outside_the_training_range(scorer):
    """TC-24-05: applicant 2 asks for 12 months; LendingClub only had 36 and 60."""
    body = post(scorer, {"features": APPLICANTS[1]["expected_features"]}).get_json()
    flagged = {f["feature"]: f for f in body["out_of_range"]}

    assert flagged["term_months"]["value"] == 12
    assert "36 and 60" in flagged["term_months"]["reason"]
    # Family housing maps to OTHER, which held 0.03% of the training loans.
    assert "home_ownership" in flagged


def test_36_and_60_months_are_not_flagged_for_tenure(scorer):
    """TC-24-06"""
    for months in (36, 60):
        body = post(scorer, with_feature("term_months", months)).get_json()
        assert "term_months" not in {f["feature"] for f in body["out_of_range"]}


def test_whole_numbers_sent_as_floats_are_accepted(scorer):
    """TC-24-07: PHP may encode 36 as 36.0."""
    assert post(scorer, with_feature("term_months", 36.0)).status_code == 200


# --- 422: invalid input ------------------------------------------------------------------


@pytest.mark.parametrize(
    ("name", "value", "message"),
    [
        ("term_months", None, "This feature is required."),
        ("term_months", "", "This feature is required."),
        ("term_months", "36", "Must be a whole number."),
        ("term_months", 36.5, "Must be a whole number."),
        ("term_months", 0, "Must be between 1 and 120."),
        ("term_months", 121, "Must be between 1 and 120."),
        ("loan_to_income", "a lot", "Must be a number."),
        ("loan_to_income", -0.1, "Must be between 0 and 100."),
        ("dti", 1000.5, "Must be between 0 and 1000."),
        ("emp_length_years", 11, "Must be between 0 and 10."),
        ("open_acc", True, "Must be a whole number."),
        ("pub_rec", -1, "Must be between 0 and 100."),
        ("purpose_group", "holiday", "Must be one of: business, education, personal."),
        ("home_ownership", "rent", "Must be one of: RENT, OWN, MORTGAGE, OTHER."),
    ],
)
def test_an_invalid_feature_gets_422_naming_the_field(scorer, name, value, message):
    """TC-24-08: blank, wrong type, out of the sanity range, unknown category."""
    response = post(scorer, with_feature(name, value))

    assert response.status_code == 422
    body = response.get_json()
    assert body["error"] == "Unprocessable Entity"
    assert body["errors"] == {name: [message]}


def test_a_missing_feature_gets_422(scorer):
    """TC-24-09"""
    features = {k: v for k, v in VALID.items() if k != "dti"}
    response = post(scorer, {"features": features})

    assert response.status_code == 422
    assert response.get_json()["errors"] == {"dti": ["This feature is required."]}


def test_an_extra_feature_gets_422(scorer):
    """TC-24-10: a bureau field the model doesn't use (e.g. FICO) is refused, not ignored."""
    response = post(scorer, with_feature("fico_score", 700))

    assert response.status_code == 422
    assert response.get_json()["errors"] == {"fico_score": ["Unknown feature: the model does not use it."]}


def test_every_problem_is_reported_at_once(scorer):
    """TC-24-11"""
    response = post(scorer, {"features": {**VALID, "dti": -5, "pub_rec": "x"}})
    assert set(response.get_json()["errors"]) == {"dti", "pub_rec"}


@pytest.mark.parametrize("body", [None, [], {"features": []}, {"term_months": 36}])
def test_a_body_without_a_features_object_gets_422(scorer, body):
    """TC-24-12"""
    response = post(scorer, body)
    assert response.status_code == 422
    assert "features" in response.get_json()["errors"]


def test_a_body_that_is_not_json_gets_422_not_500(scorer):
    """TC-24-13"""
    response = scorer.post("/score", data="term_months=36", headers={KEY_HEADER: KEY, "Content-Type": "text/plain"})
    assert response.status_code == 422
    assert response.is_json


# --- the shared secret -------------------------------------------------------------------


@pytest.mark.parametrize("key", [None, "", "wrong", KEY + "x"])
def test_a_missing_or_wrong_key_gets_401(scorer, key):
    """TC-24-14"""
    response = post(scorer, {"features": VALID}, key=key)

    assert response.status_code == 401
    assert response.get_json()["error"] == "Unauthorized"


def test_the_key_is_checked_before_the_body(scorer):
    """TC-24-15: a caller without the key learns nothing about what a valid body looks like."""
    assert post(scorer, {"features": {}}, key="wrong").status_code == 401


def test_no_configured_key_switches_scoring_off(monkeypatch):
    """TC-24-16: a service started without RISK_SERVICE_KEY refuses rather than running open."""
    monkeypatch.delenv("RISK_SERVICE_KEY", raising=False)
    client = create_app({"TESTING": True}).test_client()

    response = post(client, {"features": VALID}, key="")
    assert response.status_code == 503
    assert "RISK_SERVICE_KEY" in response.get_json()["message"]


def test_the_key_is_read_from_the_environment(monkeypatch):
    """TC-24-17"""
    monkeypatch.setenv("RISK_SERVICE_KEY", "from-the-env")
    assert create_app().config["RISK_SERVICE_KEY"] == "from-the-env"


def test_health_needs_no_key(client):
    """TC-24-18: /health stays public so a monitor can check the service."""
    assert client.get("/health").status_code == 200


def test_get_on_score_is_405_json(scorer):
    """TC-24-19"""
    response = scorer.get("/score")
    assert response.status_code == 405
    assert response.is_json


# --- the model -----------------------------------------------------------------------------


def test_a_missing_model_gets_503(tmp_path):
    """TC-24-20"""
    client = create_app({"TESTING": True, "RISK_SERVICE_KEY": KEY, "MODEL_ROOT": tmp_path}).test_client()

    response = post(client, {"features": VALID})
    assert response.status_code == 503
    assert response.get_json()["message"] == "The risk model could not be loaded."


def test_a_model_without_ranges_reports_null_flags(trained_model, models_root):
    """TC-24-21: the synthetic model has no ranges file; null means "never checked", which the
    web app shows differently from an empty list ("inside the range everywhere")."""
    client = create_app(
        {"TESTING": True, "RISK_SERVICE_KEY": KEY, "MODEL_VERSION": "9.9.9", "MODEL_ROOT": models_root}
    ).test_client()

    body = post(client, {"features": VALID}).get_json()
    assert body["model_version"] == "9.9.9"
    assert body["out_of_range"] is None
