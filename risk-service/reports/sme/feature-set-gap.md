# PB-66: what the platform's sets give up to the full benchmark

`existing` is what the SME form collects today; `deployable` adds number of employees and franchise; `full` adds urban/rural, the 2-digit NAICS sector, and jobs created and retained, which the platform can't or won't collect. The gaps are cross-validated AUC.

| model | full benchmark auc | existing auc | deployable auc | existing gap | deployable gap |
|---|---:|---:|---:|---:|---:|
| logistic_regression | 0.6486 | 0.6416 | 0.6427 | 0.0070 | 0.0059 |
| random_forest | 0.6979 | 0.6797 | 0.6839 | 0.0182 | 0.0140 |
| xgboost | 0.7015 | 0.6838 | 0.6883 | 0.0177 | 0.0132 |
