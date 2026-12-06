"""Splitting, scoring and grading: the measurement rules for PB-21 and PB-22.

Kept in one module so that every number in `reports/` is produced by the same code, and so
the rules can be unit-tested without training anything.

Three ideas do most of the work here:

- **The holdout is split off first and touched once.** `split_holdout` is the only place the
  data is divided, and PB-21 never receives the holdout half. Every comparison, threshold and
  grade cut-off is decided on the development half; PB-22 then scores the holdout a single
  time. That is what makes the holdout number an honest estimate rather than one more
  number the model was tuned against.
- **AUC ranks, F1 decides.** AUC asks "does the model put defaults above non-defaults?" and
  needs no threshold, which is why the models are tuned on it. But the platform has to make a
  yes/no call somewhere, so a threshold is chosen - the one with the best F1 on the
  cross-validated predictions - and F1 and the confusion matrix are reported at it.
- **Grades are fixed probability bands.** A to E are cut at documented probabilities worked
  out once from the development set, not re-derived per batch, so the same application always
  gets the same grade and `risk_scores.grade` means the same thing a year from now.
"""

from dataclasses import dataclass

import numpy as np
import pandas as pd
from sklearn.metrics import confusion_matrix, precision_recall_curve, roc_auc_score
from sklearn.model_selection import StratifiedKFold, train_test_split

# One fifth of the loans are held back. With 777,399 loans that leaves a 155,480-loan holdout,
# which is large enough that its AUC is precise to about +/- 0.003.
HOLDOUT_FRACTION = 0.2

# Five folds is the usual compromise: each model trains on 80% of the development set five
# times, so the AUC it is ranked on is an average over five different test folds rather than
# one lucky split.
N_SPLITS = 5

GRADES = ("A", "B", "C", "D", "E")

# How much of the population each grade should hold, before rounding the cut-offs to clean
# numbers. A is deliberately narrow and E narrower still: the grade has to mean something to
# an investor, and "the safest fifth" and "the riskiest tenth" are claims the data can
# support, whereas five equal bands would put a fifth of applicants in the worst grade.
GRADE_SHARES = (0.20, 0.25, 0.25, 0.20, 0.10)

# Cut-offs are rounded to the nearest half a percentage point, so the documented numbers are
# readable (0.105, not 0.10473) and a tiny change in the training data does not move them.
CUTOFF_STEP = 0.005


@dataclass(frozen=True)
class Split:
    """The two halves of the data. `X_holdout` and `y_holdout` are for PB-22 only."""

    X_dev: pd.DataFrame
    y_dev: np.ndarray
    X_holdout: pd.DataFrame
    y_holdout: np.ndarray

    @property
    def sizes(self):
        return {"development": len(self.X_dev), "holdout": len(self.X_holdout)}


def split_holdout(X, y, fraction=HOLDOUT_FRACTION, seed=42, strata=None):
    """Split off the untouched holdout, stratified so both halves share the default rate.

    Stratifying matters at a 15% default rate: an unstratified 20% holdout could differ from
    the development half by a few tenths of a percentage point purely by chance, which is
    about the size of the differences PB-21 is trying to measure.

    `strata` stratifies on something finer than the label: the business-loan model (PB-66)
    passes approval year x default, so both halves also share the mix of years, whose default
    rates differ widely. Left out, the split is exactly the one the LendingClub model used.
    """
    y = np.asarray(y)
    X_dev, X_holdout, y_dev, y_holdout = train_test_split(
        X, y, test_size=fraction, stratify=y if strata is None else np.asarray(strata),
        random_state=seed, shuffle=True,
    )
    return Split(X_dev=X_dev, y_dev=y_dev, X_holdout=X_holdout, y_holdout=y_holdout)


def folds(y, n_splits=N_SPLITS, seed=42, strata=None):
    """The cross-validation folds as a list of (train positions, test positions).

    A list, not a generator, because the training run walks the same folds twice (once while
    tuning, once to collect out-of-fold predictions) and reports the fold number as it goes.
    `strata`, as in `split_holdout`, stratifies on something finer than the label.
    """
    splitter = StratifiedKFold(n_splits=n_splits, shuffle=True, random_state=seed)
    return list(splitter.split(np.zeros(len(y)), y if strata is None else np.asarray(strata)))


def _check_probabilities(proba):
    """Reject anything that is not a probability, rather than scoring it as 0."""
    proba = np.asarray(proba, dtype="float64")
    if proba.size == 0:
        raise ValueError("no probabilities to score")
    if np.isnan(proba).any():
        raise ValueError("probabilities contain missing values")
    if (proba < 0).any() or (proba > 1).any():
        raise ValueError("probabilities must be between 0 and 1")
    return proba


def auc(y_true, proba):
    """Area under the ROC curve. NaN when the sample holds only one class."""
    y_true = np.asarray(y_true)
    proba = _check_probabilities(proba)
    if len(np.unique(y_true)) < 2:
        return float("nan")
    return float(roc_auc_score(y_true, proba))


def auc_interval(y_true, proba, z=1.96):
    """An approximate 95% confidence interval for the AUC (Hanley and McNeil, 1982).

    A closed-form standard error from the AUC and the two class sizes, so no resampling is
    needed. It matters when two AUCs measured on different samples are compared: on a few
    thousand loans an AUC is only known to within a few hundredths. NaN when one class is empty.
    """
    y_true = np.asarray(y_true)
    return hanley_mcneil(auc(y_true, proba), int((y_true == 1).sum()), int((y_true == 0).sum()), z)


def hanley_mcneil(area, positives, negatives, z=1.96):
    """The interval in `auc_interval`, from an AUC and its class sizes alone.

    For an AUC whose predictions are no longer at hand, such as the LendingClub model's
    business-loan figure, which survives only as a number and two counts in its metadata.
    """
    if area is None or np.isnan(area) or not positives or not negatives:
        return float("nan"), float("nan")
    q1, q2 = area / (2 - area), 2 * area**2 / (1 + area)
    variance = (
        area * (1 - area) + (positives - 1) * (q1 - area**2) + (negatives - 1) * (q2 - area**2)
    ) / (positives * negatives)
    margin = z * float(np.sqrt(max(variance, 0.0)))
    return max(0.0, area - margin), min(1.0, area + margin)


def best_f1_threshold(y_true, proba, round_to=4):
    """The threshold with the best F1, rounded so it can be written down and reused.

    F1 is the balance between catching defaults (recall) and not crying wolf (precision), so
    the best-F1 point is the natural place to draw the line when both mistakes matter. It is
    chosen on cross-validated development predictions and then held fixed - including for the
    holdout - because a threshold picked on the data it is judged against would flatter the
    model.
    """
    y_true = np.asarray(y_true)
    proba = _check_probabilities(proba)
    precision, recall, thresholds = precision_recall_curve(y_true, proba)
    # precision_recall_curve returns one more precision/recall point than thresholds (the
    # final point is recall 0, which no threshold produces), so the last one is dropped.
    precision, recall = precision[:-1], recall[:-1]
    with np.errstate(divide="ignore", invalid="ignore"):
        f1 = np.where(precision + recall > 0, 2 * precision * recall / (precision + recall), 0.0)
    return round(float(thresholds[int(np.argmax(f1))]), round_to)


def brier(y_true, proba):
    """Mean squared error of the probabilities: 0 is perfect, 0.25 is always saying 50%.

    AUC only cares about the order of the scores, so it cannot tell whether a "40% chance of
    default" really defaults 40% of the time. This can, which is why PB-22 reports it either
    side of calibration.
    """
    return float(np.mean((_check_probabilities(proba) - np.asarray(y_true)) ** 2))


def reliability_table(y_true, proba, bins=10):
    """Predicted against observed default rate, in equal-sized slices of the scores.

    The honesty check on `risk_scores.probability_of_default`: if the model says 8% for a
    group of applications, roughly 8% of them should have defaulted.
    """
    proba = _check_probabilities(proba)
    frame = pd.DataFrame({"proba": proba, "default": np.asarray(y_true)})
    # Equal-sized slices rather than equal-width bands, because the probabilities bunch up
    # near the population default rate and fixed bands would leave most slices empty.
    frame["slice"] = pd.qcut(frame["proba"].rank(method="first"), bins, labels=False)
    grouped = frame.groupby("slice", observed=True).agg(
        loans=("default", "size"),
        lowest_predicted=("proba", "min"),
        highest_predicted=("proba", "max"),
        mean_predicted=("proba", "mean"),
        observed=("default", "mean"),
    )
    grouped.insert(0, "slice", [f"{int(i) + 1} of {bins}" for i in grouped.index])
    grouped["difference"] = grouped["mean_predicted"] - grouped["observed"]
    return grouped.reset_index(drop=True)


def confusion_counts(y_true, proba, threshold):
    """(true negatives, false positives, false negatives, true positives) at `threshold`."""
    y_true = np.asarray(y_true)
    predicted = (_check_probabilities(proba) >= threshold).astype("int8")
    matrix = confusion_matrix(y_true, predicted, labels=[0, 1])
    tn, fp, fn, tp = (int(n) for n in matrix.ravel())
    return tn, fp, fn, tp


def metrics(y_true, proba, threshold):
    """Every number PB-21 reports for one model: AUC, F1 at the threshold, and the matrix.

    `recall` is the share of real defaults the model flags; `precision` is the share of its
    flags that really defaulted. Both are reported because F1 on its own hides which of the
    two a model is buying its score with.
    """
    tn, fp, fn, tp = confusion_counts(y_true, proba, threshold)
    precision = tp / (tp + fp) if tp + fp else 0.0
    recall = tp / (tp + fn) if tp + fn else 0.0
    f1 = 2 * precision * recall / (precision + recall) if precision + recall else 0.0
    return {
        "loans": int(len(y_true)),
        "defaults": int(np.asarray(y_true).sum()),
        "auc": auc(y_true, proba),
        "threshold": float(threshold),
        "f1": float(f1),
        "precision": float(precision),
        "recall": float(recall),
        "true_negatives": tn,
        "false_positives": fp,
        "false_negatives": fn,
        "true_positives": tp,
    }


# ---------------------------------------------------------------------------------------
# Grades A to E (PB-22)
# ---------------------------------------------------------------------------------------


def grade_cutoffs(proba, shares=GRADE_SHARES, step=CUTOFF_STEP):
    """The four probabilities that separate A|B, B|C, C|D and D|E.

    Worked out from the development set's predicted probabilities so that each grade holds
    roughly its share of applicants, then rounded to the nearest `step`. Quantiles are used
    rather than round numbers chosen by hand because the probabilities are bunched near the
    population default rate: a naive "A is under 5%" would leave grade A empty.

    The returned cut-offs are what gets saved with the model and never recomputed per batch.
    """
    proba = _check_probabilities(proba)
    if len(shares) != len(GRADES):
        raise ValueError(f"expected {len(GRADES)} shares, one per grade")
    cumulative = np.cumsum(shares)[:-1]
    raw = np.quantile(proba, cumulative)
    cutoffs = np.round(raw / step) * step
    # Rounding can collapse two neighbouring cut-offs into the same number (or, with a very
    # flat distribution, invert them), which would leave a grade that nothing can fall into.
    # Nudging each one up by a single step keeps the bands in order and non-empty.
    for i in range(1, len(cutoffs)):
        if cutoffs[i] <= cutoffs[i - 1]:
            cutoffs[i] = cutoffs[i - 1] + step
    return tuple(round(float(c), 6) for c in cutoffs)


def check_cutoffs(cutoffs):
    """Raise unless the cut-offs are four probabilities in increasing order."""
    if len(cutoffs) != len(GRADES) - 1:
        raise ValueError(f"expected {len(GRADES) - 1} cut-offs for grades {''.join(GRADES)}")
    values = np.asarray(cutoffs, dtype="float64")
    if np.isnan(values).any() or (values <= 0).any() or (values >= 1).any():
        raise ValueError("every cut-off must be a probability between 0 and 1")
    if (np.diff(values) <= 0).any():
        raise ValueError("cut-offs must increase from the A|B boundary to the D|E boundary")
    return tuple(float(v) for v in values)


def assign_grades(proba, cutoffs):
    """Probabilities -> grades. A loan exactly on a cut-off takes the riskier grade.

    So grade A is "probability below the first cut-off", B is "the first cut-off up to but not
    including the second", and E is "the last cut-off or above". Stating which side of the
    boundary is which keeps the web app, the report and this code in agreement.
    """
    cutoffs = check_cutoffs(cutoffs)
    proba = _check_probabilities(proba)
    positions = np.searchsorted(np.asarray(cutoffs), proba, side="right")
    return np.asarray(GRADES, dtype=object)[positions]


def grade_table(y_true, proba, cutoffs):
    """One row per grade: how many loans, what share, the band, and how many really defaulted.

    This is the table that proves the grades mean something: the observed default rate has to
    climb from A to E. If it does not, the bands are decoration.
    """
    grades = assign_grades(proba, cutoffs)
    frame = pd.DataFrame({"grade": grades, "default": np.asarray(y_true), "proba": proba})
    bands = grade_bands(cutoffs)
    rows = []
    for grade in GRADES:
        group = frame[frame["grade"] == grade]
        rows.append(
            {
                "grade": grade,
                "probability band": bands[grade],
                "loans": len(group),
                "share of loans": len(group) / len(frame) if len(frame) else 0.0,
                "defaults": int(group["default"].sum()),
                "observed default rate": float(group["default"].mean()) if len(group) else float("nan"),
            }
        )
    return pd.DataFrame(rows)


def grade_bands(cutoffs):
    """A readable band per grade, e.g. {"A": "under 10.5%", "B": "10.5% to 14.5%", ...}."""
    cutoffs = check_cutoffs(cutoffs)
    percent = [f"{c * 100:.1f}%" for c in cutoffs]
    bands = {GRADES[0]: f"under {percent[0]}"}
    for i in range(1, len(GRADES) - 1):
        bands[GRADES[i]] = f"{percent[i - 1]} to under {percent[i]}"
    bands[GRADES[-1]] = f"{percent[-1]} and above"
    return bands


def grades_rise_with_risk(table):
    """True when the observed default rate climbs with every grade step (the test PB-22 needs)."""
    rates = table.set_index("grade")["observed default rate"].reindex(list(GRADES)).to_numpy()
    usable = rates[~np.isnan(rates)]
    return bool(len(usable) > 1 and (np.diff(usable) > 0).all())


def business_mask(X):
    """Which rows are business-purpose loans (PB-21 reports them separately)."""
    return (X["purpose_group"] == "business").to_numpy()
