"""The web app and the service build the same SME features (PB-67), like PB-25's parity test.

`fixtures/sme_feature_parity.json` holds SME requests as the web app stores them and the
features it must send for each. The web app's `SmeRiskFeaturesTest` reads the same file. Here
the expected features must be what `platform_features` (the training code's mapping) builds
from the same request, once `/score/sme` has pooled the sector.
"""

import json
from pathlib import Path

import pandas as pd
import pytest

from ml.sme import dataset as sd
from ml.version import SME_MODEL_DIR, SME_VERSION

FIXTURE = json.loads((Path(__file__).parent / "fixtures" / "sme_feature_parity.json").read_text())
METADATA = json.loads((SME_MODEL_DIR / f"v{SME_VERSION}" / "metadata.json").read_text())


@pytest.mark.parametrize("case", FIXTURE["requests"], ids=[c["name"] for c in FIXTURE["requests"]])
def test_the_web_apps_features_are_the_training_codes(case):
    built = sd.platform_features([case["request"]])
    sent = sd.model_features([case["expected_features"]])
    pd.testing.assert_frame_equal(sent, built, check_exact=True)


def test_the_rate_is_one_number_everywhere():
    """platform.json (read by both sides), the fixture and the rate the model was trained with."""
    assert sd.MVR_PER_USD == FIXTURE["mvr_per_usd"] == METADATA["currency"]["mvr_per_usd"] == 15.42


def test_the_fixture_covers_the_edges():
    names = {c["name"] for c in FIXTURE["requests"]}
    years = {c["request"]["years_operating"] for c in FIXTURE["requests"]}
    sectors = {c["request"]["sector"] for c in FIXTURE["requests"]}
    assert {2, 3} <= years  # the new-business boundary, both sides of it
    assert sectors & set(sd.POOLED_SECTORS)
    assert any(c["request"]["employees"] == 0 for c in FIXTURE["requests"])
    assert len(names) == len(FIXTURE["requests"])
