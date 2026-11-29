# Training results (PB-21, PB-22, PB-23)

Everything in this folder is written by one command and committed, so every number in the
report can be traced to the run that produced it:

```sh
cd risk-service
source .venv/bin/activate                 # Windows: .venv\Scripts\activate
pip install -r requirements-train.txt     # adds matplotlib and tqdm
python -m ml.train --full
```

`run-log.md` records the machine, the timings, the library versions and the seeds for the run
that produced the rest of these files. Nothing here is edited by hand; to change a number,
change the code and run it again.

## What is in here

| File | What it answers |
|---|---|
| `run-log.md` | Where and when this ran, how long each stage took, which library versions |
| `recommendation.md` | **The production model and feature set**, and why |
| `model-comparison.md` | PB-21: all three models on all three feature sets - AUC, F1, confusion matrix |
| `business-purpose.md` | PB-21: the same, for business-purpose loans only |
| `imbalance-comparison.md` | PB-21 stage 1: class weights against SMOTE |
| `tuning-results.md` | PB-21 stage 2: the hyperparameters each model ended up with |
| `feature-set-gap.md` | **What having no credit bureau costs**, in AUC |
| `confusion-matrices.md` | PB-21: a readable 2x2 per model and feature set |
| `holdout-metrics.md` | PB-22: the chosen model on the untouched holdout, scored once |
| `grade-bands-holdout.md` | PB-22: grades A to E, their cut-offs and their real default rates |
| `grade-bands-development.md` | PB-22: the same grades on the development set, where the cut-offs came from |
| `calibration-holdout.md` | PB-22: whether the probabilities mean what they say |
| `shap-global.md` | PB-23: what the model leans on, checked against economic sense |
| `example-explanations.md` | PB-23: one holdout application per grade, scored and explained |
| `figures/` | The charts, styled with the design-system colours |
| `progress.json` | The final state of the live progress file (below) |

Each table is also written as a `.csv` with the raw numbers, for redrawing a figure or
checking a value without retraining.

## Watching a run

A full run takes hours. It prints a tqdm bar per stage, and rewrites `progress.json` after
every finished fit. To watch it in a browser, serve this folder from a second terminal:

```sh
cd risk-service
python -m http.server 8000 --directory reports
```

Then open **<http://localhost:8000/progress.html>**. The page reloads every ten seconds and
shows the overall bar, the current stage, model, feature set and fold, an estimate of the time
left, and a table of the combinations finished so far with their cross-validated AUC.

## If a run is interrupted

Every finished combination is checkpointed to `checkpoints/` (git-ignored) as it completes, so
a crash, a restart or a Windows update costs only the step that was running:

```sh
python -m ml.train --full --resume
```

Resuming refuses to reuse checkpoints whose settings do not match - a different seed, sample
size, fold count or search space - because mixing two experiments would make the comparison
meaningless. It says so and starts again when that happens.

## A quick check

```sh
python -m ml.train --sample 0.05
```

Runs the whole path on a stratified 5% of the loans with a smaller search, in a few minutes.
It writes to `sample-run/` and saves its model there too, so it can never overwrite the real
results or the committed model. Both are git-ignored.
