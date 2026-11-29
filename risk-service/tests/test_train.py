"""Tests for the training run's own decisions (PB-21, ml/train.py).

Not the training itself - that needs the dataset and hours of CPU - but the choices the run
makes: what the command line means, which candidates get tried, which model is recommended,
and how the benchmark gap is worked out. Those are the parts a wrong answer would quietly
spoil, so they are tested on their own.
"""

import pandas as pd
import pytest

from ml import pipelines, train


# --- Command line ---------------------------------------------------------------------


def test_the_full_run_writes_to_the_results_folder_and_the_model_folder():
    """TC-21-27: `--full` writes where the repository expects, with the full search."""
    args = train.parse_args(["--full"])

    assert args.fraction == 1.0
    assert args.mode == "full"
    assert args.out == train.REPORTS
    assert args.model_dir == train.ROOT / "models"
    assert args.scale == 1.0


def test_a_sample_run_cannot_overwrite_the_real_results_or_the_real_model():
    """TC-21-28: a quick check must never replace the committed model or the real tables."""
    args = train.parse_args(["--sample", "0.05"])

    assert args.fraction == 0.05
    assert args.out == train.REPORTS / "sample-run"
    assert args.model_dir == train.REPORTS / "sample-run" / "model"
    assert args.out != train.REPORTS
    assert args.scale < 1.0  # a smaller search, so the check stays quick


@pytest.mark.parametrize(
    "argv, message",
    [
        ([], "one of the arguments"),  # blank: neither size given
        (["--full", "--sample", "0.05"], "not allowed with"),  # invalid: both
        (["--sample", "0"], "between 0 and 1"),  # invalid: empty sample
        (["--sample", "1.5"], "between 0 and 1"),  # invalid: more than everything
        (["--sample", "-0.2"], "between 0 and 1"),  # invalid: negative
    ],
)
def test_a_run_that_makes_no_sense_is_refused(argv, message, capsys):
    """TC-21-29: the run stops at the command line rather than hours in."""
    with pytest.raises(SystemExit):
        train.parse_args(argv)

    assert message in capsys.readouterr().err


def test_the_search_size_can_be_set_by_hand():
    """TC-21-30: `--n-iter-scale` is how the search is widened or narrowed, on the record."""
    assert train.parse_args(["--full", "--n-iter-scale", "0.5"]).scale == 0.5


# --- Candidates -------------------------------------------------------------------------


def test_the_same_seed_always_tries_the_same_candidates():
    """TC-21-31: a resumed or repeated run must search the same space in the same order."""
    first = train.candidates_for("xgboost", 1.0, seed=42)
    again = train.candidates_for("xgboost", 1.0, seed=42)
    other = train.candidates_for("xgboost", 1.0, seed=7)

    assert first == again
    assert first != other


def test_the_search_is_scaled_down_but_never_to_nothing():
    """TC-21-32: a sample run still tries at least one candidate per model."""
    for model_name in pipelines.MODEL_NAMES:
        full = train.candidates_for(model_name, 1.0, 42)
        small = train.candidates_for(model_name, 0.4, 42)
        tiny = train.candidates_for(model_name, 0.001, 42)

        assert len(full) == pipelines.SEARCH_SIZES[model_name]
        assert 1 <= len(small) <= len(full)
        assert len(tiny) == 1


def test_the_smote_search_is_capped_because_each_of_its_fits_is_so_slow():
    """TC-21-57: a SMOTE fold costs about twenty-five times a class-weighted one, so an
    uncapped search under SMOTE would turn a three-hour run into a ten-hour one."""
    weighted = train.candidates_for("xgboost", 1.0, 42, "class_weight")
    resampled = train.candidates_for("xgboost", 1.0, 42, "smote")

    assert len(weighted) == pipelines.SEARCH_SIZES["xgboost"]
    assert len(resampled) == pipelines.SMOTE_SEARCH_CAP
    assert len(resampled) < len(weighted)
    # The cap applies to every model, including the cheap one.
    assert len(train.candidates_for("logistic_regression", 1.0, 42, "smote")) == pipelines.SMOTE_SEARCH_CAP
    # Scaling a sample run down still applies on top of the cap.
    assert len(train.candidates_for("xgboost", 0.4, 42, "smote")) < pipelines.SMOTE_SEARCH_CAP


def test_every_candidate_only_sets_parameters_the_model_has():
    """TC-21-33: a stray name would be silently ignored or would fail deep inside a fold."""
    for model_name in pipelines.MODEL_NAMES:
        allowed = set(pipelines.estimator(model_name, "class_weight", 5.6).get_params())
        for candidate in train.candidates_for(model_name, 1.0, 42):
            assert set(candidate) <= allowed, model_name


# --- Choosing the production model ------------------------------------------------------


def comparison_table():
    """A stand-in results table: the full set scores best, as it does in reality."""
    return pd.DataFrame(
        [
            {"model": "logistic_regression", "feature set": "deployable", "cv auc": 0.620},
            {"model": "random_forest", "feature set": "deployable", "cv auc": 0.624},
            {"model": "xgboost", "feature set": "deployable", "cv auc": 0.631},
            {"model": "logistic_regression", "feature set": "self_declared", "cv auc": 0.625},
            {"model": "random_forest", "feature set": "self_declared", "cv auc": 0.629},
            {"model": "xgboost", "feature set": "self_declared", "cv auc": 0.638},
            {"model": "logistic_regression", "feature set": "full", "cv auc": 0.690},
            {"model": "random_forest", "feature set": "full", "cv auc": 0.695},
            {"model": "xgboost", "feature set": "full", "cv auc": 0.702},
        ]
    )


def test_the_best_model_our_own_form_can_feed_is_recommended():
    """TC-21-34: the winner comes from the deployable sets, on cross-validated AUC."""
    chosen = train.recommend(comparison_table())

    assert chosen["model"] == "xgboost"
    assert chosen["feature set"] == "self_declared"
    assert chosen["cv auc"] == 0.638


def test_the_full_benchmark_can_never_be_recommended_however_well_it_scores():
    """TC-21-35: the full set needs FICO, which has no Maldivian source, so it is a
    benchmark by rule rather than a candidate that happened to lose."""
    table = comparison_table()
    table.loc[table["feature set"] == "full", "cv auc"] = 0.99

    chosen = train.recommend(table)

    assert chosen["feature set"] in train.PRODUCTION_FEATURE_SETS
    assert "full" not in train.PRODUCTION_FEATURE_SETS


def test_a_run_with_no_deployable_result_fails_rather_than_shipping_the_benchmark():
    """TC-21-36: blank case - nothing usable was trained."""
    only_benchmark = comparison_table().query("`feature set` == 'full'")

    with pytest.raises(RuntimeError, match="no deployable feature set"):
        train.recommend(only_benchmark)


def test_the_benchmark_gap_measures_what_having_no_credit_bureau_costs():
    """TC-21-37: the gap is the full set's AUC minus each deployable set's, per model."""
    gap = train.benchmark_gap(comparison_table(), "xgboost")

    assert gap["full benchmark auc"] == 0.702
    assert gap["deployable gap"] == pytest.approx(0.702 - 0.631)
    assert gap["self_declared gap"] == pytest.approx(0.702 - 0.638)
    assert gap["self_declared gap"] < gap["deployable gap"]  # the three answers close some of it


# --- Shape of the run -------------------------------------------------------------------


def test_the_three_feature_sets_are_the_ones_ml_dataset_defines():
    """TC-21-38: the run compares exactly the sets DATA.md documents, no more."""
    from ml import dataset as d

    assert set(train.FEATURE_SET_ORDER) == set(d.FEATURE_SETS)
    assert set(train.PRODUCTION_FEATURE_SETS) < set(train.FEATURE_SET_ORDER)
