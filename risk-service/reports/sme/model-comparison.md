# PB-66: model comparison (five-fold cross-validation on the development set)

Three models on three feature sets. `cv auc` is the mean over the five folds (stratified on approval year x default); `auc`, `f1` and the confusion matrix come from the pooled out-of-fold predictions at each model's own best-F1 threshold. Neither holdout is in here.

| model | feature set | balance | cv auc | cv auc sd | auc | threshold | f1 | precision | recall | loans | defaults | true_negatives | false_positives | false_negatives | true_positives |
|---|---|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| xgboost | existing | class_weight | 0.6838 | 0.0027 | 0.6836 | 0.5272 | 0.3706 | 0.2821 | 0.5400 | 153,148 | 25,464 | 92,683 | 35,001 | 11,713 | 13,751 |
| random_forest | existing | class_weight | 0.6797 | 0.0027 | 0.6793 | 0.5220 | 0.3631 | 0.2698 | 0.5552 | 153,148 | 25,464 | 89,418 | 38,266 | 11,327 | 14,137 |
| logistic_regression | existing | class_weight | 0.6416 | 0.0019 | 0.6414 | 0.5253 | 0.3395 | 0.2278 | 0.6660 | 153,148 | 25,464 | 70,195 | 57,489 | 8,505 | 16,959 |
| xgboost | deployable | class_weight | 0.6883 | 0.0026 | 0.6881 | 0.5270 | 0.3726 | 0.2804 | 0.5552 | 153,148 | 25,464 | 91,398 | 36,286 | 11,327 | 14,137 |
| random_forest | deployable | class_weight | 0.6839 | 0.0032 | 0.6838 | 0.5252 | 0.3679 | 0.2830 | 0.5254 | 153,148 | 25,464 | 93,791 | 33,893 | 12,086 | 13,378 |
| logistic_regression | deployable | class_weight | 0.6427 | 0.0012 | 0.6426 | 0.5251 | 0.3411 | 0.2286 | 0.6724 | 153,148 | 25,464 | 69,894 | 57,790 | 8,343 | 17,121 |
| xgboost | full | class_weight | 0.7015 | 0.0028 | 0.7014 | 0.5362 | 0.3792 | 0.2907 | 0.5451 | 153,148 | 25,464 | 93,817 | 33,867 | 11,584 | 13,880 |
| random_forest | full | class_weight | 0.6979 | 0.0032 | 0.6979 | 0.5078 | 0.3749 | 0.2845 | 0.5495 | 153,148 | 25,464 | 92,499 | 35,185 | 11,471 | 13,993 |
| logistic_regression | full | class_weight | 0.6486 | 0.0029 | 0.6486 | 0.5097 | 0.3403 | 0.2269 | 0.6805 | 153,148 | 25,464 | 68,642 | 59,042 | 8,137 | 17,327 |
