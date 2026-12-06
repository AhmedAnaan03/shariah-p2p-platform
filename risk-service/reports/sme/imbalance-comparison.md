# PB-66 stage 1: class weights against SMOTE

Hyperparameters held at their baseline, so the only difference is how the imbalance is handled.

| model | feature set | balance | cv auc | cv auc sd | seconds |
|---|---|---|---:|---:|---:|
| logistic_regression | existing | class_weight | 0.6185 | 0.0043 | 0.7900 |
| logistic_regression | existing | smote | 0.6097 | 0.0046 | 15.6190 |
| random_forest | existing | class_weight | 0.6536 | 0.0028 | 8.2594 |
| random_forest | existing | smote | 0.6482 | 0.0033 | 27.7930 |
| xgboost | existing | class_weight | 0.6562 | 0.0025 | 4.3043 |
| xgboost | existing | smote | 0.6507 | 0.0029 | 19.4139 |
| logistic_regression | deployable | class_weight | 0.6206 | 0.0038 | 0.7954 |
| logistic_regression | deployable | smote | 0.6046 | 0.0047 | 16.4951 |
| random_forest | deployable | class_weight | 0.6576 | 0.0029 | 8.1170 |
| random_forest | deployable | smote | 0.6450 | 0.0032 | 30.5440 |
| xgboost | deployable | class_weight | 0.6615 | 0.0018 | 4.4060 |
| xgboost | deployable | smote | 0.6470 | 0.0025 | 22.2694 |
| logistic_regression | full | class_weight | 0.6246 | 0.0041 | 1.9628 |
| logistic_regression | full | smote | 0.5993 | 0.0047 | 23.8232 |
| random_forest | full | class_weight | 0.6677 | 0.0041 | 10.1993 |
| random_forest | full | smote | 0.6494 | 0.0030 | 40.5749 |
| xgboost | full | class_weight | 0.6783 | 0.0030 | 6.0009 |
| xgboost | full | smote | 0.6645 | 0.0028 | 29.1793 |
