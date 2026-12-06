# PB-66: what the platform's sets give up to the full benchmark

`existing` is what the SME form collects today; `deployable` adds number of employees and franchise; `full` adds urban/rural, the 2-digit NAICS sector, and jobs created and retained, which the platform can't or won't collect. The gaps are cross-validated AUC.

| model | full benchmark auc | existing auc | deployable auc | existing gap | deployable gap |
|---|---:|---:|---:|---:|---:|
| logistic_regression | 0.6287 | 0.6232 | 0.6251 | 0.0055 | 0.0036 |
| random_forest | 0.6640 | 0.6437 | 0.6482 | 0.0203 | 0.0157 |
| xgboost | 0.6689 | 0.6468 | 0.6513 | 0.0222 | 0.0176 |
