"""The training run: compare, choose, evaluate once, save and explain (PB-21, PB-22, PB-23).

    cd risk-service
    python -m ml.train --sample 0.05      # a few minutes, checks the whole path works
    python -m ml.train --full             # the real run, a few hours
    python -m ml.train --full --resume    # carry on after a crash or a restart

What it does, in order:

1. **Load** the Parquet file, cut it down to the modelling population and build every
   candidate feature - all through `ml.dataset`, so the pipeline and the PB-12 notebook can
   never disagree about what a feature means.
2. **Split off the holdout first** and put it aside. Nothing in steps 3 to 5 sees it.
3. **Stage 1 - imbalance.** For all three models on all three feature sets, compare class
   weights against SMOTE on cross-validated AUC with the hyperparameters held still.
4. **Stage 2 - tuning.** Randomised search over each model's hyperparameters, five-fold,
   scored on AUC, using whichever imbalance strategy won stage 1 for that combination. The
   out-of-fold predictions of the winning candidate are kept, which is what the F1 score,
   the confusion matrix, the business-purpose table and the grade cut-offs are built from.
5. **Recommend** a production model and feature set. The `full` set never wins by rule: it
   needs credit-bureau fields no Maldivian borrower can supply, so it only ever serves as the
   benchmark that measures what the deployable sets give up.
6. **PB-22.** Refit the chosen model on the whole development set, score the holdout once,
   fix the A-E cut-offs, and save the pipeline, cut-offs, threshold and phrase map together
   under a version number.
7. **PB-23.** Global SHAP, checked against the direction economics expects, plus per-
   application factors in plain language.
8. **Write** every table, figure and the run log into the results folder.

Everything is seeded and single-threaded at the fold level (each model uses all cores
itself), so two runs on the same data give the same numbers.
"""

import argparse
import time
from contextlib import contextmanager
from datetime import datetime
from pathlib import Path

import numpy as np
import pandas as pd
from sklearn.model_selection import ParameterSampler, train_test_split

from ml import checkpoints as checkpoint_store
from ml import dataset as d
from ml import evaluate, explain, phrases, pipelines, reporting
from ml import model as model_store
from ml import progress as progress_module

ROOT = Path(__file__).resolve().parent.parent
PARQUET = ROOT / "data" / "raw" / "accepted_2007_to_2018Q4.parquet"
REPORTS = ROOT / "reports"

FEATURE_SET_ORDER = ("deployable", "self_declared", "full")

# The `full` set is a benchmark, never a production candidate: FICO and the other bureau
# fields have no Maldivian source (see DATA.md). Keeping that rule in code rather than in a
# comment means the run cannot accidentally recommend a model the platform cannot feed.
PRODUCTION_FEATURE_SETS = ("deployable", "self_declared")

STAGES = {
    "load": "Loading the data",
    "imbalance": "Stage 1: class weights vs SMOTE",
    "tuning": "Stage 2: hyperparameter search",
    "holdout": "PB-22: holdout, grades, saving",
    "shap": "PB-23: SHAP explanations",
    "report": "Writing the results",
}

# How many holdout applications get a worked example in the report (one per grade).
EXAMPLES_PER_GRADE = 1


# ---------------------------------------------------------------------------------------
# Data
# ---------------------------------------------------------------------------------------


def load_population(parquet=PARQUET, fraction=1.0, seed=42):
    """The modelling population as (features, labels, facts about the data)."""
    parquet = Path(parquet)
    if not parquet.exists():
        raise SystemExit(
            f"{parquet} is missing. Download the dataset and run `python -m ml.prepare` first "
            "(see risk-service/DATA.md)."
        )
    needed = sorted(
        {"loan_status", "issue_d", "term", "application_type", "last_pymnt_d"}
        | {source for feature in d.FEATURES for source in feature.sources}
    )
    raw = pd.read_parquet(parquet, columns=needed)
    snapshot = d.data_snapshot(raw["last_pymnt_d"].to_numpy())
    population = d.modelling_population(raw, snapshot)
    X = d.build_features(population)
    y = population["default"].to_numpy()

    facts = {
        "loans in file": len(raw),
        "modelling population": len(X),
        "default rate": float(y.mean()),
        "snapshot month": str(snapshot.date()),
        "sampled fraction": fraction,
    }
    if fraction < 1.0:
        X, _, y, _ = train_test_split(X, y, train_size=fraction, stratify=y, random_state=seed)
        facts["loans used"] = len(X)
        facts["default rate used"] = float(y.mean())
    return X.reset_index(drop=True), y, facts


# ---------------------------------------------------------------------------------------
# Cross-validation
# ---------------------------------------------------------------------------------------


def cross_validate(
    *, model_name, features, balance, params, X, y, fold_list, pos_weight, seed, progress, bar, feature_set,
    monotone=None,
):
    """Fit and score one configuration over every fold.

    Returns the per-fold AUCs and the out-of-fold probabilities: each loan is scored exactly
    once, by a model that never saw it. Those pooled predictions are what the threshold, the
    confusion matrix and the grade cut-offs are derived from, which is why they are collected
    here rather than recomputed later.
    """
    columns = list(features)
    out_of_fold = np.full(len(y), np.nan)
    fold_aucs = []
    started = time.perf_counter()
    for number, (train_rows, test_rows) in enumerate(fold_list, start=1):
        fold_started = time.perf_counter()
        pipeline = pipelines.build(model_name, features, balance, pos_weight, params, seed, monotone)
        pipeline.fit(X.iloc[train_rows][columns], y[train_rows])
        proba = pipeline.predict_proba(X.iloc[test_rows][columns])[:, 1]
        out_of_fold[test_rows] = proba
        fold_auc = evaluate.auc(y[test_rows], proba)
        fold_aucs.append(fold_auc)
        seconds = time.perf_counter() - fold_started
        progress.fit_done(model_name, feature_set, balance, number, len(fold_list), seconds, fold_auc)
        bar.update(1)
        bar.set_postfix_str(
            f"{pipelines.MODEL_LABELS[model_name]} / {feature_set} / {balance} / fold {number} "
            f"AUC {fold_auc:.4f} / left ~{reporting.human_duration(progress.seconds_left())}"
        )
    return {
        "fold_aucs": [float(a) for a in fold_aucs],
        "auc_mean": float(np.mean(fold_aucs)),
        "auc_sd": float(np.std(fold_aucs)),
        "out_of_fold": out_of_fold,
        "seconds": time.perf_counter() - started,
    }


def candidates_for(model_name, scale, seed, balance="class_weight"):
    """The hyperparameter candidates to try, sampled once with a fixed seed.

    This is what `RandomizedSearchCV` does internally; it is spelled out here so the run can
    report which candidate it is on, checkpoint each one as it finishes, and resume.

    A SMOTE search is capped (`pipelines.SMOTE_SEARCH_CAP`) because each of its folds costs
    about twenty-five times a class-weighted one.
    """
    space = pipelines.SEARCH_SPACES[model_name]
    wanted = max(1, round(pipelines.SEARCH_SIZES[model_name] * scale))
    if balance == "smote":
        wanted = min(wanted, max(1, round(pipelines.SMOTE_SEARCH_CAP * scale)))
    total = int(np.prod([len(v) for v in space.values()]))
    return [dict(p) for p in ParameterSampler(space, n_iter=min(wanted, total), random_state=seed)]


# ---------------------------------------------------------------------------------------
# Stages
# ---------------------------------------------------------------------------------------


def stage_imbalance(
    *, X, y, fold_list, pos_weight, seed, progress, store, feature_sets=None, order=FEATURE_SET_ORDER, monotone=None,
):
    """Stage 1: class weights against SMOTE, with hyperparameters held still.

    `feature_sets` and `order` default to the LendingClub sets; the business-loan model
    (PB-66, `ml.sme.train`) passes its own, and a `monotone` constraint for the tree models
    (see `pipelines.estimator`). None, the default, changes nothing.
    """
    feature_sets = feature_sets or d.FEATURE_SETS
    progress.start_stage("imbalance", "hyperparameters held at their baseline")
    rows = []
    planned = len(order) * len(pipelines.MODEL_NAMES) * len(pipelines.BALANCE_STRATEGIES) * len(fold_list)
    bar = progress.bar("imbalance", planned)
    for feature_set in order:
        features = feature_sets[feature_set]
        for model_name in pipelines.MODEL_NAMES:
            for balance in pipelines.BALANCE_STRATEGIES:
                name = f"imbalance-{model_name}-{feature_set}-{balance}"
                saved = store.load(name)
                if saved:
                    rows.append(saved)
                    progress.skip(len(fold_list))
                    bar.update(len(fold_list))
                    continue
                result = cross_validate(
                    model_name=model_name, features=features, balance=balance,
                    params=pipelines.BASELINE_PARAMS[model_name], X=X, y=y, fold_list=fold_list,
                    pos_weight=pos_weight, seed=seed, progress=progress, bar=bar, feature_set=feature_set,
                    monotone=monotone,
                )
                row = {
                    "model": model_name, "feature set": feature_set, "balance": balance,
                    "cv auc": result["auc_mean"], "cv auc sd": result["auc_sd"],
                    "fold aucs": result["fold_aucs"], "seconds": result["seconds"],
                }
                store.save(name, row)
                progress.combination_done("imbalance", model_name, feature_set, balance, row["cv auc"], row["seconds"])
                rows.append(row)
    bar.close()
    return pd.DataFrame(rows)


def best_balance(imbalance_table, model_name, feature_set):
    """Whichever imbalance strategy scored the higher cross-validated AUC for a combination."""
    rows = imbalance_table[
        (imbalance_table["model"] == model_name) & (imbalance_table["feature set"] == feature_set)
    ]
    return str(rows.loc[rows["cv auc"].idxmax(), "balance"])


def stage_tuning(
    *, X, y, fold_list, pos_weight, seed, scale, progress, store, imbalance_table, feature_sets=None,
    order=FEATURE_SET_ORDER, monotone=None,
):
    """Stage 2: randomised search per model and feature set, keeping the winner's predictions."""
    feature_sets = feature_sets or d.FEATURE_SETS
    progress.start_stage("tuning", "searching hyperparameters on cross-validated AUC")
    results = {}
    plan = []
    for feature_set in order:
        for model_name in pipelines.MODEL_NAMES:
            balance = best_balance(imbalance_table, model_name, feature_set)
            plan += progress_module.units(
                "tuning", model_name, feature_set, balance,
                len(candidates_for(model_name, scale, seed, balance)) * len(fold_list),
            )
    progress.plan(plan)
    bar = progress.bar("tuning", len(plan))

    for feature_set in order:
        features = feature_sets[feature_set]
        for model_name in pipelines.MODEL_NAMES:
            balance = best_balance(imbalance_table, model_name, feature_set)
            name = f"tuning-{model_name}-{feature_set}"
            saved = store.load(name) or {"balance": balance, "candidates": []}
            if saved["balance"] != balance:
                # Stage 1 settled on the other strategy this time, so the saved candidates
                # were scored under a different setup and cannot be mixed with new ones.
                saved = {"balance": balance, "candidates": []}
            done = {entry["index"] for entry in saved["candidates"]}
            all_candidates = candidates_for(model_name, scale, seed, balance)
            best = None

            for entry in saved["candidates"]:
                if best is None or entry["auc_mean"] > best["auc_mean"]:
                    best = entry
            # Only the best candidate's own predictions will do; an array left behind by a
            # run that died mid-write belongs to a different candidate and is ignored.
            out_of_fold = store.load_array(f"{name}-oof-{best['index']}") if best else None
            if done:
                progress.skip(len(done) * len(fold_list))
                bar.update(len(done) * len(fold_list))

            for index, params in enumerate(all_candidates):
                if index in done:
                    continue
                result = cross_validate(
                    model_name=model_name, features=features, balance=balance, params=params,
                    X=X, y=y, fold_list=fold_list, pos_weight=pos_weight, seed=seed,
                    progress=progress, bar=bar, feature_set=feature_set, monotone=monotone,
                )
                entry = {
                    "index": index, "params": params, "auc_mean": result["auc_mean"],
                    "auc_sd": result["auc_sd"], "fold_aucs": result["fold_aucs"],
                    "seconds": result["seconds"],
                }
                saved["candidates"].append(entry)
                if best is None or entry["auc_mean"] > best["auc_mean"]:
                    best = entry
                    out_of_fold = result["out_of_fold"]
                    store.save_array(f"{name}-oof-{index}", out_of_fold)
                    store.drop_arrays(f"{name}-oof-", keep=f"{name}-oof-{index}")
                store.save(name, saved)

            if out_of_fold is None or np.isnan(out_of_fold).any():
                # Resumed from checkpoints whose stored predictions were lost: the cheapest
                # honest fix is to run the winning candidate's folds once more.
                extra = cross_validate(
                    model_name=model_name, features=features, balance=balance, params=best["params"],
                    X=X, y=y, fold_list=fold_list, pos_weight=pos_weight, seed=seed,
                    progress=progress, bar=bar, feature_set=feature_set, monotone=monotone,
                )
                out_of_fold = extra["out_of_fold"]
                store.save_array(f"{name}-oof-{best['index']}", out_of_fold)

            results[(model_name, feature_set)] = {
                "model": model_name, "feature set": feature_set, "balance": balance,
                "params": best["params"], "cv auc": best["auc_mean"], "cv auc sd": best["auc_sd"],
                "fold aucs": best["fold_aucs"],
                "candidates tried": len(saved["candidates"]),
                "seconds": float(sum(c["seconds"] for c in saved["candidates"])),
                "out_of_fold": out_of_fold,
            }
            progress.combination_done(
                "tuning", model_name, feature_set, balance, best["auc_mean"],
                results[(model_name, feature_set)]["seconds"],
                {"candidates": len(saved["candidates"])},
            )
    bar.close()
    return results


def scored_table(tuned, X, y, business=True, order=FEATURE_SET_ORDER):
    """One row per model and feature set: AUC, F1 at its own threshold, and the matrix.

    The threshold is chosen per combination on its own out-of-fold predictions, because
    class-weighted and SMOTE-trained models put their probabilities on different scales; a
    single shared threshold would hand the comparison to whichever happened to suit it.

    `business=False` (the business-loan model, whose loans are all business loans) skips the
    business-purpose table and returns None in its place.
    """
    mask = evaluate.business_mask(X) if business else None
    overall_rows, business_rows = [], []
    for (model_name, feature_set), result in tuned.items():
        proba = result["out_of_fold"]
        threshold = evaluate.best_f1_threshold(y, proba)
        common = {
            "model": model_name, "feature set": feature_set, "balance": result["balance"],
            "cv auc": result["cv auc"], "cv auc sd": result["cv auc sd"],
        }
        overall_rows.append({**common, **evaluate.metrics(y, proba, threshold)})
        if mask is not None:
            business_rows.append({**common, **evaluate.metrics(y[mask], proba[mask], threshold)})
        result["threshold"] = threshold
    columns = [
        "model", "feature set", "balance", "cv auc", "cv auc sd", "auc", "threshold", "f1",
        "precision", "recall", "loans", "defaults", "true_negatives", "false_positives",
        "false_negatives", "true_positives",
    ]
    position = {name: i for i, name in enumerate(order)}

    def ordered(rows):
        return pd.DataFrame(rows)[columns].sort_values(
            by=["feature set", "cv auc"], key=lambda s: s.map(position) if s.name == "feature set" else -s,
            ignore_index=True,
        )

    return ordered(overall_rows), (ordered(business_rows) if mask is not None else None)


def recommend(table, production=PRODUCTION_FEATURE_SETS):
    """The production model: the best cross-validated AUC among the deployable feature sets."""
    allowed = table[table["feature set"].isin(production)]
    if allowed.empty:
        raise RuntimeError("no deployable feature set produced a result")
    return allowed.loc[allowed["cv auc"].idxmax()].to_dict()


def benchmark_gap(table, model_name, production=PRODUCTION_FEATURE_SETS):
    """How much cross-validated AUC the deployable sets give up to the full benchmark."""
    rows = table[table["model"] == model_name].set_index("feature set")["cv auc"]
    full = float(rows.get("full", float("nan")))
    return {
        "model": model_name,
        "full benchmark auc": full,
        **{
            f"{name} auc": float(rows.get(name, float("nan")))
            for name in production
        },
        **{
            f"{name} gap": full - float(rows.get(name, float("nan")))
            for name in production
        },
    }


def stage_holdout(
    *, chosen, tuned, split, pos_weight, seed, progress, bar, feature_sets=None, cutoffs=None, business=True,
    monotone=None,
):
    """PB-22: refit on the whole development set and score the holdout exactly once.

    `cutoffs` fixes the grade cut-offs instead of working them out from the development set:
    the business-loan model (PB-66) uses the LendingClub model's, so a grade means the same
    probability band on both. `business=False` skips the business-purpose metrics.
    """
    model_name, feature_set = chosen["model"], chosen["feature set"]
    result = tuned[(model_name, feature_set)]
    features = (feature_sets or d.FEATURE_SETS)[feature_set]
    columns = list(features)

    started = time.perf_counter()
    raw_pipeline = pipelines.build(model_name, features, result["balance"], pos_weight, result["params"], seed, monotone)
    raw_pipeline.fit(split.X_dev[columns], split.y_dev)
    progress.fit_done(model_name, feature_set, result["balance"], 1, 1, time.perf_counter() - started)
    bar.update(1)

    # Turn the scores into probabilities that mean what they say, using the out-of-fold
    # predictions that already exist - no extra fitting. Isotonic regression only increases,
    # so the ranking, and therefore the AUC, is untouched.
    calibrator = model_store.fit_calibrator(result["out_of_fold"], split.y_dev)
    pipeline = model_store.CalibratedPipeline(raw_pipeline, calibrator)
    dev_calibrated = np.clip(calibrator.predict(result["out_of_fold"]), 0.0, 1.0)

    # Both of these are decided on development data only - the threshold and the cut-offs from
    # the calibrated out-of-fold predictions - and then held fixed. Choosing either on the
    # holdout would make the holdout just another tuning set.
    threshold = evaluate.best_f1_threshold(split.y_dev, dev_calibrated)
    cutoffs = evaluate.check_cutoffs(cutoffs) if cutoffs is not None else evaluate.grade_cutoffs(dev_calibrated)

    holdout_proba = pipeline.predict_proba(split.X_holdout[columns])[:, 1]
    holdout_raw = raw_pipeline.predict_proba(split.X_holdout[columns])[:, 1]
    mask = evaluate.business_mask(split.X_holdout) if business else None
    return {
        "pipeline": pipeline,
        "raw_pipeline": raw_pipeline,
        "threshold": threshold,
        "cutoffs": cutoffs,
        "holdout_proba": holdout_proba,
        "dev_calibrated": dev_calibrated,
        "metrics": {
            **evaluate.metrics(split.y_holdout, holdout_proba, threshold),
            # The model's own ranking, before calibration. Isotonic calibration only ever
            # increases, so it cannot reorder two applicants, but it does give some of them
            # the same probability, and those ties cost a little AUC. Reporting both makes
            # the price of honest probabilities visible.
            "auc_before_calibration": evaluate.auc(split.y_holdout, holdout_raw),
        },
        "business_metrics": (
            evaluate.metrics(split.y_holdout[mask], holdout_proba[mask], threshold) if mask is not None else None
        ),
        "grades": evaluate.grade_table(split.y_holdout, holdout_proba, cutoffs),
        "dev_grades": evaluate.grade_table(split.y_dev, dev_calibrated, cutoffs),
        "reliability": evaluate.reliability_table(split.y_holdout, holdout_proba),
        "brier": {
            "before calibration": evaluate.brier(split.y_holdout, holdout_raw),
            "after calibration": evaluate.brier(split.y_holdout, holdout_proba),
            "always predicting the base rate": evaluate.brier(
                split.y_holdout, np.full(len(split.y_holdout), float(split.y_dev.mean()))
            ),
        },
    }


def stage_shap(*, pipeline, X_holdout, features, model_name, seed):
    """PB-23: SHAP over the holdout, with the direction of every feature measured."""
    shap_values = explain.compute(
        pipeline, X_holdout, features, model_name,
        sample=explain.GLOBAL_SAMPLE.get(model_name, 20_000), seed=seed,
    )
    summary = explain.global_summary(shap_values, X_holdout)
    return shap_values, summary, explain.consistency_flags(summary)


# ---------------------------------------------------------------------------------------
# Writing the results
# ---------------------------------------------------------------------------------------


def confusion_document(table, path, title, note):
    """A readable 2x2 matrix per model and feature set."""
    blocks = [note]
    for _, row in table.iterrows():
        matrix = pd.DataFrame(
            [
                ["actually repaid", row["true_negatives"], row["false_positives"]],
                ["actually defaulted", row["false_negatives"], row["true_positives"]],
            ],
            columns=["", "predicted repaid", "predicted default"],
        )
        blocks.append(
            f"## {pipelines.MODEL_LABELS[row['model']]}, {row['feature set']} "
            f"({pipelines.BALANCE_LABELS[row['balance']]})"
        )
        blocks.append(
            f"Threshold {row['threshold']:.4f} - AUC {row['auc']:.4f}, F1 {row['f1']:.4f}, "
            f"precision {row['precision']:.4f}, recall {row['recall']:.4f}."
        )
        blocks.append(reporting.markdown_table(matrix))
    return reporting.write_document(path, title, blocks)


def example_explanations(*, model, X_holdout, y_holdout, proba, grades, limit=3, seed=42):
    """One worked example per grade: the application, its score and why."""
    rng = np.random.default_rng(seed)
    picked = []
    for grade in evaluate.GRADES:
        positions = np.flatnonzero(grades == grade)
        if len(positions):
            picked.extend(rng.choice(positions, min(EXAMPLES_PER_GRADE, len(positions)), replace=False))
    if not picked:
        return [], []
    # Only the columns this model actually uses. The holdout frame carries every candidate
    # feature, and printing the bureau-only ones next to a score would suggest the model saw
    # a FICO score it was never given.
    rows = X_holdout.iloc[picked][list(model.features)]
    scored = model_store.score(model, rows, limit=limit)
    for entry, position in zip(scored, picked):
        entry["actual outcome"] = "defaulted" if y_holdout[position] else "repaid"
    return scored, rows


def explanations_document(scored, rows, path, note):
    blocks = [note]
    for entry, (_, application) in zip(scored, rows.iterrows()):
        blocks.append(f"## Grade {entry['grade']} - probability of default {entry['probability_of_default'] * 100:.1f}%")
        blocks.append(
            f"The model {'flags' if entry['flagged'] else 'does not flag'} this application at the "
            f"saved threshold. What actually happened to this loan: **{entry['actual outcome']}**."
        )
        blocks.append(
            reporting.markdown_table(
                pd.DataFrame(
                    [{"feature": name, "value": explain.json_safe(value)} for name, value in application.items()]
                )
            )
        )
        factors = pd.DataFrame(entry["top_factors"])[["label", "direction", "strength", "size", "share", "phrase"]]
        blocks.append(reporting.markdown_table(factors, percent=["share"]))
    return reporting.write_document(path, "Worked examples: why each application scored as it did", blocks)


@contextmanager
def timed(timings, stage):
    started = time.perf_counter()
    try:
        yield
    finally:
        timings[stage] = timings.get(stage, 0.0) + time.perf_counter() - started


def announce(stage, detail):
    """Say which stage is starting.

    Stages 1 and 2 take hours and have a progress bar each. The three after them take
    seconds to a couple of minutes and log a single fit between them, so without a line of
    their own the run looks like it jumps from the last fold straight to "finished" - which
    is exactly how it looked on the first full run. `flush` because the output is often
    being watched, or redirected to a file, while the run is still going.
    """
    print(f"-> {STAGES.get(stage, stage)}: {detail}", flush=True)


# ---------------------------------------------------------------------------------------
# Command line
# ---------------------------------------------------------------------------------------


def parse_args(argv=None):
    parser = argparse.ArgumentParser(
        prog="python -m ml.train",
        description="Train, compare, evaluate and explain the credit-risk model (PB-21 to PB-23).",
    )
    size = parser.add_mutually_exclusive_group(required=True)
    size.add_argument("--full", action="store_true", help="every loan in the modelling population")
    size.add_argument("--sample", type=float, metavar="FRACTION",
                      help="a stratified fraction of the loans, e.g. 0.05, for a quick check")
    parser.add_argument("--out", type=Path, help="results folder (default: reports/, or reports/sample-run/)")
    parser.add_argument("--model-dir", type=Path, help="where to save the model (default: models/)")
    parser.add_argument("--version", default=model_store.VERSION, help="version to save the model under")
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
    args.model_dir = args.model_dir or (ROOT / "models" if args.full else args.out / "model")
    args.scale = args.n_iter_scale if args.n_iter_scale is not None else (1.0 if args.full else 0.4)
    return args


def main(argv=None):
    args = parse_args(argv)
    started_wall = datetime.now()
    timings = {}
    out = Path(args.out)
    figures = out / "figures"
    out.mkdir(parents=True, exist_ok=True)

    progress = progress_module.Progress(out / progress_module.PROGRESS_FILE, args.mode, STAGES, quiet=args.quiet)
    store = checkpoint_store.Checkpoints(
        out / "checkpoints",
        {
            "fraction": args.fraction, "seed": args.seed, "folds": args.folds,
            "holdout_fraction": args.holdout_fraction, "scale": args.scale,
            "search_spaces": pipelines.SEARCH_SPACES, "search_sizes": pipelines.SEARCH_SIZES,
            "smote_search_cap": pipelines.SMOTE_SEARCH_CAP,
            "baselines": pipelines.BASELINE_PARAMS, "feature_sets": d.FEATURE_SETS,
        },
        resume=args.resume,
    )
    if args.resume and store.discarded_reason:
        print(f"Not resuming: {store.discarded_reason}. Starting from the beginning.")

    print(f"Results folder: {out}")
    print(f"Progress page:  python -m http.server 8000 --directory {out}  ->  http://localhost:8000/progress.html")

    # --- load and split ---------------------------------------------------------------
    progress.start_stage("load")
    with timed(timings, "load"):
        X, y, facts = load_population(fraction=args.fraction, seed=args.seed)
        split = evaluate.split_holdout(X, y, args.holdout_fraction, args.seed)
        fold_list = evaluate.folds(split.y_dev, args.folds, args.seed)
        pos_weight = pipelines.positive_weight(split.y_dev)
    facts.update(split.sizes)
    facts["non-defaults per default"] = round(pos_weight, 3)
    print(
        f"{facts['modelling population']:,} loans in the population, "
        f"{len(split.X_dev):,} for development and {len(split.X_holdout):,} held back; "
        f"{facts['default rate'] * 100:.2f}% defaulted."
    )

    # --- PB-21 ------------------------------------------------------------------------
    plan = [
        unit
        for feature_set in FEATURE_SET_ORDER
        for model_name in pipelines.MODEL_NAMES
        for balance in pipelines.BALANCE_STRATEGIES
        for unit in progress_module.units("imbalance", model_name, feature_set, balance, args.folds)
    ]
    progress.plan(plan)

    with timed(timings, "imbalance"):
        imbalance_table = stage_imbalance(
            X=split.X_dev, y=split.y_dev, fold_list=fold_list, pos_weight=pos_weight, seed=args.seed,
            progress=progress, store=store,
        )
    with timed(timings, "tuning"):
        tuned = stage_tuning(
            X=split.X_dev, y=split.y_dev, fold_list=fold_list, pos_weight=pos_weight, seed=args.seed,
            scale=args.scale, progress=progress, store=store, imbalance_table=imbalance_table,
        )
    comparison, business = scored_table(tuned, split.X_dev, split.y_dev)
    chosen = recommend(comparison)
    gaps = pd.DataFrame([benchmark_gap(comparison, name) for name in pipelines.MODEL_NAMES])
    print(
        f"Recommended: {pipelines.MODEL_LABELS[chosen['model']]} on the {chosen['feature set']} set "
        f"({pipelines.BALANCE_LABELS[chosen['balance']]}), cross-validated AUC {chosen['cv auc']:.4f}."
    )

    # --- PB-22 ------------------------------------------------------------------------
    progress.start_stage("holdout", "refitting on the development set and scoring the holdout once")
    progress.plan(progress_module.units("holdout", chosen["model"], chosen["feature set"], chosen["balance"], 1))
    announce(
        "holdout",
        f"refitting {pipelines.MODEL_LABELS[chosen['model']]} on {len(split.X_dev):,} development loans, "
        f"then scoring the {len(split.X_holdout):,} held back - once",
    )
    bar = progress.bar("holdout", 1)
    with timed(timings, "holdout"):
        final = stage_holdout(
            chosen=chosen, tuned=tuned, split=split, pos_weight=pos_weight, seed=args.seed,
            progress=progress, bar=bar,
        )
    bar.close()
    print(
        f"   done in {reporting.human_duration(timings['holdout'])} - holdout AUC "
        f"{final['metrics']['auc']:.4f}, F1 {final['metrics']['f1']:.4f} at threshold "
        f"{final['threshold']:.4f}; grade cut-offs {', '.join(f'{c:.3f}' for c in final['cutoffs'])}.",
        flush=True,
    )

    # --- PB-23 ------------------------------------------------------------------------
    progress.start_stage("shap", "working out what the model leans on")
    features = d.FEATURE_SETS[chosen["feature set"]]
    announce(
        "shap",
        f"explaining up to {explain.GLOBAL_SAMPLE.get(chosen['model'], 20_000):,} holdout loans "
        f"and checking each feature's direction",
    )
    with timed(timings, "shap"):
        shap_values, shap_summary, wording = stage_shap(
            pipeline=final["pipeline"], X_holdout=split.X_holdout, features=features,
            model_name=chosen["model"], seed=args.seed,
        )
    disagreements = shap_summary[~shap_summary["agrees with economics"]]
    print(
        f"   done in {reporting.human_duration(timings['shap'])} - "
        f"{len(shap_summary) - len(disagreements)} of {len(shap_summary)} features point the way "
        f"economics expects"
        + (f" (not {', '.join(disagreements['feature'])})" if len(disagreements) else "")
        + f"; {sum(wording.values())} get direction-specific wording.",
        flush=True,
    )

    # --- save the model ---------------------------------------------------------------
    phrase_map = phrases.phrase_map(features)
    metadata = {
        "model": chosen["model"],
        "model_label": pipelines.MODEL_LABELS[chosen["model"]],
        "feature_set": chosen["feature set"],
        "features": list(features),
        "balance": chosen["balance"],
        "hyperparameters": tuned[(chosen["model"], chosen["feature set"])]["params"],
        "decision_threshold": final["threshold"],
        "grade_cutoffs": list(final["cutoffs"]),
        "grade_bands": evaluate.grade_bands(final["cutoffs"]),
        "grade_shares": list(evaluate.GRADE_SHARES),
        "calibration": {
            "method": "isotonic regression on the development set's out-of-fold predictions",
            "why": (
                "class weighting inflates the raw scores, so they are rescaled to real default "
                "rates before being stored as probability_of_default"
            ),
            "brier": final["brier"],
        },
        "phrases": phrase_map,
        "direction_wording": wording,
        "metrics": {
            "cross_validation": {
                "auc_mean": chosen["cv auc"], "auc_sd": chosen["cv auc sd"],
                "f1": chosen["f1"], "precision": chosen["precision"], "recall": chosen["recall"],
            },
            "holdout": final["metrics"],
            "holdout_business_purpose": final["business_metrics"],
        },
        "training": {
            "mode": args.mode,
            "dataset": "LendingClub accepted loans 2007-2018Q4 (CC0); see risk-service/DATA.md",
            "snapshot_month": facts["snapshot month"],
            "population_rows": facts["modelling population"],
            "development_rows": len(split.X_dev),
            "holdout_rows": len(split.X_holdout),
            "default_rate": facts["default rate"],
            "seed": args.seed,
            "folds": args.folds,
            "libraries": model_store.library_versions(),
        },
    }
    saved = model_store.save(final["pipeline"], metadata, args.version, args.model_dir)
    print(f"Saved model v{args.version}: {saved['pipeline']} ({saved['bytes'] / 1e6:.1f} MB)")

    # --- results folder ---------------------------------------------------------------
    progress.start_stage("report", "writing tables, figures and the run log")
    announce("report", f"writing the tables and {0 if args.no_figures else 9} figures to {out}")
    model = model_store.load(args.version, args.model_dir)
    outputs = []
    with timed(timings, "report"):
        outputs += write_results(
            out=out, figures=figures, args=args, facts=facts, imbalance_table=imbalance_table,
            comparison=comparison, business=business, gaps=gaps, chosen=chosen, tuned=tuned,
            final=final, shap_values=shap_values, shap_summary=shap_summary, split=split,
            model=model, started=started_wall,
        )
    print(f"   done in {reporting.human_duration(timings['report'])} - {len(outputs)} files.", flush=True)

    # The run log is written last, outside the stage it reports on, so that its own timing
    # table can include the report stage. (Inside it, the report stage had not finished and
    # was missing from the table.)
    log = reporting.run_log(
        out / "run-log.md",
        mode=args.mode,
        command=f"python -m ml.train {'--full' if args.full else f'--sample {args.fraction:g}'}"
        + (" --resume" if args.resume else ""),
        started=started_wall, finished=datetime.now(), stage_seconds=timings,
        data=facts, machine=model_store.machine(), libraries=model_store.library_versions(),
        settings={
            "seed": args.seed, "folds": args.folds, "holdout fraction": args.holdout_fraction,
            "search size scale": args.scale, "model version": args.version,
            "model directory": str(args.model_dir), "figures": not args.no_figures,
            "resumed from checkpoints": args.resume,
        },
        outputs=sorted({p.name for p in outputs} | {"run-log.md"}),
    )
    progress.finish(f"done in {reporting.human_duration(sum(timings.values()))}")
    print(
        f"Wrote {len(outputs) + 1} files to {out}, log in {log.name}. "
        f"Total {reporting.human_duration(sum(timings.values()))}.",
        flush=True,
    )
    return 0


def write_results(
    *, out, figures, args, facts, imbalance_table, comparison, business, gaps, chosen, tuned,
    final, shap_values, shap_summary, split, model, started,
):
    """Every table, document and figure the report needs. main() adds the run log."""
    written = []
    percent_share = ["share of loans", "observed default rate"]

    written.append(
        reporting.write_table(
            comparison, out, "model-comparison",
            "PB-21: model comparison (five-fold cross-validation on the development set)",
            note=(
                "Three models on three feature sets. `cv auc` is the mean AUC over the five folds and the "
                "number the search was tuned on; `auc`, `f1` and the confusion matrix come from the pooled "
                "out-of-fold predictions at each model's own best-F1 threshold. The holdout is not in here."
            ),
        )["md"]
    )
    written.append(
        reporting.write_table(
            business, out, "business-purpose",
            "PB-21: business-purpose loans only (out-of-fold predictions)",
            note=(
                "The same out-of-fold predictions as the main table, kept to loans whose purpose group is "
                "business, at the same threshold. The population has only 9,925 business loans, so these "
                "figures carry much wider error bars than the main table and should be read as indicative."
            ),
        )["md"]
    )
    written.append(
        reporting.write_table(
            imbalance_table.drop(columns=["fold aucs"]), out, "imbalance-comparison",
            "PB-21 stage 1: class weights against SMOTE",
            note="Hyperparameters held at their baseline, so the only difference is how the imbalance is handled.",
        )["md"]
    )
    tuning_rows = pd.DataFrame(
        [
            {
                "model": r["model"], "feature set": r["feature set"], "balance": r["balance"],
                "candidates tried": r["candidates tried"], "cv auc": r["cv auc"],
                "cv auc sd": r["cv auc sd"], "chosen hyperparameters": str(r["params"]),
                "search seconds": r["seconds"],
            }
            for r in tuned.values()
        ]
    )
    written.append(
        reporting.write_table(
            tuning_rows, out, "tuning-results", "PB-21 stage 2: the chosen hyperparameters",
            note="Randomised search over the spaces in `ml/pipelines.py`, scored on cross-validated AUC.",
        )["md"]
    )
    written.append(
        reporting.write_table(
            gaps, out, "feature-set-gap", "PB-21: what the deployable sets give up to the full benchmark",
            note=(
                "The `full` set adds FICO and four other credit-bureau fields that have no Maldivian source. "
                "The gap is the measured cost, in AUC, of not having a credit bureau."
            ),
        )["md"]
    )
    written.append(
        confusion_document(
            comparison, out / "confusion-matrices.md", "PB-21: confusion matrices",
            "Out-of-fold predictions on the development set, each at its own best-F1 threshold.",
        )
    )

    holdout_rows = pd.DataFrame(
        [
            {"measured on": "whole holdout", **final["metrics"]},
            {"measured on": "business-purpose loans only", **final["business_metrics"]},
        ]
    )
    written.append(
        reporting.write_table(
            holdout_rows, out, "holdout-metrics",
            f"PB-22: holdout evaluation of {pipelines.MODEL_LABELS[chosen['model']]} on the {chosen['feature set']} set",
            note=(
                "Scored once, after the model, its hyperparameters, its threshold and the grade cut-offs were "
                "all settled on the development set."
            ),
        )["md"]
    )
    written.append(
        reporting.write_table(
            final["grades"], out, "grade-bands-holdout", "PB-22: risk grades on the holdout",
            note=(
                "Cut-offs were worked out from the development set's out-of-fold probabilities and rounded to "
                "the nearest half a percentage point; they are saved with the model and never recomputed."
            ),
            percent=percent_share,
        )["md"]
    )
    written.append(
        reporting.write_table(
            final["dev_grades"], out, "grade-bands-development", "PB-22: the same grades on the development set",
            note="Where the cut-offs came from, for comparison with the holdout table.",
            percent=percent_share,
        )["md"]
    )
    written.append(
        reporting.write_table(
            final["reliability"], out, "calibration-holdout",
            "PB-22: do the probabilities mean what they say?",
            note=(
                "The holdout in ten equal slices by predicted probability. Class weighting inflates the raw "
                "scores, so they are passed through an isotonic curve fitted on the development set's "
                "out-of-fold predictions; `difference` is what is left over. Brier score "
                f"{final['brier']['before calibration']:.4f} before calibration, "
                f"{final['brier']['after calibration']:.4f} after, against "
                f"{final['brier']['always predicting the base rate']:.4f} for always predicting the "
                "population default rate (lower is better)."
            ),
            percent=["lowest_predicted", "highest_predicted", "mean_predicted", "observed", "difference"],
        )["md"]
    )
    written.append(
        reporting.write_table(
            shap_summary, out, "shap-global", "PB-23: global SHAP summary, with the economics check",
            note=(
                "Mean absolute SHAP is how much each feature moves a prediction on average. `measured "
                "direction` is the sign of the rank correlation between the feature's value and its SHAP "
                "contribution in this fitted model; `expected direction` is what credit economics says it "
                "should be (`ml/phrases.py`). Where the two disagree, or the relationship is too weak, the "
                "platform shows the feature's neutral phrase instead of a claim about the application."
            ),
            percent=["share of total"],
        )["md"]
    )

    scored, rows = example_explanations(
        model=model, X_holdout=split.X_holdout, y_holdout=split.y_holdout,
        proba=final["holdout_proba"], grades=evaluate.assign_grades(final["holdout_proba"], final["cutoffs"]),
        seed=args.seed,
    )
    if scored:
        written.append(
            explanations_document(
                scored, rows, out / "example-explanations.md",
                "One holdout application per grade, scored and explained by the saved model exactly as the "
                "Flask service will (PB-24). `size` is the SHAP contribution in log-odds and `share` is how "
                "much of this application's total movement that factor accounts for.",
            )
        )

    recommendation = pd.DataFrame(
        [
            {
                "production model": pipelines.MODEL_LABELS[chosen["model"]],
                "feature set": chosen["feature set"],
                "imbalance handling": pipelines.BALANCE_LABELS[chosen["balance"]],
                "cv auc": chosen["cv auc"],
                "holdout auc": final["metrics"]["auc"],
                "holdout f1": final["metrics"]["f1"],
                "decision threshold": final["threshold"],
                "saved version": args.version,
            }
        ]
    )
    written.append(
        reporting.write_table(
            recommendation, out, "recommendation", "PB-21: the recommended production model",
            note=(
                "Chosen on cross-validated AUC among the feature sets our own form can fill in. The `full` "
                "set is excluded by rule, not by score: see `feature-set-gap.md` for what that costs."
            ),
        )["md"]
    )

    if not args.no_figures:
        written += write_figures(
            figures=figures, comparison=comparison, imbalance_table=imbalance_table, chosen=chosen,
            tuned=tuned, final=final, shap_values=shap_values, shap_summary=shap_summary,
            split=split, scored=scored,
        )

    # The run log is not written here: main() writes it once this function has returned, so
    # that the report stage it is timing has actually finished by then.
    return [Path(p) for p in written]


def write_figures(*, figures, comparison, imbalance_table, chosen, tuned, final, shap_values, shap_summary, split, scored):
    """Draw every chart. Imported here so matplotlib is only needed by a training run."""
    from ml import charts

    chosen_auc = float(chosen["cv auc"])
    written = [
        charts.model_comparison(
            comparison, figures, "PB-21-model-comparison", FEATURE_SET_ORDER,
            pipelines.MODEL_LABELS, chosen_auc=chosen_auc,
        ),
        charts.imbalance_comparison(
            imbalance_table, figures, "PB-21-imbalance", pipelines.MODEL_LABELS,
            pipelines.MODEL_NAMES, FEATURE_SET_ORDER, chosen_auc=chosen_auc,
        ),
    ]
    best_set = chosen["feature set"]
    curves = {
        pipelines.MODEL_LABELS[name]: (split.y_dev, result["out_of_fold"])
        for (name, feature_set), result in tuned.items()
        if feature_set == best_set
    }
    written.append(
        charts.roc(
            curves, figures, "PB-21-roc-out-of-fold",
            f"Out-of-fold ROC curves on the {best_set} set",
            "Development set only, each loan scored by a model that never saw it.",
        )
    )
    written.append(
        charts.roc(
            {"Holdout": (split.y_holdout, final["holdout_proba"])}, figures, "PB-22-holdout-roc",
            f"{pipelines.MODEL_LABELS[chosen['model']]} on the untouched holdout",
            f"AUC {final['metrics']['auc']:.4f} over {final['metrics']['loans']:,} loans, scored once.",
        )
    )
    written.append(
        charts.grade_bands(
            final["grades"], figures, "PB-22-grade-bands",
            "The default rate has to climb from A to E for the grades to mean anything.",
        )
    )
    written.append(
        charts.calibration(
            final["reliability"], figures, "PB-22-calibration",
            "Holdout loans in ten slices by predicted probability, after the isotonic calibration.",
        )
    )
    # The two SHAP figures show the same numbers at different grain, which is worth saying on
    # the figures themselves: the importance chart sums a feature's encoded columns back
    # together, the beeswarm keeps them apart, and that alone changes the order.
    categories = ", ".join(
        f'"{phrases.PHRASES[feature].label}" is '
        f"{len([c for c in shap_values.encoded.columns if c.startswith(f'{feature}_')])} columns added up"
        for feature in d.CATEGORICAL_FEATURES
        if feature in shap_values.features
    )
    disagreeing = shap_summary.loc[~shap_summary["agrees with economics"], "feature"]
    footnote = "  ".join(
        f"{phrases.PHRASES[f].label} ({f}): {phrases.DIRECTION_CAVEATS[f]}"
        for f in disagreeing
        if f in phrases.DIRECTION_CAVEATS
    )
    written.append(
        charts.shap_importance(
            shap_summary, figures, "PB-23-shap-importance",
            "Averaged over the holdout, with each feature's encoded columns summed back together:\n"
            f"{categories}.",
            footnote=footnote or None,
        )
    )
    written.append(
        charts.shap_beeswarm(
            shap_values, figures, "PB-23-shap-summary",
            "One dot per loan per column; red is a high value for that column. The order differs from\n"
            "the importance chart because each column is shown on its own rather than summed into its feature.",
            labels=explain.encoded_labels(shap_values.encoded.columns, shap_values.features),
        )
    )
    if scored:
        worst = max(scored, key=lambda entry: entry["probability_of_default"])
        written.append(
            charts.application_factors(
                worst["top_factors"], figures, "PB-23-example-factors",
                f"One application: grade {worst['grade']}, "
                f"{worst['probability_of_default'] * 100:.1f}% chance of default",
                "The factors the platform shows the borrower, in the order it shows them.",
            )
        )
    return written


if __name__ == "__main__":
    raise SystemExit(main())
