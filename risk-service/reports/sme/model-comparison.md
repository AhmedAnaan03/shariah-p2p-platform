# PB-66: model comparison (five-fold cross-validation on the development set)

Three models on three feature sets. `cv auc` is the mean over the five folds (stratified on approval year x default); `auc`, `f1` and the confusion matrix come from the pooled out-of-fold predictions at each model's own best-F1 threshold. Neither holdout is in here.

| model | feature set | balance | cv auc | cv auc sd | auc | threshold | f1 | precision | recall | loans | defaults | true_negatives | false_positives | false_negatives | true_positives |
|---|---|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| xgboost | existing | class_weight | 0.6588 | 0.0024 | 0.6586 | 0.5120 | 0.3272 | 0.2257 | 0.5947 | 143,472 | 21,774 | 77,267 | 44,431 | 8,825 | 12,949 |
| random_forest | existing | class_weight | 0.6539 | 0.0028 | 0.6537 | 0.5265 | 0.3219 | 0.2264 | 0.5565 | 143,472 | 21,774 | 80,304 | 41,394 | 9,657 | 12,117 |
| logistic_regression | existing | class_weight | 0.6196 | 0.0042 | 0.6195 | 0.5079 | 0.3090 | 0.1978 | 0.7055 | 143,472 | 21,774 | 59,397 | 62,301 | 6,412 | 15,362 |
| xgboost | deployable | class_weight | 0.6643 | 0.0023 | 0.6642 | 0.5326 | 0.3319 | 0.2403 | 0.5361 | 143,472 | 21,774 | 84,793 | 36,905 | 10,100 | 11,674 |
| random_forest | deployable | class_weight | 0.6598 | 0.0019 | 0.6597 | 0.5270 | 0.3269 | 0.2409 | 0.5083 | 143,472 | 21,774 | 86,820 | 34,878 | 10,706 | 11,068 |
| logistic_regression | deployable | class_weight | 0.6214 | 0.0039 | 0.6213 | 0.5053 | 0.3099 | 0.1972 | 0.7222 | 143,472 | 21,774 | 57,694 | 64,004 | 6,048 | 15,726 |
| xgboost | full | class_weight | 0.6808 | 0.0037 | 0.6808 | 0.5389 | 0.3388 | 0.2456 | 0.5459 | 143,472 | 21,774 | 85,182 | 36,516 | 9,887 | 11,887 |
| random_forest | full | class_weight | 0.6751 | 0.0030 | 0.6751 | 0.4978 | 0.3341 | 0.2346 | 0.5804 | 143,472 | 21,774 | 80,472 | 41,226 | 9,137 | 12,637 |
| logistic_regression | full | class_weight | 0.6248 | 0.0043 | 0.6247 | 0.5159 | 0.3077 | 0.2008 | 0.6583 | 143,472 | 21,774 | 64,649 | 57,049 | 7,441 | 14,333 |
