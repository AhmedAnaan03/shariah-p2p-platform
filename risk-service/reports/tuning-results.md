# PB-21 stage 2: the chosen hyperparameters

Randomised search over the spaces in `ml/pipelines.py`, scored on cross-validated AUC.

| model | feature set | balance | candidates tried | cv auc | cv auc sd | chosen hyperparameters | search seconds |
|---|---|---|---:|---:|---:|---|---:|
| logistic_regression | deployable | class_weight | 7 | 0.6189 | 0.0016 | {'C': 3.0} | 34.1525 |
| random_forest | deployable | class_weight | 12 | 0.6205 | 0.0013 | {'n_estimators': 300, 'min_samples_leaf': 50, 'max_features': 'sqrt', 'max_depth': 12} | 854.7573 |
| xgboost | deployable | class_weight | 20 | 0.6215 | 0.0014 | {'subsample': 0.7, 'reg_lambda': 20.0, 'n_estimators': 300, 'min_child_weight': 20, 'max_depth': 3, 'learning_rate': 0.05, 'colsample_bytree': 0.7} | 425.5666 |
| logistic_regression | self_declared | class_weight | 7 | 0.6232 | 0.0017 | {'C': 0.3} | 43.0069 |
| random_forest | self_declared | class_weight | 12 | 0.6257 | 0.0013 | {'n_estimators': 200, 'min_samples_leaf': 100, 'max_features': 'sqrt', 'max_depth': 16} | 891.9288 |
| xgboost | self_declared | class_weight | 20 | 0.6277 | 0.0012 | {'subsample': 0.7, 'reg_lambda': 1.0, 'n_estimators': 500, 'min_child_weight': 50, 'max_depth': 3, 'learning_rate': 0.05, 'colsample_bytree': 0.85} | 399.0262 |
| logistic_regression | full | class_weight | 7 | 0.6634 | 0.0017 | {'C': 3.0} | 53.3405 |
| random_forest | full | class_weight | 12 | 0.6655 | 0.0018 | {'n_estimators': 200, 'min_samples_leaf': 100, 'max_features': 'sqrt', 'max_depth': 16} | 1,203.7755 |
| xgboost | full | class_weight | 20 | 0.6709 | 0.0015 | {'subsample': 0.85, 'reg_lambda': 20.0, 'n_estimators': 500, 'min_child_weight': 50, 'max_depth': 4, 'learning_rate': 0.05, 'colsample_bytree': 0.85} | 464.6567 |
