# PB-66: primary holdout, XGBoost on the deployable set

Scored once, after the model, its hyperparameters and its threshold were settled on the development set. `auc low`/`auc high`: approximate 95% interval (Hanley and McNeil).

| measured on | loans | defaults | auc | threshold | f1 | precision | recall | true_negatives | false_positives | false_negatives | true_positives | auc_before_calibration | auc low | auc high |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| primary holdout (FY2001-2005, stratified 20%) | 35,869 | 5,445 | 0.6673 | 0.1663 | 0.3331 | 0.2462 | 0.5144 | 21,850 | 8,574 | 2,644 | 2,801 | 0.6677 | 0.6590 | 0.6757 |
