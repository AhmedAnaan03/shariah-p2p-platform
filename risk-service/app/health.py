from flask import Blueprint, current_app, jsonify

from app import models

health_bp = Blueprint("health", __name__)


@health_bp.get("/health")
def health():
    """Report that the service is up, and which service and model versions are running."""
    return jsonify(
        status="ok",
        service=current_app.config["SERVICE_NAME"],
        service_version=current_app.config["SERVICE_VERSION"],
        model_version=current_app.config["MODEL_VERSION"],
        # PB-67: the installed scikit-learn, XGBoost and numpy (and Python) next to the versions
        # each model records, and whether the three libraries match.
        libraries=current_app.config["LIBRARIES"],
        # PB-67: both model families, each with its version and whether it loaded.
        models=models.status(),
        # PB-69: this version reads credit reports (POST /credit-report/parse and /format), so
        # demo:reset can tell it apart from a Flask still running older code.
        credit_report=True,
    )
