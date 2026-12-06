# PB-66: confusion matrices

Out-of-fold predictions on the development set, each at its own best-F1 threshold.

## XGBoost, existing (Class weights)

Threshold 0.5120 - AUC 0.6586, F1 0.3272, precision 0.2257, recall 0.5947.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 77,267 | 44,431 |
| actually defaulted | 8,825 | 12,949 |

## Random forest, existing (Class weights)

Threshold 0.5265 - AUC 0.6537, F1 0.3219, precision 0.2264, recall 0.5565.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 80,304 | 41,394 |
| actually defaulted | 9,657 | 12,117 |

## Logistic regression, existing (Class weights)

Threshold 0.5079 - AUC 0.6195, F1 0.3090, precision 0.1978, recall 0.7055.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 59,397 | 62,301 |
| actually defaulted | 6,412 | 15,362 |

## XGBoost, deployable (Class weights)

Threshold 0.5326 - AUC 0.6642, F1 0.3319, precision 0.2403, recall 0.5361.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 84,793 | 36,905 |
| actually defaulted | 10,100 | 11,674 |

## Random forest, deployable (Class weights)

Threshold 0.5270 - AUC 0.6597, F1 0.3269, precision 0.2409, recall 0.5083.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 86,820 | 34,878 |
| actually defaulted | 10,706 | 11,068 |

## Logistic regression, deployable (Class weights)

Threshold 0.5053 - AUC 0.6213, F1 0.3099, precision 0.1972, recall 0.7222.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 57,694 | 64,004 |
| actually defaulted | 6,048 | 15,726 |

## XGBoost, full (Class weights)

Threshold 0.5389 - AUC 0.6808, F1 0.3388, precision 0.2456, recall 0.5459.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 85,182 | 36,516 |
| actually defaulted | 9,887 | 11,887 |

## Random forest, full (Class weights)

Threshold 0.4978 - AUC 0.6751, F1 0.3341, precision 0.2346, recall 0.5804.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 80,472 | 41,226 |
| actually defaulted | 9,137 | 12,637 |

## Logistic regression, full (Class weights)

Threshold 0.5159 - AUC 0.6247, F1 0.3077, precision 0.2008, recall 0.6583.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 64,649 | 57,049 |
| actually defaulted | 7,441 | 14,333 |
