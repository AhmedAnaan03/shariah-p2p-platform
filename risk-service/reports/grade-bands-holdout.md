# PB-22: risk grades on the holdout

Cut-offs were worked out from the development set's out-of-fold probabilities and rounded to the nearest half a percentage point; they are saved with the model and never recomputed.

| grade | probability band | loans | share of loans | defaults | observed default rate |
|---|---|---:|---:|---:|---:|
| A | under 10.0% | 33,376 | 21.47% | 2,896 | 8.68% |
| B | 10.0% to under 13.5% | 37,751 | 24.28% | 4,503 | 11.93% |
| C | 13.5% to under 17.0% | 34,631 | 22.27% | 5,196 | 15.00% |
| D | 17.0% to under 24.0% | 34,780 | 22.37% | 6,751 | 19.41% |
| E | 24.0% and above | 14,942 | 9.61% | 4,276 | 28.62% |
