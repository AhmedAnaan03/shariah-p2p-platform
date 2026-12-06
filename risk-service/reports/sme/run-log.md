# Training run log (PB-66, business-loan model)

Written by `python -m ml.sme.train --full` on 06 Dec 2026. Mode: **full**.

## Machine

| platform | processor | logical_cpus |
|---|---|---:|
| Windows-11-10.0.26300-SP0 | AMD64 Family 25 Model 97 Stepping 2, AuthenticAMD | 12 |

## Timing

Started 06 Dec 2026 20:25, finished 20:41 (local time), **16 min 4 s** in total.

| stage | time | share of run |
|---|---|---:|
| load | 11 s | 1.10% |
| imbalance | 4 min 31 s | 28.06% |
| tuning | 11 min 2 s | 68.66% |
| holdout | 1 s | 0.14% |
| stress | 0 s | 0.02% |
| shap | 17 s | 1.76% |
| report | 3 s | 0.27% |

## Data

| loans in file | modelling population | default rate | approval years | sampled fraction | loans from the excluded lenders | pooled sectors (less_common) share | pooled sectors (less_common) default rate | development | development default rate | primary holdout | primary holdout default rate | stress test | stress test default rate | non-defaults per default |
|---:|---:|---:|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| 899,164 | 247,744 | 0.2039 | FY2001-FY2007 | 1.0000 | 20,063 | 0.0109 | 0.1562 | 143,472 | 0.1518 | 35,869 | 0.1518 | 68,403 | 0.3407 | 5.5890 |

## Settings

| setting | value |
|---|---|
| MVR per USD | 15.4200 |
| excluded lenders | BBCN BANK, INNOVATIVE BANK |
| figures | yes |
| folds | 5 |
| grade cut-offs | 0.100, 0.135, 0.170, 0.240 |
| holdout fraction | 0.2000 |
| model directory | C:\dev\shariah-p2p-platform\risk-service\models\sme |
| model version | 1.0.0 |
| monotone constraints | none |
| resumed from checkpoints | no |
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

- `PB-66-calibration.png`
- `PB-66-example-factors.png`
- `PB-66-grade-bands-stress.png`
- `PB-66-grade-bands.png`
- `PB-66-holdout-roc.png`
- `PB-66-imbalance.png`
- `PB-66-model-comparison.png`
- `PB-66-roc-out-of-fold.png`
- `PB-66-shap-importance.png`
- `PB-66-shap-summary.png`
- `amount-curve-by-size.md`
- `amount-curve.md`
- `amount-spike-breakdown.md`
- `calibration-holdout.md`
- `confusion-matrices.md`
- `example-explanations.md`
- `excluded-lenders.md`
- `feature-set-gap.md`
- `features.md`
- `grade-bands-development.md`
- `grade-bands-holdout.md`
- `grade-bands-stress.md`
- `holdout-metrics.md`
- `imbalance-comparison.md`
- `leakage-audit.md`
- `lendingclub-comparison.md`
- `model-comparison.md`
- `population-by-year.md`
- `recommendation.md`
- `run-log.md`
- `sectors-development.md`
- `shap-full-benchmark.md`
- `shap-global.md`
- `stress-test-by-year.md`
- `stress-test.md`
- `term-leak.md`
- `tuning-results.md`
