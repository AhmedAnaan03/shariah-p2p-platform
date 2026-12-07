"""The two model families the service scores with, loaded when it starts (PB-67).

- `individual`: the LendingClub model (`models/v1.0.0`), for individual borrowers, through
  `POST /score`, exactly as before PB-67.
- `sme`: the business-loan model (`models/sme/v1.0.0`, PB-66), for SME requests, through
  `POST /score/sme`.

Each family is loaded on its own, so one that fails to load (a missing folder, a damaged file)
is logged and leaves the other scoring: an SME model problem never stops individuals being
scored. A family that failed at startup is tried again on its next request, so a model put
back in place is picked up without a restart, as the service did before PB-67.

Loads are cached for the process by version and folder: a model's files never change once
committed, and the tests build many apps that point at the same models.
"""

from functools import lru_cache
from pathlib import Path

from flask import current_app

FAMILIES = ("individual", "sme")


class ModelUnavailable(Exception):
    """The family's model could not be loaded; `POST` answers 503."""


@lru_cache(maxsize=8)
def _load(version, root):
    from ml import model as model_store
    from ml import ranges

    return model_store.load(version, root), ranges.load(version, root)


def _location(config, family):
    from app import model_locations

    version, root = model_locations(config)[family]
    return version, Path(root)


def load_all(app):
    """Load both families into the app; log, and carry on, if one can't be loaded."""
    cache = app.extensions.setdefault("risk_models", {})
    for family in FAMILIES:
        version, root = _location(app.config, family)
        try:
            cache[family] = _load(version, root)
        except Exception as error:  # noqa: BLE001 - any failure must leave the other family working
            app.logger.error("The %s model (version %s in %s) could not be loaded: %s", family, version, root, error)


def loaded(family, retry_errors=(Exception,)):
    """(model, training ranges) for `family`, loading it now if startup couldn't.

    Raises ModelUnavailable when it still can't be loaded. `retry_errors` are the failures
    that count as "unavailable"; anything else is a bug and propagates.
    """
    cache = current_app.extensions.setdefault("risk_models", {})
    if family not in cache:
        version, root = _location(current_app.config, family)
        try:
            cache[family] = _load(version, root)
        except retry_errors as error:
            current_app.logger.error("model could not be loaded: %s", error)
            raise ModelUnavailable(str(error)) from error
    return cache[family]


def status():
    """Each family's version and whether it is loaded, for `/health`."""
    cache = current_app.extensions.get("risk_models", {})
    return {
        family: {"version": _location(current_app.config, family)[0], "loaded": family in cache}
        for family in FAMILIES
    }
