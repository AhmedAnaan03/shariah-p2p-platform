# PB-66: confusion matrices

Out-of-fold predictions on the development set, each at its own best-F1 threshold.

## XGBoost, existing (Class weights)

Threshold 0.5281 - AUC 0.6465, F1 0.3210, precision 0.2259, recall 0.5546.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 80,318 | 41,380 |
| actually defaulted | 9,699 | 12,075 |

## Random forest, existing (Class weights)

Threshold 0.4942 - AUC 0.6436, F1 0.3176, precision 0.2048, recall 0.7066.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 61,966 | 59,732 |
| actually defaulted | 6,389 | 15,385 |

## Logistic regression, existing (Class weights)

Threshold 0.5079 - AUC 0.6232, F1 0.3108, precision 0.1986, recall 0.7144.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 58,930 | 62,768 |
| actually defaulted | 6,219 | 15,555 |

## XGBoost, deployable (Class weights)

Threshold 0.5140 - AUC 0.6511, F1 0.3242, precision 0.2183, recall 0.6290.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 72,668 | 49,030 |
| actually defaulted | 8,078 | 13,696 |

## Random forest, deployable (Class weights)

Threshold 0.5094 - AUC 0.6481, F1 0.3219, precision 0.2140, recall 0.6495.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 69,751 | 51,947 |
| actually defaulted | 7,632 | 14,142 |

## Logistic regression, deployable (Class weights)

Threshold 0.5081 - AUC 0.6251, F1 0.3113, precision 0.1990, recall 0.7146.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 59,062 | 62,636 |
| actually defaulted | 6,214 | 15,560 |

## XGBoost, full (Class weights)

Threshold 0.5142 - AUC 0.6689, F1 0.3317, precision 0.2249, recall 0.6320.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 74,262 | 47,436 |
| actually defaulted | 8,012 | 13,762 |

## Random forest, full (Class weights)

Threshold 0.5216 - AUC 0.6639, F1 0.3280, precision 0.2273, recall 0.5890.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 78,090 | 43,608 |
| actually defaulted | 8,949 | 12,825 |

## Logistic regression, full (Class weights)

Threshold 0.5097 - AUC 0.6287, F1 0.3107, precision 0.2005, recall 0.6895.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 61,831 | 59,867 |
| actually defaulted | 6,761 | 15,013 |
