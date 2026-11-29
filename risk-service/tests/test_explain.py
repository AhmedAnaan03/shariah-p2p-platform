"""Tests for the SHAP explanations (PB-23, ml/explain.py).

These run against the small trained model in conftest.py, whose synthetic applications have
a known, deliberately simple relationship to default: more debt and a bigger request raise
the risk, a longer job history lowers it. That makes it possible to assert that the
explanations point the right way, not merely that they have the right shape.
"""

import numpy as np
import pytest

from ml import dataset as d
from ml import explain, phrases

FEATURES = d.FEATURE_SETS["self_declared"]


@pytest.fixture(scope="module")
def shap_values(trained_model):
    model, split = trained_model
    return explain.compute(model.pipeline, split.X_holdout.head(400), model.features, model.model_name)


# --- Mapping the model's columns back to features -------------------------------------


@pytest.mark.parametrize(
    "column, expected",
    [
        ("dti", "dti"),  # valid: a plain numeric column
        ("purpose_group_business", "purpose_group"),  # valid: a one-hot column
        ("home_ownership_MORTGAGE", "home_ownership"),
        ("missingindicator_emp_length_years", "emp_length_years"),  # valid: a "was missing" flag
    ],
)
def test_every_model_column_maps_back_to_the_feature_a_borrower_answered(column, expected):
    """TC-23-10: the borrower gets one reason per question they answered, not per dummy."""
    assert explain.source_feature(column, FEATURES) == expected


def test_a_column_from_no_known_feature_is_refused():
    """TC-23-11: an unrecognised column is caught, not silently dropped from the explanation."""
    with pytest.raises(KeyError, match="cannot tell which feature"):
        explain.source_feature("something_else", FEATURES)


def test_the_one_hot_contributions_are_added_back_into_their_feature():
    """TC-23-12: grouping conserves the total, so the explanation still adds up."""
    columns = ["dti", "purpose_group_business", "purpose_group_personal", "missingindicator_emp_length_years",
               "emp_length_years"]
    values = np.array([[0.5, 0.2, -0.1, 0.05, -0.4]])

    grouped = explain.group_by_feature(values, columns, ["dti", "purpose_group", "emp_length_years"])

    assert grouped.loc[0, "dti"] == pytest.approx(0.5)
    assert grouped.loc[0, "purpose_group"] == pytest.approx(0.1)  # 0.2 + -0.1
    assert grouped.loc[0, "emp_length_years"] == pytest.approx(-0.35)  # 0.05 + -0.4
    assert grouped.sum(axis=1).iloc[0] == pytest.approx(values.sum())


# --- The global summary ---------------------------------------------------------------


def test_the_summary_covers_every_feature_and_adds_up_to_one(shap_values, trained_model):
    """TC-23-13: one row per feature, ordered by how much it moves predictions."""
    model, split = trained_model

    summary = explain.global_summary(shap_values, split.X_holdout.head(400))

    assert set(summary["feature"]) == set(model.features)
    assert summary["mean abs shap"].is_monotonic_decreasing
    assert summary["share of total"].sum() == pytest.approx(1.0)
    assert set(summary.columns) >= {"plain label", "measured direction", "expected direction", "agrees with economics"}


def test_the_measured_direction_matches_the_data_the_model_was_given(shap_values, trained_model):
    """TC-23-14: the economics check works - in this fixture more debt really is worse and a
    longer job history really is better, and the summary says so."""
    _, split = trained_model

    summary = explain.global_summary(shap_values, split.X_holdout.head(400)).set_index("feature")

    assert summary.loc["dti", "measured direction"] == "higher raises risk"
    assert summary.loc["loan_to_income", "measured direction"] == "higher raises risk"
    assert summary.loc["emp_length_years", "measured direction"] == "higher lowers risk"
    assert summary.loc["purpose_group", "measured direction"] == "no order (category)"


def test_a_feature_that_disagrees_with_economics_never_gets_direction_wording(shap_values, trained_model):
    """TC-23-22: the guard that keeps a feature like repayment_burden - whose contribution
    runs opposite to what credit economics says - from telling a borrower something the
    model did not conclude, however strong the correlation is."""
    _, split = trained_model
    rows = split.X_holdout.head(400)

    # dti normally points the way economics expects; flipping its contributions makes it a
    # strong but economically backwards feature.
    flipped = explain.ShapValues(
        encoded=shap_values.encoded, values=shap_values.values, base_value=shap_values.base_value,
        grouped=shap_values.grouped.assign(dti=-shap_values.grouped["dti"]),
        features=shap_values.features,
    )
    summary = explain.direction_consistency(flipped, rows).set_index("feature")

    assert summary.loc["dti", "measured direction"] == "higher lowers risk"
    assert summary.loc["dti", "expected direction"] == "higher raises risk"
    assert summary.loc["dti", "agrees with economics"] is False or not summary.loc["dti", "agrees with economics"]
    assert summary.loc["dti", "wording"] == "neutral"
    assert abs(summary.loc["dti", "value vs shap (spearman)"]) > explain.DIRECTION_THRESHOLD


def test_a_category_is_never_given_a_high_or_low_direction(shap_values, trained_model):
    """TC-23-15: the two categorical features always fall back to their neutral wording."""
    _, split = trained_model

    flags = explain.consistency_flags(explain.global_summary(shap_values, split.X_holdout.head(400)))

    assert flags["purpose_group"] is False
    assert flags["home_ownership"] is False


# --- Per-application factors ----------------------------------------------------------


def test_each_application_gets_the_three_biggest_reasons_with_a_direction(shap_values, trained_model):
    """TC-23-16: top factors are ranked by size, each with a direction and a sentence."""
    model, split = trained_model
    rows = split.X_holdout.head(400)

    factors = explain.top_factors(shap_values, rows, consistent=model.direction_wording, limit=3)

    assert len(factors) == len(rows)
    for application in factors:
        assert len(application) == 3
        sizes = [f["size"] for f in application]
        assert sizes == sorted(sizes, reverse=True)  # biggest first
        for factor in application:
            assert factor["direction"] in ("raises", "lowers")
            assert factor["strength"] in ("strong", "moderate", "slight")
            assert 0 <= factor["share"] <= 1
            assert factor["phrase"].endswith(".")
            assert factor["feature"] in model.features


def test_the_number_of_factors_can_be_limited(shap_values, trained_model):
    """TC-23-17: the web app asks for as many reasons as it has room to show."""
    _, split = trained_model
    rows = split.X_holdout.head(20)
    values = explain.compute(trained_model[0].pipeline, rows, trained_model[0].features, "xgboost")

    assert len(explain.top_factors(values, rows, limit=1)[0]) == 1
    assert len(explain.top_factors(values, rows, limit=5)[0]) == 5


def test_a_factor_that_raises_the_risk_says_so_in_plain_words(shap_values, trained_model):
    """TC-23-18: the sentence shown matches the direction of the contribution."""
    model, split = trained_model
    rows = split.X_holdout.head(400)
    mapping = phrases.phrase_map(model.features)

    factors = explain.top_factors(shap_values, rows, consistent=model.direction_wording, limit=3)

    checked = 0
    for application in factors:
        for factor in application:
            entry = mapping[factor["feature"]]
            if entry["higher_is_riskier"] is None:
                assert factor["phrase"] == entry["phrase"]
            else:
                assert factor["phrase"] == entry[factor["direction"]]
                checked += 1
    assert checked > 0


def test_factor_values_are_json_safe_for_the_risk_scores_table(shap_values, trained_model):
    """TC-23-19: top_factors is stored as JSON by the web app, so no NaN and no numpy types."""
    import json

    model, split = trained_model
    rows = split.X_holdout.head(50)
    values = explain.compute(model.pipeline, rows, model.features, model.model_name)

    factors = explain.top_factors(values, rows, consistent=model.direction_wording, limit=3)

    encoded = json.dumps(factors)  # raises TypeError on a numpy type
    assert "NaN" not in encoded


@pytest.mark.parametrize(
    "value, expected",
    [
        (np.float64(1.23456), 1.2346),  # valid: a numpy float is rounded to a plain float
        (np.int64(7), 7),  # valid: a numpy integer
        ("business", "business"),  # valid: a category
        (float("nan"), None),  # blank: a missing value becomes JSON null
        (None, None),  # blank
    ],
)
def test_feature_values_are_converted_for_storage(value, expected):
    """TC-23-20: every value the web app stores is plain JSON."""
    assert explain.json_safe(value) == expected
