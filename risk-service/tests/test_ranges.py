"""Tests for the training-range check (PB-24, ml/ranges.py)."""

import json

import numpy as np
import pandas as pd
import pytest

from ml import ranges
from ml.dataset import SELF_DECLARED_FEATURES
from ml.version import VERSION, version_dir

RANGES = {
    "quantiles": [0.005, 0.995],
    "sparse_share": 0.01,
    "numeric": {
        "term_months": {"low": 36.0, "high": 60.0, "min": 36.0, "max": 60.0, "values": [36, 60]},
        "dti": {"low": 1.08, "high": 38.73, "min": 0.0, "max": 49.95},
    },
    "categorical": {"home_ownership": {"MORTGAGE": 0.48, "OTHER": 0.0003, "OWN": 0.10, "RENT": 0.42}},
}


def test_inside_the_range_gives_no_flags():
    """TC-24-R01"""
    assert ranges.check({"term_months": 36, "dti": 15.0, "home_ownership": "RENT"}, RANGES) == []


@pytest.mark.parametrize("tenure", [12, 48, 3])
def test_a_tenure_other_than_36_or_60_is_flagged(tenure):
    """TC-24-R02: LendingClub only has 36 and 60 months."""
    [flag] = ranges.check({"term_months": tenure}, RANGES)
    assert flag["feature"] == "term_months"
    assert flag["value"] == tenure
    assert flag["reason"] == "The model was only trained on 36 and 60."


def test_60_months_written_as_a_float_is_inside_the_range():
    """TC-24-R03"""
    assert ranges.check({"term_months": 60.0}, RANGES) == []


@pytest.mark.parametrize(
    ("value", "flagged", "word"),
    [(1.07, True, "Below"), (1.08, False, None), (38.73, False, None), (38.74, True, "Above"), (0.0, True, "Below")],
)
def test_numbers_are_flagged_only_outside_the_percentiles(value, flagged, word):
    """TC-24-R04: the boundaries themselves are inside the range."""
    flags = ranges.check({"dti": value}, RANGES)
    assert bool(flags) is flagged
    if flagged:
        assert flags[0]["reason"].startswith(word)


def test_a_sparse_category_is_flagged():
    """TC-24-R05: family housing maps to OTHER, which held 0.03% of the training loans."""
    [flag] = ranges.check({"home_ownership": "OTHER"}, RANGES)
    assert "Few training loans" in flag["reason"]


def test_a_category_never_seen_is_flagged():
    """TC-24-R06"""
    [flag] = ranges.check({"home_ownership": "HOUSEBOAT"}, RANGES)
    assert flag["reason"] == "A category the model never saw in training."


def test_missing_values_and_unknown_features_are_not_flagged():
    """TC-24-R07"""
    assert ranges.check({"dti": None, "something_else": 5}, RANGES) == []


def test_feature_ranges_use_percentiles_not_the_extremes():
    """TC-24-R08: one extreme loan does not stretch the range."""
    X = pd.DataFrame({
        "term_months": [36.0] * 500 + [60.0] * 500,
        "dti": list(np.linspace(0, 40, 999)) + [999.0],
        "home_ownership": pd.Series(["RENT"] * 995 + ["OTHER"] * 5, dtype="string"),
    })
    out = ranges.feature_ranges(X, ["term_months", "dti", "home_ownership"])

    assert out["numeric"]["term_months"]["values"] == [36, 60]
    assert out["numeric"]["dti"]["max"] == 999.0
    assert out["numeric"]["dti"]["high"] < 41
    assert "values" not in out["numeric"]["dti"]
    assert out["categorical"]["home_ownership"] == {"OTHER": 0.005, "RENT": 0.995}


def test_write_and_load_round_trip(tmp_path):
    """TC-24-R09"""
    (tmp_path / "v9.9.9").mkdir()
    ranges.write(RANGES, "9.9.9", tmp_path, extra={"rows": 10})
    loaded = ranges.load("9.9.9", tmp_path)

    assert loaded["version"] == "9.9.9"
    assert loaded["rows"] == 10
    assert loaded["numeric"] == RANGES["numeric"]
    assert ranges.load("0.0.0", tmp_path) is None


def test_the_committed_model_has_ranges_for_every_feature():
    """TC-24-R10: `python -m ml.ranges` was run for v1.0.0 on its own development set."""
    saved = json.loads((version_dir(VERSION) / ranges.RANGES_FILE).read_text())
    metadata = json.loads((version_dir(VERSION) / "metadata.json").read_text())

    assert saved["version"] == VERSION
    assert saved["rows"] == metadata["training"]["development_rows"]
    assert set(saved["numeric"]) | set(saved["categorical"]) == set(SELF_DECLARED_FEATURES)
    assert saved["numeric"]["term_months"]["values"] == [36, 60]


POOLED = {
    **RANGES,
    "categorical": {"sector": {"less_common": 0.0109, "retail": 0.23, "tourism": 0.025}},
    "pooled": {"sector": {"less_common": {"members": ["fisheries", "agriculture"], "reason": "A rare sector: pooled."}}},
}


def test_a_pooled_category_is_flagged_as_rare_however_many_loans_the_pool_holds():
    flags = ranges.check({"sector": "less_common"}, POOLED)
    assert flags == [{"feature": "sector", "value": "less_common", "reason": "A rare sector: pooled."}]
    assert ranges.check({"sector": "tourism"}, POOLED) == []


def test_ranges_without_a_pooled_key_are_checked_as_before():
    assert ranges.check({"home_ownership": "OTHER"}, RANGES)[0]["reason"].startswith("Few training loans")
    assert ranges.check({"home_ownership": "RENT"}, RANGES) == []

