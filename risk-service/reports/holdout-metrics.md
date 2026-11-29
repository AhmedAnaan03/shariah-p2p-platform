# PB-22: holdout evaluation of XGBoost on the self_declared set

Scored once, after the model, its hyperparameters, its threshold and the grade cut-offs were all settled on the development set.

| measured on | loans | defaults | auc | threshold | f1 | precision | recall | true_negatives | false_positives | false_negatives | true_positives | auc_before_calibration |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| whole holdout | 155,480 | 23,622 | 0.6248 | 0.1587 | 0.3035 | 0.2137 | 0.5236 | 86,351 | 45,507 | 11,254 | 12,368 | 0.6248 |
| business-purpose loans only | 1,947 | 499 | 0.5820 | 0.1587 | 0.4186 | 0.2712 | 0.9178 | 217 | 1,231 | 41 | 458 | - |
