# risk-service/: Flask risk-scoring service

A separate Python service that trains the credit-risk model, scores an application and
explains the score in plain language. The Laravel web app calls it over REST.

It has a health check, the prepared training data (PB-12), the training pipeline
(PB-21 to PB-23), the trained model it produced, and the scoring endpoint that serves it,
`POST /score` (PB-24; contract in [`docs/api.md`](../docs/api.md)). The dataset, its licence and how to download it are in [`DATA.md`](DATA.md); the
results of the training run are in [`reports/`](reports/README.md).

## Requirements

| Tool | Version | macOS install |
|---|---|---|
| Python | 3.12 | [python.org](https://www.python.org/downloads/) or `brew install python@3.12` |
| OpenMP runtime | any | `brew install libomp` (XGBoost needs it on macOS and will not import without it) |

## First-time setup

```sh
cd risk-service
python3.12 -m venv .venv
source .venv/bin/activate
pip install -r requirements-dev.txt     # runtime libraries plus pytest
```

`requirements.txt` holds the runtime libraries, pinned to exact versions.
`requirements-dev.txt` adds the test tools on top. `requirements-train.txt` adds the charting
and progress-bar libraries needed to train the model, and `requirements-notebook.txt` adds the
Kaggle CLI and JupyterLab, needed only to download the data and run the exploration notebook.
CI installs `requirements-dev.txt` only: it runs the tests, it never trains.

On Windows the virtual environment is created with the `py` launcher
(`py -3.12 -m venv .venv`) and activated with `.venv\Scripts\activate`. If PowerShell refuses
to run the activation script, allow signed local scripts for your account once with
`Set-ExecutionPolicy -ExecutionPolicy RemoteSigned -Scope CurrentUser`, or call
`.venv\Scripts\python.exe` directly without activating.

## Training data

The model is trained on LendingClub's public loan data (CC0). It is not in the repository:
see [`DATA.md`](DATA.md) to download it into `data/raw/` and run `python -m ml.prepare`,
which converts it to Parquet. The exploration notebook is `notebooks/PB-12-eda.ipynb`.

## Training the model (PB-21 to PB-23)

```sh
pip install -r requirements-train.txt
python -m ml.train --sample 0.05     # a few minutes: checks the whole path works
python -m ml.train --full            # the real run, a few hours
python -m ml.train --full --resume   # carry on after a crash or a restart
```

The run splits off an untouched holdout, compares logistic regression, a random forest and
XGBoost over the three feature sets with the imbalance handled inside the folds, recommends a
production model, evaluates it once on the holdout, fixes the A-E grade cut-offs, saves the
model and explains it with SHAP. Every table, figure and a run log go to
[`reports/`](reports/README.md), and the model to `models/`.

While it runs it prints a progress bar per stage and rewrites `reports/progress.json` after
every fit. To watch it in a browser, from a second terminal:

```sh
python -m http.server 8000 --directory reports
```

then open <http://localhost:8000/progress.html>.

## The trained model

`models/v<version>/` holds `pipeline.joblib` (the fitted preparation steps and the model) and
`metadata.json` (the decision threshold, the grade cut-offs, the plain-language phrase map,
the measured metrics and how it was trained). Both are committed and under 20 MB, so a clone
can score an application with no download step:

```python
from ml import model

risk = model.load()
risk.version                      # "1.0.0"
model.score_applications(risk, [application])
# [{"probability_of_default": 0.1832, "grade": "C", "flagged": False,
#   "model_version": "1.0.0", "top_factors": [{"label": ..., "direction": "raises", ...}]}]
```

The shape of each result is what the web app's `risk_scores` table stores. Because the file
is a pickle, it only loads against the pinned library versions - which is why
`tests/test_model_artifact.py` loads it in CI on Linux.

## Running locally

The service only needs the runtime requirements (`pip install -r requirements.txt`). The
training extras are not needed to score. It reads its shared secret from `risk-service/.env`:

```sh
cp .env.example .env        # then set RISK_SERVICE_KEY, the same value as in web/.env
bin/serve                   # flask --app app run --port 5001, from this folder
curl http://localhost:5001/health
```

```json
{"model_version":"1.0.0","service":"risk-service","service_version":"0.1.0","status":"ok"}
```

`composer dev` in `web/` runs `bin/serve` together with the web server, the queue worker and the
scheduler, so one command starts everything.

Port 5001 is used because macOS's AirPlay Receiver already listens on Flask's default 5000.

`model_version` is the version of the model committed in this checkout (PB-22), so the web
app can tell which model produced a score. It is `null` only when no model has been trained.
Setting `MODEL_VERSION` in the environment overrides it, for pointing a running service at a
different version: `MODEL_VERSION=1.0.0 flask --app app run --port 5001`.

## Endpoints

| Method | Path | Response |
|---|---|---|
| GET | `/health` | `200` with `status`, `service`, `service_version`, `model_version`, each model family's version and load state (`models`) and the library check (`libraries`) |
| POST | `/score` | Needs `X-Risk-Service-Key`. `200` with probability, grade, flagged, model version, top factors and out-of-range flags; `422` with field errors; `401` without the key. See [`docs/api.md`](../docs/api.md) |
| POST | `/credit-report/parse` | PB-69. Needs the key; the body is a credit report PDF. `200` with the whitelisted fields, or `readable: false` with a reason |
| POST | `/credit-report/format` | PB-69. The same; `200` with yes/no per section and field and the PDF type, never a value |
| POST | `/score/sme` | PB-67. The same for an SME request, scored by the business-loan model (`models/sme/v1.0.0`), plus `model_family` and `indicative` reasons; `503` if only that model can't be loaded |

Errors (for example `404` for an unknown path, `405` for a wrong method) come back as JSON:
`{"error": "Not Found", "message": "..."}`.

## Tests

```sh
pytest
```

## Layout

| Path | Contents |
|---|---|
| `app/__init__.py` | `create_app()` factory: config, routes, JSON error handler |
| `app/health.py` | `GET /health` blueprint |
| `app/score.py` | `POST /score` blueprint: the shared-secret check, scoring and out-of-range flags (PB-24) |
| `app/validation.py` | The rules for each of the ten features; a 422 names every bad field |
| `app/credit_report.py` | PB-69: the two credit report endpoints |
| `credit_report/parse.py` | PB-69: reads a report by section and label, ignoring the watermark, header and footer |
| `credit_report/generate.py` | PB-69: the SAMPLE report generator and its variants (reportlab, in `requirements-dev.txt`) |
| `credit_report/fixtures.py` | PB-69: `python -m credit_report.fixtures` saves the parser's answers for the web app's tests |
| `app/models.py` | PB-67: loads both model families at startup, each on its own, so one failing leaves the other working |
| `app/sme_validation.py` | PB-67: the rules for the five business-loan model features |
| `app/environment.py` | PB-67: installed vs recorded library versions, for the startup warning and `/health` |
| `ml/sme/platform.json` | PB-67: the MVR→USD rate and the new-business cut-off, read by the service and by `web/config/risk.php` |
| `bin/serve` | Starts the service on port 5001 from this folder (used by `composer dev`) |
| `ml/ranges.py` | `python -m ml.ranges`: the training range of each feature, saved as `models/v<version>/training_ranges.json`, and the check against it |
| `tests/` | pytest tests; `conftest.py` gives each test a fresh app and test client |
| `ml/dataset.py` | Dataset rules: default label, modelling population, the three feature sets (deployable, self-declared, full), and the role of every raw column |
| `ml/prepare.py` | `python -m ml.prepare`: raw CSV to Parquet, once |
| `ml/train.py` | `python -m ml.train`: the whole training run (PB-21 to PB-23) |
| `ml/pipelines.py` | The three models, how their input is prepared, and the search spaces |
| `ml/evaluate.py` | Splitting, AUC/F1/confusion, calibration checks and the A-E grade bands |
| `ml/explain.py` | SHAP: the global summary and each application's top factors |
| `ml/phrases.py` | The plain-language phrase for every feature (PB-23) |
| `ml/model.py` | Saving, loading and scoring with the versioned model (PB-22) |
| `ml/version.py` | Where the model lives and what version it is; imported by the Flask app |
| `ml/charts.py` | The figures in `reports/figures/`; the only module that needs matplotlib |
| `ml/progress.py`, `ml/checkpoints.py` | Live progress for a long run, and resuming an interrupted one |
| `ml/reporting.py` | Writing the tables, documents and run log |
| `models/` | The trained model: pipeline, cut-offs, phrase map and metadata, committed |
| `reports/` | Every result table, figure and the run log, plus the live progress page |
| `notebooks/PB-12-eda.ipynb` | Exploration notebook (charts saved to `docs/report-notes/PB-12-*.png`) |
| `notebooks/plot_style.py` | Chart colours and layout taken from the design system |
| `data/raw/` | Downloaded data and the Parquet file (git-ignored) |
| `DATA.md` | Source, licence, size, download steps, feature sets |
| `pytest.ini` | Test folder and import path |
