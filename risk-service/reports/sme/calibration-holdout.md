# PB-66: do the probabilities mean what they say? (primary holdout)

Ten equal slices by predicted probability, after the isotonic curve fitted on the development set's out-of-fold predictions. Brier 0.2212 before calibration, 0.1293 after, against 0.1386 for always predicting the development default rate.

| slice | loans | lowest_predicted | highest_predicted | mean_predicted | observed | difference |
|---|---:|---:|---:|---:|---:|---:|
| 1 of 10 | 3,829 | 0.00% | 6.89% | 5.69% | 5.38% | 0.31% |
| 2 of 10 | 3,829 | 6.89% | 8.25% | 7.80% | 8.04% | -0.25% |
| 3 of 10 | 3,829 | 8.25% | 9.87% | 8.99% | 8.75% | 0.24% |
| 4 of 10 | 3,828 | 9.87% | 12.22% | 10.82% | 11.15% | -0.33% |
| 5 of 10 | 3,829 | 12.22% | 15.17% | 13.31% | 13.95% | -0.64% |
| 6 of 10 | 3,829 | 15.17% | 16.05% | 15.31% | 14.89% | 0.42% |
| 7 of 10 | 3,828 | 16.05% | 19.82% | 17.74% | 17.87% | -0.13% |
| 8 of 10 | 3,829 | 19.82% | 23.27% | 20.95% | 21.39% | -0.44% |
| 9 of 10 | 3,829 | 23.27% | 30.25% | 26.93% | 26.61% | 0.31% |
| 10 of 10 | 3,829 | 30.25% | 100.00% | 39.13% | 38.23% | 0.90% |
