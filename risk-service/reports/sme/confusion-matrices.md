# PB-66: confusion matrices

Out-of-fold predictions on the development set, each at its own best-F1 threshold.

## XGBoost, existing (Class weights)

Threshold 0.5272 - AUC 0.6836, F1 0.3706, precision 0.2821, recall 0.5400.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 92,683 | 35,001 |
| actually defaulted | 11,713 | 13,751 |

## Random forest, existing (Class weights)

Threshold 0.5220 - AUC 0.6793, F1 0.3631, precision 0.2698, recall 0.5552.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 89,418 | 38,266 |
| actually defaulted | 11,327 | 14,137 |

## Logistic regression, existing (Class weights)

Threshold 0.5253 - AUC 0.6414, F1 0.3395, precision 0.2278, recall 0.6660.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 70,195 | 57,489 |
| actually defaulted | 8,505 | 16,959 |

## XGBoost, deployable (Class weights)

Threshold 0.5270 - AUC 0.6881, F1 0.3726, precision 0.2804, recall 0.5552.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 91,398 | 36,286 |
| actually defaulted | 11,327 | 14,137 |

## Random forest, deployable (Class weights)

Threshold 0.5252 - AUC 0.6838, F1 0.3679, precision 0.2830, recall 0.5254.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 93,791 | 33,893 |
| actually defaulted | 12,086 | 13,378 |

## Logistic regression, deployable (Class weights)

Threshold 0.5251 - AUC 0.6426, F1 0.3411, precision 0.2286, recall 0.6724.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 69,894 | 57,790 |
| actually defaulted | 8,343 | 17,121 |

## XGBoost, full (Class weights)

Threshold 0.5362 - AUC 0.7014, F1 0.3792, precision 0.2907, recall 0.5451.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 93,817 | 33,867 |
| actually defaulted | 11,584 | 13,880 |

## Random forest, full (Class weights)

Threshold 0.5078 - AUC 0.6979, F1 0.3749, precision 0.2845, recall 0.5495.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 92,499 | 35,185 |
| actually defaulted | 11,471 | 13,993 |

## Logistic regression, full (Class weights)

Threshold 0.5097 - AUC 0.6486, F1 0.3403, precision 0.2269, recall 0.6805.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 68,642 | 59,042 |
| actually defaulted | 8,137 | 17,327 |
