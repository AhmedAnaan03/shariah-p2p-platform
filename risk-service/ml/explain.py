"""SHAP explanations, global and per application (PB-23).

SHAP answers "how much did each feature move this one prediction, and which way?" by working
out each feature's average contribution over every order in which the features could be
added. The useful part for this project is that the contributions add up to the prediction,
so the same numbers serve two purposes: averaged over many loans they say what the model
learned (the global summary), and for one loan they say why that applicant was graded as they
were (the per-application factors).

Two things in here are less obvious than the SHAP call itself.

**Contributions are grouped back onto features.** The model sees `purpose_group_business`,
`purpose_group_personal` and `missingindicator_emp_length_years`; the borrower asked about
their purpose and their job. Grouping sums the one-hot columns of a feature back into one
number for that feature, which is both what a person wants to read and what makes the global
bar chart comparable between the three feature sets.

**The direction is measured, not assumed.** `direction_consistency` checks, feature by
feature, whether a higher value really does push the prediction one consistent way in this
fitted model. That measurement decides whether the platform may show a sentence about the
application ("the monthly repayment takes a large share of income") or must fall back to a
neutral one, and compared against `ml.phrases`, it is also the "checked for economic sense"
evidence PB-23 asks for.
"""

from dataclasses import dataclass

import numpy as np
import pandas as pd
import shap
from scipy.stats import spearmanr

# Both models' categories (LendingClub and, from PB-66, the business-loan model): the names never
# overlap, so the LendingClub model is prepared and explained exactly as before.
from ml.dataset import ALL_CATEGORICAL_FEATURES as CATEGORICAL_FEATURES
from ml.phrases import describe, expected_direction, phrase_map
from ml.pipelines import preprocessor

# How strongly a feature's value and its SHAP contribution must move together before the
# platform is allowed to show a sentence about the application rather than a neutral one.
#
# This started at 0.7 and was lowered to 0.45 after the first full run, which showed the bar
# was too strict for a boosted tree: `term_months` (0.49), `open_acc` (0.55),
# `emp_length_years` (-0.57), `pub_rec` (0.63) and `delinq_2yrs` (0.68) all pointed the way
# economics expects and were still refused direction wording, leaving eight of ten features
# showing a generic sentence. A rank correlation is pulled down by two things that are normal
# here and are not disagreement: the interactions a tree is for, and ties in counts that are
# zero for most borrowers. 0.45 keeps every feature whose direction is both measurable and
# economically right, and still excludes `repayment_burden` (-0.20), which fails on the sign
# as well. It changes only the wording shown with a score, never a score or a grade.
DIRECTION_THRESHOLD = 0.45

# Enough rows for a stable global picture without waiting on SHAP for an hour. Tree SHAP is
# cheap for boosted trees and expensive for a 300-tree forest, so the forest gets fewer.
GLOBAL_SAMPLE = {"xgboost": 50_000, "logistic_regression": 50_000, "random_forest": 5_000}

# How large a share of one application's total movement a factor needs before it is called
# strong rather than moderate or slight.
STRENGTH_BANDS = ((0.30, "strong"), (0.15, "moderate"), (0.0, "slight"))


@dataclass
class ShapValues:
    """SHAP output for a set of rows, in both the model's columns and the feature's."""

    encoded: pd.DataFrame  # what the model saw, with its column names
    values: np.ndarray  # (rows, encoded columns), in log-odds
    base_value: float  # the model's output for an average applicant
    grouped: pd.DataFrame  # (rows, features), one-hot columns summed back together
    features: tuple


def source_feature(column, features):
    """Which feature an encoded column came from.

    `dti` -> `dti`, `purpose_group_business` -> `purpose_group`,
    `missingindicator_emp_length_years` -> `emp_length_years`.
    """
    if column in features:
        return column
    without_indicator = column.removeprefix("missingindicator_")
    if without_indicator in features:
        return without_indicator
    for feature in features:
        if feature in CATEGORICAL_FEATURES and column.startswith(f"{feature}_"):
            return feature
    raise KeyError(f"cannot tell which feature the column {column!r} came from")


def encoded_labels(columns, features, phrases=None):
    """Plain-English names for the model's own columns, for the SHAP summary plot.

    `dti` -> "Existing repayments", `home_ownership_RENT` -> "Housing: RENT",
    `missingindicator_emp_length_years` -> "Years in the job or business (not given)".
    The same wording as the importance chart, so the two figures can be read together.
    """
    phrases = phrases or phrase_map(features)
    labels = {}
    for column in columns:
        feature = source_feature(column, features)
        label = phrases[feature]["label"]
        if column == f"missingindicator_{feature}":
            labels[column] = f"{label} (not given)"
        elif column != feature:
            labels[column] = f"{label}: {column[len(feature) + 1:]}"
        else:
            labels[column] = label
    return labels


def _normalise(values):
    """SHAP output -> a plain (rows, columns) array of contributions towards default.

    scikit-learn's classifiers give one set of contributions per class, so the stack is
    (rows, columns, 2) and only the "defaulted" slice is wanted. XGBoost and the linear
    explainer give (rows, columns) in log-odds already.
    """
    values = np.asarray(values)
    if values.ndim == 3:
        return values[:, :, 1]
    if values.ndim != 2:
        raise ValueError(f"unexpected SHAP shape {values.shape}")
    return values


def _base_value(explanation):
    base = np.asarray(explanation.base_values)
    if base.ndim == 2:  # one base value per class, per row
        base = base[:, 1]
    return float(np.ravel(base)[0])


def compute(pipeline, X, features, model_name, sample=None, seed=42):
    """SHAP values for `X` under a fitted pipeline.

    `sample` caps how many rows are explained, for the global summary over a large holdout;
    `None` explains every row, which is what scoring one application wants.
    """
    features = tuple(features)
    if sample and len(X) > sample:
        X = X.sample(n=sample, random_state=seed)
    encoded = preprocessor(pipeline).transform(X[list(features)])
    model = pipeline.named_steps["model"]

    if model_name == "logistic_regression":
        # A linear model needs a reference point to measure contributions against. A thousand
        # rows is plenty for the means and covariances it needs, and naming the limit here
        # keeps SHAP from choosing (and warning about) one of its own.
        background = shap.maskers.Independent(encoded, max_samples=min(1_000, len(encoded)))
        explainer = shap.LinearExplainer(model, background)
    else:
        explainer = shap.TreeExplainer(model)
    explanation = explainer(encoded)

    values = _normalise(explanation.values)
    grouped = group_by_feature(values, encoded.columns, features, index=encoded.index)
    return ShapValues(
        encoded=encoded,
        values=values,
        base_value=_base_value(explanation),
        grouped=grouped,
        features=features,
    )


def group_by_feature(values, columns, features, index=None):
    """Sum the encoded columns of each feature into one contribution per feature."""
    features = tuple(features)
    frame = pd.DataFrame(values, columns=list(columns), index=index)
    grouped = pd.DataFrame(index=frame.index)
    for feature in features:
        owned = [c for c in frame.columns if source_feature(c, features) == feature]
        grouped[feature] = frame[owned].sum(axis=1)
    return grouped


def direction_consistency(shap_values, X, threshold=DIRECTION_THRESHOLD):
    """How consistently each feature's value and its contribution move together.

    Spearman correlation, which only cares about order, so it is not thrown off by the long
    right tails in `loan_to_income` or `dti`. Returns one row per feature with the measured
    correlation, the direction that implies, the direction economics expects, and whether the
    platform may therefore show the direction-specific wording.
    """
    rows = []
    aligned = X.loc[shap_values.grouped.index]
    for feature in shap_values.features:
        contribution = shap_values.grouped[feature].to_numpy()
        categorical = feature in CATEGORICAL_FEATURES
        correlation = float("nan")
        if not categorical:
            values = pd.to_numeric(aligned[feature], errors="coerce").to_numpy()
            if np.unique(values[~np.isnan(values)]).size > 1 and np.ptp(contribution) > 0:
                correlation = float(spearmanr(values, contribution, nan_policy="omit").statistic)
        measured = "no order (category)" if categorical else _direction_label(correlation)
        expected = expected_direction(feature)
        rows.append(
            {
                "feature": feature,
                "mean abs shap": float(np.abs(contribution).mean()),
                "value vs shap (spearman)": correlation,
                "measured direction": measured,
                "expected direction": expected,
                "agrees with economics": measured == expected,
                "wording": "direction" if (not categorical and abs(correlation) >= threshold and measured == expected) else "neutral",
            }
        )
    frame = pd.DataFrame(rows).sort_values("mean abs shap", ascending=False, ignore_index=True)
    frame["share of total"] = frame["mean abs shap"] / frame["mean abs shap"].sum()
    return frame


def _direction_label(correlation):
    if np.isnan(correlation):
        return "not measurable"
    if correlation > 0:
        return "higher raises risk"
    if correlation < 0:
        return "higher lowers risk"
    return "flat"


def consistency_flags(summary, threshold=DIRECTION_THRESHOLD):
    """{feature: may the direction-specific wording be used?} from a `direction_consistency` table."""
    return {row["feature"]: row["wording"] == "direction" for _, row in summary.iterrows()}


def global_summary(shap_values, X, threshold=DIRECTION_THRESHOLD):
    """The global SHAP table for the report: importance, direction and the economics check."""
    summary = direction_consistency(shap_values, X, threshold)
    summary.insert(1, "plain label", [phrase_map(shap_values.features)[f]["label"] for f in summary["feature"]])
    return summary


def _strength(share):
    for floor, word in STRENGTH_BANDS:
        if share >= floor:
            return word
    return STRENGTH_BANDS[-1][1]


def top_factors(shap_values, X, consistent=None, limit=3, phrases=None):
    """The `limit` biggest reasons for each row, in the words the platform shows.

    One list per row, biggest contribution first, each entry carrying the direction (does it
    raise or lower the risk), how big it was, and the sentence to display. This is what goes
    into `risk_scores.top_factors`.
    """
    phrases = phrases or phrase_map(shap_values.features)
    consistent = {} if consistent is None else consistent
    aligned = X.loc[shap_values.grouped.index]
    explanations = []
    for position, (_, contributions) in enumerate(shap_values.grouped.iterrows()):
        total = float(contributions.abs().sum()) or 1.0
        ranked = contributions.abs().sort_values(ascending=False).index[:limit]
        factors = []
        for feature in ranked:
            contribution = float(contributions[feature])
            direction = "raises" if contribution >= 0 else "lowers"
            share = abs(contribution) / total
            factors.append(
                {
                    "feature": feature,
                    "label": phrases[feature]["label"],
                    "direction": direction,
                    "phrase": describe(feature, direction, phrases, consistent.get(feature, False)),
                    "size": round(abs(contribution), 4),
                    "share": round(share, 4),
                    "strength": _strength(share),
                    "value": json_safe(aligned.iloc[position][feature]),
                }
            )
        explanations.append(factors)
    return explanations


def json_safe(value):
    """A feature value the web app can store in `risk_scores.top_factors` as JSON."""
    if value is None or (isinstance(value, float) and np.isnan(value)):
        return None
    if isinstance(value, (np.floating, float)):
        return round(float(value), 4)
    if isinstance(value, (np.integer, int)):
        return int(value)
    return str(value)
