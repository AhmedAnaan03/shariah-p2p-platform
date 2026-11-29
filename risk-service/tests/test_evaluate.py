"""Tests for the measurement rules (PB-21 and PB-22, ml/evaluate.py).

Small hand-made inputs, so the expected AUC, F1, confusion matrix and grade can be worked
out by hand and checked against the code.
"""

import numpy as np
import pandas as pd
import pytest

from ml import evaluate

CUTOFFS = (0.08, 0.14, 0.20, 0.30)


def population(rows=1000, default_rate=0.15, seed=0):
    rng = np.random.default_rng(seed)
    y = (rng.random(rows) < default_rate).astype("int8")
    X = pd.DataFrame(
        {
            "dti": rng.uniform(0, 40, rows),
            "purpose_group": pd.Series(
                rng.choice(["personal", "business", "education"], rows, p=[0.8, 0.15, 0.05]), dtype="string"
            ),
        }
    )
    return X, y


# --- Splitting ------------------------------------------------------------------------


def test_the_holdout_is_one_fifth_and_keeps_the_default_rate():
    """TC-21-16: a stratified 20% holdout, with both halves sharing the default rate."""
    X, y = population(5000)
    split = evaluate.split_holdout(X, y, fraction=0.2, seed=42)

    assert len(split.X_holdout) == 1000
    assert len(split.X_dev) == 4000
    assert split.y_dev.mean() == pytest.approx(split.y_holdout.mean(), abs=0.005)


def test_no_loan_is_in_both_halves():
    """TC-21-17: the holdout really is held out; an overlap would leak the answers."""
    X, y = population(2000)
    split = evaluate.split_holdout(X, y, 0.2, 42)

    assert set(split.X_dev.index).isdisjoint(split.X_holdout.index)
    assert len(split.X_dev) + len(split.X_holdout) == len(X)


def test_the_same_seed_gives_the_same_split():
    """TC-21-18: reruns are reproducible; a different seed gives a different split."""
    X, y = population(2000)
    first = evaluate.split_holdout(X, y, 0.2, 42)
    again = evaluate.split_holdout(X, y, 0.2, 42)
    other = evaluate.split_holdout(X, y, 0.2, 7)

    assert list(first.X_holdout.index) == list(again.X_holdout.index)
    assert list(first.X_holdout.index) != list(other.X_holdout.index)


def test_every_loan_is_tested_exactly_once_across_the_folds():
    """TC-21-19: five folds that between them score every development loan once."""
    _, y = population(1000)
    folds = evaluate.folds(y, n_splits=5, seed=42)

    tested = np.concatenate([test for _, test in folds])
    assert len(folds) == 5
    assert sorted(tested) == list(range(1000))
    for train, test in folds:
        assert set(train).isdisjoint(test)
        assert y[test].mean() == pytest.approx(y.mean(), abs=0.03)  # stratified


# --- Metrics --------------------------------------------------------------------------


def test_a_perfect_and_a_useless_model_score_as_expected():
    """TC-21-20: AUC is 1.0 when the ranking is perfect and 0.5 when it is guessing."""
    y = np.array([0, 0, 1, 1])

    assert evaluate.auc(y, [0.1, 0.2, 0.8, 0.9]) == 1.0
    assert evaluate.auc(y, [0.5, 0.5, 0.5, 0.5]) == 0.5


def test_auc_is_undefined_when_every_loan_has_the_same_outcome():
    """TC-21-21: a subgroup with no defaults gives NaN, not a misleading 0.5."""
    assert np.isnan(evaluate.auc([0, 0, 0], [0.1, 0.2, 0.3]))


@pytest.mark.parametrize(
    "proba, message",
    [
        ([0.1, float("nan")], "missing values"),  # blank
        ([0.1, 1.4], "between 0 and 1"),  # invalid: above 1
        ([-0.2, 0.3], "between 0 and 1"),  # invalid: below 0
        ([], "no probabilities"),  # blank: nothing to score
    ],
)
def test_scores_that_are_not_probabilities_are_refused(proba, message):
    """TC-21-22: a bad score fails loudly instead of being silently treated as zero."""
    with pytest.raises(ValueError, match=message):
        evaluate.auc([0, 1][: len(proba)], proba)


def test_the_confusion_matrix_counts_what_it_says():
    """TC-21-23: at a 0.5 threshold, two of each kind, checked by hand."""
    y = [0, 0, 1, 1]
    proba = [0.2, 0.7, 0.4, 0.9]  # one false positive, one false negative

    tn, fp, fn, tp = evaluate.confusion_counts(y, proba, 0.5)

    assert (tn, fp, fn, tp) == (1, 1, 1, 1)


def test_metrics_report_precision_and_recall_as_well_as_f1():
    """TC-21-24: F1 alone hides which mistake a model is making, so both are reported."""
    y = [0, 0, 0, 1, 1, 1]
    proba = [0.1, 0.2, 0.6, 0.4, 0.8, 0.9]  # at 0.5: tp=2, fp=1, fn=1, tn=2

    result = evaluate.metrics(y, proba, 0.5)

    assert (result["true_positives"], result["false_positives"]) == (2, 1)
    assert result["precision"] == pytest.approx(2 / 3)
    assert result["recall"] == pytest.approx(2 / 3)
    assert result["f1"] == pytest.approx(2 / 3)
    assert result["loans"] == 6 and result["defaults"] == 3


def test_the_threshold_chosen_is_the_one_with_the_best_f1():
    """TC-21-25: the chosen threshold beats both a very low and a very high one."""
    _, y = population(2000, seed=3)
    rng = np.random.default_rng(3)
    proba = np.clip(0.15 + 0.3 * y + rng.normal(0, 0.15, len(y)), 0.001, 0.999)

    threshold = evaluate.best_f1_threshold(y, proba)

    best = evaluate.metrics(y, proba, threshold)["f1"]
    assert best >= evaluate.metrics(y, proba, 0.05)["f1"]
    assert best >= evaluate.metrics(y, proba, 0.95)["f1"]
    assert 0 < threshold < 1


# --- Calibration ----------------------------------------------------------------------


def test_brier_rewards_honest_probabilities():
    """TC-22-01: a model that says 15% when 15% default beats one that says 45%."""
    y = np.concatenate([np.ones(15), np.zeros(85)])

    honest = evaluate.brier(y, np.full(100, 0.15))
    inflated = evaluate.brier(y, np.full(100, 0.45))

    assert honest < inflated
    assert evaluate.brier(y, y.astype(float)) == 0.0


def test_the_reliability_table_slices_the_scores_evenly():
    """TC-22-02: ten slices of equal size, each comparing predicted with observed."""
    _, y = population(1000, seed=5)
    rng = np.random.default_rng(5)
    proba = np.clip(0.15 + 0.2 * y + rng.normal(0, 0.1, len(y)), 0.001, 0.999)

    table = evaluate.reliability_table(y, proba, bins=10)

    assert len(table) == 10
    assert table["loans"].sum() == 1000
    assert table["loans"].min() >= 99
    assert table["mean_predicted"].is_monotonic_increasing
    assert set(table.columns) >= {"mean_predicted", "observed", "difference"}


# --- Grades ---------------------------------------------------------------------------


@pytest.mark.parametrize(
    "probability, expected",
    [
        (0.0, "A"),  # valid: the safest possible application
        (0.079, "A"),  # valid: just under the A|B cut-off
        (0.08, "B"),  # boundary: exactly on a cut-off takes the riskier grade
        (0.139, "B"),
        (0.14, "C"),
        (0.20, "D"),
        (0.299, "D"),
        (0.30, "E"),  # boundary: the last cut-off
        (1.0, "E"),  # valid: the riskiest possible application
    ],
)
def test_every_grade_boundary_falls_on_the_riskier_side(probability, expected):
    """TC-22-03: the grade for a probability, checked at and either side of each cut-off."""
    assert evaluate.assign_grades([probability], CUTOFFS)[0] == expected


@pytest.mark.parametrize(
    "cutoffs, message",
    [
        ((0.08, 0.14, 0.20), "expected 4 cut-offs"),  # invalid: too few
        ((0.08, 0.14, 0.14, 0.30), "must increase"),  # invalid: a repeated cut-off
        ((0.08, 0.20, 0.14, 0.30), "must increase"),  # invalid: out of order
        ((0.0, 0.14, 0.20, 0.30), "between 0 and 1"),  # invalid: not a probability
        ((0.08, 0.14, 0.20, 1.0), "between 0 and 1"),  # invalid: not a probability
    ],
)
def test_cutoffs_that_would_leave_an_impossible_grade_are_refused(cutoffs, message):
    """TC-22-04: bad cut-offs are caught before a model is saved with them."""
    with pytest.raises(ValueError, match=message):
        evaluate.check_cutoffs(cutoffs)


def test_cutoffs_are_round_numbers_that_split_the_population_as_intended():
    """TC-22-05: the cut-offs land on half a percentage point and give each grade its share."""
    rng = np.random.default_rng(11)
    proba = np.clip(rng.beta(2, 10, 20000), 0.001, 0.999)

    cutoffs = evaluate.grade_cutoffs(proba)

    assert len(cutoffs) == 4
    assert cutoffs == evaluate.check_cutoffs(cutoffs)  # in order, all probabilities
    for cutoff in cutoffs:
        assert round(cutoff / evaluate.CUTOFF_STEP) * evaluate.CUTOFF_STEP == pytest.approx(cutoff)
    shares = pd.Series(evaluate.assign_grades(proba, cutoffs)).value_counts(normalize=True)
    for grade, intended in zip(evaluate.GRADES, evaluate.GRADE_SHARES):
        assert shares[grade] == pytest.approx(intended, abs=0.03)


def test_rounding_can_never_collapse_two_grades_together():
    """TC-22-06: when scores are bunched, the cut-offs are nudged apart, not left equal."""
    bunched = np.full(1000, 0.1234)  # every applicant scores the same

    cutoffs = evaluate.grade_cutoffs(bunched)

    assert list(cutoffs) == sorted(set(cutoffs))
    assert evaluate.check_cutoffs(cutoffs)


def test_the_grade_table_counts_loans_and_their_real_outcomes():
    """TC-22-07: one row per grade, with the share and the observed default rate."""
    proba = np.array([0.02, 0.05, 0.10, 0.12, 0.16, 0.18, 0.25, 0.28, 0.40, 0.60])
    y = np.array([0, 0, 0, 0, 0, 1, 1, 0, 1, 1])

    table = evaluate.grade_table(y, proba, CUTOFFS)

    assert list(table["grade"]) == list(evaluate.GRADES)
    assert table["loans"].sum() == 10
    assert table.set_index("grade").loc["A", "loans"] == 2
    assert table.set_index("grade").loc["E", "observed default rate"] == 1.0
    assert table["share of loans"].sum() == pytest.approx(1.0)


def test_grades_are_only_meaningful_when_the_default_rate_climbs():
    """TC-22-08: the monotonic check passes on a sensible model and fails on a scrambled one."""
    rising = pd.DataFrame({"grade": list(evaluate.GRADES), "observed default rate": [0.05, 0.1, 0.15, 0.2, 0.3]})
    scrambled = pd.DataFrame({"grade": list(evaluate.GRADES), "observed default rate": [0.05, 0.3, 0.15, 0.2, 0.1]})

    assert evaluate.grades_rise_with_risk(rising)
    assert not evaluate.grades_rise_with_risk(scrambled)


def test_the_bands_read_the_way_the_grades_are_assigned():
    """TC-22-09: the wording saved with the model matches where the boundaries really are."""
    bands = evaluate.grade_bands(CUTOFFS)

    assert bands["A"] == "under 8.0%"
    assert bands["B"] == "8.0% to under 14.0%"
    assert bands["E"] == "30.0% and above"


def test_business_loans_can_be_picked_out_for_their_own_table():
    """TC-21-26: the business-purpose subgroup PB-21 reports separately."""
    X, _ = population(1000)

    mask = evaluate.business_mask(X)

    assert mask.sum() == (X["purpose_group"] == "business").sum()
    assert set(X.loc[mask, "purpose_group"]) == {"business"}
