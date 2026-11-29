# PB-23: global SHAP summary, with the economics check

Mean absolute SHAP is how much each feature moves a prediction on average. `measured direction` is the sign of the rank correlation between the feature's value and its SHAP contribution in this fitted model; `expected direction` is what credit economics says it should be (`ml/phrases.py`). Where the two disagree, or the relationship is too weak, the platform shows the feature's neutral phrase instead of a claim about the application.

| feature | plain label | mean abs shap | value vs shap (spearman) | measured direction | expected direction | agrees with economics | wording | share of total |
|---|---|---:|---:|---|---|---|---|---:|
| home_ownership | Housing | 0.1881 | - | no order (category) | no order (category) | yes | neutral | 21.93% |
| dti | Existing repayments | 0.1731 | 0.9792 | higher raises risk | higher raises risk | yes | direction | 20.18% |
| loan_to_income | Amount against yearly income | 0.1460 | 0.9683 | higher raises risk | higher raises risk | yes | direction | 17.01% |
| term_months | Repayment period | 0.1152 | 0.4875 | higher raises risk | higher raises risk | yes | direction | 13.43% |
| pub_rec | Judgments and written-off debts | 0.0740 | 0.6309 | higher raises risk | higher raises risk | yes | direction | 8.62% |
| delinq_2yrs | Late payments, past 2 years | 0.0555 | 0.6838 | higher raises risk | higher raises risk | yes | direction | 6.46% |
| emp_length_years | Years in the job or business | 0.0508 | -0.5657 | higher lowers risk | higher lowers risk | yes | direction | 5.92% |
| purpose_group | Purpose of financing | 0.0188 | - | no order (category) | no order (category) | yes | neutral | 2.19% |
| open_acc | Open credit facilities | 0.0184 | 0.5474 | higher raises risk | higher raises risk | yes | direction | 2.15% |
| repayment_burden | Repayment against monthly income | 0.0182 | -0.2029 | higher lowers risk | higher raises risk | no | neutral | 2.12% |
