"""Risk-scoring service: a small Flask app that the Laravel web app calls over REST."""

import os

from flask import Flask, jsonify
from werkzeug.exceptions import HTTPException

from ml.version import MODEL_DIR, SME_MODEL_DIR, bundled_sme_version, bundled_version

SERVICE_NAME = "risk-service"
SERVICE_VERSION = "0.1.0"


def create_app(test_config=None):
    """Build and configure the Flask app (the "application factory" pattern).

    `flask --app app run` finds this function automatically. Tests call it directly
    with `test_config` so each test gets a fresh app with its own settings.
    """
    app = Flask(__name__)

    app.config.from_mapping(
        SERVICE_NAME=SERVICE_NAME,
        SERVICE_VERSION=SERVICE_VERSION,
        # The version of the model committed in this checkout (PB-22), so /health reports
        # what would actually score an application. MODEL_VERSION in the environment wins,
        # for pointing a running service at a different version; an empty value falls back
        # to the bundled model, and None means no model has been trained yet.
        MODEL_VERSION=os.environ.get("MODEL_VERSION") or bundled_version(),
        # Where the model folders live; tests point it at a small synthetic model.
        MODEL_ROOT=None,
        # The shared secret the web app sends with every /score request (PB-24). Read from
        # the environment - `flask run` loads risk-service/.env through python-dotenv - and
        # never written in code. Unset means /score refuses every request.
        RISK_SERVICE_KEY=os.environ.get("RISK_SERVICE_KEY") or None,
        # The business-loan model for SME requests (PB-66, PB-67), set the same way.
        SME_MODEL_VERSION=os.environ.get("SME_MODEL_VERSION") or bundled_sme_version(),
        SME_MODEL_ROOT=None,
    )
    if test_config is not None:
        app.config.update(test_config)

    # PB-67: the libraries each saved model was trained with, against those installed. A
    # mismatch is logged once, here, and shown on /health; the service still starts.
    from app import environment

    app.config["LIBRARIES"], mismatches = environment.report(model_locations(app.config))
    if mismatches:
        app.logger.warning(
            "Installed libraries differ from the ones the models were trained with, so scores may "
            "differ slightly from the recorded ones. Install requirements.txt to match: %s",
            "; ".join(mismatches),
        )

    # PB-67: both model families are loaded now rather than on the first request, each on its
    # own, so a missing SME model is logged here and individuals are still scored.
    from app import models

    models.load_all(app)

    from app.credit_report import credit_report_bp
    from app.health import health_bp
    from app.score import score_bp

    app.register_blueprint(health_bp)
    app.register_blueprint(score_bp)
    app.register_blueprint(credit_report_bp)

    @app.errorhandler(HTTPException)
    def json_error(error):
        # Laravel reads every response as JSON, so errors such as 404 and 405 are
        # JSON too instead of Flask's default HTML error page.
        return jsonify(error=error.name, message=error.description), error.code

    return app


def model_locations(config):
    """{family: (version, folder holding the versions)} for both model families."""
    return {
        "individual": (config["MODEL_VERSION"], config.get("MODEL_ROOT") or MODEL_DIR),
        "sme": (config["SME_MODEL_VERSION"], config.get("SME_MODEL_ROOT") or SME_MODEL_DIR),
    }
