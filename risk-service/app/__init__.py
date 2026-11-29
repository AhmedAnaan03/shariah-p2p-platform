"""Risk-scoring service: a small Flask app that the Laravel web app calls over REST."""

import os

from flask import Flask, jsonify
from werkzeug.exceptions import HTTPException

from ml.version import bundled_version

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
    )
    if test_config is not None:
        app.config.update(test_config)

    from app.health import health_bp
    from app.score import score_bp

    app.register_blueprint(health_bp)
    app.register_blueprint(score_bp)

    @app.errorhandler(HTTPException)
    def json_error(error):
        # Laravel reads every response as JSON, so errors such as 404 and 405 are
        # JSON too instead of Flask's default HTML error page.
        return jsonify(error=error.name, message=error.description), error.code

    return app
