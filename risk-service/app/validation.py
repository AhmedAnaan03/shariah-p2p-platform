"""Checking a `/score` request before it reaches the model (PB-24).

The model will happily score nonsense - a negative income ratio, a housing value it has never
heard of, `true` for a count - and return a confident-looking probability. So every feature is
checked here first, and anything wrong comes back as a 422 naming the field and the problem,
the way Laravel's own validation errors look, rather than a 500 from deep inside pandas.

No library: ten fields with simple rules are clearer written out than declared in a schema
language the reader would also have to learn.
"""

from ml.dataset import SELF_DECLARED_FEATURES

PURPOSE_GROUPS = ("business", "education", "personal")
HOME_OWNERSHIP = ("RENT", "OWN", "MORTGAGE", "OTHER")

# (kind, lowest, highest). "whole" is a whole number, "number" any number. The limits are
# sanity limits on what the web app could ever send, not the training range: a value inside
# these but outside what the model learned from is scored and flagged (ml/ranges.py), not
# refused.
RULES = {
    "term_months": ("whole", 1, 120),
    "purpose_group": ("choice", PURPOSE_GROUPS, None),
    "loan_to_income": ("number", 0, 100),
    "repayment_burden": ("number", 0, 100),
    "dti": ("number", 0, 1000),
    "emp_length_years": ("whole", 0, 10),
    "home_ownership": ("choice", HOME_OWNERSHIP, None),
    "open_acc": ("whole", 0, 100),
    "delinq_2yrs": ("whole", 0, 100),
    "pub_rec": ("whole", 0, 100),
}

assert tuple(RULES) == SELF_DECLARED_FEATURES, "RULES must list the model's features, in order"


def _is_number(value):
    # bool is a subclass of int in Python, so `True` would otherwise pass as 1.
    return isinstance(value, (int, float)) and not isinstance(value, bool)


def _check(name, value):
    """The problem with one value, or None when it is fine."""
    kind, low, high = RULES[name]
    if value is None or value == "":
        return "This feature is required."
    if kind == "choice":
        if value not in low:
            return f"Must be one of: {', '.join(low)}."
        return None
    if not _is_number(value):
        return "Must be a number." if kind == "number" else "Must be a whole number."
    if value != value or value in (float("inf"), float("-inf")):  # NaN is the only value not equal to itself
        return "Must be a finite number."
    if kind == "whole" and not float(value).is_integer():
        return "Must be a whole number."
    if value < low or value > high:
        return f"Must be between {low} and {high}."
    return None


def validate(payload):
    """`(features, errors)`: the cleaned features in the model's order, or the field errors.

    `payload` is the parsed JSON body (or None when the body was not JSON). Errors are a dict
    of field name -> list of messages, empty when the request is valid.
    """
    if not isinstance(payload, dict) or not isinstance(payload.get("features"), dict):
        return None, {"features": ['Send a JSON object with a "features" object holding the ten features.']}

    sent = payload["features"]
    errors = {}
    for name in RULES:
        problem = _check(name, sent.get(name))
        if problem:
            errors[name] = [problem]
    for name in sent:
        if name not in RULES:
            errors[name] = ["Unknown feature: the model does not use it."]
    if errors:
        return None, errors

    features = {}
    for name, (kind, _, _) in RULES.items():
        value = sent[name]
        features[name] = int(value) if kind == "whole" else (float(value) if kind == "number" else value)
    return features, {}
