# PB-66 stage 1: class weights against SMOTE

Hyperparameters held at their baseline, so the only difference is how the imbalance is handled.

| model | feature set | balance | cv auc | cv auc sd | seconds |
|---|---|---|---:|---:|---:|
| logistic_regression | existing | class_weight | 0.6416 | 0.0020 | 1.0186 |
| logistic_regression | existing | smote | 0.6337 | 0.0023 | 20.9086 |
| random_forest | existing | class_weight | 0.6779 | 0.0027 | 8.7323 |
| random_forest | existing | smote | 0.6752 | 0.0027 | 33.0468 |
| xgboost | existing | class_weight | 0.6818 | 0.0025 | 6.0360 |
| xgboost | existing | smote | 0.6770 | 0.0021 | 24.8479 |
| logistic_regression | deployable | class_weight | 0.6427 | 0.0012 | 1.1624 |
| logistic_regression | deployable | smote | 0.6273 | 0.0021 | 21.5850 |
| random_forest | deployable | class_weight | 0.6802 | 0.0027 | 9.5258 |
| random_forest | deployable | smote | 0.6724 | 0.0035 | 37.2634 |
| xgboost | deployable | class_weight | 0.6863 | 0.0023 | 5.2086 |
| xgboost | deployable | smote | 0.6734 | 0.0035 | 27.2696 |
| logistic_regression | full | class_weight | 0.6486 | 0.0029 | 2.7806 |
| logistic_regression | full | smote | 0.6238 | 0.0021 | 30.5692 |
| random_forest | full | class_weight | 0.6907 | 0.0029 | 11.6028 |
| random_forest | full | smote | 0.6745 | 0.0044 | 47.3822 |
| xgboost | full | class_weight | 0.6999 | 0.0030 | 6.7987 |
| xgboost | full | smote | 0.6879 | 0.0043 | 35.6139 |
