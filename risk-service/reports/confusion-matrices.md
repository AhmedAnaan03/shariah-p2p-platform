# PB-21: confusion matrices

Out-of-fold predictions on the development set, each at its own best-F1 threshold.

## XGBoost, deployable (Class weights)

Threshold 0.5027 - AUC 0.6215, F1 0.3019, precision 0.2081, recall 0.5502.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 329,520 | 197,909 |
| actually defaulted | 42,498 | 51,992 |

## Random forest, deployable (Class weights)

Threshold 0.4938 - AUC 0.6203, F1 0.3007, precision 0.2052, recall 0.5625.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 321,587 | 205,842 |
| actually defaulted | 41,336 | 53,154 |

## Logistic regression, deployable (Class weights)

Threshold 0.4908 - AUC 0.6189, F1 0.2999, precision 0.2020, recall 0.5823.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 310,021 | 217,408 |
| actually defaulted | 39,473 | 55,017 |

## XGBoost, self_declared (Class weights)

Threshold 0.5114 - AUC 0.6277, F1 0.3057, precision 0.2149, recall 0.5292.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 344,741 | 182,688 |
| actually defaulted | 44,487 | 50,003 |

## Random forest, self_declared (Class weights)

Threshold 0.4870 - AUC 0.6256, F1 0.3043, precision 0.2047, recall 0.5923.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 310,009 | 217,420 |
| actually defaulted | 38,525 | 55,965 |

## Logistic regression, self_declared (Class weights)

Threshold 0.4914 - AUC 0.6232, F1 0.3031, precision 0.2047, recall 0.5840.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 312,977 | 214,452 |
| actually defaulted | 39,307 | 55,183 |

## XGBoost, full (Class weights)

Threshold 0.5207 - AUC 0.6709, F1 0.3344, precision 0.2342, recall 0.5845.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 346,798 | 180,631 |
| actually defaulted | 39,262 | 55,228 |

## Random forest, full (Class weights)

Threshold 0.5040 - AUC 0.6655, F1 0.3302, precision 0.2286, recall 0.5939.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 338,090 | 189,339 |
| actually defaulted | 38,371 | 56,119 |

## Logistic regression, full (Class weights)

Threshold 0.5180 - AUC 0.6634, F1 0.3296, precision 0.2315, recall 0.5719.

|  | predicted repaid | predicted default |
|---|---:|---:|
| actually repaid | 348,018 | 179,411 |
| actually defaulted | 40,448 | 54,042 |
