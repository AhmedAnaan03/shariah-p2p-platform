# PB-21: the recommended production model

Chosen on cross-validated AUC among the feature sets our own form can fill in. The `full` set is excluded by rule, not by score: see `feature-set-gap.md` for what that costs.

| production model | feature set | imbalance handling | cv auc | holdout auc | holdout f1 | decision threshold | saved version |
|---|---|---|---:|---:|---:|---:|---|
| XGBoost | self_declared | Class weights | 0.6277 | 0.6248 | 0.3035 | 0.1587 | 1.0.0 |
