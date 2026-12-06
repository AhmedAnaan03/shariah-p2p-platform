# PB-66 stage 2: the chosen hyperparameters

Randomised search over the spaces in `ml/pipelines.py`.

| model | feature set | balance | candidates tried | cv auc | cv auc sd | chosen hyperparameters | search seconds |
|---|---|---|---:|---:|---:|---|---:|
| logistic_regression | existing | class_weight | 7 | 0.6232 | 0.0033 | {'C': 0.03} | 6.0410 |
| random_forest | existing | class_weight | 12 | 0.6437 | 0.0024 | {'n_estimators': 200, 'min_samples_leaf': 25, 'max_features': 'sqrt', 'max_depth': 12} | 79.5189 |
| xgboost | existing | class_weight | 20 | 0.6468 | 0.0021 | {'subsample': 1.0, 'reg_lambda': 5.0, 'n_estimators': 500, 'min_child_weight': 50, 'max_depth': 6, 'learning_rate': 0.1, 'colsample_bytree': 0.7} | 103.7869 |
| logistic_regression | deployable | class_weight | 7 | 0.6251 | 0.0030 | {'C': 0.03} | 6.5638 |
| random_forest | deployable | class_weight | 12 | 0.6482 | 0.0028 | {'n_estimators': 200, 'min_samples_leaf': 25, 'max_features': 'sqrt', 'max_depth': 12} | 87.2786 |
| xgboost | deployable | class_weight | 20 | 0.6513 | 0.0025 | {'subsample': 1.0, 'reg_lambda': 5.0, 'n_estimators': 500, 'min_child_weight': 20, 'max_depth': 6, 'learning_rate': 0.02, 'colsample_bytree': 0.85} | 107.7030 |
| logistic_regression | full | class_weight | 7 | 0.6287 | 0.0031 | {'C': 1.0} | 14.6781 |
| random_forest | full | class_weight | 12 | 0.6640 | 0.0038 | {'n_estimators': 300, 'min_samples_leaf': 25, 'max_features': 'sqrt', 'max_depth': 16} | 128.7972 |
| xgboost | full | class_weight | 20 | 0.6689 | 0.0039 | {'subsample': 0.7, 'reg_lambda': 20.0, 'n_estimators': 500, 'min_child_weight': 1, 'max_depth': 6, 'learning_rate': 0.02, 'colsample_bytree': 0.85} | 137.9803 |
