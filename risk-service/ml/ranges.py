"""The range of values the model was trained on, and a check against it (PB-24).

The model can only be trusted near the applications it learned from. A request the training
data never resembled still gets a probability, because a tree model always answers, but that
answer is an extrapolation and the administrator should know. Three things count as outside
the training range:

- **A value the training data never had**, for a feature with only a handful of distinct
  values. `term_months` is the case that matters: LendingClub loans are only 36 or 60 months,
  while our form offers 3 to 60 (docs/decisions.md, 18 Nov 2026).
- **A number beyond the bulk of the training data**: below its 0.5th or above its 99.5th
  percentile. Percentiles rather than the minimum and maximum, because a handful of extreme
  LendingClub loans (a dti of 999, 90 open accounts) would otherwise make almost anything
  look "inside the range".
- **A sparse category**: one that held under 1% of the training loans. Family housing, the
  commonest Maldivian answer, maps to LendingClub's `OTHER`, which is one of these (PB-12).

The numbers are worked out once, from the **development set only** (the holdout stays
untouched, as everywhere else in the pipeline), by `python -m ml.ranges`, and saved next to
the model as `models/v<version>/training_ranges.json`. The Flask service reads that file; it
never needs the 300 MB training data. The flags change no score and no grade: they are shown
to the administrator beside them.
"""

import argparse
import json
from pathlib import Path

# Both models' categories (LendingClub and, from PB-66, the business-loan model): the names never
# overlap, so the LendingClub model is prepared and explained exactly as before.
from ml.dataset import ALL_CATEGORICAL_FEATURES as CATEGORICAL_FEATURES
from ml.version import MODEL_DIR, VERSION, version_dir

RANGES_FILE = "training_ranges.json"

# The bulk of the training data: anything outside the middle 99% is flagged.
LOWER_QUANTILE = 0.005
UPPER_QUANTILE = 0.995

# A feature with this many distinct values or fewer is checked value by value instead.
MAX_DISTINCT_VALUES = 5

# A category holding less than this share of the training loans is too sparse to trust.
SPARSE_SHARE = 0.01


def feature_ranges(X, features, lower=LOWER_QUANTILE, upper=UPPER_QUANTILE):
    """The training range of every feature in `features`, as plain JSON-ready values."""
    numeric, categorical = {}, {}
    for feature in features:
        column = X[feature].dropna()
        if feature in CATEGORICAL_FEATURES:
            shares = column.astype(str).value_counts(normalize=True).sort_index()
            categorical[feature] = {str(k): round(float(v), 6) for k, v in shares.items()}
            continue
        entry = {
            "low": float(column.quantile(lower)),
            "high": float(column.quantile(upper)),
            "min": float(column.min()),
            "max": float(column.max()),
        }
        distinct = sorted(column.unique().tolist())
        if len(distinct) <= MAX_DISTINCT_VALUES:
            entry["values"] = [_number(v) for v in distinct]
        numeric[feature] = entry
    return {
        "quantiles": [lower, upper],
        "sparse_share": SPARSE_SHARE,
        "numeric": numeric,
        "categorical": categorical,
    }


def _number(value):
    """36.0 -> 36, so the file and the messages read naturally."""
    value = float(value)
    return int(value) if value.is_integer() else value


def _plain(value):
    return f"{_number(value):g}" if isinstance(value, (int, float)) else str(value)


def check(features, ranges):
    """Every way `features` (one application, as a dict) falls outside `ranges`.

    Returns a list of `{feature, value, reason}`, empty when the application is inside the
    training range everywhere. A category listed under `pooled` (a group of rare categories the
    model treats as one, PB-66) is always flagged, with the reason saved there; ranges without
    that key, such as the LendingClub model's, are checked exactly as before. A missing value is not flagged: the model was trained with gaps
    and has its own "was missing" indicators.
    """
    flags = []
    for feature, value in features.items():
        if value is None:
            continue
        if feature in ranges.get("numeric", {}):
            entry = ranges["numeric"][feature]
            if "values" in entry:
                if _number(value) not in entry["values"]:
                    seen = " and ".join(_plain(v) for v in entry["values"])
                    flags.append(_flag(feature, value, f"The model was only trained on {seen}."))
            elif value < entry["low"]:
                flags.append(_flag(feature, value, f"Below the training range (0.5th percentile {entry['low']:.4g})."))
            elif value > entry["high"]:
                flags.append(_flag(feature, value, f"Above the training range (99.5th percentile {entry['high']:.4g})."))
        elif feature in ranges.get("categorical", {}):
            share = ranges["categorical"][feature].get(str(value), 0.0)
            pooled = ranges.get("pooled", {}).get(feature, {}).get(str(value))
            if pooled:
                # A category made of rare ones (PB-66's less_common sectors): rare by construction,
                # however many loans the pool holds in total.
                flags.append(_flag(feature, value, pooled["reason"]))
            elif share == 0.0:
                flags.append(_flag(feature, value, "A category the model never saw in training."))
            elif share < ranges.get("sparse_share", SPARSE_SHARE):
                flags.append(_flag(feature, value, f"Few training loans in this category ({share:.1%}), so the model knows little about it."))
    return flags


def _flag(feature, value, reason):
    return {"feature": feature, "value": _number(value) if isinstance(value, (int, float)) else value, "reason": reason}


def path(version=VERSION, root=MODEL_DIR):
    return version_dir(version, root) / RANGES_FILE


def load(version=VERSION, root=MODEL_DIR):
    """The saved ranges for a model version, or None when they have not been written."""
    file = path(version, root)
    if not file.exists():
        return None
    return json.loads(file.read_text(encoding="utf-8"))


def write(ranges, version=VERSION, root=MODEL_DIR, extra=None):
    file = path(version, root)
    payload = {"version": version, **(extra or {}), **ranges}
    file.write_text(json.dumps(payload, indent=2) + "\n", encoding="utf-8")
    return file


def main(argv=None):
    """`python -m ml.ranges`: work out the ranges for the committed model and save them."""
    parser = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    parser.add_argument("--version", default=VERSION)
    args = parser.parse_args(argv)

    # Imported here so that the Flask service, which only reads the file, never loads the
    # training code.
    from ml import evaluate
    from ml.train import load_population

    metadata = json.loads((version_dir(args.version) / "metadata.json").read_text(encoding="utf-8"))
    training = metadata["training"]
    X, y, _ = load_population()
    split = evaluate.split_holdout(X, y, evaluate.HOLDOUT_FRACTION, training["seed"])
    if len(split.X_dev) != training["development_rows"]:
        raise SystemExit(
            f"the development set has {len(split.X_dev)} rows, but model {args.version} was trained "
            f"on {training['development_rows']}: the data or the split has changed"
        )
    ranges = feature_ranges(split.X_dev, metadata["features"])
    file = write(ranges, args.version, extra={
        "population": "development set (the holdout is excluded)",
        "rows": len(split.X_dev),
    })
    print(f"Wrote {Path(file).relative_to(MODEL_DIR.parent)}")


if __name__ == "__main__":
    main()
