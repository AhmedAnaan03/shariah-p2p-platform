"""Where the saved model lives and what version it is (PB-22).

A module of its own, with nothing heavier than `pathlib` behind it, because the Flask app
reports the model version on `/health` and should not drag scikit-learn, XGBoost and SHAP
into memory just to answer that. `ml.model` re-exports everything here, so training code can
keep importing it from one place.
"""

from pathlib import Path

# The version this checkout ships. Bumped by hand when a retrained model is committed, so the
# version stored on a `risk_scores` row always points at a model still in the repository.
VERSION = "1.0.0"

MODEL_DIR = Path(__file__).resolve().parent.parent / "models"
PIPELINE_FILE = "pipeline.joblib"
METADATA_FILE = "metadata.json"

# Anything larger has no business in a git repository, and PB-22 asks for a model the Flask
# service can load straight from a clone. The random forest search space is capped with this
# limit in mind, and `ml.model.save` refuses to write a bigger file.
MAX_ARTIFACT_BYTES = 20 * 1024 * 1024


def version_dir(version=VERSION, root=MODEL_DIR):
    """The folder holding one version of the model."""
    return Path(root) / f"v{version}"


def bundled_version(root=MODEL_DIR):
    """The version committed in this checkout, or None when no model has been trained yet."""
    return VERSION if (version_dir(VERSION, root) / METADATA_FILE).exists() else None


# The business-loan model for SME requests (PB-66), in its own folder so the LendingClub model's
# files and paths above stay exactly as they were. `ml.sme.train` saves under the same names.
SME_VERSION = "1.0.0"
SME_MODEL_DIR = MODEL_DIR / "sme"


def bundled_sme_version(root=SME_MODEL_DIR):
    """The SME model version committed in this checkout, or None when there is none."""
    return SME_VERSION if (version_dir(SME_VERSION, root) / METADATA_FILE).exists() else None
