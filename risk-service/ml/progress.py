"""Live progress for a training run: terminal bars and a file the browser can poll.

A full run takes hours, so it has to be watchable. Two things come out of this module:

- a **tqdm** bar per stage in the terminal, whose description names the model, feature set and
  fold it is on, with elapsed time and tqdm's own estimate;
- **reports/progress.json**, rewritten after every finished fit, which
  `reports/progress.html` reloads every ten seconds.

The estimate is not "fits done over fits left": a logistic regression fit takes under two
seconds and a SMOTE fit takes nearly two minutes, so counting fits equally would be useless.
Instead every finished fit is filed under its model-and-strategy pair, and the time left is
the sum over the remaining planned fits of the average time that *kind* of fit has taken,
falling back to the model average, then the overall average, for kinds not yet seen.

`progress.json` is written to a temporary file and moved into place, because the page may read
it at any moment and half a JSON file is worse than a stale one.
"""

import json
import time
from pathlib import Path

PROGRESS_FILE = "progress.json"

# Used for the estimate until a fit of that kind has actually finished, so the first minutes
# of a run show a sane number rather than "unknown". Seconds per fit, measured on the
# development PC at full size; being wrong here only affects the first few bars.
PRIOR_SECONDS = {
    "logistic_regression:class_weight": 2.0,
    "logistic_regression:smote": 110.0,
    "random_forest:class_weight": 22.0,
    "random_forest:smote": 130.0,
    "xgboost:class_weight": 6.0,
    "xgboost:smote": 115.0,
}


def _now():
    return time.monotonic()


class Progress:
    """Counts fits, keeps the running averages, and writes the page's data file."""

    def __init__(self, path, mode, stage_labels, quiet=False):
        self.path = Path(path)
        self.mode = mode
        self.stage_labels = dict(stage_labels)
        self.quiet = quiet
        self.started_wall = time.time()
        self.started = _now()
        self.planned = []  # dicts: stage, model, feature_set, balance
        self.done_count = 0
        self.durations = {}  # "model:balance" -> [seconds]
        self.finished = []  # one entry per finished combination
        self.stage = None
        self.current = {}
        self.complete = False
        self.note = ""

    # -- planning ----------------------------------------------------------------------

    def plan(self, units):
        """Register the fits a stage intends to run. `balance=None` means "not decided yet"."""
        self.planned.extend(units)
        self.write()

    def set_balance(self, stage, model, feature_set, balance):
        """Fill in a strategy that was unknown when the stage was planned."""
        for unit in self.planned:
            if unit["stage"] == stage and unit["model"] == model and unit["feature_set"] == feature_set:
                unit["balance"] = balance

    def skip(self, count):
        """Mark `count` planned fits as already accounted for, without timing them.

        Used when `--resume` reuses a checkpoint: the fits are not run, but the estimate has
        to move past them, because the time left is the sum over the planned fits that come
        after the ones already dealt with.
        """
        self.done_count = min(self.done_count + count, len(self.planned))
        self.write()

    # -- recording ---------------------------------------------------------------------

    def start_stage(self, stage, note=""):
        self.stage = stage
        self.note = note
        self.current = {}
        self.write()

    def fit_done(self, model, feature_set, balance, fold, folds, seconds, auc=None):
        """One fit finished: update the averages and rewrite the page's data file."""
        self.durations.setdefault(f"{model}:{balance}", []).append(seconds)
        self.done_count += 1
        self.current = {
            "stage": self.stage,
            "model": model,
            "feature_set": feature_set,
            "balance": balance,
            "fold": f"{fold}/{folds}",
            "last_fit_seconds": round(seconds, 1),
            "last_fold_auc": None if auc is None else round(float(auc), 4),
        }
        self.write()

    def combination_done(self, stage, model, feature_set, balance, cv_auc, seconds, extra=None):
        """A whole model/feature-set combination finished; it joins the page's table."""
        self.finished.append(
            {
                "stage": stage,
                "model": model,
                "feature_set": feature_set,
                "balance": balance,
                "cv_auc": None if cv_auc is None or cv_auc != cv_auc else round(float(cv_auc), 4),
                "seconds": round(seconds, 1),
                **(extra or {}),
            }
        )
        self.write()

    def finish(self, note=""):
        self.complete = True
        self.note = note or self.note
        self.current = {}
        self.write()

    # -- estimates ---------------------------------------------------------------------

    def _mean(self, key):
        times = self.durations.get(key)
        return sum(times) / len(times) if times else None

    def _model_mean(self, model):
        times = [t for key, values in self.durations.items() if key.startswith(f"{model}:") for t in values]
        return sum(times) / len(times) if times else None

    def _overall_mean(self):
        times = [t for values in self.durations.values() for t in values]
        return sum(times) / len(times) if times else None

    def _estimate_one(self, model, balance):
        """How long one planned fit of this kind should take.

        The prior for the exact kind beats the average over the model's other kinds: a SMOTE
        fit takes roughly twenty times a class-weighted one, so averaging the two together
        would make the estimate wildly optimistic for every SMOTE fit still to come. Once a
        fit of that kind has actually been timed, the measurement replaces the prior.
        """
        key = f"{model}:{balance}"
        return (
            self._mean(key)
            or PRIOR_SECONDS.get(key)
            or self._model_mean(model)
            or self._overall_mean()
            or 10.0
        )

    def seconds_left(self):
        """Sum of the expected time of every planned fit that has not run yet."""
        remaining = self.planned[self.done_count:]
        return sum(self._estimate_one(u["model"], u["balance"] or "class_weight") for u in remaining)

    # -- output ------------------------------------------------------------------------

    def snapshot(self):
        elapsed = _now() - self.started
        total = len(self.planned)
        left = 0.0 if self.complete else self.seconds_left()
        return {
            "mode": self.mode,
            "started_at": self.started_wall,
            "updated_at": time.time(),
            "elapsed_seconds": round(elapsed, 1),
            "eta_seconds": round(left, 1),
            "fits_done": self.done_count,
            "fits_planned": total,
            "percent": round(100 * self.done_count / total, 1) if total else 0.0,
            "stage": self.stage,
            "stage_label": self.stage_labels.get(self.stage, self.stage),
            "stages": [{"name": name, "label": label} for name, label in self.stage_labels.items()],
            "note": self.note,
            "current": self.current,
            "finished": self.finished,
            "mean_fit_seconds": {key: round(sum(v) / len(v), 1) for key, v in sorted(self.durations.items())},
            "complete": self.complete,
        }

    def write(self):
        """Update the file the page polls. Never raises.

        A training run is hours of work and a progress file is a convenience, so nothing that
        happens here is allowed to end the run - not a locked file, not a full disk.
        """
        from ml.reporting import write_atomically

        try:
            write_atomically(self.path, json.dumps(self.snapshot(), indent=2) + "\n")
        except OSError:
            pass

    # -- terminal bar ------------------------------------------------------------------

    def bar(self, stage, total, label=None):
        """A tqdm bar for one stage. Returns a no-op stand-in when output is turned off."""
        if self.quiet:
            return _SilentBar()
        from tqdm import tqdm

        return tqdm(
            total=total,
            desc=label or self.stage_labels.get(stage, stage),
            unit="fit",
            dynamic_ncols=True,
            leave=True,
            # elapsed and remaining both shown, which is what a multi-hour run needs
            bar_format="{desc} |{bar}| {n_fmt}/{total_fmt} fits [{elapsed}<{remaining}] {postfix}",
        )


class _SilentBar:
    """Stands in for tqdm when progress output is turned off (tests, CI)."""

    def update(self, _n=1):
        pass

    def set_postfix_str(self, _text):
        pass

    def close(self):
        pass

    def __enter__(self):
        return self

    def __exit__(self, *_):
        return False


def units(stage, model, feature_set, balance, count):
    """`count` planned fits of one kind, for `Progress.plan`."""
    return [{"stage": stage, "model": model, "feature_set": feature_set, "balance": balance} for _ in range(count)]
