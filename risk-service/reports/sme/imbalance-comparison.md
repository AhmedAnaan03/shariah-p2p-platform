# PB-66 stage 1: class weights against SMOTE

Hyperparameters held at their baseline, so the only difference is how the imbalance is handled.

| model | feature set | balance | cv auc | cv auc sd | seconds |
|---|---|---|---:|---:|---:|
| logistic_regression | existing | class_weight | 0.6231 | 0.0032 | 1.1525 |
| logistic_regression | existing | smote | 0.6135 | 0.0040 | 15.8457 |
| random_forest | existing | class_weight | 0.6431 | 0.0025 | 7.9862 |
| random_forest | existing | smote | 0.6417 | 0.0030 | 28.4301 |
| xgboost | existing | class_weight | 0.6464 | 0.0021 | 4.6397 |
| xgboost | existing | smote | 0.6430 | 0.0019 | 20.3466 |
| logistic_regression | deployable | class_weight | 0.6250 | 0.0029 | 1.0040 |
| logistic_regression | deployable | smote | 0.6083 | 0.0041 | 17.4945 |
| random_forest | deployable | class_weight | 0.6477 | 0.0029 | 8.1752 |
| random_forest | deployable | smote | 0.6412 | 0.0034 | 31.0578 |
| xgboost | deployable | class_weight | 0.6493 | 0.0026 | 4.5898 |
| xgboost | deployable | smote | 0.6368 | 0.0020 | 21.9474 |
| logistic_regression | full | class_weight | 0.6287 | 0.0031 | 2.5226 |
| logistic_regression | full | smote | 0.6032 | 0.0039 | 24.6990 |
| random_forest | full | class_weight | 0.6619 | 0.0041 | 10.3063 |
| random_forest | full | smote | 0.6490 | 0.0038 | 39.9662 |
| xgboost | full | class_weight | 0.6677 | 0.0038 | 5.8938 |
| xgboost | full | smote | 0.6535 | 0.0036 | 29.5473 |
