# PB-66: primary holdout, XGBoost on the deployable set

Scored once, after the model, its hyperparameters and its threshold were settled on the development set. `auc low`/`auc high`: approximate 95% interval (Hanley and McNeil).

| measured on | loans | defaults | auc | threshold | f1 | precision | recall | true_negatives | false_positives | false_negatives | true_positives | auc_before_calibration | auc low | auc high |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| primary holdout (FY2001-2005, stratified 20%) | 35,869 | 5,445 | 0.6535 | 0.1642 | 0.3246 | 0.2194 | 0.6235 | 18,346 | 12,078 | 2,050 | 3,395 | 0.6536 | 0.6451 | 0.6619 |
