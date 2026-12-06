"""The business-loan model's training run (PB-66).

    cd risk-service
    python -m ml.sme.train --sample 0.1     # a few minutes, checks the whole path works
    python -m ml.sme.train --full           # the real run
    python -m ml.sme.train --full --resume  # carry on after a crash or a restart

The same stages as the LendingClub run (`ml.train`), reusing its functions, on the SBA data
(`ml.sme.dataset`). What is different, and why:

1. **Population.** FY2001-2007 non-revolving loans of every length, without two lenders'
   standardised small-loan programmes (`sd.EXCLUDED_LENDERS`, the evidence in
   `reports/sme/amount-spike-breakdown.md`). There is no cut on the loan term, because the
   recorded term of a charged-off loan is not its original term (the leak written up in
   `reports/sme/term-leak.md`).
2. **Three ways the data is divided** instead of two:
   - *development*: 80% of FY2001-2005, for five-fold cross-validation stratified on
     approval year x default, so every fold has the same mix of years;
   - *primary holdout*: the other 20% of FY2001-2005, drawn the same stratified way and scored
     once. Calibration, the threshold and the grade default rates are judged here;
   - *stress test*: FY2006-2007, scored once after the primary holdout. These loans met the
     2008 recession early in their lives, and the file is missing the ones still running in
     2014, which inflates their default rate. Only the ranking is judged here (AUC, and whether
     the grades still rise from A to E); calibration is reported only as a level shift.
3. **Fixed grade cut-offs**: the LendingClub model's 0.100 / 0.135 / 0.170 / 0.240, so a grade
   means the same probability band whichever model gave it.
4. **The benchmark set's SHAP** is reported too, for the share `urban` would have had.
5. **Rare sectors pooled** (`sd.POOLED_SECTORS` into `less_common`), with the rule checked on the
   development set. (`MONOTONE` would constrain the amount; it is empty: see its comment.)

Everything else - the imbalance comparison, the tuning with checkpoints and --resume, the
isotonic calibration on out-of-fold predictions, SHAP with the economic direction check and the
live progress page - is `ml.train`'s code.
"""

import argparse
import json
import shutil
import time
from contextlib import contextmanager
from datetime import datetime
from pathlib import Path

import numpy as np
import pandas as pd
from sklearn.model_selection import train_test_split

from ml import checkpoints as checkpoint_store
from ml import evaluate, explain, phrases, pipelines, ranges, reporting
from ml import model as model_store
from ml import progress as progress_module
from ml import train as lc_train
from ml.sme import dataset as sd
from ml.sme import score as sme_score
from ml.version import MODEL_DIR as LC_MODEL_DIR
from ml.version import SME_MODEL_DIR, SME_VERSION

ROOT = Path(__file__).resolve().parents[2]
REPORTS = ROOT / "reports" / "sme"
MODEL_DIR = SME_MODEL_DIR
VERSION = SME_VERSION

# The LendingClub model's cut-offs (models/v1.0.0/metadata.json), used unchanged.
FIXED_CUTOFFS = (0.100, 0.135, 0.170, 0.240)

# A grade holding less than this share of loans, or more than this, is reported as unbalanced.
GRADE_SHARE_LOW, GRADE_SHARE_HIGH = 0.02, 0.50

STAGES = {
    "load": "Loading the data",
    "imbalance": "Stage 1: class weights vs SMOTE",
    "tuning": "Stage 2: hyperparameter search",
    "holdout": "Primary holdout, grades, saving",
    "stress": "Stress test: FY2006-2007",
    "shap": "SHAP explanations",
    "report": "Writing the results",
}

# No monotone constraint (decided after review, docs/decisions.md). A -1 constraint on the amount
# was tried: with the two lenders left out the overall default rate falls as the amount grows,
# but held at one firm size it rises up to USD 50,000-75,000 and only then falls
# (reports/sme/amount-curve-by-size.md), so -1 forced every smaller request up to that peak (a
# typical retail request graded E from MVR 10,000 to 500,000). The option stays, as a keyword on
# `pipelines.build`; empty means none.
MONOTONE = {}

AMOUNT_BY_SIZE_TITLE = "PB-66: default rate by amount within each firm size"
AMOUNT_BY_SIZE_NOTE = (
    "Development years (FY2001-2005), the two lenders left out. A monotone constraint acts with everything else "
    "held equal, so this, not the overall curve, is the shape it should follow. Within a firm size the rate rises "
    "with the amount up to USD 50,000-75,000 and falls above it: an inverted U inside the platform's range "
    "(up to USD 129,702), so neither direction fits it everywhere, which is why the saved model has no monotone "
    "constraint (docs/report-notes/PB-66.md)."
)

MVR_SOURCE = "Maldives Monetary Authority official mid-rate, MVR 15.42 per US dollar, in force since April 2011"


# ---------------------------------------------------------------------------------------
# Data
# ---------------------------------------------------------------------------------------


def strata(years, y):
    """Approval year x default as one label, for stratifying the splits and the folds."""
    return np.asarray(years, dtype="int64") * 2 + np.asarray(y, dtype="int64")


def load_population(path=sd.CSV, fraction=1.0, seed=42):
    """(features, labels, approval years, facts, audits). Rows are numbered 0..n-1."""
    raw = sd.read_raw(path)
    population = sd.modelling_population(raw)
    X = sd.build_features(population).reset_index(drop=True)
    y = population["default"].to_numpy()
    years = population["approval_year"].to_numpy()
    facts = {
        "loans in file": len(raw),
        "modelling population": len(X),
        "default rate": float(y.mean()),
        "approval years": f"FY{sd.FIRST_YEAR}-FY{sd.LAST_YEAR}",
        "sampled fraction": fraction,
    }
    audits = {
        "term_leak": sd.term_leak(raw), "cohorts": sd.cohorts(raw), "amount_curve": sd.amount_curve(raw),
        "spike_breakdown": sd.spike_breakdown(raw), "excluded_portfolios": sd.excluded_portfolios(raw),
        "amount_curve_by_size": sd.amount_curve_by_size(raw),
        # Each loan's own sector, before pooling, for the per-sector table and the pooling rule.
        "sector_detail": sd.naics_to_sector(population["NAICS"].to_numpy()).reset_index(drop=True),
    }
    facts["loans from the excluded lenders"] = int(
        len(sd.modelling_population(raw, exclude_lenders=False)) - len(population)
    )
    if fraction < 1.0:
        keep, _ = train_test_split(np.arange(len(X)), train_size=fraction, stratify=strata(years, y), random_state=seed)
        keep = np.sort(keep)
        X, y, years = X.iloc[keep].reset_index(drop=True), y[keep], years[keep]
        audits["sector_detail"] = audits["sector_detail"].iloc[keep].reset_index(drop=True)
        facts["loans used"] = len(X)
    return X, y, years, facts, audits


def divide(X, y, years, holdout_fraction, folds, seed):
    """Development, primary holdout and stress test, plus the development folds.

    Returns a dict: "split" (the Split of FY2001-2005), "dev_years", "holdout_years",
    "X_stress", "y_stress", "stress_years" and "folds". The folds and the holdout are both
    stratified on approval year x default.
    """
    developing = np.isin(years, sd.DEVELOPMENT_YEARS)
    X_early, y_early, years_early = X[developing], y[developing], years[developing]
    split = evaluate.split_holdout(X_early, y_early, holdout_fraction, seed, strata=strata(years_early, y_early))
    dev_years = pd.Series(years_early, index=X_early.index).loc[split.X_dev.index].to_numpy()
    holdout_years = pd.Series(years_early, index=X_early.index).loc[split.X_holdout.index].to_numpy()
    fold_list = evaluate.folds(split.y_dev, folds, seed, strata=strata(dev_years, split.y_dev))
    stressing = np.isin(years, sd.STRESS_YEARS)
    return {
        "split": split,
        "dev_years": dev_years,
        "holdout_years": holdout_years,
        "X_stress": X[stressing],
        "y_stress": y[stressing],
        "stress_years": years[stressing],
        "folds": fold_list,
    }


# ---------------------------------------------------------------------------------------
# Measuring
# ---------------------------------------------------------------------------------------


def grade_balance(table, low=GRADE_SHARE_LOW, high=GRADE_SHARE_HIGH):
    """The grades holding under `low` or over `high` of the loans (an empty list is balanced)."""
    return [
        f"{row['grade']} holds {row['share of loans']:.1%}"
        for _, row in table.iterrows()
        if row["share of loans"] < low or row["share of loans"] > high
    ]


def graded(y, proba, cutoffs):
    """The grade table with the mean predicted probability next to the observed rate."""
    table = evaluate.grade_table(y, proba, cutoffs)
    grades = evaluate.assign_grades(proba, cutoffs)
    table["mean predicted"] = [
        float(np.mean(proba[grades == grade])) if (grades == grade).any() else float("nan") for grade in evaluate.GRADES
    ]
    return table


def stress_test(pipeline, X, y, years, features, threshold, cutoffs):
    """Score FY2006-2007 once. Ranking is judged; calibration only as a level shift."""
    proba = pipeline.predict_proba(X[list(features)])[:, 1]
    low, high = evaluate.auc_interval(y, proba)
    by_year = []
    for year in sorted(set(years.tolist())):
        mask = years == year
        year_low, year_high = evaluate.auc_interval(y[mask], proba[mask])
        by_year.append(
            {
                "approval year": int(year), "loans": int(mask.sum()), "defaults": int(y[mask].sum()),
                "observed default rate": float(y[mask].mean()), "mean predicted": float(proba[mask].mean()),
                "auc": evaluate.auc(y[mask], proba[mask]), "auc low": year_low, "auc high": year_high,
            }
        )
    grades = graded(y, proba, cutoffs)
    return {
        "proba": proba,
        "metrics": {**evaluate.metrics(y, proba, threshold), "auc low": low, "auc high": high},
        "by_year": pd.DataFrame(by_year),
        "grades": grades,
        "grades rise": evaluate.grades_rise_with_risk(grades),
        "grade balance": grade_balance(grades),
        "level shift": {
            "mean predicted": float(proba.mean()),
            "observed default rate": float(y.mean()),
            "observed minus predicted": float(y.mean() - proba.mean()),
        },
    }


def sector_pooling(detail, y):
    """Each sector's development loans and default rate, which are pooled, and the pooled group's.

    `detail` is every development loan's own sector (before pooling). Returns the per-sector
    table, the pooled group's figures, and whether `sd.POOLED_SECTORS` still matches the rule.
    """
    detail = pd.Series(detail, dtype="string").fillna("(unknown or missing)")
    y = np.asarray(y)
    rows = (
        pd.DataFrame({"sector": detail.to_numpy(), "default": y})
        .groupby("sector")["default"].agg(loans="size", defaults="sum", rate="mean").reset_index()
    )
    rows["share of loans"] = rows["loans"] / len(detail)
    rows["pooled as less_common"] = rows["sector"].isin([*sd.POOLED_SECTORS, "(unknown or missing)"])
    rows = rows.sort_values("loans", ascending=False, ignore_index=True)
    pooled = rows[rows["pooled as less_common"]]
    rule = sd.sectors_to_pool(detail.replace("(unknown or missing)", pd.NA))
    group = {
        "into": sd.POOLED_SECTOR,
        "members": [*sd.POOLED_SECTORS, "unknown or missing"],
        "rule": f"platform sectors with under {sd.POOL_SHARE:.0%} of the development loans, plus unknown or missing",
        "loans": int(pooled["loans"].sum()),
        "share_of_loans": float(pooled["loans"].sum() / len(detail)),
        "default_rate": float(pooled["defaults"].sum() / pooled["loans"].sum()) if len(pooled) else float("nan"),
        "member_shares": dict(zip(pooled["sector"], pooled["share of loans"].round(6).astype(float))),
        "member_default_rates": dict(zip(pooled["sector"], pooled["rate"].round(4).astype(float))),
        "rule_matches": set(rule) == set(sd.POOLED_SECTORS),
        "rule_now_gives": rule,
    }
    total = pd.DataFrame([{
        "sector": f"{sd.POOLED_SECTOR} (the pooled group)", "loans": group["loans"],
        "defaults": int(pooled["defaults"].sum()), "rate": group["default_rate"],
        "share of loans": group["share_of_loans"], "pooled as less_common": True,
    }])
    return pd.concat([rows, total], ignore_index=True), group


def benchmark_shap(*, comparison, tuned, split, pos_weight, seed):
    """SHAP for the best model on the full benchmark set, to report the share `urban` takes.

    Refitted on the development set and explained on the primary holdout, like the chosen
    model. It is never saved and decides nothing: the full set cannot be fed by the platform.
    """
    full = comparison[comparison["feature set"] == "full"]
    row = full.loc[full["cv auc"].idxmax()]
    model_name = row["model"]
    result = tuned[(model_name, "full")]
    features = sd.FEATURE_SETS["full"]
    fitted = pipelines.build(model_name, features, result["balance"], pos_weight, result["params"], seed, MONOTONE)
    fitted.fit(split.X_dev[list(features)], split.y_dev)
    values = explain.compute(
        fitted, split.X_holdout, features, model_name, sample=explain.GLOBAL_SAMPLE.get(model_name, 20_000), seed=seed
    )
    return model_name, explain.global_summary(values, split.X_holdout)


def lendingclub_comparison(*, holdout_metrics, stress_metrics, holdout_interval, lc_root=LC_MODEL_DIR):
    """The LendingClub model's AUC on business loans next to this model's, with intervals.

    Different loans, different lenders, different years and different features: the rows sit
    side by side only to show where SME scoring stood and where it stands now.
    """
    lc = json.loads((Path(lc_root) / "v1.0.0" / "metadata.json").read_text(encoding="utf-8"))
    business = lc["metrics"]["holdout_business_purpose"]
    lc_low, lc_high = evaluate.hanley_mcneil(business["auc"], business["defaults"], business["loans"] - business["defaults"])
    rows = [
        {
            "model": "LendingClub model v1.0.0 (self_declared set)",
            "scored on": "business-purpose loans in its holdout: US consumer-platform loans, 2007-2018",
            "loans": business["loans"], "defaults": business["defaults"],
            "auc": business["auc"], "auc low": lc_low, "auc high": lc_high,
        },
        {
            "model": "Business-loan model v1.0.0",
            "scored on": "primary holdout: SBA loans approved FY2001-2005",
            "loans": holdout_metrics["loans"], "defaults": holdout_metrics["defaults"],
            "auc": holdout_metrics["auc"], "auc low": holdout_interval[0], "auc high": holdout_interval[1],
        },
        {
            "model": "Business-loan model v1.0.0",
            "scored on": "stress test: SBA loans approved FY2006-2007",
            "loans": stress_metrics["loans"], "defaults": stress_metrics["defaults"],
            "auc": stress_metrics["auc"], "auc low": stress_metrics["auc low"], "auc high": stress_metrics["auc high"],
        },
    ]
    return pd.DataFrame(rows)


# ---------------------------------------------------------------------------------------
# Command line
# ---------------------------------------------------------------------------------------


def parse_args(argv=None):
    parser = argparse.ArgumentParser(
        prog="python -m ml.sme.train",
        description="Train, compare, evaluate and explain the business-loan risk model (PB-66).",
    )
    size = parser.add_mutually_exclusive_group(required=True)
    size.add_argument("--full", action="store_true", help="every loan in the modelling population")
    size.add_argument("--sample", type=float, metavar="FRACTION", help="a stratified fraction, e.g. 0.1, for a quick check")
    parser.add_argument("--data", type=Path, default=sd.CSV, help="the SBA CSV (default: data/sba/SBAnational.csv)")
    parser.add_argument("--out", type=Path, help="results folder (default: reports/sme/, or reports/sme/sample-run/)")
    parser.add_argument("--model-dir", type=Path, help="where to save the model (default: models/sme/)")
    parser.add_argument("--version", default=VERSION, help="version to save the model under")
    parser.add_argument("--resume", action="store_true", help="carry on from the checkpoints of an interrupted run")
    parser.add_argument("--folds", type=int, default=evaluate.N_SPLITS)
    parser.add_argument("--holdout-fraction", type=float, default=evaluate.HOLDOUT_FRACTION)
    parser.add_argument("--seed", type=int, default=pipelines.SEED)
    parser.add_argument("--n-iter-scale", type=float, default=None,
                        help="scale the search sizes (default: 1.0 for --full, 0.4 for --sample)")
    parser.add_argument("--no-figures", action="store_true", help="skip the charts (skips matplotlib)")
    parser.add_argument("--quiet", action="store_true", help="no progress bars")
    args = parser.parse_args(argv)
    args.fraction = 1.0 if args.full else args.sample
    if not 0 < args.fraction <= 1:
        parser.error("--sample must be between 0 and 1")
    args.mode = "full" if args.full else f"sample {args.fraction:g}"
    args.out = args.out or (REPORTS if args.full else REPORTS / "sample-run")
    args.model_dir = args.model_dir or (MODEL_DIR if args.full else args.out / "model")
    args.scale = args.n_iter_scale if args.n_iter_scale is not None else (1.0 if args.full else 0.4)
    return args


@contextmanager
def timed(timings, stage):
    started = time.perf_counter()
    try:
        yield
    finally:
        timings[stage] = timings.get(stage, 0.0) + time.perf_counter() - started


def announce(stage, detail):
    print(f"-> {STAGES.get(stage, stage)}: {detail}", flush=True)


def main(argv=None):
    args = parse_args(argv)
    started_wall = datetime.now()
    timings = {}
    out = Path(args.out)
    out.mkdir(parents=True, exist_ok=True)
    page = out / "progress.html"
    if not page.exists():
        shutil.copyfile(lc_train.REPORTS / "progress.html", page)

    progress = progress_module.Progress(out / progress_module.PROGRESS_FILE, args.mode, STAGES, quiet=args.quiet)
    store = checkpoint_store.Checkpoints(
        out / "checkpoints",
        {
            "dataset": "sba", "fraction": args.fraction, "seed": args.seed, "folds": args.folds,
            "holdout_fraction": args.holdout_fraction, "scale": args.scale,
            "development_years": sd.DEVELOPMENT_YEARS, "stress_years": sd.STRESS_YEARS,
            "non_revolving": sorted(sd.NON_REVOLVING), "stratified_on": "approval year x default",
            "search_spaces": pipelines.SEARCH_SPACES, "search_sizes": pipelines.SEARCH_SIZES,
            "smote_search_cap": pipelines.SMOTE_SEARCH_CAP, "baselines": pipelines.BASELINE_PARAMS,
            "feature_sets": sd.FEATURE_SETS, "excluded_lenders": sorted(sd.EXCLUDED_LENDERS), "monotone": MONOTONE,
        },
        resume=args.resume,
    )
    if args.resume and store.discarded_reason:
        print(f"Not resuming: {store.discarded_reason}. Starting from the beginning.")
    print(f"Results folder: {out}")
    print(f"Progress page:  python -m http.server 8000 --directory {out}  ->  http://localhost:8000/progress.html")

    # --- load and divide --------------------------------------------------------------
    progress.start_stage("load")
    with timed(timings, "load"):
        X, y, years, facts, audits = load_population(args.data, args.fraction, args.seed)
        parts = divide(X, y, years, args.holdout_fraction, args.folds, args.seed)
        split = parts["split"]
        pos_weight = pipelines.positive_weight(split.y_dev)
        sector_rows, pooling = sector_pooling(audits["sector_detail"].loc[split.X_dev.index], split.y_dev)
    facts.update(
        {
            "pooled sectors (less_common) share": pooling["share_of_loans"],
            "pooled sectors (less_common) default rate": pooling["default_rate"],
        }
    )
    if not pooling["rule_matches"]:
        print(f"CHECK: the 1% rule now pools {pooling['rule_now_gives']}, not {list(sd.POOLED_SECTORS)}.")
    facts.update(
        {
            "development": len(split.X_dev), "development default rate": float(split.y_dev.mean()),
            "primary holdout": len(split.X_holdout), "primary holdout default rate": float(split.y_holdout.mean()),
            "stress test": len(parts["X_stress"]), "stress test default rate": float(parts["y_stress"].mean()),
            "non-defaults per default": round(pos_weight, 3),
        }
    )
    print(
        f"{facts['modelling population']:,} loans: {len(split.X_dev):,} development, {len(split.X_holdout):,} "
        f"primary holdout, {len(parts['X_stress']):,} stress test."
    )

    order, sets = sd.FEATURE_SET_ORDER, sd.FEATURE_SETS
    progress.plan(
        [
            unit
            for feature_set in order
            for model_name in pipelines.MODEL_NAMES
            for balance in pipelines.BALANCE_STRATEGIES
            for unit in progress_module.units("imbalance", model_name, feature_set, balance, args.folds)
        ]
    )
    common = {
        "X": split.X_dev, "y": split.y_dev, "fold_list": parts["folds"], "pos_weight": pos_weight,
        "seed": args.seed, "progress": progress, "store": store, "feature_sets": sets, "order": order,
        "monotone": MONOTONE,
    }
    with timed(timings, "imbalance"):
        imbalance_table = lc_train.stage_imbalance(**common)
    with timed(timings, "tuning"):
        tuned = lc_train.stage_tuning(**common, scale=args.scale, imbalance_table=imbalance_table)
    comparison, _ = lc_train.scored_table(tuned, split.X_dev, split.y_dev, business=False, order=order)
    chosen = lc_train.recommend(comparison, production=sd.PRODUCTION_FEATURE_SETS)
    gaps = pd.DataFrame(
        [lc_train.benchmark_gap(comparison, name, production=sd.PRODUCTION_FEATURE_SETS) for name in pipelines.MODEL_NAMES]
    )
    print(
        f"Recommended: {pipelines.MODEL_LABELS[chosen['model']]} on the {chosen['feature set']} set "
        f"({pipelines.BALANCE_LABELS[chosen['balance']]}), cross-validated AUC {chosen['cv auc']:.4f}."
    )

    # --- primary holdout ----------------------------------------------------------------
    progress.start_stage("holdout", "refitting on the development set and scoring the primary holdout once")
    progress.plan(progress_module.units("holdout", chosen["model"], chosen["feature set"], chosen["balance"], 1))
    announce("holdout", f"refitting on {len(split.X_dev):,} loans, then scoring the {len(split.X_holdout):,} held back - once")
    bar = progress.bar("holdout", 1)
    with timed(timings, "holdout"):
        final = lc_train.stage_holdout(
            chosen=chosen, tuned=tuned, split=split, pos_weight=pos_weight, seed=args.seed, progress=progress, bar=bar,
            feature_sets=sets, cutoffs=FIXED_CUTOFFS, business=False, monotone=MONOTONE,
        )
    bar.close()
    features = sets[chosen["feature set"]]
    holdout_interval = evaluate.auc_interval(split.y_holdout, final["holdout_proba"])
    final["grades"] = graded(split.y_holdout, final["holdout_proba"], final["cutoffs"])
    final["dev_grades"] = graded(split.y_dev, final["dev_calibrated"], final["cutoffs"])
    holdout_checks = {"grades rise": evaluate.grades_rise_with_risk(final["grades"]), "grade balance": grade_balance(final["grades"])}
    print(
        f"   holdout AUC {final['metrics']['auc']:.4f} ({holdout_interval[0]:.3f}-{holdout_interval[1]:.3f}), F1 "
        f"{final['metrics']['f1']:.4f} at {final['threshold']:.4f}; grades rise A to E: {holdout_checks['grades rise']}; "
        f"unbalanced grades: {holdout_checks['grade balance'] or 'none'}.",
        flush=True,
    )

    # --- stress test --------------------------------------------------------------------
    progress.start_stage("stress", "scoring FY2006-2007 once")
    announce("stress", f"scoring the {len(parts['X_stress']):,} FY2006-2007 loans once")
    with timed(timings, "stress"):
        stress = stress_test(
            final["pipeline"], parts["X_stress"], parts["y_stress"], parts["stress_years"], features,
            final["threshold"], final["cutoffs"],
        )
    print(
        f"   stress AUC {stress['metrics']['auc']:.4f}; grades rise A to E: {stress['grades rise']}; level shift "
        f"{stress['level shift']['observed minus predicted'] * 100:+.1f} points.",
        flush=True,
    )

    # --- SHAP ---------------------------------------------------------------------------
    progress.start_stage("shap", "working out what the model leans on")
    announce("shap", "explaining the primary holdout with the chosen model and with the full benchmark")
    with timed(timings, "shap"):
        shap_values, shap_summary, wording = lc_train.stage_shap(
            pipeline=final["pipeline"], X_holdout=split.X_holdout, features=features, model_name=chosen["model"],
            seed=args.seed,
        )
        full_model, full_summary = benchmark_shap(
            comparison=comparison, tuned=tuned, split=split, pos_weight=pos_weight, seed=args.seed
        )
    disagreements = shap_summary[~shap_summary["agrees with economics"]]
    print(
        f"   {len(shap_summary) - len(disagreements)} of {len(shap_summary)} features point the way economics expects"
        + (f" (not {', '.join(disagreements['feature'])})" if len(disagreements) else "")
        + f"; urban's share in the full benchmark: "
        f"{float(full_summary.set_index('feature').loc['urban', 'share of total']):.1%}.",
        flush=True,
    )

    # --- save ---------------------------------------------------------------------------
    comparison_lc = lendingclub_comparison(
        holdout_metrics=final["metrics"], stress_metrics=stress["metrics"], holdout_interval=holdout_interval
    )
    metadata = {
        "model": chosen["model"],
        "model_label": pipelines.MODEL_LABELS[chosen["model"]],
        "purpose": "SME financing requests only; individuals are scored by the LendingClub model (models/v1.0.0)",
        "feature_set": chosen["feature set"],
        "features": list(features),
        "balance": chosen["balance"],
        "hyperparameters": tuned[(chosen["model"], chosen["feature set"])]["params"],
        "decision_threshold": final["threshold"],
        "grade_cutoffs": list(final["cutoffs"]),
        "grade_cutoffs_source": "fixed: the LendingClub model's cut-offs, so a grade means the same band on both models",
        "grade_bands": evaluate.grade_bands(final["cutoffs"]),
        "calibration": {
            "method": "isotonic regression on the development set's out-of-fold predictions",
            "brier": final["brier"],
        },
        "currency": {"mvr_per_usd": sd.MVR_PER_USD, "source": MVR_SOURCE, "feature": "amount_usd"},
        "platform_fields": list(sd.PLATFORM_FIELDS),
        "phrases": phrases.phrase_map(features),
        "direction_wording": wording,
        "pooled_sector_scoring": sme_score.neutral_sector_rule(split.X_dev["sector"]),
        "metrics": {
            "cross_validation": {
                "auc_mean": chosen["cv auc"], "auc_sd": chosen["cv auc sd"],
                "f1": chosen["f1"], "precision": chosen["precision"], "recall": chosen["recall"],
            },
            "primary_holdout": {**final["metrics"], "auc_low": holdout_interval[0], "auc_high": holdout_interval[1]},
            "stress_test": {
                **{k.replace(" ", "_"): v for k, v in stress["metrics"].items()},
                "grades_rise": stress["grades rise"],
                "level_shift": stress["level shift"],
            },
        },
        "training": {
            "mode": args.mode,
            "dataset": "US SBA 7(a) loans (Li, Mickel & Taylor 2018; Kaggle, CC BY-SA 4.0); see risk-service/DATA-SBA.md",
            "population": (
                f"loans with an outcome, approved FY{sd.FIRST_YEAR}-FY{sd.LAST_YEAR}, not revolving lines of credit, "
                "not made by the excluded lenders; no filter on the loan term, which leaks the outcome"
            ),
            "excluded_lenders": sd.EXCLUDED_LENDERS,
            "monotone_constraints": MONOTONE,
            "sector_pooling": pooling,
            "development_years": list(sd.DEVELOPMENT_YEARS),
            "stress_years": list(sd.STRESS_YEARS),
            "split": "primary holdout a stratified random share of the development years (approval year x default)",
            "population_rows": facts["modelling population"],
            "development_rows": len(split.X_dev),
            "holdout_rows": len(split.X_holdout),
            "stress_rows": len(parts["X_stress"]),
            "default_rate": facts["default rate"],
            "seed": args.seed,
            "folds": args.folds,
            "libraries": model_store.library_versions(),
        },
    }
    saved = model_store.save(final["pipeline"], metadata, args.version, args.model_dir)
    ranges.write(
        ranges.feature_ranges(split.X_dev, features), args.version, args.model_dir,
        extra={
            "population": "development set (the primary holdout and the stress test are excluded)", "rows": len(split.X_dev),
            "pooled": {"sector": {sd.POOLED_SECTOR: {
                "members": pooling["members"],
                "reason": (
                    "A rare sector: pooled with the others that each had under 1% of training loans "
                    f"({', '.join(pooling['members'])}), so the model knows little about it."
                ),
            }}},
        },
    )
    print(f"Saved model v{args.version}: {saved['pipeline']} ({saved['bytes'] / 1e6:.2f} MB)")

    # --- results ------------------------------------------------------------------------
    progress.start_stage("report", "writing tables, figures and the run log")
    announce("report", f"writing the tables{'' if args.no_figures else ' and figures'} to {out}")
    model = model_store.load(args.version, args.model_dir)
    with timed(timings, "report"):
        outputs = write_results(
            out=out, args=args, facts=facts, audits=audits, imbalance_table=imbalance_table, comparison=comparison,
            gaps=gaps, chosen=chosen, tuned=tuned, final=final, holdout_interval=holdout_interval,
            holdout_checks=holdout_checks, stress=stress, parts=parts, shap_values=shap_values,
            shap_summary=shap_summary, full_model=full_model, full_summary=full_summary,
            comparison_lc=comparison_lc, model=model, sector_rows=sector_rows,
        )
    log = reporting.run_log(
        out / "run-log.md",
        mode=args.mode,
        command=f"python -m ml.sme.train {'--full' if args.full else f'--sample {args.fraction:g}'}"
        + (" --resume" if args.resume else ""),
        started=started_wall, finished=datetime.now(), stage_seconds=timings, data=facts,
        machine=model_store.machine(), libraries=model_store.library_versions(),
        settings={
            "seed": args.seed, "folds": args.folds, "holdout fraction": args.holdout_fraction,
            "search size scale": args.scale, "model version": args.version, "model directory": str(args.model_dir),
            "figures": not args.no_figures, "resumed from checkpoints": args.resume,
            "grade cut-offs": ", ".join(f"{c:.3f}" for c in FIXED_CUTOFFS), "MVR per USD": sd.MVR_PER_USD,
            "excluded lenders": ", ".join(sorted(sd.EXCLUDED_LENDERS)),
            "monotone constraints": ", ".join(f"{k} {v:+d}" for k, v in MONOTONE.items()) or "none",
        },
        outputs=sorted({p.name for p in outputs} | {"run-log.md"}),
        title="Training run log (PB-66, business-loan model)",
    )
    progress.finish(f"done in {reporting.human_duration(sum(timings.values()))}")
    warnings = []
    for where, checks in (("primary holdout", holdout_checks), ("stress test", stress)):
        if not checks["grades rise"]:
            warnings.append(f"grade default rates do not rise from A to E on the {where}")
        if checks["grade balance"]:
            warnings.append(f"unbalanced grades on the {where}: {', '.join(checks['grade balance'])}")
    print(f"Wrote {len(outputs) + 1} files to {out}, log in {log.name}. Total {reporting.human_duration(sum(timings.values()))}.")
    if not pooling["rule_matches"]:
        warnings.append(f"the 1% rule now pools {pooling['rule_now_gives']}, not {list(sd.POOLED_SECTORS)}")
    for warning in warnings:
        print(f"CHECK: {warning}")
    return 0


# ---------------------------------------------------------------------------------------
# Writing the results
# ---------------------------------------------------------------------------------------


def write_results(
    *, out, args, facts, audits, imbalance_table, comparison, gaps, chosen, tuned, final, holdout_interval,
    holdout_checks, stress, parts, shap_values, shap_summary, full_model, full_summary, comparison_lc, model,
    sector_rows,
):
    """Every table, document and figure the report needs. main() adds the run log."""
    written = []
    share = ["share of loans", "observed default rate", "mean predicted"]

    def table(frame, name, title, note, percent=()):
        if "approval year" in frame.columns:  # a year, not a count: 2006, not 2,006
            frame = frame.assign(**{"approval year": frame["approval year"].astype(str)})
        written.append(reporting.write_table(frame, out, name, title, note=note, percent=percent)["md"])

    leak = audits["term_leak"]
    leak_rows = pd.DataFrame(
        [
            {"measure": key, "default rate, share or AUC": value["default rate"] if isinstance(value, dict) else value,
             "loans": value["loans"] if isinstance(value, dict) else None,
             "defaults": value["defaults"] if isinstance(value, dict) else None}
            for key, value in leak.items()
            if not key.startswith("loans ")
        ]
    )
    for column in ("loans", "defaults"):  # whole numbers, with "-" where a row has none
        leak_rows[column] = pd.Series([None if pd.isna(v) else int(v) for v in leak_rows[column]], dtype=object)
    table(
        leak_rows, "term-leak", "PB-66: the loan term leaks the outcome",
        "Every labelled loan approved FY2001-2009 (the single-feature AUCs: FY2001-2005, "
        f"{leak['loans FY2001-2005']:,} loans). A standard term is one of {', '.join(map(str, sd.STANDARD_TERMS))} "
        "months. The AUCs are orientation-free (whichever way separates better). The term is therefore neither a "
        "feature nor a population filter.",
    )
    table(
        audits["cohorts"], "population-by-year", "PB-66: loans by approval year, and the missing loans in later years",
        "All loans with an outcome (revolving lines included). The file holds only loans that had ended by August "
        "2014, so in later years the loans still running - mostly long, healthy ones - are missing: paid loans on "
        "terms over 120 months thin out from FY2005, which inflates the later years' default rates. Terms are "
        "counted for paid loans only, where the recorded term is trustworthy.",
        percent=["default rate"],
    )
    table(
        audits["spike_breakdown"], "amount-spike-breakdown",
        "PB-66: the USD 5,000-5,999 spike against its neighbours",
        "Development years (FY2001-2005), every lender kept. The largest five groups in each band, by lender, approval "
        "year, LowDoc, RevLineCr and sector. Two lenders make 93% of the band, almost all for exactly USD 5,000, with "
        "opposite outcomes; no year, LowDoc or RevLineCr code or sector explains it.",
        percent=["share of band", "default rate"],
    )
    table(
        audits["excluded_portfolios"], "excluded-lenders",
        "PB-66: the two lenders left out, across their whole portfolios",
        "FY2001-2007 population. Both are standardised small-loan programmes, at USD 5,000 and on at USD 10,000 and "
        "15,000, with default rates far from everyone else's in opposite directions, so both whole portfolios are "
        "left out, in every year. Other lenders' USD 5,000 loans are mostly in FY2006-2007, the stress-test years.",
        percent=["share of population", "default rate", "default rate at USD 5,000", "default rate at other amounts",
                 "share under USD 25,000"],
    )
    table(
        audits["amount_curve"], "amount-curve",
        "PB-66: default rate by amount, before and after leaving the two lenders out",
        "Development years (FY2001-2005). Without the two lenders the rate falls with the amount over the bulk of the "
        "data. It is not monotone at the small end: the few loans under USD 10,000 default less than those of USD "
        "10,000 to 14,999, where other volume lenders' USD 10,000 loans sit. This overall curve mixes firm sizes; "
        "`amount-curve-by-size.md` holds size fixed, which is why the saved model has no monotone constraint.",
        percent=["default rate, all lenders", "default rate, without the two lenders"],
    )
    table(audits["amount_curve_by_size"], "amount-curve-by-size", AMOUNT_BY_SIZE_TITLE, AMOUNT_BY_SIZE_NOTE, percent=["default rate"])
    table(sd.column_catalogue(), "leakage-audit", "PB-66: every raw column, kept or dropped", "Roles and reasons from `ml/sme/dataset.py`.")
    table(sd.feature_table(), "features", "PB-66: the features and the three sets", "Built by `ml.sme.dataset.build_features`.")
    table(
        sector_rows, "sectors-development", "PB-66: our 15 sectors in the development set, and the pooled group",
        "NAICS codes mapped by `ml/sme/naics_sectors.csv` (longest prefix wins). Each sector's own figures, before "
        "pooling. Sectors with under 1% of the development loans, and unknown or missing ones, are pooled as "
        "`less_common` for the model (last row): too few loans each to estimate a default rate the model should act "
        "on (202 fishing loans, 53% charged off, would grade every Maldivian fishing business E). The training-range "
        "check flags a pooled request as a rare sector.",
        percent=["rate", "share of loans"],
    )

    table(
        comparison, "model-comparison", "PB-66: model comparison (five-fold cross-validation on the development set)",
        "Three models on three feature sets. `cv auc` is the mean over the five folds (stratified on approval year x "
        "default); `auc`, `f1` and the confusion matrix come from the pooled out-of-fold predictions at each model's "
        "own best-F1 threshold. Neither holdout is in here.",
    )
    table(
        imbalance_table.drop(columns=["fold aucs"]), "imbalance-comparison", "PB-66 stage 1: class weights against SMOTE",
        "Hyperparameters held at their baseline, so the only difference is how the imbalance is handled.",
    )
    tuning_rows = pd.DataFrame(
        [
            {
                "model": r["model"], "feature set": r["feature set"], "balance": r["balance"],
                "candidates tried": r["candidates tried"], "cv auc": r["cv auc"], "cv auc sd": r["cv auc sd"],
                "chosen hyperparameters": str(r["params"]), "search seconds": r["seconds"],
            }
            for r in tuned.values()
        ]
    )
    table(tuning_rows, "tuning-results", "PB-66 stage 2: the chosen hyperparameters", "Randomised search over the spaces in `ml/pipelines.py`.")
    table(
        gaps, "feature-set-gap", "PB-66: what the platform's sets give up to the full benchmark",
        "`existing` is what the SME form collects today; `deployable` adds number of employees and franchise; `full` "
        "adds urban/rural, the 2-digit NAICS sector, and jobs created and retained, which the platform can't or won't "
        "collect. The gaps are cross-validated AUC.",
    )
    written.append(
        lc_train.confusion_document(
            comparison, out / "confusion-matrices.md", "PB-66: confusion matrices",
            "Out-of-fold predictions on the development set, each at its own best-F1 threshold.",
        )
    )

    holdout_rows = pd.DataFrame(
        [{"measured on": "primary holdout (FY2001-2005, stratified 20%)", **final["metrics"],
          "auc low": holdout_interval[0], "auc high": holdout_interval[1]}]
    )
    table(
        holdout_rows, "holdout-metrics",
        f"PB-66: primary holdout, {pipelines.MODEL_LABELS[chosen['model']]} on the {chosen['feature set']} set",
        "Scored once, after the model, its hyperparameters and its threshold were settled on the development set. "
        "`auc low`/`auc high`: approximate 95% interval (Hanley and McNeil).",
    )
    balance = holdout_checks["grade balance"]
    table(
        final["grades"], "grade-bands-holdout", "PB-66: risk grades on the primary holdout",
        "The LendingClub model's fixed cut-offs (0.100 / 0.135 / 0.170 / 0.240). Default rates rise from A to E: "
        f"**{'yes' if holdout_checks['grades rise'] else 'NO'}**. Grades under 2% or over 50% of loans: "
        f"**{', '.join(balance) if balance else 'none'}**.",
        percent=share,
    )
    table(final["dev_grades"], "grade-bands-development", "PB-66: the same grades on the development set (out-of-fold)",
          "For comparison with the holdout table.", percent=share)
    table(
        final["reliability"], "calibration-holdout", "PB-66: do the probabilities mean what they say? (primary holdout)",
        "Ten equal slices by predicted probability, after the isotonic curve fitted on the development set's "
        f"out-of-fold predictions. Brier {final['brier']['before calibration']:.4f} before calibration, "
        f"{final['brier']['after calibration']:.4f} after, against {final['brier']['always predicting the base rate']:.4f} "
        "for always predicting the development default rate.",
        percent=["lowest_predicted", "highest_predicted", "mean_predicted", "observed", "difference"],
    )

    shift = stress["level shift"]
    stress_rows = pd.DataFrame([{"measured on": "stress test (FY2006-2007)", **stress["metrics"]}])
    table(
        stress_rows, "stress-test", "PB-66: out-of-time stress test, FY2006-2007",
        "Scored once, after the primary holdout. Judged on ranking only. These loans met the 2008 recession early in "
        "their lives, and the file is missing the loans still running in 2014, which inflates the default rate. The "
        "threshold metrics are shown for completeness only.",
    )
    table(stress["by_year"], "stress-test-by-year", "PB-66: stress test by approval year",
          "AUC per year with its approximate 95% interval.", percent=["observed default rate", "mean predicted"])
    table(
        stress["grades"], "grade-bands-stress", "PB-66: risk grades on the stress test",
        f"Default rates rise from A to E: **{'yes' if stress['grades rise'] else 'NO'}**. Calibration is reported only "
        f"as a level shift: the model predicts {shift['mean predicted']:.1%} on average against an observed "
        f"{shift['observed default rate']:.1%}, so every grade's observed rate sits well above its band.",
        percent=share,
    )

    table(
        shap_summary, "shap-global", f"PB-66: global SHAP summary for the chosen model ({chosen['feature set']} set)",
        "Over the primary holdout. `measured direction` is the sign of the rank correlation between the feature's "
        "value and its SHAP contribution; `expected direction` is what was written down before training "
        "(`ml/phrases.py`). Where they disagree or the relationship is weak, the platform shows the neutral phrase.",
        percent=["share of total"],
    )
    table(
        full_summary, "shap-full-benchmark",
        f"PB-66: global SHAP for the full benchmark set ({pipelines.MODEL_LABELS[full_model]})",
        "Refitted on the development set and explained on the primary holdout, only to report the share each "
        "benchmark feature takes, `urban` above all. Never saved; decides nothing.",
        percent=["share of total"],
    )
    table(
        comparison_lc, "lendingclub-comparison", "PB-66: against the LendingClub model's business-loan AUC",
        "**These AUCs come from different populations and are not a like-for-like comparison.** The LendingClub "
        "figure is US consumer-platform loans for a business purpose, 2007-2018, scored with personal-finance "
        "features; the business-loan model's figures are SBA small-business loans, scored with business features. "
        "The LendingClub model cannot score SBA loans (it needs income and debt), and this model cannot score "
        "LendingClub loans, so no common test set exists. Intervals: approximate 95% (Hanley and McNeil).",
    )

    grades = evaluate.assign_grades(final["holdout_proba"], final["cutoffs"])
    scored, rows = lc_train.example_explanations(
        model=model, X_holdout=parts["split"].X_holdout, y_holdout=parts["split"].y_holdout,
        proba=final["holdout_proba"], grades=grades, seed=args.seed,
    )
    if scored:
        written.append(
            lc_train.explanations_document(
                scored, rows, out / "example-explanations.md",
                "One primary-holdout loan per grade, scored and explained by the saved model. `size` is the SHAP "
                "contribution in log-odds and `share` that factor's part of the application's total movement.",
            )
        )
    recommendation = pd.DataFrame(
        [
            {
                "production model": pipelines.MODEL_LABELS[chosen["model"]], "feature set": chosen["feature set"],
                "imbalance handling": pipelines.BALANCE_LABELS[chosen["balance"]], "cv auc": chosen["cv auc"],
                "holdout auc": final["metrics"]["auc"], "stress auc": stress["metrics"]["auc"],
                "decision threshold": final["threshold"], "saved version": args.version,
            }
        ]
    )
    table(recommendation, "recommendation", "PB-66: the recommended business-loan model",
          "Chosen on cross-validated AUC among the sets the platform can fill in (`existing`, `deployable`).")

    if not args.no_figures:
        written += write_figures(
            out=out, comparison=comparison, imbalance_table=imbalance_table, chosen=chosen, tuned=tuned, final=final,
            stress=stress, parts=parts, shap_values=shap_values, shap_summary=shap_summary, scored=scored,
        )
    return [Path(p) for p in written]


def write_figures(*, out, comparison, imbalance_table, chosen, tuned, final, stress, parts, shap_values, shap_summary, scored):
    """The charts, in the same style as the LendingClub model's. matplotlib is imported here only."""
    from ml import charts

    figures = out / "figures"
    split = parts["split"]
    order = sd.FEATURE_SET_ORDER
    chosen_auc = float(chosen["cv auc"])
    written = [
        charts.model_comparison(comparison, figures, "PB-66-model-comparison", order, pipelines.MODEL_LABELS, chosen_auc=chosen_auc),
        charts.imbalance_comparison(
            imbalance_table, figures, "PB-66-imbalance", pipelines.MODEL_LABELS, pipelines.MODEL_NAMES, order, chosen_auc=chosen_auc,
        ),
        charts.roc(
            {
                pipelines.MODEL_LABELS[name]: (split.y_dev, result["out_of_fold"])
                for (name, feature_set), result in tuned.items()
                if feature_set == chosen["feature set"]
            },
            figures, "PB-66-roc-out-of-fold", f"Out-of-fold ROC curves on the {chosen['feature set']} set",
            "Development set only, each loan scored by a model that never saw it.",
        ),
        charts.roc(
            {
                "Primary holdout (FY2001-05)": (split.y_holdout, final["holdout_proba"]),
                "Stress test (FY2006-07)": (parts["y_stress"], stress["proba"]),
            },
            figures, "PB-66-holdout-roc", f"{pipelines.MODEL_LABELS[chosen['model']]}: primary holdout and stress test",
            f"AUC {final['metrics']['auc']:.3f} on the primary holdout, {stress['metrics']['auc']:.3f} on FY2006-07; each scored once.",
        ),
        charts.grade_bands(final["grades"], figures, "PB-66-grade-bands", "Primary holdout: the default rate has to climb from A to E."),
        charts.grade_bands(
            stress["grades"], figures, "PB-66-grade-bands-stress",
            "Stress test: every grade's rate is higher (the level shift); what matters is that it still climbs.",
        ),
        charts.calibration(final["reliability"], figures, "PB-66-calibration",
                           "Primary holdout in ten slices by predicted probability, after the isotonic calibration."),
        charts.shap_importance(shap_summary, figures, "PB-66-shap-importance",
                               "Averaged over the primary holdout, each feature's encoded columns summed back together."),
        charts.shap_beeswarm(
            shap_values, figures, "PB-66-shap-summary", "One dot per loan per column; red is a high value for that column.",
            labels=explain.encoded_labels(shap_values.encoded.columns, shap_values.features),
        ),
    ]
    if scored:
        worst = max(scored, key=lambda entry: entry["probability_of_default"])
        written.append(
            charts.application_factors(
                worst["top_factors"], figures, "PB-66-example-factors",
                f"One business: grade {worst['grade']}, {worst['probability_of_default'] * 100:.1f}% chance of default",
                "The factors the platform would show, in the order it shows them.",
            )
        )
    return written


if __name__ == "__main__":
    raise SystemExit(main())
