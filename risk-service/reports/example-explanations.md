# Worked examples: why each application scored as it did

One holdout application per grade, scored and explained by the saved model exactly as the Flask service will (PB-24). `size` is the SHAP contribution in log-odds and `share` is how much of this application's total movement that factor accounts for.

## Grade A - probability of default 9.8%

The model does not flag this application at the saved threshold. What actually happened to this loan: **repaid**.

| feature | value |
|---|---|
| term_months | 36.0000 |
| purpose_group | personal |
| loan_to_income | 0.1176 |
| repayment_burden | 0.0392 |
| dti | 13.7500 |
| emp_length_years | 10.0000 |
| home_ownership | MORTGAGE |
| open_acc | 14.0000 |
| delinq_2yrs | 2.0000 |
| pub_rec | 0.0000 |

| label | direction | strength | size | share | phrase |
|---|---|---|---:|---:|---|
| Late payments, past 2 years | raises | moderate | 0.2382 | 24.11% | The borrower has been 30 or more days late on a repayment in the past two years. |
| Housing | lowers | moderate | 0.2063 | 20.88% | Whether the borrower rents, owns, owns with a home loan, or lives in family housing. |
| Amount against yearly income | lowers | moderate | 0.1878 | 19.01% | The amount requested is small next to the borrower's yearly income. |

## Grade B - probability of default 12.5%

The model does not flag this application at the saved threshold. What actually happened to this loan: **repaid**.

| feature | value |
|---|---|
| term_months | 36.0000 |
| purpose_group | personal |
| loan_to_income | 0.1754 |
| repayment_burden | 0.0585 |
| dti | 15.4700 |
| emp_length_years | 0.0000 |
| home_ownership | RENT |
| open_acc | 12.0000 |
| delinq_2yrs | 0.0000 |
| pub_rec | 0.0000 |

| label | direction | strength | size | share | phrase |
|---|---|---|---:|---:|---|
| Housing | raises | strong | 0.1948 | 31.77% | Whether the borrower rents, owns, owns with a home loan, or lives in family housing. |
| Existing repayments | lowers | moderate | 0.1053 | 17.17% | The borrower spends little of their income on existing repayments. |
| Amount against yearly income | lowers | moderate | 0.0991 | 16.17% | The amount requested is small next to the borrower's yearly income. |

## Grade C - probability of default 13.8%

The model does not flag this application at the saved threshold. What actually happened to this loan: **repaid**.

| feature | value |
|---|---|
| term_months | 36.0000 |
| purpose_group | personal |
| loan_to_income | 0.1891 |
| repayment_burden | 0.0630 |
| dti | 7.1900 |
| emp_length_years | 10.0000 |
| home_ownership | MORTGAGE |
| open_acc | 11.0000 |
| delinq_2yrs | 2.0000 |
| pub_rec | 1.0000 |

| label | direction | strength | size | share | phrase |
|---|---|---|---:|---:|---|
| Late payments, past 2 years | raises | moderate | 0.3110 | 24.99% | The borrower has been 30 or more days late on a repayment in the past two years. |
| Existing repayments | lowers | moderate | 0.2426 | 19.50% | The borrower spends little of their income on existing repayments. |
| Judgments and written-off debts | raises | moderate | 0.2224 | 17.87% | The borrower has a court judgment, bankruptcy or written-off debt on record. |

## Grade D - probability of default 23.2%

The model flags this application at the saved threshold. What actually happened to this loan: **repaid**.

| feature | value |
|---|---|
| term_months | 60.0000 |
| purpose_group | personal |
| loan_to_income | 0.2417 |
| repayment_burden | 0.0483 |
| dti | 20.1100 |
| emp_length_years | 2.0000 |
| home_ownership | MORTGAGE |
| open_acc | 14.0000 |
| delinq_2yrs | 1.0000 |
| pub_rec | 0.0000 |

| label | direction | strength | size | share | phrase |
|---|---|---|---:|---:|---|
| Repayment period | raises | strong | 0.5963 | 62.51% | The repayment period is long, which leaves more time for things to go wrong. |
| Housing | lowers | slight | 0.1359 | 14.25% | Whether the borrower rents, owns, owns with a home loan, or lives in family housing. |
| Late payments, past 2 years | raises | slight | 0.0774 | 8.11% | The borrower has been 30 or more days late on a repayment in the past two years. |

## Grade E - probability of default 29.5%

The model flags this application at the saved threshold. What actually happened to this loan: **repaid**.

| feature | value |
|---|---|
| term_months | 36.0000 |
| purpose_group | personal |
| loan_to_income | 0.1228 |
| repayment_burden | 0.0409 |
| dti | 32.8000 |
| emp_length_years | 6.0000 |
| home_ownership | RENT |
| open_acc | 27.0000 |
| delinq_2yrs | 0.0000 |
| pub_rec | 1.0000 |

| label | direction | strength | size | share | phrase |
|---|---|---|---:|---:|---|
| Existing repayments | raises | strong | 0.3883 | 30.65% | The borrower already spends a large share of their income on existing repayments. |
| Judgments and written-off debts | raises | moderate | 0.2510 | 19.81% | The borrower has a court judgment, bankruptcy or written-off debt on record. |
| Housing | raises | moderate | 0.2297 | 18.13% | Whether the borrower rents, owns, owns with a home loan, or lives in family housing. |
