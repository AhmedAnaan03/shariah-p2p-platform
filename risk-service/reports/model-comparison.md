# PB-21: model comparison (five-fold cross-validation on the development set)

Three models on three feature sets. `cv auc` is the mean AUC over the five folds and the number the search was tuned on; `auc`, `f1` and the confusion matrix come from the pooled out-of-fold predictions at each model's own best-F1 threshold. The holdout is not in here.

| model | feature set | balance | cv auc | cv auc sd | auc | threshold | f1 | precision | recall | loans | defaults | true_negatives | false_positives | false_negatives | true_positives |
|---|---|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| xgboost | deployable | class_weight | 0.6215 | 0.0014 | 0.6215 | 0.5027 | 0.3019 | 0.2081 | 0.5502 | 621,919 | 94,490 | 329,520 | 197,909 | 42,498 | 51,992 |
| random_forest | deployable | class_weight | 0.6205 | 0.0013 | 0.6203 | 0.4938 | 0.3007 | 0.2052 | 0.5625 | 621,919 | 94,490 | 321,587 | 205,842 | 41,336 | 53,154 |
| logistic_regression | deployable | class_weight | 0.6189 | 0.0016 | 0.6189 | 0.4908 | 0.2999 | 0.2020 | 0.5823 | 621,919 | 94,490 | 310,021 | 217,408 | 39,473 | 55,017 |
| xgboost | self_declared | class_weight | 0.6277 | 0.0012 | 0.6277 | 0.5114 | 0.3057 | 0.2149 | 0.5292 | 621,919 | 94,490 | 344,741 | 182,688 | 44,487 | 50,003 |
| random_forest | self_declared | class_weight | 0.6257 | 0.0013 | 0.6256 | 0.4870 | 0.3043 | 0.2047 | 0.5923 | 621,919 | 94,490 | 310,009 | 217,420 | 38,525 | 55,965 |
| logistic_regression | self_declared | class_weight | 0.6232 | 0.0017 | 0.6232 | 0.4914 | 0.3031 | 0.2047 | 0.5840 | 621,919 | 94,490 | 312,977 | 214,452 | 39,307 | 55,183 |
| xgboost | full | class_weight | 0.6709 | 0.0015 | 0.6709 | 0.5207 | 0.3344 | 0.2342 | 0.5845 | 621,919 | 94,490 | 346,798 | 180,631 | 39,262 | 55,228 |
| random_forest | full | class_weight | 0.6655 | 0.0018 | 0.6655 | 0.5040 | 0.3302 | 0.2286 | 0.5939 | 621,919 | 94,490 | 338,090 | 189,339 | 38,371 | 56,119 |
| logistic_regression | full | class_weight | 0.6634 | 0.0017 | 0.6634 | 0.5180 | 0.3296 | 0.2315 | 0.5719 | 621,919 | 94,490 | 348,018 | 179,411 | 40,448 | 54,042 |
