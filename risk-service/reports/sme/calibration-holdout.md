# PB-66: do the probabilities mean what they say? (primary holdout)

Ten equal slices by predicted probability, after the isotonic curve fitted on the development set's out-of-fold predictions. Brier 0.2320 before calibration, 0.1239 after, against 0.1288 for always predicting the development default rate.

| slice | loans | lowest_predicted | highest_predicted | mean_predicted | observed | difference |
|---|---:|---:|---:|---:|---:|---:|
| 1 of 10 | 3,587 | 0.00% | 6.72% | 5.85% | 5.49% | 0.36% |
| 2 of 10 | 3,587 | 6.72% | 8.17% | 7.87% | 7.64% | 0.23% |
| 3 of 10 | 3,587 | 8.17% | 9.06% | 8.99% | 9.12% | -0.13% |
| 4 of 10 | 3,587 | 9.06% | 12.46% | 10.81% | 10.51% | 0.30% |
| 5 of 10 | 3,587 | 12.46% | 14.71% | 13.03% | 14.44% | -1.41% |
| 6 of 10 | 3,586 | 14.71% | 16.45% | 15.66% | 15.45% | 0.21% |
| 7 of 10 | 3,587 | 16.45% | 20.94% | 17.41% | 17.81% | -0.40% |
| 8 of 10 | 3,587 | 20.94% | 21.95% | 21.62% | 20.35% | 1.26% |
| 9 of 10 | 3,587 | 21.95% | 23.68% | 22.25% | 23.25% | -1.01% |
| 10 of 10 | 3,587 | 23.68% | 66.67% | 27.93% | 27.74% | 0.19% |
