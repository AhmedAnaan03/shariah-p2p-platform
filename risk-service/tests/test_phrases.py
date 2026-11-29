"""Tests for the plain-language wording (PB-23, ml/phrases.py).

The wording is shown to borrowers and investors, so these tests guard two things: that every
feature the model can use has words to go with it, and that none of those words break the
Shariah-mode rule in CLAUDE.md.
"""

import pytest

from ml import dataset as d
from ml import phrases


def test_every_feature_in_every_set_has_wording():
    """TC-23-01: no feature can reach a borrower as a bare column name."""
    for name, features in d.FEATURE_SETS.items():
        mapping = phrases.phrase_map(features)
        assert set(mapping) == set(features), name
        for feature, entry in mapping.items():
            assert entry["label"] and entry["phrase"], feature
            assert entry["raises"] and entry["lowers"], feature


def test_a_feature_with_no_wording_is_caught_rather_than_skipped():
    """TC-23-02: adding a feature without wording fails loudly at training time."""
    with pytest.raises(KeyError, match="no plain-language phrase"):
        phrases.phrase_map(["dti", "a_new_feature_nobody_wrote_words_for"])


@pytest.mark.parametrize("feature", sorted(phrases.PHRASES))
def test_no_wording_mentions_interest_or_a_guarantee(feature):
    """TC-23-03: Shariah mode never says "interest" or "guaranteed" (CLAUDE.md)."""
    entry = phrases.PHRASES[feature]
    text = " ".join([entry.label, entry.phrase, entry.raises, entry.lowers]).lower()

    for word in phrases.FORBIDDEN_WORDS:
        assert word not in text, f"{feature} wording contains {word!r}"


@pytest.mark.parametrize("feature", sorted(phrases.PHRASES))
def test_wording_is_a_readable_sentence_rather_than_a_column_name(feature):
    """TC-23-04: each phrase is a real sentence, so it can be shown without editing."""
    entry = phrases.PHRASES[feature]

    assert entry.phrase.endswith(".")
    assert entry.raises.endswith(".") and entry.lowers.endswith(".")
    assert len(entry.phrase.split()) >= 5
    assert "_" not in entry.label


def test_the_direction_wording_is_used_only_when_the_model_backs_it_up():
    """TC-23-05: a measured-inconsistent feature falls back to the neutral sentence, so the
    platform never tells a borrower something the model did not conclude."""
    mapping = phrases.phrase_map(["dti"])

    assert phrases.describe("dti", "raises", mapping, consistent=True) == mapping["dti"]["raises"]
    assert phrases.describe("dti", "lowers", mapping, consistent=True) == mapping["dti"]["lowers"]
    assert phrases.describe("dti", "raises", mapping, consistent=False) == mapping["dti"]["phrase"]


def test_a_category_always_uses_its_neutral_sentence():
    """TC-23-06: "high" and "low" mean nothing for a purpose or a housing answer."""
    mapping = phrases.phrase_map(["purpose_group", "home_ownership"])

    for feature in ("purpose_group", "home_ownership"):
        assert mapping[feature]["higher_is_riskier"] is None
        assert phrases.describe(feature, "raises", mapping, consistent=True) == mapping[feature]["phrase"]


def test_an_invalid_direction_is_refused():
    """TC-23-07: only "raises" and "lowers" are directions a factor can have."""
    with pytest.raises(ValueError, match="raises"):
        phrases.describe("dti", "sideways", phrases.phrase_map(["dti"]))


@pytest.mark.parametrize(
    "feature, expected",
    [
        ("dti", "higher raises risk"),  # more existing debt is worse
        ("loan_to_income", "higher raises risk"),
        ("emp_length_years", "higher lowers risk"),  # a longer job history is better
        ("fico_score", "higher lowers risk"),
        ("purpose_group", "no order (category)"),
    ],
)
def test_the_direction_economics_expects_is_written_down_for_each_feature(feature, expected):
    """TC-23-08: what the SHAP summary is checked against (PB-23's "economic sense")."""
    assert phrases.expected_direction(feature) == expected


def test_only_the_ordered_features_can_have_a_direction_checked():
    """TC-23-09: the two categories are left out of the direction check."""
    ordered = phrases.ordered_features()

    assert set(ordered).isdisjoint(d.CATEGORICAL_FEATURES)
    assert set(ordered) | set(d.CATEGORICAL_FEATURES) == set(d.FULL_FEATURES)
