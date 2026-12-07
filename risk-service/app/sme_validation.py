"""Checking a `POST /score/sme` request before it reaches the business-loan model (PB-67).

The same approach as `app/validation.py` for the LendingClub model, with the SME model's five
features. The web app works them out itself (`App\\Support\\RiskFeatures::forSme`):

- `sector`: one of the platform's 15 sectors. Its own sector, not the model's: which sectors
  are pooled belongs to the model version, so the service pools them (`dataset.model_features`).
- `new_business`: 1 when the business has traded two years or less, otherwise 0.
- `amount_usd`: the amount requested in MVR at the fixed rate in `ml/sme/platform.json`.
- `employees`: how many people the business employs.
- `franchise`: 1 when the business is part of a franchise, otherwise 0.

The limits are sanity limits on what the web app could send, not the training range: a value
inside them but outside what the model learned from is scored and flagged, never refused.
"""

from app.validation import _is_number
from ml.sme.dataset import FEATURE_SETS, PLATFORM_SECTORS

FEATURE_SET = "deployable"

RULES = {
    "sector": ("choice", PLATFORM_SECTORS, None),
    "new_business": ("whole", 0, 1),
    "amount_usd": ("number", 0, 10_000_000),
    "employees": ("whole", 0, 100_000),
    "franchise": ("whole", 0, 1),
}

assert tuple(RULES) == FEATURE_SETS[FEATURE_SET], "RULES must list the SME model's features, in order"


def _check(name, value):
    kind, low, high = RULES[name]
    if value is None or value == "":
        return "This feature is required."
    if kind == "choice":
        return None if value in low else "Must be one of the platform's sectors."
    if not _is_number(value):
        return "Must be a number." if kind == "number" else "Must be a whole number."
    if value != value or value in (float("inf"), float("-inf")):
        return "Must be a finite number."
    if kind == "whole" and not float(value).is_integer():
        return "Must be a whole number."
    if value < low or value > high:
        return f"Must be between {low} and {high}."
    return None


def validate(payload):
    """`(features, errors)`, as `app.validation.validate` returns them, for the SME model."""
    if not isinstance(payload, dict) or not isinstance(payload.get("features"), dict):
        return None, {"features": ['Send a JSON object with a "features" object holding the five SME features.']}

    sent = payload["features"]
    errors = {}
    for name in RULES:
        problem = _check(name, sent.get(name))
        if problem:
            errors[name] = [problem]
    for name in sent:
        if name not in RULES:
            errors[name] = ["Unknown feature: the SME model does not use it."]
    if errors:
        return None, errors

    features = {}
    for name, (kind, _, _) in RULES.items():
        value = sent[name]
        features[name] = int(value) if kind == "whole" else (float(value) if kind == "number" else value)
    return features, {}
