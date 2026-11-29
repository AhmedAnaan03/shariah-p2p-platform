"""Saving each finished step, so a long run survives a crash or a Windows update.

The full training run takes hours on one machine. Without checkpoints, a restart three hours
in means starting from nothing; with them, `python -m ml.train --full --resume` picks up from
the last finished step and only the step that was running is lost.

A checkpoint is one small JSON file per finished piece of work:

    reports/checkpoints/imbalance-xgboost-deployable-smote.json
    reports/checkpoints/tuning-random_forest-full.json        (grows, one entry per candidate)
    reports/checkpoints/oof-xgboost-self_declared.json

Resuming is only safe when the run is actually the same run. Every checkpoint folder stores a
**fingerprint** of the things that would change the answers - the sample size, the seed, the
number of folds, the search spaces and their sizes, the feature sets - and `--resume` refuses
to reuse checkpoints whose fingerprint does not match the current settings. Without that, a
widened search space would silently keep results from the narrower one and the reported
comparison would be a mixture of two different experiments.

Out-of-fold probability arrays are the one thing too big for JSON, so they go next to their
checkpoint as a `.npy` file.
"""

import hashlib
import json
import shutil
from pathlib import Path

import numpy as np

FINGERPRINT_FILE = "fingerprint.json"


def fingerprint(settings):
    """A short hash of everything that would invalidate a half-finished run."""
    text = json.dumps(settings, sort_keys=True, default=str)
    return hashlib.sha256(text.encode("utf-8")).hexdigest()[:16]


class Checkpoints:
    """Reads and writes the checkpoint folder for one run."""

    def __init__(self, folder, settings, resume=False):
        self.folder = Path(folder)
        self.fingerprint = fingerprint(settings)
        self.resume = resume
        self.reused = []
        self.discarded_reason = None
        self._prepare(settings)

    def _prepare(self, settings):
        stored = self.folder / FINGERPRINT_FILE
        existing = None
        if stored.exists():
            try:
                existing = json.loads(stored.read_text(encoding="utf-8")).get("fingerprint")
            except (ValueError, OSError):
                existing = None

        if not self.resume:
            # A fresh run must not mix its results with an older one's.
            if self.folder.exists():
                shutil.rmtree(self.folder)
        elif existing != self.fingerprint:
            self.discarded_reason = (
                "the settings changed since those checkpoints were written"
                if existing
                else "there are no checkpoints to resume from"
            )
            if self.folder.exists():
                shutil.rmtree(self.folder)

        self.folder.mkdir(parents=True, exist_ok=True)
        stored.write_text(
            json.dumps({"fingerprint": self.fingerprint, "settings": settings}, indent=2, default=str) + "\n",
            encoding="utf-8",
        )

    def path(self, name):
        return self.folder / f"{name}.json"

    def load(self, name):
        """A finished step's result, or None when it has not been done (or cannot be reused)."""
        if not self.resume:
            return None
        target = self.path(name)
        if not target.exists():
            return None
        try:
            payload = json.loads(target.read_text(encoding="utf-8"))
        except ValueError:
            return None  # a file half-written when the machine died
        if name not in self.reused:
            self.reused.append(name)
        return payload

    def save(self, name, payload):
        """Write a finished step.

        Written to a temporary file and moved into place, so a crash mid-write cannot leave a
        corrupt checkpoint that a later `--resume` would trust. A failure here costs the
        ability to resume that one step, which is not worth ending the run over, so it warns
        and carries on.
        """
        from ml.reporting import write_atomically

        target = self.path(name)
        try:
            write_atomically(target, json.dumps(payload, indent=2, default=_json_default) + "\n")
        except OSError as error:
            print(f"Warning: could not write the checkpoint {name} ({error}); --resume will redo this step.")
        return target

    def save_array(self, name, array):
        """Store an out-of-fold probability array beside its checkpoint.

        The name carries which candidate the predictions belong to, so a resumed run can only
        pick them up for that candidate. Without that, a crash in the gap between writing the
        array and writing the checkpoint that names the new best would leave a resumed run
        holding one candidate's predictions while believing they belong to another.
        """
        target = self.folder / f"{name}.npy"
        np.save(target, np.asarray(array))
        return target

    def load_array(self, name):
        target = self.folder / f"{name}.npy"
        return np.load(target) if target.exists() else None

    def drop_arrays(self, prefix, keep=None):
        """Delete the stored arrays starting with `prefix`, apart from `keep`.

        Each one is a probability per development loan - about 5 MB at full size - and only
        the current best candidate's is ever needed again."""
        for path in self.folder.glob(f"{prefix}*.npy"):
            if keep is None or path.name != f"{keep}.npy":
                path.unlink(missing_ok=True)


def _json_default(value):
    if isinstance(value, (np.integer,)):
        return int(value)
    if isinstance(value, (np.floating,)):
        return float(value)
    if isinstance(value, np.ndarray):
        return value.tolist()
    return str(value)
