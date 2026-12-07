"""The startup check that the installed libraries are the ones the models were trained with (PB-67)."""

import json
import logging

from app import create_app, environment
from ml.version import MODEL_DIR, SME_MODEL_DIR, SME_VERSION, VERSION


def _model(tmp_path, libraries):
    folder = tmp_path / "v9.9.9"
    folder.mkdir()
    (folder / "metadata.json").write_text(json.dumps({"training": {"libraries": libraries}}))
    return "9.9.9", tmp_path


def test_both_committed_models_record_the_checked_libraries():
    for version, root in ((VERSION, MODEL_DIR), (SME_VERSION, SME_MODEL_DIR)):
        recorded = environment.recorded_versions(version, root)
        assert recorded is not None
        assert all(recorded[package] for package in environment.CHECKED)


def test_matching_versions_report_a_match(tmp_path):
    installed = environment.installed_versions()
    shown, mismatches = environment.report({"sme": _model(tmp_path, installed)})
    assert mismatches == []
    assert shown["match"] is True
    assert shown["models"]["sme"]["xgboost"] == installed["xgboost"]


def test_a_different_version_is_named_in_the_warning(tmp_path):
    installed = environment.installed_versions()
    shown, mismatches = environment.report({"sme": _model(tmp_path, {**installed, "xgboost": "0.1.0"})})
    assert shown["match"] is False
    assert mismatches == [f"sme model: xgboost 0.1.0 recorded, {installed['xgboost']} installed"]


def test_a_model_without_metadata_is_left_out(tmp_path):
    shown, mismatches = environment.report({"sme": (None, tmp_path), "individual": ("1.2.3", tmp_path)})
    assert shown["models"] == {} and mismatches == []


def test_the_service_warns_at_startup_when_versions_differ(tmp_path, caplog):
    version, root = _model(tmp_path, {"scikit-learn": "0.0.1", "xgboost": "0.0.1", "numpy": "0.0.1"})
    with caplog.at_level(logging.WARNING):
        create_app({"TESTING": True, "SME_MODEL_VERSION": version, "SME_MODEL_ROOT": root})
    warnings = [r.getMessage() for r in caplog.records if r.levelno == logging.WARNING]
    assert any("sme model: xgboost 0.0.1 recorded" in w for w in warnings)


def test_no_warning_when_the_installed_versions_match(tmp_path, caplog):
    version, root = _model(tmp_path, environment.installed_versions())
    with caplog.at_level(logging.WARNING):
        create_app({"TESTING": True, "SME_MODEL_VERSION": version, "SME_MODEL_ROOT": root, "MODEL_VERSION": None})
    assert not [r for r in caplog.records if "Installed libraries differ" in r.getMessage()]


def test_health_shows_the_installed_and_recorded_versions(client):
    libraries = client.get("/health").get_json()["libraries"]
    assert set(libraries["installed"]) == {*environment.CHECKED, "python"}
    assert set(libraries["models"]) == {"individual", "sme"}
    assert isinstance(libraries["match"], bool)
