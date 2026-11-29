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
EXCLUDED = "#becacc"  # slate-300: a real measurement, but one whose direction cannot be read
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


# Both AUC comparisons are drawn as dot plots rather than bar charts, because every value
# sits between 0.61 and 0.68 and a bar chart of those has only two honest options: start the
# axis at zero, where all nine bars look identical, or truncate it, where the bar lengths no
# longer stand for the numbers and a 0.006 difference can be made to look like a doubling. A
# dot carries no length, so a truncated axis misleads nobody.


def _halo():
    """A thin white outline, so a value label stays readable over a gridline or the
    reference line rather than being cut through by it."""
    import matplotlib.patheffects as path_effects

    return [path_effects.withStroke(linewidth=2.5, foreground="white")]


def _reference_line(ax, value, label):
    """A vertical line at the chosen model's AUC, so every other dot is read against it."""
    ax.axvline(value, color=INK_SECONDARY, linewidth=1, linestyle="--", zorder=1)
    ax.annotate(
        label,
        xy=(value, 1.0), xycoords=("data", "axes fraction"),
        xytext=(4, -2), textcoords="offset points",
        fontsize=8, color=INK_SECONDARY, ha="left", va="top",
        path_effects=_halo(),
    )


def model_comparison(frame_in, directory, name, feature_sets, model_labels, chosen_auc=None):
    """Cross-validated AUC: one row per feature set, one dot per model.

    Grouped by feature set rather than by model because that is the finding: the three dots
    within a row sit almost on top of each other, while the rows are far apart.
    """
    apply_style()
    models = list(dict.fromkeys(frame_in["model"]))
    colours = {m: c for m, c in zip(models, (LOWER, OCHRE, RAISE))}
    rows = list(feature_sets)[::-1]  # first feature set at the top
    fig, ax = plt.subplots(figsize=(8.6, 0.78 * len(rows) + 2.4))

    for y, feature_set in enumerate(rows):
        group = frame_in[frame_in["feature set"] == feature_set].set_index("model").reindex(models)
        values = group["cv auc"].to_numpy()
        # A faint rule joining the three dots, so the row reads as one comparison.
        ax.plot([values.min(), values.max()], [y, y], color=GRID, linewidth=6, solid_capstyle="round", zorder=2)
        for model, value in zip(models, values):
            ax.scatter(value, y, s=95, color=colours.get(model, MUTED), zorder=3,
                       label=model_labels.get(model, model) if y == len(rows) - 1 else None)
        # The three models sit within 0.003 of each other, so one label per dot in the same
        # place would overlap into an unreadable smear. The lowest reads to the left of its
        # dot, the highest to the right, and anything between goes above.
        for rank, index in enumerate(np.argsort(values)):
            value, model = values[index], models[index]
            if rank == 0:
                offset, align = (-9, -3), "right"
            elif rank == len(values) - 1:
                offset, align = (9, -3), "left"
            else:
                offset, align = (0, 12), "center"
            ax.annotate(f"{value:.4f}", (value, y), xytext=offset, textcoords="offset points",
                        ha=align, fontsize=8, color=colours.get(model, INK_SECONDARY),
                        path_effects=_halo())

    ax.set_yticks(range(len(rows)), rows, fontsize=10)
    ax.set_ylim(-0.6, len(rows) - 0.4)
    ax.set_xlabel("Cross-validated AUC (0.5 would be guessing)")
    span = float(frame_in["cv auc"].max()) - float(frame_in["cv auc"].min())
    ax.set_xlim(float(frame_in["cv auc"].min()) - span * 0.18, float(frame_in["cv auc"].max()) + span * 0.18)
    ax.grid(axis="x")
    if chosen_auc is not None:
        _reference_line(ax, chosen_auc, f"chosen model  {chosen_auc:.4f}")
    ax.legend(title="Model", loc="upper center", bbox_to_anchor=(0.5, -0.14), ncols=len(models))
    frame(
        fig,
        "Model comparison: cross-validated AUC",
        "Five-fold stratified cross-validation on the development set. Which feature set is used "
        "matters far more than which model.",
    )
    return save(fig, directory, name)


def imbalance_comparison(frame_in, directory, name, model_labels, models, feature_sets, chosen_auc=None):
    """Class weights against SMOTE: one row per combination, the two strategies joined.

    A dumbbell, so the length of each connector is the size of the difference and every
    connector pointing the same way is the finding.
    """
    apply_style()
    pivot = frame_in.pivot_table(index=["model", "feature set"], columns="balance", values="cv auc")
    order = [(m, s) for m in models for s in feature_sets if (m, s) in pivot.index]
    pivot = pivot.reindex(order)
    labels = [f"{model_labels.get(m, m)}  -  {s}" for m, s in pivot.index]
    positions = np.arange(len(pivot))[::-1]  # first row at the top
    fig, ax = plt.subplots(figsize=(9.0, 0.46 * len(pivot) + 2.6))

    for y, (_, row) in zip(positions, pivot.iterrows()):
        weighted, resampled = float(row["class_weight"]), float(row["smote"])
        ax.plot([resampled, weighted], [y, y], color=GRID, linewidth=5, solid_capstyle="round", zorder=2)
        ax.scatter(resampled, y, s=78, color=RAISE, zorder=3)
        ax.scatter(weighted, y, s=78, color=LOWER, zorder=3)
        ax.annotate(f"{weighted:.4f}", (weighted, y), xytext=(8, -3), textcoords="offset points",
                    fontsize=8, color=LOWER, path_effects=_halo())
        ax.annotate(f"{resampled:.4f}", (resampled, y), xytext=(-8, -3), textcoords="offset points",
                    fontsize=8, color=RAISE, ha="right", path_effects=_halo())

    ax.set_yticks(positions, labels, fontsize=9)
    ax.set_ylim(-0.8, len(pivot) - 0.2)
    ax.set_xlabel("Cross-validated AUC")
    low, high = float(pivot.min().min()), float(pivot.max().max())
    ax.set_xlim(low - (high - low) * 0.14, high + (high - low) * 0.10)
    ax.grid(axis="x")
    if chosen_auc is not None:
        _reference_line(ax, chosen_auc, f"chosen model  {chosen_auc:.4f}")
    handles = [plt.Line2D([], [], marker="o", linestyle="", color=LOWER, markersize=9),
               plt.Line2D([], [], marker="o", linestyle="", color=RAISE, markersize=9)]
    ax.legend(handles, [BALANCE_LABELS["class_weight"], BALANCE_LABELS["smote"]],
              title="Imbalance handling", loc="upper center", bbox_to_anchor=(0.5, -0.08), ncols=2)
    frame(
        fig,
        "Handling the 5.6 : 1 imbalance: class weights against SMOTE",
        "Both applied inside the training folds only, with hyperparameters held still. Class "
        "weights win in all nine combinations.",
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


def shap_importance(summary, directory, name, takeaway, footnote=None):
    """Mean absolute SHAP per feature: what the model leans on, in plain labels.

    A feature whose measured direction disagrees with economics is drawn in grey, because
    its bar is still a real measure of how much the model moves on it but its *direction*
    cannot be read, and the colour scale here encodes direction.
    """
    apply_style()
    rows = summary.sort_values("mean abs shap")
    colours = []
    for _, row in rows.iterrows():
        if not row["agrees with economics"]:
            colours.append(EXCLUDED)
        elif row["measured direction"].startswith("no order"):
            colours.append(MUTED)
        else:
            colours.append(RAISE if row["measured direction"] == "higher raises risk" else LOWER)

    fig, ax = plt.subplots(figsize=(8.4, 0.42 * len(rows) + 2.3))
    bars = ax.barh(rows["plain label"], rows["mean abs shap"], 0.68, color=colours)
    ax.bar_label(bars, fmt="%.3f", fontsize=8, color=INK_SECONDARY, padding=3)
    ax.set_xlabel("Mean absolute SHAP contribution (log-odds)")
    ax.set_xlim(0, float(rows["mean abs shap"].max()) * 1.18)
    ax.grid(axis="x")
    ax.set_axisbelow(True)
    handles = [
        plt.Rectangle((0, 0), 1, 1, color=RAISE),
        plt.Rectangle((0, 0), 1, 1, color=LOWER),
        plt.Rectangle((0, 0), 1, 1, color=MUTED),
        plt.Rectangle((0, 0), 1, 1, color=EXCLUDED),
    ]
    ax.legend(
        handles,
        ["higher raises risk", "higher lowers risk", "category (no order)", "direction not interpretable"],
        loc="lower right", fontsize=8.5,
    )
    frame(fig, "What the model leans on (global SHAP)", takeaway)
    if footnote:
        fig.text(0.01, -0.01, footnote, ha="left", va="top", fontsize=8.5, color=INK_SECONDARY, wrap=True)
    return save(fig, directory, name)


def shap_beeswarm(shap_values, directory, name, takeaway, labels=None, sample=10_000, seed=42):
    """The standard SHAP summary plot, over the model's own columns.

    Two differences from the library default. The columns are relabelled in the same plain
    English as the importance chart, so the two can be read together. And a "was missing"
    column whose contribution is zero for every loan is dropped: those exist because a
    handful of loans in the whole population have an unusable income or debt ratio, they are
    all zero in this sample, and an empty row invites the reader to wonder what it means.
    """
    import shap as shap_library

    apply_style()
    values, encoded = shap_values.values, shap_values.encoded
    if len(encoded) > sample:
        picked = np.random.default_rng(seed).choice(len(encoded), sample, replace=False)
        values, encoded = values[picked], encoded.iloc[picked]

    carries_signal = np.abs(values).sum(axis=0) > 0
    values, encoded = values[:, carries_signal], encoded.loc[:, carries_signal]
    names = [(labels or {}).get(c, c) for c in encoded.columns]

    fig = plt.figure(figsize=(8.6, 0.4 * encoded.shape[1] + 2.7))
    shap_library.summary_plot(
        values, encoded, feature_names=names, show=False, plot_size=None, color_bar_label="Feature value"
    )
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
    # "of the explanation" spelled out: a bare percentage next to a risk score reads as a
    # probability of default, which this is not - it is this factor's share of how far the
    # model moved for this one application.
    ax.bar_label(
        bars,
        labels=[
            f"{f['direction']} ({f['strength']}, {f['share'] * 100:.0f}% of the explanation)"
            for f in ordered
        ],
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
