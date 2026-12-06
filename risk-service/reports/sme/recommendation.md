# PB-66: the recommended business-loan model

Chosen on cross-validated AUC among the sets the platform can fill in (`existing`, `deployable`).

| production model | feature set | imbalance handling | cv auc | holdout auc | stress auc | decision threshold | saved version |
|---|---|---|---:|---:|---:|---:|---|
| XGBoost | deployable | Class weights | 0.6513 | 0.6535 | 0.6418 | 0.1642 | 1.0.0 |
