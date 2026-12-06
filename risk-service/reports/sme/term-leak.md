# PB-66: the loan term leaks the outcome

Every labelled loan approved FY2001-2009 (the single-feature AUCs: FY2001-2005, 284,777 loans). A standard term is one of 6, 12, 24, 36, 48, 60, 72, 84, 96, 120, 180, 240, 300 months. The AUCs are orientation-free (whichever way separates better). The term is therefore neither a feature nor a population filter.

| measure | default rate, share or AUC | loans | defaults |
|---|---:|---|---|
| standard term | 0.0355 | 318,960 | 11,319 |
| non-standard term | 0.6748 | 171,783 | 115,924 |
| 240-month term | 0.0008 | 31,934 | 27 |
| 300-month term | 0.0008 | 13,690 | 11 |
| charged-off loans on a non-standard term | 0.9110 | - | - |
| paid loans on a non-standard term | 0.1537 | - | - |
| auc of the non-standard flag alone (FY2001-2005) | 0.8720 | - | - |
| auc of the term alone (FY2001-2005) | 0.8455 | - | - |
