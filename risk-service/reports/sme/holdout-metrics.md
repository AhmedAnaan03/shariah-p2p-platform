# PB-66: primary holdout, XGBoost on the deployable set

Scored once, after the model, its hyperparameters and its threshold were settled on the development set. `auc low`/`auc high`: approximate 95% interval (Hanley and McNeil).

| measured on | loans | defaults | auc | threshold | f1 | precision | recall | true_negatives | false_positives | false_negatives | true_positives | auc_before_calibration | auc low | auc high |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| primary holdout (FY2001-2005, stratified 20%) | 38,288 | 6,366 | 0.6871 | 0.1921 | 0.3705 | 0.2789 | 0.5514 | 22,849 | 9,073 | 2,856 | 3,510 | 0.6876 | 0.6794 | 0.6948 |
