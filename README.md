<picture>
  <source media="(prefers-color-scheme: dark)" srcset="web/resources/brand/logo-wordmark-dark.svg">
  <img src="web/resources/brand/logo-wordmark.svg" alt="Amanah P2P" height="40">
</picture>

# Shariah-Compliant P2P Financing & SME Crowdinvesting Platform

[![CI](https://github.com/AhmedAnaan03/shariah-p2p-platform/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/AhmedAnaan03/shariah-p2p-platform/actions/workflows/ci.yml)

Final Year Project (BSc (Hons) Software Engineering, Asia Pacific University of Technology & Innovation)
by Ahmed Anaan Najeeb (TP079406, APD3F2605SE).

A web-based peer-to-peer financing and SME crowd investing platform for the Maldives, with
AI-assisted risk analysis (XGBoost + SHAP explanations) and an optional Shariah-compliant mode
(Murabahah and Mudarabah). Academic prototype: all money movements use a simulated wallet, and
Shariah compliance is rule-based, not a formal certification.

## Repository layout

| Folder | Contents |
|---|---|
| `web/` | Laravel application with React + Tailwind UI, MySQL 8 |
| `risk-service/` | Python/Flask risk-scoring service (scikit-learn, XGBoost, imbalanced-learn, SHAP) |
| `docs/` | Backlog, decisions, API contract, Definition of Done, sprint evidence |

## How work is organised

- Adapted Scrum: five sprints of about 9 days, 26 Oct – 9 Dec 2026, finishing a week before the
  16 Dec 2026 final deadline (one GitHub milestone per sprint).
- Every backlog item is a GitHub issue created from `backlog.json` (see `docs/BACKLOG.md`).
- Board columns: Todo → In Progress → Done (GitHub Projects).
- Branches: `feature/PB-XX-short-name`, merged into `main` by pull request.
- A story is done only when it meets the [Definition of Done](docs/DEFINITION_OF_DONE.md).
- Each sprint leaves an evidence folder in `docs/sprints/` (goal, completed stories, what was
  demonstrated, retrospective, burndown). Report screenshots are taken once, in Sprint 5.

## Setup

- **Web app (`web/`)**: needs PHP 8.4+, Composer, Node.js 20.19+ and MySQL 8. Full steps in
  [web/README.md](web/README.md). Short version, once MySQL and the databases exist:

  ```sh
  cd web
  composer install && npm install
  cp .env.example .env && php artisan key:generate   # set DB_PASSWORD in .env
  php artisan migrate
  npm run build && php artisan serve                 # http://localhost:8000
  php artisan test
  ```

- **Risk service (`risk-service/`)**: needs Python 3.12 and, on macOS, `brew install libomp`
  for XGBoost. Full steps in [risk-service/README.md](risk-service/README.md). Short version:

  ```sh
  cd risk-service
  python3.12 -m venv .venv && source .venv/bin/activate
  pip install -r requirements-dev.txt
  flask --app app run --port 5001                    # http://localhost:5001/health
  pytest
  ```

## Continuous integration

GitHub Actions ([`.github/workflows/ci.yml`](.github/workflows/ci.yml)) runs on every push and
pull request, with two jobs in parallel:

- **Laravel tests (web)**: PHP 8.4, `composer install`, `npm run build`, then `php artisan test`
  against a fresh MySQL 8.4 service container.
- **pytest (risk-service)**: Python 3.12, `pip install -r requirements-dev.txt`, then `pytest`.

A failing test fails its job and the workflow. The badge above shows the latest result on `main`.
