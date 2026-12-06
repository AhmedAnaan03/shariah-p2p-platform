# PB-66: every raw column, kept or dropped

Roles and reasons from `ml/sme/dataset.py`.

| column | role | reason | note |
|---|---|---|---|
| LoanNr_ChkDgt | identifier | Identifies the loan or the borrower; no meaning for risk. |  |
| Name | identifier | Identifies the loan or the borrower; no meaning for risk. |  |
| City | protected_or_proxy | US location; can stand in for protected characteristics. Left out for fairness, as in PB-12. | US city. |
| State | protected_or_proxy | US location; can stand in for protected characteristics. Left out for fairness, as in PB-12. | US state; PB-12 left out the LendingClub equivalent for the same reason. |
| Zip | protected_or_proxy | US location; can stand in for protected characteristics. Left out for fairness, as in PB-12. | US ZIP code: a known proxy for race and income area. |
| Bank | lender | Describes the lender, not the borrower. | Not a feature. Used once, to leave out two lenders' standardised small-loan programmes (EXCLUDED_LENDERS). |
| BankState | lender | Describes the lender, not the borrower. |  |
| NAICS | feature | Used to build a feature (see FEATURES). | Mapped to our 15 sectors (deployable) and to its 2-digit sector (full benchmark). |
| ApprovalDate | population_filter | Only used to choose the modelling population or the split. | Redundant with ApprovalFY for the population; never a feature. |
| ApprovalFY | population_filter | Only used to choose the modelling population or the split. | Chooses FY2001-2007 and splits development from the stress test. As a feature it would encode the economy of that year. |
| Term | outcome_leak | Only exists, or only takes its value, once the loan has been charged off or repaid. | The recorded term of a charged-off loan is not its original term: a standard term (12, 36, 60, 84, 120, 240 months...) defaults 3.5% of the time and any other term 67%, a 'non-standard term' flag alone scores AUC 0.87, and 240- and 300-month loans show almost no defaults even through 2008. Not a feature, and not a filter either (see term_leak). |
| NoEmp | feature | Used to build a feature (see FEATURES). |  |
| NewExist | feature | Used to build a feature (see FEATURES). |  |
| CreateJob | feature | Used to build a feature (see FEATURES). | Full benchmark set only: declared at application, but not on our form. |
| RetainedJob | feature | Used to build a feature (see FEATURES). | Full benchmark set only: declared at application, but not on our form. |
| FranchiseCode | feature | Used to build a feature (see FEATURES). |  |
| UrbanRural | feature | Used to build a feature (see FEATURES). | Full benchmark set only (docs/decisions.md, 6 Dec 2026). |
| RevLineCr | population_filter | Only used to choose the modelling population or the split. | Revolving lines (Y) and undocumented codes (T, others) are left out; N and 0 kept. Not a feature: '0' disappears in FY2010, so as a feature it would encode the year. |
| LowDoc | era_proxy | Coded differently from one year to the next, so it tells the model the year rather than anything about the borrower. | The reduced-paperwork programme: 'Y' for half the FY1995 loans and none from FY2006. |
| ChgOffDate | outcome_leak | Only exists, or only takes its value, once the loan has been charged off or repaid. | The date the loan was charged off: filled in for 157,511 of the 157,558 charged-off loans. |
| DisbursementDate | after_scoring | Only known after the loan was approved; our platform scores before funding. |  |
| DisbursementGross | after_scoring | Only known after the loan was approved; our platform scores before funding. | Paid out after approval, and different from GrAppv for 31% of loans. |
| BalanceGross | outcome_leak | Only exists, or only takes its value, once the loan has been charged off or repaid. | Outstanding balance at the data snapshot; zero for all but 14 loans. |
| MIS_Status | target | The loan outcome; becomes the label. |  |
| ChgOffPrinGr | outcome_leak | Only exists, or only takes its value, once the loan has been charged off or repaid. | The amount written off; above zero almost exactly when the loan was charged off. |
| GrAppv | feature | Used to build a feature (see FEATURES). |  |
| SBA_Appv | lender_risk_output | The SBA's own decision on the loan, made with information we don't see. Learning it would copy that decision. | The SBA guarantee, decided after the bank's own assessment. |
