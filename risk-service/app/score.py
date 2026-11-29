"""`POST /score`: score one application's features with the committed model (PB-24).

The web app (Laravel) works out the ten self-declared features itself (`RiskFeatures`), sends
them here and stores what comes back in `risk_scores`. The shared parity fixture proves the
two sides compute the same features, so this endpoint takes features, not raw form fields.

Order of checks, each with its own status code:

1. **401** - the shared-secret header is missing or wrong (503 if no secret is configured,
   so a misconfigured service refuses rather than running open).
2. **422** - the body is not a JSON object of ten valid features (`app/validation.py`).
3. **503** - the model could not be loaded.
4. **200** - the score.
"""

import hmac
from functools import wraps

import pandas as pd
from flask import Blueprint, current_app, jsonify, request

from app.validation import validate
from ml.dataset import CATEGORICAL_FEATURES

score_bp = Blueprint("score", __name__)

KEY_HEADER = "X-Risk-Service-Key"

# The design system's RiskExplanation shows up to five factors.
TOP_FACTORS = 5


def require_key(view):
    """Only callers holding the shared secret from `.env` (`RISK_SERVICE_KEY`) may score."""

    @wraps(view)
    def guarded(*args, **kwargs):
        expected = current_app.config.get("RISK_SERVICE_KEY")
        if not expected:
            return jsonify(
                error="Service Unavailable",
                message="RISK_SERVICE_KEY is not set, so scoring is switched off. Set it in risk-service/.env.",
            ), 503
        sent = request.headers.get(KEY_HEADER, "")
        # compare_digest takes the same time however many characters match, so the secret
        # can't be guessed one character at a time by timing the responses.
        if not hmac.compare_digest(sent.encode(), expected.encode()):
            return jsonify(error="Unauthorized", message=f"Missing or wrong {KEY_HEADER} header."), 401
        return view(*args, **kwargs)

    return guarded


def loaded_model():
    """The model and its training ranges, loaded once per process and kept on the app."""
    cache = current_app.extensions.setdefault("risk_model", {})
    if "model" not in cache:
        from ml import model as model_store
        from ml import ranges

        version = current_app.config["MODEL_VERSION"]
        root = current_app.config.get("MODEL_ROOT") or model_store.MODEL_DIR
        cache["model"] = model_store.load(version, root)
        cache["ranges"] = ranges.load(version, root)
    return cache["model"], cache["ranges"]


@score_bp.post("/score")
@require_key
def score():
    features, errors = validate(request.get_json(silent=True))
    if errors:
        return jsonify(error="Unprocessable Entity", message="The features are not valid.", errors=errors), 422

    try:
        model, training_ranges = loaded_model()
    except (FileNotFoundError, TypeError) as error:
        current_app.logger.error("model could not be loaded: %s", error)
        return jsonify(error="Service Unavailable", message="The risk model could not be loaded."), 503

    from ml import model as model_store
    from ml import ranges

    frame = pd.DataFrame([features])[list(model.features)]
    for column in frame.columns:
        frame[column] = frame[column].astype("string" if column in CATEGORICAL_FEATURES else "float64")
    result = model_store.score(model, frame, limit=TOP_FACTORS)[0]

    return jsonify(
        probability_of_default=result["probability_of_default"],
        grade=result["grade"],
        flagged=result["flagged"],
        model_version=result["model_version"],
        top_factors=result["top_factors"],
        # None (not []) when this model has no ranges file, so the caller can tell "inside the
        # range" from "never checked".
        out_of_range=ranges.check(features, training_ranges) if training_ranges else None,
    )
