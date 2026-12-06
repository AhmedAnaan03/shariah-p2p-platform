# Training results for the business-loan model (PB-66)

Everything in this folder except this README is written by one command and committed, so every
number in the PB-66 report notes can be traced to the run that produced it:

```sh
cd risk-service
source .venv/bin/activate                 # Windows: .venv\Scripts\activate
pip install -r requirements-train.txt     # adds matplotlib and tqdm
python -m ml.sme.train --full             # needs data/sba/SBAnational.csv (see DATA-SBA.md)
```

The saved model goes to `models/sme/v1.0.0/`. The LendingClub model's results are one folder up
(`reports/`) and its model in `models/v1.0.0/`; nothing here changes either.

## What is in here

| File | What it answers |
|---|---|
| `run-log.md` | Where and when this ran, how long each stage took, which library versions |
| `term-leak.md` | **Why the loan term is neither a feature nor a filter**: the leak, in numbers |
| `population-by-year.md` | Loans and default rate by approval year, and the missing loans in later years (survivorship) |
| `amount-spike-breakdown.md` | The USD 5,000-5,999 spike against its neighbours, by lender, year, LowDoc, RevLineCr and sector |
| `excluded-lenders.md` | **The two lenders left out**, across their whole portfolios, against everyone else |
| `amount-curve.md` | Default rate by amount, before and after leaving them out: the direction of the monotone constraint |
| `amount-curve-by-size.md` | The same within each firm size: an inverted U inside the platform's range, which reopens the constraint's direction |
| `leakage-audit.md` | Every one of the 27 raw columns, kept or dropped, with the reason |
| `features.md` | The features, where each comes from on our form, and the three sets |
| `sectors-development.md` | Our 15 sectors in the development set, with their default rates |
| `recommendation.md` | **The model and feature set chosen**, and why |
| `model-comparison.md` | All three models on all three feature sets - AUC, F1, confusion matrix |
| `imbalance-comparison.md` | Stage 1: class weights against SMOTE |
| `tuning-results.md` | Stage 2: the hyperparameters each model ended up with |
| `feature-set-gap.md` | What the platform's sets give up to the full benchmark, in AUC |
| `confusion-matrices.md` | A readable 2x2 per model and feature set |
| `holdout-metrics.md` | The chosen model on the primary holdout (FY2001-2005, stratified 20%), scored once |
| `grade-bands-holdout.md` | Grades A to E on the primary holdout: count and default rate per grade |
| `grade-bands-development.md` | The same grades on the development set's out-of-fold predictions |
| `calibration-holdout.md` | Whether the probabilities mean what they say (primary holdout) |
| `stress-test.md`, `stress-test-by-year.md` | The out-of-time stress test, FY2006-2007: ranking only |
| `grade-bands-stress.md` | Do the grades still rise from A to E under the recession? And the level shift |
| `shap-global.md` | What the chosen model leans on, checked against the expected economic direction |
| `shap-full-benchmark.md` | The same for the full benchmark, including the share `urban` takes |
| `lendingclub-comparison.md` | Against the LendingClub model's 0.58 on business loans - **different populations** |
| `example-explanations.md` | One primary-holdout loan per grade, scored and explained |
| `figures/` | The charts, styled as the LendingClub model's |
| `progress.json`, `progress.html` | The final state of the live progress file, and the page that reads it |

Each table is also written as a `.csv` with the raw numbers.

## Watching a run, and resuming one

As for the LendingClub run: serve this folder (`python -m http.server 8000 --directory
reports/sme`) and open <http://localhost:8000/progress.html>; after a crash, run
`python -m ml.sme.train --full --resume`. Checkpoints live in `checkpoints/` (git-ignored) and
are refused if any setting changed. `python -m ml.sme.train --sample 0.1` checks the whole path
in a few minutes and writes to `sample-run/` (git-ignored), never to this folder or the
committed model.
