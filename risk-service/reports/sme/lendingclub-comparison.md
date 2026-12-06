# PB-66: against the LendingClub model's business-loan AUC

**These AUCs come from different populations and are not a like-for-like comparison.** The LendingClub figure is US consumer-platform loans for a business purpose, 2007-2018, scored with personal-finance features; the business-loan model's figures are SBA small-business loans, scored with business features. The LendingClub model cannot score SBA loans (it needs income and debt), and this model cannot score LendingClub loans, so no common test set exists. Intervals: approximate 95% (Hanley and McNeil).

| model | scored on | loans | defaults | auc | auc low | auc high |
|---|---|---:|---:|---:|---:|---:|
| LendingClub model v1.0.0 (self_declared set) | business-purpose loans in its holdout: US consumer-platform loans, 2007-2018 | 1,947 | 499 | 0.5820 | 0.5523 | 0.6116 |
| Business-loan model v1.0.0 | primary holdout: SBA loans approved FY2001-2005 | 35,869 | 5,445 | 0.6535 | 0.6451 | 0.6619 |
| Business-loan model v1.0.0 | stress test: SBA loans approved FY2006-2007 | 68,403 | 23,306 | 0.6418 | 0.6373 | 0.6463 |
