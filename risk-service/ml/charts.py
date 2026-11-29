"""The figures in `reports/figures/`, styled like the rest of the platform.

Colours are the design-system tokens, the same ones `notebooks/plot_style.py` uses for the
PB-12 charts, so every figure in the report looks like it came from one project. They are
repeated here rather than imported because the notebook module is loaded by filename from
`notebooks/` and this one is part of the `ml` package; a figure style is not worth coupling
the two import paths together.

This is the only module that imports matplotlib. `ml/train.py` imports it inside the function
that draws, so the Flask service and CI - which install `requirements-dev.txt` and never draw
anything - do not need matplotlib at all.
"""

from pathlib import Path

import matplotlib

matplotlib.use("Agg")  # no display on the training PC, and none in CI

import matplotlib.pyplot as plt  # noqa: E402
import numpy as np  # noqa: E402
from sklearn.metrics import roc_curve  # noqa: E402

# Design-system tokens (web/resources/css/tailwind-theme.css), checked for colour-blind
# separation and contrast on white in PB-51.
RAISE = "#cb6440"  # chart-raise: "raises risk"
LOWER = "#3472a3"  # risk-a-ink: "lowers risk", and the lowest-risk grade
OCHRE = "#bd8b31"  # risk-c
ROSE = "#af4c63"  # risk-e-ink
MUTED = "#9aa7ab"  # slate-400
INK = "#203135"  # slate-900
INK_SECONDARY = "#48595d"
AXIS = "#5f6f73"
GRID = "#e5edee"

# One colour per feature set, used consistently in every comparison figure.
FEATURE_SET_COLOURS = {"deployable": LOWER, "self_declared": OCHRE, "full": MUTED}
GRADE_COLOURS = {"A": LOWER, "B": "#5b8fb9", "C": OCHRE, "D": RAISE, "E": ROSE}
BALANCE_LABELS = {"class_weight": "Class weights", "smote": "SMOTE (SMOTENC)"}


def apply_style():
    plt.rcParams.update(
        {
            "figure.facecolor": "white",
            "axes.facecolor": "white",
            "savefig.facecolor": "white",
            "font.family": "sans-serif",
            "font.sans-serif": ["Helvetica Neue", "Arial", "DejaVu Sans"],
            "font.size": 10,
            "text.color": INK,
            "axes.labelcolor": INK_SECONDARY,
            "axes.titlesize": 11,
            "axes.titleweight": "bold",
            "axes.titlelocation": "left",
            "axes.titlecolor": INK,
            "axes.edgecolor": GRID,
            "axes.spines.top": False,
            "axes.spines.right": False,
            "axes.spines.left": False,
            "axes.grid": True,
            "axes.grid.axis": "y",
            "axes.axisbelow": True,
            "grid.color": GRID,
            "grid.linewidth": 0.8,
            "xtick.color": AXIS,
            "ytick.color": AXIS,
            "xtick.major.size": 0,
            "ytick.major.size": 0,
            "lines.linewidth": 2,
            "legend.frameon": False,
        }
    )


def frame(fig, title, takeaway):
    """Title and a one-line takeaway above the plot, as every ChartFrame in the app has."""
    fig.suptitle(title, x=0.01, y=1.0, ha="left", va="bottom", fontsize=13, fontweight="bold", color=INK)
    fig.text(0.01, 0.995, takeaway, ha="left", va="top", fontsize=10, color=INK_SECONDARY)


def save(fig, directory, name):
    directory = Path(directory)
    directory.mkdir(parents=True, exist_ok=True)
    path = directory / f"{name}.png"
    fig.savefig(path, dpi=200, bbox_inches="tight", pad_inches=0.25)
    plt.close(fig)
    return path


def model_comparison(frame_in, directory, name, feature_sets, model_labels):
    """Cross-validated AUC, one bar group per model, one bar per feature set."""
    apply_style()
    models = list(dict.fromkeys(frame_in["model"]))
    width = 0.8 / len(feature_sets)
    fig, ax = plt.subplots(figsize=(8, 4.2))
    for i, feature_set in enumerate(feature_sets):
        rows = frame_in[frame_in["feature set"] == feature_set].set_index("model").reindex(models)
        positions = np.arange(len(models)) + i * width - 0.4 + width / 2
        bars = ax.bar(
            positions, rows["cv auc"], width * 0.92,
            label=feature_set, color=FEATURE_SET_COLOURS.get(feature_set, MUTED),
        )
        ax.bar_label(bars, fmt="%.3f", fontsize=8, color=INK_SECONDARY, padding=2)
    ax.set_xticks(np.arange(len(models)), [model_labels.get(m, m) for m in models])
    ax.set_ylabel("Cross-validated AUC")
    lowest = float(frame_in["cv auc"].min())
    ax.set_ylim(max(0.5, lowest - 0.03), float(frame_in["cv auc"].max()) + 0.02)
    ax.axhline(0.5, color=MUTED, linewidth=1, linestyle=":")
    # Below the axes: inside the plot it covers the tallest bar's value label.
    ax.legend(title="Feature set", loc="upper center", bbox_to_anchor=(0.5, -0.1), ncols=len(feature_sets))
    frame(
        fig,
        "Model comparison: cross-validated AUC",
        "Five-fold stratified cross-validation on the development set. 0.5 would be guessing.",
    )
    return save(fig, directory, name)


def imbalance_comparison(frame_in, directory, name, model_labels, models, feature_sets):
    """Class weights against SMOTE, one pair of bars per model and feature set.

    Drawn on its side: nine labels of the form "Logistic regression - self_declared" will not
    fit along an axis without colliding, and the rows are ordered by model and then by feature
    set rather than alphabetically, so it reads in the same order as the comparison table.
    """
    apply_style()
    pivot = frame_in.pivot_table(index=["model", "feature set"], columns="balance", values="cv auc")
    order = [(m, s) for m in models for s in feature_sets if (m, s) in pivot.index]
    pivot = pivot.reindex(order)
    labels = [f"{model_labels.get(m, m)}  -  {s}" for m, s in pivot.index]
    positions = np.arange(len(pivot))[::-1]  # first row at the top
    fig, ax = plt.subplots(figsize=(8.5, 0.52 * len(pivot) + 2.0))
    for i, (column, colour) in enumerate([("class_weight", LOWER), ("smote", RAISE)]):
        if column not in pivot:
            continue
        bars = ax.barh(
            positions + (0.5 - i) * 0.38, pivot[column], 0.34,
            label=BALANCE_LABELS.get(column, column), color=colour,
        )
        ax.bar_label(bars, fmt="%.3f", fontsize=8, color=INK_SECONDARY, padding=3)
    ax.set_yticks(positions, labels, fontsize=9)
    ax.set_xlabel("Cross-validated AUC")
    ax.set_xlim(max(0.5, float(pivot.min().min()) - 0.02), float(pivot.max().max()) + 0.015)
    ax.grid(axis="x")
    # Below the axes: inside the plot it sits on top of the bottom rows.
    ax.legend(title="Imbalance handling", loc="upper center", bbox_to_anchor=(0.5, -0.09), ncols=2)
    frame(
        fig,
        "Handling the 5.6 : 1 imbalance: class weights against SMOTE",
        "Both applied inside the training folds only, with hyperparameters held still.",
    )
    return save(fig, directory, name)


def roc(curves, directory, name, title, takeaway):
    """One ROC curve per entry of `curves`: {label: (y_true, probabilities)}."""
    apply_style()
    fig, ax = plt.subplots(figsize=(5.6, 5.2))
    colours = [LOWER, OCHRE, ROSE, RAISE, MUTED]
    for (label, (y_true, proba)), colour in zip(curves.items(), colours):
        false_positive, true_positive, _ = roc_curve(y_true, proba)
        ax.plot(false_positive, true_positive, color=colour, label=label)
    ax.plot([0, 1], [0, 1], color=MUTED, linestyle=":", linewidth=1, label="guessing")
    ax.set_xlabel("False positives (good loans flagged)")
    ax.set_ylabel("True positives (defaults caught)")
    ax.set_xlim(0, 1)
    ax.set_ylim(0, 1)
    ax.grid(axis="both")
    ax.legend(loc="lower right")
    frame(fig, title, takeaway)
    return save(fig, directory, name)


def grade_bands(table, directory, name, takeaway):
    """Observed default rate per grade, with the share of loans in each."""
    apply_style()
    fig, (ax, ax2) = plt.subplots(1, 2, figsize=(9.5, 4.0), gridspec_kw={"width_ratios": [1.3, 1]})
    grades = list(table["grade"])
    colours = [GRADE_COLOURS.get(g, MUTED) for g in grades]

    bars = ax.bar(grades, table["observed default rate"], 0.62, color=colours)
    ax.bar_label(bars, labels=[f"{v * 100:.1f}%" for v in table["observed default rate"]], fontsize=9, padding=2)
    ax.set_ylabel("Loans that defaulted")
    ax.set_title("Default rate by grade")
    ax.yaxis.set_major_formatter(matplotlib.ticker.PercentFormatter(xmax=1, decimals=0))

    bars2 = ax2.bar(grades, table["share of loans"], 0.62, color=colours)
    ax2.bar_label(bars2, labels=[f"{v * 100:.0f}%" for v in table["share of loans"]], fontsize=9, padding=2)
    ax2.set_ylabel("Share of applications")
    ax2.set_title("How many fall in each grade")
    ax2.yaxis.set_major_formatter(matplotlib.ticker.PercentFormatter(xmax=1, decimals=0))

    frame(fig, "Risk grades on the holdout", takeaway)
    fig.tight_layout()
    return save(fig, directory, name)


def calibration(table, directory, name, takeaway):
    """Predicted against observed default rate, slice by slice. The diagonal is perfect."""
    apply_style()
    fig, ax = plt.subplots(figsize=(5.6, 5.2))
    limit = max(float(table["mean_predicted"].max()), float(table["observed"].max())) * 1.15
    ax.plot([0, limit], [0, limit], color=MUTED, linestyle=":", linewidth=1, label="perfectly calibrated")
    ax.plot(table["mean_predicted"], table["observed"], color=LOWER, marker="o", markersize=5, label="the model")
    ax.set_xlabel("Probability the model predicted")
    ax.set_ylabel("Loans that actually defaulted")
    ax.set_xlim(0, limit)
    ax.set_ylim(0, limit)
    ax.grid(axis="both")
    ax.xaxis.set_major_formatter(matplotlib.ticker.PercentFormatter(xmax=1, decimals=0))
    ax.yaxis.set_major_formatter(matplotlib.ticker.PercentFormatter(xmax=1, decimals=0))
    ax.legend(loc="upper left")
    frame(fig, "Are the probabilities honest?", takeaway)
    return save(fig, directory, name)


def shap_importance(summary, directory, name, takeaway):
    """Mean absolute SHAP per feature: what the model leans on, in plain labels."""
    apply_style()
    rows = summary.sort_values("mean abs shap")
    colours = [
        MUTED if d.startswith("no order") else (RAISE if d == "higher raises risk" else LOWER)
        for d in rows["measured direction"]
    ]
    fig, ax = plt.subplots(figsize=(8, 0.42 * len(rows) + 1.6))
    bars = ax.barh(rows["plain label"], rows["mean abs shap"], 0.68, color=colours)
    ax.bar_label(bars, fmt="%.3f", fontsize=8, color=INK_SECONDARY, padding=3)
    ax.set_xlabel("Mean absolute SHAP contribution (log-odds)")
    ax.grid(axis="x")
    ax.set_axisbelow(True)
    handles = [
        plt.Rectangle((0, 0), 1, 1, color=RAISE),
        plt.Rectangle((0, 0), 1, 1, color=LOWER),
        plt.Rectangle((0, 0), 1, 1, color=MUTED),
    ]
    ax.legend(handles, ["higher raises risk", "higher lowers risk", "category (no order)"], loc="lower right")
    frame(fig, "What the model leans on (global SHAP)", takeaway)
    return save(fig, directory, name)


def shap_beeswarm(shap_values, directory, name, takeaway, sample=10_000, seed=42):
    """The standard SHAP summary plot, over the model's own columns."""
    import shap as shap_library

    apply_style()
    values, encoded = shap_values.values, shap_values.encoded
    if len(encoded) > sample:
        picked = np.random.default_rng(seed).choice(len(encoded), sample, replace=False)
        values, encoded = values[picked], encoded.iloc[picked]
    fig = plt.figure(figsize=(8, 0.4 * encoded.shape[1] + 1.8))
    shap_library.summary_plot(values, encoded, show=False, plot_size=None, color_bar_label="Feature value")
    frame(fig, "SHAP summary: every loan, every column", takeaway)
    return save(fig, directory, name)


def application_factors(factors, directory, name, title, takeaway):
    """One application's top factors as the platform will show them: direction and size."""
    apply_style()
    ordered = list(reversed(factors))
    labels = [f["label"] for f in ordered]
    sizes = [f["size"] if f["direction"] == "raises" else -f["size"] for f in ordered]
    colours = [RAISE if f["direction"] == "raises" else LOWER for f in ordered]
    fig, ax = plt.subplots(figsize=(8, 0.62 * len(ordered) + 2.0))
    bars = ax.barh(labels, sizes, 0.56, color=colours)
    ax.bar_label(
        bars,
        labels=[f"{f['direction']} ({f['strength']}, {f['share'] * 100:.0f}%)" for f in ordered],
        fontsize=8,
        color=INK_SECONDARY,
        padding=4,
    )
    ax.axvline(0, color=AXIS, linewidth=1)
    ax.set_xlabel("SHAP contribution (log-odds): left lowers the risk, right raises it")
    span = max(abs(min(sizes)), abs(max(sizes))) * 1.6 or 1.0
    ax.set_xlim(-span, span)
    ax.grid(axis="x")
    for spine in ("left",):
        ax.spines[spine].set_visible(False)
    frame(fig, title, takeaway)
    return save(fig, directory, name)
