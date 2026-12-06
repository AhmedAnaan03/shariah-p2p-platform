# PB-66 stage 2: the chosen hyperparameters

Randomised search over the spaces in `ml/pipelines.py`.

| model | feature set | balance | candidates tried | cv auc | cv auc sd | chosen hyperparameters | search seconds |
|---|---|---|---:|---:|---:|---|---:|
| logistic_regression | existing | class_weight | 7 | 0.6416 | 0.0019 | {'C': 0.3} | 7.1339 |
| random_forest | existing | class_weight | 12 | 0.6797 | 0.0027 | {'n_estimators': 300, 'min_samples_leaf': 25, 'max_features': 0.5, 'max_depth': 8} | 95.2466 |
| xgboost | existing | class_weight | 20 | 0.6838 | 0.0027 | {'subsample': 0.7, 'reg_lambda': 20.0, 'n_estimators': 500, 'min_child_weight': 1, 'max_depth': 6, 'learning_rate': 0.02, 'colsample_bytree': 0.85} | 115.5015 |
| logistic_regression | deployable | class_weight | 7 | 0.6427 | 0.0012 | {'C': 3.0} | 7.3411 |
| random_forest | deployable | class_weight | 12 | 0.6839 | 0.0032 | {'n_estimators': 300, 'min_samples_leaf': 25, 'max_features': 0.5, 'max_depth': 16} | 97.1282 |
| xgboost | deployable | class_weight | 20 | 0.6883 | 0.0026 | {'subsample': 0.7, 'reg_lambda': 20.0, 'n_estimators': 500, 'min_child_weight': 1, 'max_depth': 6, 'learning_rate': 0.02, 'colsample_bytree': 0.85} | 114.4766 |
| logistic_regression | full | class_weight | 7 | 0.6486 | 0.0029 | {'C': 3.0} | 15.8913 |
| random_forest | full | class_weight | 12 | 0.6979 | 0.0032 | {'n_estimators': 300, 'min_samples_leaf': 25, 'max_features': 0.5, 'max_depth': 16} | 144.7259 |
| xgboost | full | class_weight | 20 | 0.7015 | 0.0028 | {'subsample': 0.7, 'reg_lambda': 20.0, 'n_estimators': 500, 'min_child_weight': 1, 'max_depth': 6, 'learning_rate': 0.02, 'colsample_bytree': 0.85} | 145.9401 |
