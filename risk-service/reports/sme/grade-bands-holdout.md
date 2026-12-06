# PB-66: risk grades on the primary holdout

The LendingClub model's fixed cut-offs (0.100 / 0.135 / 0.170 / 0.240). Default rates rise from A to E: **yes**. Grades under 2% or over 50% of loans: **none**.

| grade | probability band | loans | share of loans | defaults | observed default rate | mean predicted |
|---|---|---:|---:|---:|---:|---:|
| A | under 10.0% | 12,924 | 33.75% | 995 | 7.70% | 7.77% |
| B | 10.0% to under 13.5% | 5,169 | 13.50% | 644 | 12.46% | 12.12% |
| C | 13.5% to under 17.0% | 5,515 | 14.40% | 842 | 15.27% | 15.35% |
| D | 17.0% to under 24.0% | 7,502 | 19.59% | 1,514 | 20.18% | 19.84% |
| E | 24.0% and above | 7,178 | 18.75% | 2,371 | 33.03% | 33.67% |
