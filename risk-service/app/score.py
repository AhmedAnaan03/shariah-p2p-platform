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

`POST /score/sme` (PB-67) scores an SME request with the business-loan model, with the same
key, the same order of checks and the same status codes; its features are checked by
`app/sme_validation.py`. Two endpoints rather than one with a "family" field, so `/score` stays
exactly as it was and each family has its own validation, ranges and failure (docs/decisions.md).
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
    """The LendingClub model and its training ranges, loaded at startup (app/models.py)."""
    from app import models

    # The same two failures as before PB-67 count as "could not be loaded".
    return models.loaded("individual", retry_errors=(FileNotFoundError, TypeError))


@score_bp.post("/score")
@require_key
def score():
    features, errors = validate(request.get_json(silent=True))
    if errors:
        return jsonify(error="Unprocessable Entity", message="The features are not valid.", errors=errors), 422

    from app.models import ModelUnavailable

    try:
        model, training_ranges = loaded_model()
    except ModelUnavailable:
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


@score_bp.post("/score/sme")
@require_key
def score_sme():
    """Score one SME request with the business-loan model (PB-66, PB-67).

    Pooled sectors are scored sector-neutral by `ml.sme.score.score_features`. On top of the
    `/score` fields the answer carries `model_family` and `indicative`: the reasons the grade
    is only indicative for this request, which the web app shows as notices.
    """
    from app import sme_validation
    from app.models import ModelUnavailable

    features, errors = sme_validation.validate(request.get_json(silent=True))
    if errors:
        return jsonify(error="Unprocessable Entity", message="The features are not valid.", errors=errors), 422

    try:
        from app import models

        model, training_ranges = models.loaded("sme")
    except ModelUnavailable:
        return jsonify(error="Service Unavailable", message="The business risk model could not be loaded."), 503

    from ml import ranges
    from ml.sme import dataset as sd
    from ml.sme import score as sme_score

    frame = sd.model_features([features], model.feature_set)
    result = sme_score.score_features(model, frame, [features["sector"]], limit=TOP_FACTORS)[0]

    model_values = {name: (None if value != value else value) for name, value in frame.astype(object).iloc[0].items()}
    flags = None
    if training_ranges:
        flags = ranges.check(model_values, training_ranges)
        for flag in flags:
            if flag["feature"] == "sector":
                # The model saw the pooled group; the reader wants the request's own sector.
                flag["value"] = features["sector"]

    return jsonify(
        probability_of_default=result["probability_of_default"],
        grade=result["grade"],
        flagged=result["flagged"],
        model_version=result["model_version"],
        model_family="sme",
        top_factors=result["top_factors"],
        out_of_range=flags,
        indicative=indicative_reasons(model_values, training_ranges),
    )


def indicative_reasons(model_values, training_ranges):
    """Why this SME grade is only indicative (PB-66 Limitations), as codes the web app words.

    - `below_training_range`: the amount is under the smallest loans the model learned from
      (the 0.5th percentile of the development loans, USD 8,000), so its grade is an
      extrapolation. `min_amount_mvr` is that amount in MVR at the platform's fixed rate.
    - `sector_not_assessed`: the sector is pooled (too few comparable loans), so it was scored
      sector-neutral and the sector says nothing about the grade.
    """
    from ml.sme import dataset as sd

    reasons = []
    amount = (training_ranges or {}).get("numeric", {}).get("amount_usd")
    if amount is not None and model_values["amount_usd"] < amount["low"]:
        reasons.append({"code": "below_training_range", "min_amount_mvr": round(amount["low"] * sd.MVR_PER_USD)})
    if model_values["sector"] == sd.POOLED_SECTOR:
        reasons.append({"code": "sector_not_assessed"})
    return reasons
