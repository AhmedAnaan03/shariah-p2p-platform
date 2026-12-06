# PB-66: model comparison (five-fold cross-validation on the development set)

Three models on three feature sets. `cv auc` is the mean over the five folds (stratified on approval year x default); `auc`, `f1` and the confusion matrix come from the pooled out-of-fold predictions at each model's own best-F1 threshold. Neither holdout is in here.

| model | feature set | balance | cv auc | cv auc sd | auc | threshold | f1 | precision | recall | loans | defaults | true_negatives | false_positives | false_negatives | true_positives |
|---|---|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| xgboost | existing | class_weight | 0.6468 | 0.0021 | 0.6465 | 0.5281 | 0.3210 | 0.2259 | 0.5546 | 143,472 | 21,774 | 80,318 | 41,380 | 9,699 | 12,075 |
| random_forest | existing | class_weight | 0.6437 | 0.0024 | 0.6436 | 0.4942 | 0.3176 | 0.2048 | 0.7066 | 143,472 | 21,774 | 61,966 | 59,732 | 6,389 | 15,385 |
| logistic_regression | existing | class_weight | 0.6232 | 0.0033 | 0.6232 | 0.5079 | 0.3108 | 0.1986 | 0.7144 | 143,472 | 21,774 | 58,930 | 62,768 | 6,219 | 15,555 |
| xgboost | deployable | class_weight | 0.6513 | 0.0025 | 0.6511 | 0.5140 | 0.3242 | 0.2183 | 0.6290 | 143,472 | 21,774 | 72,668 | 49,030 | 8,078 | 13,696 |
| random_forest | deployable | class_weight | 0.6482 | 0.0028 | 0.6481 | 0.5094 | 0.3219 | 0.2140 | 0.6495 | 143,472 | 21,774 | 69,751 | 51,947 | 7,632 | 14,142 |
| logistic_regression | deployable | class_weight | 0.6251 | 0.0030 | 0.6251 | 0.5081 | 0.3113 | 0.1990 | 0.7146 | 143,472 | 21,774 | 59,062 | 62,636 | 6,214 | 15,560 |
| xgboost | full | class_weight | 0.6689 | 0.0039 | 0.6689 | 0.5142 | 0.3317 | 0.2249 | 0.6320 | 143,472 | 21,774 | 74,262 | 47,436 | 8,012 | 13,762 |
| random_forest | full | class_weight | 0.6640 | 0.0038 | 0.6639 | 0.5216 | 0.3280 | 0.2273 | 0.5890 | 143,472 | 21,774 | 78,090 | 43,608 | 8,949 | 12,825 |
| logistic_regression | full | class_weight | 0.6287 | 0.0031 | 0.6287 | 0.5097 | 0.3107 | 0.2005 | 0.6895 | 143,472 | 21,774 | 61,831 | 59,867 | 6,761 | 15,013 |
