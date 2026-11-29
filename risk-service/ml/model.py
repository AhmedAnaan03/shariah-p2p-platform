"""Saving, loading and using the versioned model (PB-22, and the scoring PB-24 will wrap).

The model ships as a folder under `risk-service/models/`:

    models/v1.0.0/pipeline.joblib    the fitted preparation steps and the model itself
    models/v1.0.0/metadata.json      everything else needed to read a score

Both files are committed, so cloning the repository on the Mac is all it takes to score an
application - there is no model server, no download step and nothing to rebuild. That is why
`metadata.json` holds the decision threshold, the grade cut-offs, the phrase map and the
measured metrics rather than those living in code: a score made by version 1.0.0 can be
explained and reproduced from the version that made it, even after a later version changes
the wording or moves a cut-off.

Two things are deliberately left out of `pipeline.joblib`:

- **The sampler.** A SMOTE step keeps the nearest-neighbour index it was fitted with, which
  embeds a copy of the training data - hundreds of megabytes, and training rows in a
  committed file. It does nothing at prediction time, so `deployable` drops it.
- **The SHAP explainer.** It is rebuilt from the saved trees on load, which costs
  milliseconds and avoids pickling a second large object.

A joblib file is a pickle, so it only loads reliably against the library versions it was
written with. That is the reason `requirements.txt` pins exact versions, and why
`tests/test_model_artifact.py` loads this artifact in CI on Linux: if the pinned versions and
the committed model ever drift apart, a test says so rather than a borrower seeing a 500.
"""

import json
import platform
import sys
from dataclasses import dataclass, field
from datetime import datetime, timezone
from functools import lru_cache
from pathlib import Path

import joblib
import numpy as np
import pandas as pd
from sklearn.pipeline import Pipeline

from ml import evaluate, explain
from ml.dataset import FEATURE_SETS, PLATFORM_PURPOSES, build_features, platform_raw_frame

# Re-exported from ml.version, which the Flask app imports on its own so that reporting the
# model version on /health does not load scikit-learn, XGBoost and SHAP.
from ml.version import (  # noqa: F401
    MAX_ARTIFACT_BYTES,
    METADATA_FILE,
    MODEL_DIR,
    PIPELINE_FILE,
    VERSION,
    bundled_version,
    version_dir,
)


class CalibratedPipeline:
    """A fitted pipeline whose scores have been turned into honest probabilities.

    Weighting the classes - which is how the imbalance is handled - deliberately distorts the
    output: telling a model that one default is worth 5.6 non-defaults makes it report about
    45% for an applicant whose real chance of default is 15%. That is fine for ranking
    applicants, and AUC does not notice, but the web app stores the number in a column called
    `probability_of_default` and shows it to investors, so it has to mean what it says.

    The fix is an isotonic regression - a stepped, always-increasing curve - fitted on the
    development set's **out-of-fold** predictions, which are the only development scores the
    model did not see while training. Because the curve only ever increases, it cannot change
    the order of the applicants: the AUC is the same, the grades are the same, and only the
    number on the front changes. The curve is fitted on scores from the five fold models and
    applied to the model refitted on all of the development set, which is the usual
    compromise; the holdout reliability table in `reports/` is what checks it worked.
    """

    def __init__(self, pipeline, calibrator):
        self.pipeline = pipeline
        self.calibrator = calibrator

    def predict_proba(self, X):
        raw = self.pipeline.predict_proba(X)[:, 1]
        calibrated = np.clip(self.calibrator.predict(raw), 0.0, 1.0)
        return np.column_stack([1.0 - calibrated, calibrated])

    def raw_proba(self, X):
        """The model's own score before calibration (what SHAP explains)."""
        return self.pipeline.predict_proba(X)[:, 1]

    @property
    def steps(self):
        return self.pipeline.steps

    @property
    def named_steps(self):
        return self.pipeline.named_steps


def fit_calibrator(raw_proba, y_true):
    """An isotonic curve from the model's scores to real default rates."""
    from sklearn.isotonic import IsotonicRegression

    # out_of_bounds="clip" matters at scoring time: a live application can score below the
    # lowest or above the highest development score, and must still get a probability.
    calibrator = IsotonicRegression(y_min=0.0, y_max=1.0, out_of_bounds="clip")
    calibrator.fit(np.asarray(raw_proba, dtype="float64"), np.asarray(y_true, dtype="float64"))
    return calibrator


def deployable(fitted_pipeline):
    """The fitted pipeline with every step that only matters during training removed.

    Samplers have `fit_resample` but no `transform`: imbalanced-learn skips them when
    predicting, so dropping them changes no prediction while cutting the file down to the
    preparation steps and the model. It matters for more than size - a fitted SMOTE step
    keeps the nearest-neighbour index it was built from, which would put a copy of the
    training data into a committed file.
    """
    if isinstance(fitted_pipeline, CalibratedPipeline):
        return CalibratedPipeline(deployable(fitted_pipeline.pipeline), fitted_pipeline.calibrator)
    steps = [(name, step) for name, step in fitted_pipeline.steps if hasattr(step, "transform")]
    model = fitted_pipeline.steps[-1]
    if model[0] != steps[-1][0]:
        steps.append(model)
    return Pipeline(steps)


def library_versions():
    """The versions every number in `reports/` was produced with, for the run log."""
    import imblearn
    import pyarrow
    import scipy
    import shap
    import sklearn
    import xgboost

    return {
        "python": sys.version.split()[0],
        "numpy": np.__version__,
        "pandas": pd.__version__,
        "scikit-learn": sklearn.__version__,
        "xgboost": xgboost.__version__,
        "imbalanced-learn": imblearn.__version__,
        "shap": shap.__version__,
        "scipy": scipy.__version__,
        "pyarrow": pyarrow.__version__,
        "joblib": joblib.__version__,
    }


def machine():
    """What the model was trained on, for the run log."""
    import os

    return {
        "platform": platform.platform(),
        "processor": platform.processor() or platform.machine(),
        "logical_cpus": os.cpu_count(),
    }


def save(fitted_pipeline, metadata, version=VERSION, root=MODEL_DIR):
    """Write `pipeline.joblib` and `metadata.json`, and check the result is committable."""
    if metadata["feature_set"] == "full":
        raise ValueError(
            "the full feature set is a benchmark only: it needs FICO and other bureau fields "
            "no Maldivian borrower can supply, so it must not be saved as the production model"
        )
    evaluate.check_cutoffs(metadata["grade_cutoffs"])
    folder = version_dir(version, root)
    folder.mkdir(parents=True, exist_ok=True)
    pipeline_path = folder / PIPELINE_FILE
    # compress=3 is a good trade: it shrinks the trees to roughly a third with no measurable
    # cost at load time.
    joblib.dump(deployable(fitted_pipeline), pipeline_path, compress=3)
    metadata = {"version": version, "created_at": datetime.now(timezone.utc).isoformat(timespec="seconds"), **metadata}
    (folder / METADATA_FILE).write_text(json.dumps(metadata, indent=2, sort_keys=False) + "\n", encoding="utf-8")

    size = pipeline_path.stat().st_size
    if size > MAX_ARTIFACT_BYTES:
        raise ValueError(
            f"{pipeline_path.name} is {size / 1e6:.1f} MB, over the {MAX_ARTIFACT_BYTES / 1e6:.0f} MB "
            "limit for a committed model; use fewer or shallower trees"
        )
    return {"pipeline": pipeline_path, "metadata": folder / METADATA_FILE, "bytes": size}


@dataclass
class RiskModel:
    """A loaded model, with everything needed to turn features into a score and a reason."""

    version: str
    pipeline: Pipeline
    metadata: dict
    _explainer: object = field(default=None, repr=False)

    @property
    def features(self):
        return tuple(self.metadata["features"])

    @property
    def feature_set(self):
        return self.metadata["feature_set"]

    @property
    def model_name(self):
        return self.metadata["model"]

    @property
    def threshold(self):
        return float(self.metadata["decision_threshold"])

    @property
    def cutoffs(self):
        return tuple(self.metadata["grade_cutoffs"])

    @property
    def phrases(self):
        return self.metadata["phrases"]

    @property
    def direction_wording(self):
        return self.metadata.get("direction_wording", {})


@lru_cache(maxsize=4)
def load(version=VERSION, root=MODEL_DIR):
    """Load a saved model. Cached, so the Flask service reads the files once per process."""
    folder = version_dir(version, root)
    pipeline_path, metadata_path = folder / PIPELINE_FILE, folder / METADATA_FILE
    if not pipeline_path.exists() or not metadata_path.exists():
        raise FileNotFoundError(f"no model version {version} in {Path(root)}")
    metadata = json.loads(metadata_path.read_text(encoding="utf-8"))
    return RiskModel(version=version, pipeline=joblib.load(pipeline_path), metadata=metadata)


def probabilities(model, X):
    """Probability of default for each row of a feature frame (extra columns are ignored)."""
    return model.pipeline.predict_proba(X[list(model.features)])[:, 1]


def score(model, X, explain_scores=True, limit=3):
    """Score a feature frame: probability, grade and the top factors behind each one.

    The shape of each dictionary is what `risk_scores` stores (PB-24 turns it into JSON):
    `probability_of_default` fits the table's decimal(5,4), `grade` is one of A to E, and
    `top_factors` is the plain-language explanation. `flagged` is the model's own yes/no call
    at the saved decision threshold, which the admin review page can show alongside the grade.
    """
    proba = probabilities(model, X)
    grades = evaluate.assign_grades(proba, model.cutoffs)
    factors = [None] * len(X)
    if explain_scores:
        shap_values = explain.compute(model.pipeline, X, model.features, model.model_name, sample=None)
        factors = explain.top_factors(
            shap_values, X, consistent=model.direction_wording, limit=limit, phrases=model.phrases
        )
    return [
        {
            "probability_of_default": round(float(p), 4),
            "grade": str(g),
            "flagged": bool(p >= model.threshold),
            "model_version": model.version,
            "top_factors": f,
        }
        for p, g, f in zip(proba, grades, factors)
    ]


def features_from_applications(applications):
    """Our own applications (PB-13/PB-14 field names) -> every candidate feature.

    The same `build_features` the model was trained with, so a feature can never mean one
    thing in training and another in production; `score` then takes the columns its own
    feature set needs.
    """
    return build_features(platform_raw_frame(applications), purposes=PLATFORM_PURPOSES)


def score_applications(model, applications, limit=3):
    """Score applications straight from the web app's field names."""
    return score(model, features_from_applications(applications), limit=limit)


def feature_set_name(features):
    """Which of the three named sets a feature list is, or "custom"."""
    for name, members in FEATURE_SETS.items():
        if tuple(features) == members:
            return name
    return "custom"
