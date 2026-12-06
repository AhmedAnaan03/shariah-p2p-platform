# PB-66: our 15 sectors in the development set, and the pooled group

NAICS codes mapped by `ml/sme/naics_sectors.csv` (longest prefix wins). Each sector's own figures, before pooling. Sectors with under 1% of the development loans, and unknown or missing ones, are pooled as `less_common` for the model (last row): too few loans each to estimate a default rate the model should act on (202 fishing loans, 53% charged off, would grade every Maldivian fishing business E). The training-range check flags a pooled request as a rare sector.

| sector | loans | defaults | rate | share of loans | pooled as less_common |
|---|---:|---:|---:|---:|---|
| other_services | 38,691 | 5,625 | 14.54% | 26.97% | no |
| retail | 33,435 | 6,067 | 18.15% | 23.30% | no |
| food_and_beverage | 19,134 | 3,417 | 17.86% | 13.34% | no |
| manufacturing | 14,248 | 1,861 | 13.06% | 9.93% | no |
| construction | 9,614 | 1,631 | 16.96% | 6.70% | no |
| health | 9,292 | 686 | 7.38% | 6.48% | no |
| transport | 4,362 | 675 | 15.47% | 3.04% | no |
| tourism | 3,587 | 216 | 6.02% | 2.50% | no |
| technology | 3,337 | 554 | 16.60% | 2.33% | no |
| alcohol_tobacco | 2,755 | 310 | 11.25% | 1.92% | no |
| conventional_finance | 1,975 | 279 | 14.13% | 1.38% | no |
| education | 1,474 | 208 | 14.11% | 1.03% | no |
| agriculture | 1,306 | 122 | 9.34% | 0.91% | yes |
| fisheries | 202 | 107 | 52.97% | 0.14% | yes |
| (unknown or missing) | 51 | 14 | 27.45% | 0.04% | yes |
| gambling_adult_entertainment | 9 | 2 | 22.22% | 0.01% | yes |
| less_common (the pooled group) | 1,568 | 245 | 15.62% | 1.09% | yes |
