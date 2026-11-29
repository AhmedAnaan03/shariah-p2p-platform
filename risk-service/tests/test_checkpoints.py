"""Tests for resuming an interrupted run (PB-21, ml/checkpoints.py).

A full run takes hours, so `--resume` has to be trustworthy in both directions: it must pick
up work that really was finished, and it must refuse work from a run whose settings have
changed, because mixing two experiments would make the reported comparison meaningless.
"""

import json

import numpy as np

from ml import checkpoints as cp

SETTINGS = {"fraction": 1.0, "seed": 42, "folds": 5}


def test_a_finished_step_is_read_back_when_resuming(tmp_path):
    """TC-21-39: the whole point - finished work is not repeated."""
    first = cp.Checkpoints(tmp_path / "checkpoints", SETTINGS)
    first.save("imbalance-xgboost-deployable-smote", {"cv auc": 0.63})

    resumed = cp.Checkpoints(tmp_path / "checkpoints", SETTINGS, resume=True)

    assert resumed.load("imbalance-xgboost-deployable-smote") == {"cv auc": 0.63}
    assert resumed.load("a-step-that-never-ran") is None


def test_nothing_is_reused_unless_resuming_was_asked_for(tmp_path):
    """TC-21-40: a plain rerun starts clean, so old numbers cannot leak into new results."""
    first = cp.Checkpoints(tmp_path / "checkpoints", SETTINGS)
    first.save("tuning-xgboost-full", {"cv auc": 0.70})

    fresh = cp.Checkpoints(tmp_path / "checkpoints", SETTINGS)

    assert fresh.load("tuning-xgboost-full") is None
    assert not fresh.path("tuning-xgboost-full").exists()


def test_checkpoints_from_different_settings_are_thrown_away(tmp_path):
    """TC-21-41: invalid case - a widened search must not keep the narrow search's winners."""
    first = cp.Checkpoints(tmp_path / "checkpoints", SETTINGS)
    first.save("tuning-xgboost-full", {"cv auc": 0.70})

    changed = cp.Checkpoints(tmp_path / "checkpoints", {**SETTINGS, "seed": 7}, resume=True)

    assert changed.load("tuning-xgboost-full") is None
    assert "settings changed" in changed.discarded_reason


def test_resuming_with_nothing_to_resume_says_so(tmp_path):
    """TC-21-42: blank case - `--resume` on a first run is not an error."""
    store = cp.Checkpoints(tmp_path / "checkpoints", SETTINGS, resume=True)

    assert store.load("anything") is None
    assert "no checkpoints" in store.discarded_reason


def test_a_checkpoint_half_written_when_the_machine_died_is_ignored(tmp_path):
    """TC-21-43: a truncated file is treated as unfinished work, not trusted as a result."""
    store = cp.Checkpoints(tmp_path / "checkpoints", SETTINGS, resume=True)
    store.path("tuning-random_forest-deployable").write_text('{"candidates": [', encoding="utf-8")

    assert store.load("tuning-random_forest-deployable") is None


def test_a_checkpoint_is_only_visible_once_it_is_complete(tmp_path):
    """TC-21-44: saving writes to a temporary file first, so a crash cannot corrupt one."""
    store = cp.Checkpoints(tmp_path / "checkpoints", SETTINGS, resume=True)
    store.save("oof-xgboost-deployable", {"auc": 0.63})

    written = store.path("oof-xgboost-deployable")
    assert json.loads(written.read_text(encoding="utf-8")) == {"auc": 0.63}
    assert not list(written.parent.glob("*.tmp"))


def test_out_of_fold_predictions_are_stored_beside_their_checkpoint(tmp_path):
    """TC-21-45: too big for JSON, and needed to rebuild the tables without refitting."""
    store = cp.Checkpoints(tmp_path / "checkpoints", SETTINGS, resume=True)
    predictions = np.linspace(0, 1, 500)

    store.save_array("tuning-xgboost-deployable-oof-3", predictions)

    np.testing.assert_allclose(store.load_array("tuning-xgboost-deployable-oof-3"), predictions)
    assert store.load_array("never-saved") is None


def test_predictions_are_only_picked_up_for_the_candidate_they_belong_to(tmp_path):
    """TC-21-46: a crash between writing the predictions and recording the new best would
    otherwise leave a resumed run using one candidate's predictions for another."""
    store = cp.Checkpoints(tmp_path / "checkpoints", SETTINGS, resume=True)
    store.save_array("tuning-xgboost-deployable-oof-7", np.linspace(0, 1, 10))

    assert store.load_array("tuning-xgboost-deployable-oof-7") is not None
    assert store.load_array("tuning-xgboost-deployable-oof-2") is None  # a different candidate


def test_only_the_best_candidates_predictions_are_kept(tmp_path):
    """TC-21-47: each array is one probability per development loan, so the superseded ones
    are deleted rather than filling the disk during a long run."""
    store = cp.Checkpoints(tmp_path / "checkpoints", SETTINGS, resume=True)
    for index in (1, 4, 9):
        store.save_array(f"tuning-random_forest-full-oof-{index}", np.zeros(5))

    store.drop_arrays("tuning-random_forest-full-oof-", keep="tuning-random_forest-full-oof-9")

    assert store.load_array("tuning-random_forest-full-oof-9") is not None
    assert store.load_array("tuning-random_forest-full-oof-1") is None
    assert store.load_array("tuning-random_forest-full-oof-4") is None


def test_numpy_numbers_survive_being_written_as_json(tmp_path):
    """TC-21-48: fold AUCs come back from numpy, and must not break the checkpoint write."""
    store = cp.Checkpoints(tmp_path / "checkpoints", SETTINGS, resume=True)

    store.save("imbalance-xgboost-full-smote", {"auc": np.float64(0.63), "folds": np.int64(5)})

    assert store.load("imbalance-xgboost-full-smote") == {"auc": 0.63, "folds": 5}


def test_the_fingerprint_changes_only_when_the_answers_would(tmp_path):
    """TC-21-49: the same settings in a different order are the same run."""
    assert cp.fingerprint({"a": 1, "b": 2}) == cp.fingerprint({"b": 2, "a": 1})
    assert cp.fingerprint({"a": 1}) != cp.fingerprint({"a": 2})
