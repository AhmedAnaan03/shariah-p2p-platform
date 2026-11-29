"""Tests for the progress file behind the live page (PB-21, ml/progress.py).

`reports/progress.html` reloads `progress.json` every ten seconds while the run is going, so
the file has to be valid JSON at every instant and the estimate has to mean something.
"""

import json

import pytest

from ml import progress as progress_module

STAGES = {"imbalance": "Stage 1", "tuning": "Stage 2"}


def tracker(tmp_path, mode="full"):
    return progress_module.Progress(tmp_path / "progress.json", mode, STAGES, quiet=True)


def read(tmp_path):
    return json.loads((tmp_path / "progress.json").read_text(encoding="utf-8"))


def test_the_page_can_read_the_file_before_anything_has_finished(tmp_path):
    """TC-21-60: blank case - the page opened before the first fit still renders."""
    progress = tracker(tmp_path)
    progress.plan(progress_module.units("imbalance", "xgboost", "deployable", "class_weight", 5))

    data = read(tmp_path)
    assert data["fits_done"] == 0
    assert data["fits_planned"] == 5
    assert data["percent"] == 0.0
    assert data["finished"] == []
    assert data["complete"] is False


def test_every_finished_fit_updates_the_file(tmp_path):
    """TC-21-61: the file is rewritten after each fit, which is what the page polls."""
    progress = tracker(tmp_path)
    progress.plan(progress_module.units("imbalance", "xgboost", "deployable", "class_weight", 4))
    progress.start_stage("imbalance")

    progress.fit_done("xgboost", "deployable", "class_weight", 1, 4, seconds=3.0, auc=0.63)

    data = read(tmp_path)
    assert data["fits_done"] == 1
    assert data["percent"] == 25.0
    assert data["stage_label"] == "Stage 1"
    assert data["current"]["fold"] == "1/4"
    assert data["current"]["last_fold_auc"] == 0.63
    assert data["current"]["model"] == "xgboost"


def test_the_estimate_uses_how_long_that_kind_of_fit_really_takes(tmp_path):
    """TC-21-62: a SMOTE fit takes far longer than a plain one, so counting fits equally
    would make the estimate useless."""
    progress = tracker(tmp_path)
    progress.plan(progress_module.units("imbalance", "xgboost", "deployable", "class_weight", 1))
    progress.plan(progress_module.units("imbalance", "xgboost", "deployable", "smote", 2))

    progress.fit_done("xgboost", "deployable", "class_weight", 1, 1, seconds=4.0)

    # Two SMOTE fits are left, and none has been timed yet, so the prior is used.
    assert progress.seconds_left() == pytest.approx(2 * progress_module.PRIOR_SECONDS["xgboost:smote"])

    progress.fit_done("xgboost", "deployable", "smote", 1, 2, seconds=60.0)
    assert progress.seconds_left() == pytest.approx(60.0)  # one left, now measured


def test_a_finished_combination_joins_the_table_on_the_page(tmp_path):
    """TC-21-63: the page's table is the record of what has been settled so far."""
    progress = tracker(tmp_path)
    progress.plan(progress_module.units("imbalance", "random_forest", "full", "smote", 5))
    progress.start_stage("imbalance")

    progress.combination_done("imbalance", "random_forest", "full", "smote", 0.6498, 123.4)

    row = read(tmp_path)["finished"][0]
    assert row == {
        "stage": "imbalance", "model": "random_forest", "feature_set": "full",
        "balance": "smote", "cv_auc": 0.6498, "seconds": 123.4,
    }


def test_resumed_work_moves_the_estimate_past_it(tmp_path):
    """TC-21-64: fits that a resumed run skips must not be counted as still to do."""
    progress = tracker(tmp_path)
    progress.plan(progress_module.units("imbalance", "xgboost", "deployable", "class_weight", 10))

    progress.skip(6)

    assert read(tmp_path)["fits_done"] == 6
    assert read(tmp_path)["percent"] == 60.0


def test_skipping_can_never_run_past_the_end(tmp_path):
    """TC-21-65: invalid case - more checkpoints than planned fits does not break the page."""
    progress = tracker(tmp_path)
    progress.plan(progress_module.units("imbalance", "xgboost", "deployable", "class_weight", 3))

    progress.skip(99)

    assert read(tmp_path)["fits_done"] == 3
    assert read(tmp_path)["percent"] == 100.0


def test_a_finished_run_says_so_and_stops_estimating(tmp_path):
    """TC-21-66: the page shows "finished" rather than a time remaining."""
    progress = tracker(tmp_path)
    progress.plan(progress_module.units("tuning", "xgboost", "full", "class_weight", 2))
    progress.finish("done in 3 h")

    data = read(tmp_path)
    assert data["complete"] is True
    assert data["eta_seconds"] == 0.0
    assert data["note"] == "done in 3 h"


def test_the_file_is_never_left_half_written(tmp_path):
    """TC-21-67: the page polls while the run writes, so the file is swapped in atomically."""
    progress = tracker(tmp_path)
    progress.plan(progress_module.units("tuning", "xgboost", "full", "smote", 2))

    for fold in (1, 2):
        progress.fit_done("xgboost", "full", "smote", fold, 2, seconds=1.0)
        json.loads((tmp_path / "progress.json").read_text(encoding="utf-8"))  # always valid

    assert not list(tmp_path.glob("*.tmp"))


def test_the_run_survives_the_progress_file_being_held_open(tmp_path):
    """TC-21-69: Windows refuses to replace a file another process has open, and the progress
    page served by `python -m http.server` opens this one every ten seconds. Watching a run
    must not be able to kill it."""
    progress = tracker(tmp_path)
    progress.plan(progress_module.units("tuning", "xgboost", "full", "class_weight", 2))

    with open(tmp_path / "progress.json", "r", encoding="utf-8"):  # as the web server holds it
        progress.fit_done("xgboost", "full", "class_weight", 1, 2, seconds=2.0, auc=0.64)

    assert read(tmp_path)["fits_done"] == 1
    assert not list(tmp_path.glob("*.tmp"))


def test_progress_never_raises_even_when_it_cannot_be_written(tmp_path, monkeypatch):
    """TC-21-70: hours of training are not worth losing to a full disk or a locked file."""
    progress = tracker(tmp_path)
    progress.plan(progress_module.units("tuning", "xgboost", "full", "class_weight", 1))

    def refuse(*_args, **_kwargs):
        raise OSError("disk full")

    monkeypatch.setattr("ml.reporting.write_atomically", refuse)
    progress.fit_done("xgboost", "full", "class_weight", 1, 1, seconds=1.0)  # must not raise

    assert progress.done_count == 1


def test_a_fold_auc_that_could_not_be_measured_is_stored_as_null(tmp_path):
    """TC-21-68: a fold with one class gives NaN, which is not valid JSON."""
    progress = tracker(tmp_path)
    progress.plan(progress_module.units("imbalance", "xgboost", "full", "smote", 1))

    progress.combination_done("imbalance", "xgboost", "full", "smote", float("nan"), 10.0)

    assert read(tmp_path)["finished"][0]["cv_auc"] is None
