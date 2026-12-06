"""The production model is untouched by PB-66 (the business-loan model).

PB-66 adds a second model and, to train it, extends shared modules (`ml.dataset`,
`ml.pipelines`, `ml.phrases`, `ml.explain`, `ml.evaluate`, `ml.train`). Those modules are also
what the Flask service uses to load and explain the LendingClub model, so this file pins
down that nothing it returns has moved:

- the committed files in `models/v1.0.0/` are byte-for-byte the ones PB-22 committed;
- scoring returns exactly what it returned before PB-66 changed any shared code. The expected
  values in `fixtures/production_scores.json` were recorded from the unchanged code, so this is
  a comparison with the past, not with itself.
"""

import hashlib
import json
from pathlib import Path

import pytest

from ml import model as model_store
from ml import ranges
from ml.version import MODEL_DIR

from conftest import synthetic_applications

FIXTURE = json.loads((Path(__file__).parent / "fixtures" / "production_scores.json").read_text(encoding="utf-8"))

# SHA-256 of the committed files. Text files are hashed with LF line endings, because Git
# checks them out with CRLF on Windows and LF on the Linux CI runner.
COMMITTED_FILES = {
    "pipeline.joblib": "158fc31dfd99b2fc1a428a2acccd43b36c3bcfdbcba4d3970baa5d3441fc73bc",
    "metadata.json": "8b9536438c63aebfcd33a29907f860808267849a70bce5c2732f7c664a32b6cf",
    "training_ranges.json": "9acc219607174054ee0274fe85b99379e18f7bee7138c1f312de4813da862a63",
}


def _digest(path):
    data = path.read_bytes()
    if path.suffix == ".json":
        data = data.replace(b"\r\n", b"\n")
    return hashlib.sha256(data).hexdigest()


@pytest.mark.parametrize("name", sorted(COMMITTED_FILES))
def test_production_model_files_are_unchanged(name):
    assert _digest(MODEL_DIR / "v1.0.0" / name) == COMMITTED_FILES[name]


def test_parity_applicants_score_exactly_as_before(parity_applicants):
    model = model_store.load()
    assert model_store.score_applications(model, parity_applicants, limit=5) == FIXTURE["parity_applicants"]


def test_synthetic_applications_score_exactly_as_before():
    model = model_store.load()
    X, _ = synthetic_applications(rows=40, seed=7)
    expected = FIXTURE["synthetic_rows"]
    assert model_store.score(model, X, limit=5) == expected["scores"]
    # The uncalibrated score too, to full precision: the grade and the rounded probability
    # could hide a tiny drift that this would not.
    assert model.pipeline.raw_proba(X[list(model.features)]).tolist() == expected["raw_proba"]


def test_range_flags_are_exactly_as_before():
    X, _ = synthetic_applications(rows=40, seed=7)
    training_ranges = ranges.load()
    flags = [
        ranges.check({k: (None if v != v else v) for k, v in row.items()}, training_ranges)
        for row in X.astype(object).to_dict("records")
    ]
    assert flags == FIXTURE["synthetic_rows"]["range_flags"]
