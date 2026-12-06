# PB-66: do the probabilities mean what they say? (primary holdout)

Ten equal slices by predicted probability, after the isotonic curve fitted on the development set's out-of-fold predictions. Brier 0.2268 before calibration, 0.1225 after, against 0.1288 for always predicting the development default rate.

| slice | loans | lowest_predicted | highest_predicted | mean_predicted | observed | difference |
|---|---:|---:|---:|---:|---:|---:|
| 1 of 10 | 3,587 | 0.00% | 6.72% | 5.92% | 5.30% | 0.62% |
| 2 of 10 | 3,587 | 6.72% | 8.01% | 7.67% | 7.83% | -0.16% |
| 3 of 10 | 3,587 | 8.01% | 9.66% | 8.84% | 8.61% | 0.23% |
| 4 of 10 | 3,587 | 9.66% | 12.74% | 10.05% | 10.40% | -0.35% |
| 5 of 10 | 3,587 | 12.74% | 12.94% | 12.84% | 13.30% | -0.46% |
| 6 of 10 | 3,586 | 12.94% | 15.85% | 15.21% | 15.06% | 0.15% |
| 7 of 10 | 3,587 | 15.85% | 17.22% | 16.22% | 16.28% | -0.06% |
| 8 of 10 | 3,587 | 17.22% | 20.73% | 19.53% | 19.77% | -0.23% |
| 9 of 10 | 3,587 | 20.73% | 26.09% | 23.31% | 23.25% | 0.06% |
| 10 of 10 | 3,587 | 26.09% | 73.33% | 31.61% | 32.00% | -0.39% |
