# PB-66: risk grades on the primary holdout

The LendingClub model's fixed cut-offs (0.100 / 0.135 / 0.170 / 0.240). Default rates rise from A to E: **yes**. Grades under 2% or over 50% of loans: **none**.

| grade | probability band | loans | share of loans | defaults | observed default rate | mean predicted |
|---|---|---:|---:|---:|---:|---:|
| A | under 10.0% | 11,638 | 32.45% | 886 | 7.61% | 7.71% |
| B | 10.0% to under 13.5% | 4,900 | 13.66% | 574 | 11.71% | 11.84% |
| C | 13.5% to under 17.0% | 7,049 | 19.65% | 1,138 | 16.14% | 15.57% |
| D | 17.0% to under 24.0% | 9,286 | 25.89% | 1,980 | 21.32% | 21.47% |
| E | 24.0% and above | 2,996 | 8.35% | 867 | 28.94% | 28.77% |
