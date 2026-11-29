# PB-22: do the probabilities mean what they say?

The holdout in ten equal slices by predicted probability. Class weighting inflates the raw scores, so they are passed through an isotonic curve fitted on the development set's out-of-fold predictions; `difference` is what is left over. Brier score 0.2365 before calibration, 0.1253 after, against 0.1288 for always predicting the population default rate (lower is better).

| slice | loans | lowest_predicted | highest_predicted | mean_predicted | observed | difference |
|---|---:|---:|---:|---:|---:|---:|
| 1 of 10 | 15,548 | 2.68% | 8.36% | 7.35% | 7.46% | -0.11% |
| 2 of 10 | 15,548 | 8.36% | 9.96% | 9.35% | 9.65% | -0.30% |
| 3 of 10 | 15,548 | 9.96% | 11.92% | 10.82% | 11.14% | -0.32% |
| 4 of 10 | 15,548 | 11.92% | 12.53% | 12.03% | 12.18% | -0.15% |
| 5 of 10 | 15,548 | 12.53% | 14.00% | 13.31% | 13.29% | 0.03% |
| 6 of 10 | 15,548 | 14.00% | 15.24% | 14.63% | 14.35% | 0.28% |
| 7 of 10 | 15,548 | 15.24% | 17.06% | 16.18% | 16.39% | -0.20% |
| 8 of 10 | 15,548 | 17.06% | 19.67% | 18.56% | 18.18% | 0.37% |
| 9 of 10 | 15,548 | 19.67% | 23.80% | 21.13% | 20.92% | 0.21% |
| 10 of 10 | 15,548 | 23.80% | 80.00% | 28.32% | 28.38% | -0.06% |
