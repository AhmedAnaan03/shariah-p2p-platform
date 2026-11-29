# PB-21: what the deployable sets give up to the full benchmark

The `full` set adds FICO and four other credit-bureau fields that have no Maldivian source. The gap is the measured cost, in AUC, of not having a credit bureau.

| model | full benchmark auc | deployable auc | self_declared auc | deployable gap | self_declared gap |
|---|---:|---:|---:|---:|---:|
| logistic_regression | 0.6634 | 0.6189 | 0.6232 | 0.0445 | 0.0402 |
| random_forest | 0.6655 | 0.6205 | 0.6257 | 0.0451 | 0.0399 |
| xgboost | 0.6709 | 0.6215 | 0.6277 | 0.0494 | 0.0433 |
