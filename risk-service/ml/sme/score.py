"""Scoring SME requests with the business-loan model (PB-66). `POST /score/sme` calls `score_features` (PB-67).

A request in a pooled sector (`dataset.POOLED_SECTORS`, or an unknown sector: the model sees
both as `less_common`) is scored **sector-neutral**. Its probability is computed once for each
common sector, with every other input unchanged, and averaged with weights equal to each
sector's share of the development loans. That averaged probability is graded as usual. Neither
basis the model offers is fair to it: the pooled group is mostly US agriculture in the
platform's range, and fisheries on its own is 202 US loans (docs/decisions.md).

Its explanation lists the other features' contributions, averaged with the same weights, and a
sector entry that says the sector was not assessed, never that it raises or lowers the risk.
The rule applies to platform scoring only: the evaluation metrics are on the model as trained.
"""

import numpy as np
import pandas as pd

from ml import evaluate, explain
from ml import model as model_store
from ml.sme import dataset as sd

NOT_ASSESSED = "not_assessed"
NEUTRAL_SECTOR_PHRASE = "Sector not assessed: too few comparable loans in the training data."
RULE = (
    "A request in a pooled sector (less_common: the sectors with under 1% of the development loans, "
    "and unknown or missing ones) is scored once for each common sector, every other input unchanged; "
    "its probability is the average weighted by each common sector's share of the development loans, "
    "graded with the usual cut-offs. Its sector factor is shown as not assessed. Platform scoring only."
)


def neutral_sector_weights(sectors):
    """Each common sector's share of these loans (pooled sectors left out), summing to 1.

    `sectors` is the development set's sector column as the model saw it (after pooling).
    Largest share first.
    """
    counts = pd.Series(sectors, dtype="string").value_counts()
    common = {s: int(counts.get(s, 0)) for s in sd.PLATFORM_SECTORS if s not in sd.POOLED_SECTORS}
    common = {s: n for s, n in common.items() if n > 0}
    total = sum(common.values())
    ordered = sorted(common.items(), key=lambda item: (-item[1], item[0]))
    return {s: n / total for s, n in ordered}


def neutral_sector_rule(sectors):
    """The metadata entry: the rule, the phrase and the weights."""
    return {
        "rule": RULE,
        "applies_to": [*sd.POOLED_SECTORS, "unknown or missing"],
        "model_category": sd.POOLED_SECTOR,
        "weights_source": "share of the development loans (the primary holdout and stress test excluded)",
        "weights": neutral_sector_weights(sectors),
        "phrase": NEUTRAL_SECTOR_PHRASE,
    }


def _weights(model):
    rule = model.metadata.get("pooled_sector_scoring")
    if not rule:
        raise ValueError("this model's metadata has no pooled_sector_scoring weights")
    return list(rule["weights"]), np.array(list(rule["weights"].values()), dtype="float64")


def _copies(row, sectors):
    """One copy of a one-row frame per sector, with only the sector changed."""
    copies = pd.concat([row] * len(sectors), ignore_index=True)
    copies["sector"] = pd.array(sectors, dtype="string")
    return copies


def probabilities(model, X):
    """Probability of default for each row, sector-neutral for the pooled rows."""
    proba = model_store.probabilities(model, X)
    pooled = np.flatnonzero((X["sector"] == sd.POOLED_SECTOR).fillna(False).to_numpy())
    if len(pooled):
        sectors, weights = _weights(model)
        for position in pooled:
            proba[position] = float(model_store.probabilities(model, _copies(X.iloc[[position]], sectors)) @ weights)
    return proba


def _neutral_factors(model, row, sector, limit):
    """The other features' contributions averaged over the sector copies, plus the sector note."""
    sectors, weights = _weights(model)
    copies = _copies(row, sectors)
    shap_values = explain.compute(model.pipeline, copies, model.features, model.model_name, sample=None)
    averaged = shap_values.grouped.mul(weights, axis=0).sum()
    others = tuple(f for f in model.features if f != "sector")
    one_row = explain.ShapValues(
        encoded=None, values=None, base_value=shap_values.base_value,
        grouped=averaged[list(others)].to_frame().T.set_axis(row.index), features=others,
    )
    factors = explain.top_factors(one_row, row, consistent=model.direction_wording, limit=limit, phrases=model.phrases)[0]
    factors.append(
        {
            "feature": "sector",
            "label": model.phrases["sector"]["label"],
            "direction": NOT_ASSESSED,
            "phrase": NEUTRAL_SECTOR_PHRASE,
            "size": 0.0,
            "share": 0.0,
            "strength": NOT_ASSESSED,
            "value": sector,
        }
    )
    return factors


def score_requests(model, applications, limit=3, explain_scores=True):
    """Score SME requests (dicts with `dataset.PLATFORM_FIELDS`).

    Each result has the shape `ml.model.score` gives (`risk_scores`). A request in a common
    sector is scored exactly as `ml.model.score` scores it. A pooled one gets the sector-neutral
    probability and grade, and `limit` factors from its other features followed by a sector
    entry with direction `not_assessed`.
    """
    applications = list(applications)
    X = sd.platform_features(applications, model.feature_set)
    sectors = [application.get("sector") or None for application in applications]
    return score_features(model, X, sectors, limit=limit, explain_scores=explain_scores)


def score_features(model, X, sectors, limit=3, explain_scores=True):
    """Score the model's features for SME requests: what `POST /score/sme` calls (PB-67).

    `X` is the model's frame, the sector already pooled (`dataset.platform_features` or
    `dataset.model_features`); `sectors` are the requests' own sectors, shown as the value of a
    pooled request's not-assessed sector factor.
    """
    results = model_store.score(model, X, explain_scores=explain_scores, limit=limit)
    proba = probabilities(model, X)
    for position in np.flatnonzero((X["sector"] == sd.POOLED_SECTOR).fillna(False).to_numpy()):
        p = float(proba[position])
        results[position] = {
            **results[position],
            "probability_of_default": round(p, 4),
            "grade": str(evaluate.assign_grades(np.array([p]), model.cutoffs)[0]),
            "flagged": bool(p >= model.threshold),
            "top_factors": _neutral_factors(model, X.iloc[[position]], sectors[position], limit) if explain_scores else None,
        }
    return results
