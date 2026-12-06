"""Do the installed libraries match the ones each model was trained with? (PB-67)

A saved scikit-learn or XGBoost model is a pickle of the library's own objects. Loaded by a
different version it usually still works, but it can score slightly differently or, after a
bigger jump, fail to load at all, and nothing says so. Each model's `metadata.json` records the
versions it was trained with (`training.libraries`), so the service compares them with what is
installed when it starts, logs one clear warning if they differ, and shows both on `/health`.

The three libraries checked are the ones whose objects are inside `pipeline.joblib`. The
installed versions are read from the package metadata (`importlib.metadata`), which doesn't
import the libraries themselves.
"""

import json
import platform
from importlib import metadata as package_metadata
from pathlib import Path

from ml.version import METADATA_FILE, version_dir

CHECKED = ("scikit-learn", "xgboost", "numpy")


def installed_versions(packages=CHECKED):
    """{package: installed version}, None for one that isn't installed."""
    found = {}
    for package in packages:
        try:
            found[package] = package_metadata.version(package)
        except package_metadata.PackageNotFoundError:
            found[package] = None
    return found


def recorded_versions(version, root):
    """The versions a saved model records for the checked libraries and Python, or None."""
    file = version_dir(version, root) / METADATA_FILE
    if version is None or not Path(file).exists():
        return None
    libraries = json.loads(Path(file).read_text(encoding="utf-8")).get("training", {}).get("libraries", {})
    return {name: libraries.get(name) for name in (*CHECKED, "python")}


def report(models):
    """What `/health` shows, and the mismatches to warn about.

    `models` maps a family name to `(version, root)`. A model with no metadata is left out:
    whether it loads is reported separately.
    """
    installed = {**installed_versions(), "python": platform.python_version()}
    recorded = {}
    mismatches = []
    for family, (version, root) in models.items():
        versions = recorded_versions(version, root)
        if versions is None:
            continue
        recorded[family] = versions
        for package in CHECKED:
            if versions.get(package) != installed[package]:
                mismatches.append(f"{family} model: {package} {versions.get(package)} recorded, {installed[package]} installed")
    return {"installed": installed, "models": recorded, "match": not mismatches}, mismatches
