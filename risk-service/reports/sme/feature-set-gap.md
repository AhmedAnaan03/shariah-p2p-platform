# PB-66: what the platform's sets give up to the full benchmark

`existing` is what the SME form collects today; `deployable` adds number of employees and franchise; `full` adds urban/rural, the 2-digit NAICS sector, and jobs created and retained, which the platform can't or won't collect. The gaps are cross-validated AUC.

| model | full benchmark auc | existing auc | deployable auc | existing gap | deployable gap |
|---|---:|---:|---:|---:|---:|
| logistic_regression | 0.6248 | 0.6196 | 0.6214 | 0.0052 | 0.0034 |
| random_forest | 0.6751 | 0.6539 | 0.6598 | 0.0212 | 0.0153 |
| xgboost | 0.6808 | 0.6588 | 0.6643 | 0.0220 | 0.0165 |
