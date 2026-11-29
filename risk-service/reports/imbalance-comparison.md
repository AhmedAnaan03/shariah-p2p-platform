# PB-21 stage 1: class weights against SMOTE

Hyperparameters held at their baseline, so the only difference is how the imbalance is handled.

| model | feature set | balance | cv auc | cv auc sd | seconds |
|---|---|---|---:|---:|---:|
| logistic_regression | deployable | class_weight | 0.6189 | 0.0016 | 5.0370 |
| logistic_regression | deployable | smote | 0.6037 | 0.0037 | 318.9170 |
| random_forest | deployable | class_weight | 0.6205 | 0.0013 | 81.5177 |
| random_forest | deployable | smote | 0.5929 | 0.0039 | 482.4948 |
| xgboost | deployable | class_weight | 0.6174 | 0.0011 | 21.1649 |
| xgboost | deployable | smote | 0.5716 | 0.0029 | 416.8011 |
| logistic_regression | self_declared | class_weight | 0.6232 | 0.0017 | 7.9740 |
| logistic_regression | self_declared | smote | 0.6003 | 0.0021 | 425.5793 |
| random_forest | self_declared | class_weight | 0.6254 | 0.0012 | 80.7204 |
| random_forest | self_declared | smote | 0.5846 | 0.0021 | 565.3463 |
| xgboost | self_declared | class_weight | 0.6252 | 0.0008 | 20.6184 |
| xgboost | self_declared | smote | 0.5632 | 0.0013 | 387.3361 |
| logistic_regression | full | class_weight | 0.6634 | 0.0017 | 7.8611 |
| logistic_regression | full | smote | 0.6459 | 0.0022 | 430.4098 |
| random_forest | full | class_weight | 0.6646 | 0.0019 | 103.8512 |
| random_forest | full | smote | 0.6333 | 0.0025 | 627.1866 |
| xgboost | full | class_weight | 0.6687 | 0.0012 | 20.6703 |
| xgboost | full | smote | 0.6638 | 0.0021 | 461.8414 |
