# PB-66: global SHAP summary for the chosen model (deployable set)

Over the primary holdout. `measured direction` is the sign of the rank correlation between the feature's value and its SHAP contribution; `expected direction` is what was written down before training (`ml/phrases.py`). Where they disagree or the relationship is weak, the platform shows the neutral phrase.

| feature | plain label | mean abs shap | value vs shap (spearman) | measured direction | expected direction | agrees with economics | wording | share of total |
|---|---|---:|---:|---|---|---|---|---:|
| amount_usd | Amount requested | 0.3313 | -0.8427 | higher lowers risk | higher lowers risk | yes | direction | 45.56% |
| sector | Business sector | 0.1785 | - | no order (category) | no order (category) | yes | neutral | 24.54% |
| employees | Number of employees | 0.1072 | -0.7697 | higher lowers risk | higher lowers risk | yes | direction | 14.74% |
| new_business | New business | 0.0886 | 0.7070 | higher raises risk | higher raises risk | yes | direction | 12.18% |
| franchise | Franchise | 0.0217 | 0.3111 | higher raises risk | higher lowers risk | no | neutral | 2.98% |
