# Training run log (PB-21 to PB-23)

Written by `python -m ml.train --full --resume` on 29 Nov 2026. Mode: **full**.

## Machine

| platform | processor | logical_cpus |
|---|---|---:|
| Windows-11-10.0.26300-SP0 | AMD64 Family 25 Model 97 Stepping 2, AuthenticAMD | 12 |

## Timing

Started 29 Nov 2026 14:44, finished 14:44 (local time), **16 s** in total.

| stage | time | share of run |
|---|---|---:|
| load | 5 s | 28.04% |
| imbalance | 0 s | 0.15% |
| tuning | 0 s | 0.32% |
| holdout | 7 s | 43.31% |
| shap | 2 s | 11.88% |
| report | 3 s | 16.30% |

## Data

| loans in file | modelling population | default rate | snapshot month | sampled fraction | development | holdout | non-defaults per default |
|---:|---:|---:|---|---:|---:|---:|---:|
| 2,260,668 | 777,399 | 0.1519 | 2019-03-01 | 1.0000 | 621,919 | 155,480 | 5.5820 |

## Settings

| setting | value |
|---|---|
| figures | yes |
| folds | 5 |
| holdout fraction | 0.2000 |
| model directory | C:\dev\shariah-p2p-platform\risk-service\models |
| model version | 1.0.0 |
| resumed from checkpoints | yes |
| search size scale | 1.0000 |
| seed | 42 |

## Library versions

| library | version |
|---|---|
| imbalanced-learn | 0.14.2 |
| joblib | 1.6.0 |
| numpy | 2.5.4 |
| pandas | 3.1.1 |
| pyarrow | 26.0.1 |
| python | 3.12.10 |
| scikit-learn | 1.9.1 |
| scipy | 1.18.1 |
| shap | 0.54.1 |
| xgboost | 3.4.1 |

## Files written

- `PB-21-imbalance.png`
- `PB-21-model-comparison.png`
- `PB-21-roc-out-of-fold.png`
- `PB-22-calibration.png`
- `PB-22-grade-bands.png`
- `PB-22-holdout-roc.png`
- `PB-23-example-factors.png`
- `PB-23-shap-importance.png`
- `PB-23-shap-summary.png`
- `business-purpose.md`
- `calibration-holdout.md`
- `confusion-matrices.md`
- `example-explanations.md`
- `feature-set-gap.md`
- `grade-bands-development.md`
- `grade-bands-holdout.md`
- `holdout-metrics.md`
- `imbalance-comparison.md`
- `model-comparison.md`
- `recommendation.md`
- `run-log.md`
- `shap-global.md`
- `tuning-results.md`
