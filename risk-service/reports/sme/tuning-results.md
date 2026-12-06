# PB-66 stage 2: the chosen hyperparameters

Randomised search over the spaces in `ml/pipelines.py`.

| model | feature set | balance | candidates tried | cv auc | cv auc sd | chosen hyperparameters | search seconds |
|---|---|---|---:|---:|---:|---|---:|
| logistic_regression | existing | class_weight | 7 | 0.6196 | 0.0042 | {'C': 0.003} | 4.9979 |
| random_forest | existing | class_weight | 12 | 0.6539 | 0.0028 | {'n_estimators': 300, 'min_samples_leaf': 25, 'max_features': 'sqrt', 'max_depth': 12} | 81.1178 |
| xgboost | existing | class_weight | 20 | 0.6588 | 0.0024 | {'subsample': 0.85, 'reg_lambda': 20.0, 'n_estimators': 500, 'min_child_weight': 50, 'max_depth': 4, 'learning_rate': 0.05, 'colsample_bytree': 0.85} | 101.6693 |
| logistic_regression | deployable | class_weight | 7 | 0.6214 | 0.0039 | {'C': 0.003} | 5.3873 |
| random_forest | deployable | class_weight | 12 | 0.6598 | 0.0019 | {'n_estimators': 300, 'min_samples_leaf': 25, 'max_features': 0.5, 'max_depth': 16} | 87.8564 |
| xgboost | deployable | class_weight | 20 | 0.6643 | 0.0023 | {'subsample': 1.0, 'reg_lambda': 5.0, 'n_estimators': 500, 'min_child_weight': 20, 'max_depth': 6, 'learning_rate': 0.02, 'colsample_bytree': 0.85} | 106.6048 |
| logistic_regression | full | class_weight | 7 | 0.6248 | 0.0043 | {'C': 3.0} | 11.8441 |
| random_forest | full | class_weight | 12 | 0.6751 | 0.0030 | {'n_estimators': 300, 'min_samples_leaf': 25, 'max_features': 0.5, 'max_depth': 16} | 125.4477 |
| xgboost | full | class_weight | 20 | 0.6808 | 0.0037 | {'subsample': 0.7, 'reg_lambda': 20.0, 'n_estimators': 500, 'min_child_weight': 1, 'max_depth': 6, 'learning_rate': 0.02, 'colsample_bytree': 0.85} | 136.7904 |
