# PB-66: risk grades on the primary holdout

The LendingClub model's fixed cut-offs (0.100 / 0.135 / 0.170 / 0.240). Default rates rise from A to E: **yes**. Grades under 2% or over 50% of loans: **none**.

| grade | probability band | loans | share of loans | defaults | observed default rate | mean predicted |
|---|---|---:|---:|---:|---:|---:|
| A | under 10.0% | 12,728 | 35.48% | 980 | 7.70% | 7.82% |
| B | 10.0% to under 13.5% | 5,404 | 15.07% | 683 | 12.64% | 12.15% |
| C | 13.5% to under 17.0% | 6,661 | 18.57% | 1,028 | 15.43% | 15.72% |
| D | 17.0% to under 24.0% | 6,116 | 17.05% | 1,249 | 20.42% | 20.30% |
| E | 24.0% and above | 4,960 | 13.83% | 1,505 | 30.34% | 29.91% |
