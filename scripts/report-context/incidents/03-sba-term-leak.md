# The SBA loan term column leaks the outcome (PB-66)

**What happened.** The plan for the SME model (trained on the US SBA business-loan data) was to
cap the loan term at 60 months and drop real-estate terms of 240 months or more. A column-by-
column leakage audit (`risk-service/reports/sme/leakage-audit.md`) showed that the recorded term
of a charged-off loan is not the term it was written for: loans that defaulted early carry a
shortened, non-standard term. The term alone separated defaults from repaid loans far better
than any real signal could.

**How it was found.** By the audit itself (`term_leak()` in `risk-service/ml/sme/dataset.py`):
default rates and a one-feature AUC for loans with standard against non-standard terms
(`reports/sme/term-leak.md`).

**Fix.** The term is neither a feature nor a filter: any cut on it selects on the outcome. The
cost is a model that cannot use term at all, accepted and written up. The synthetic SBA file used
in CI has the leak built in, so the audit is tested (TC-66-31).

**Lesson.** A leak is any input that already knows the answer, and a filter can leak as much as
a feature. Audit every column before choosing features, and be suspicious of a single column
that predicts too well.

Sources: `docs/report-notes/PB-66.md` ("The finding: the SBA term column leaks the outcome").
