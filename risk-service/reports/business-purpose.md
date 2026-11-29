# PB-21: business-purpose loans only (out-of-fold predictions)

The same out-of-fold predictions as the main table, kept to loans whose purpose group is business, at the same threshold. The population has only 9,925 business loans, so these figures carry much wider error bars than the main table and should be read as indicative.

| model | feature set | balance | cv auc | cv auc sd | auc | threshold | f1 | precision | recall | loans | defaults | true_negatives | false_positives | false_negatives | true_positives |
|---|---|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| xgboost | deployable | class_weight | 0.6215 | 0.0014 | 0.5979 | 0.5027 | 0.4019 | 0.2548 | 0.9516 | 7,978 | 1,942 | 630 | 5,406 | 94 | 1,848 |
| random_forest | deployable | class_weight | 0.6205 | 0.0013 | 0.5947 | 0.4938 | 0.4048 | 0.2577 | 0.9439 | 7,978 | 1,942 | 755 | 5,281 | 109 | 1,833 |
| logistic_regression | deployable | class_weight | 0.6189 | 0.0016 | 0.5940 | 0.4908 | 0.4003 | 0.2519 | 0.9753 | 7,978 | 1,942 | 410 | 5,626 | 48 | 1,894 |
| xgboost | self_declared | class_weight | 0.6277 | 0.0012 | 0.6036 | 0.5114 | 0.4047 | 0.2589 | 0.9264 | 7,978 | 1,942 | 886 | 5,150 | 143 | 1,799 |
| random_forest | self_declared | class_weight | 0.6257 | 0.0013 | 0.5974 | 0.4870 | 0.4037 | 0.2561 | 0.9521 | 7,978 | 1,942 | 666 | 5,370 | 93 | 1,849 |
| logistic_regression | self_declared | class_weight | 0.6232 | 0.0017 | 0.5977 | 0.4914 | 0.3996 | 0.2523 | 0.9604 | 7,978 | 1,942 | 508 | 5,528 | 77 | 1,865 |
| xgboost | full | class_weight | 0.6709 | 0.0015 | 0.6350 | 0.5207 | 0.4226 | 0.2802 | 0.8594 | 7,978 | 1,942 | 1,749 | 4,287 | 273 | 1,669 |
| random_forest | full | class_weight | 0.6655 | 0.0018 | 0.6279 | 0.5040 | 0.4236 | 0.2968 | 0.7394 | 7,978 | 1,942 | 2,634 | 3,402 | 506 | 1,436 |
| logistic_regression | full | class_weight | 0.6634 | 0.0017 | 0.6237 | 0.5180 | 0.4152 | 0.2738 | 0.8589 | 7,978 | 1,942 | 1,612 | 4,424 | 274 | 1,668 |
