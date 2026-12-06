# PB-66: global SHAP summary for the chosen model (deployable set)

Over the primary holdout. `measured direction` is the sign of the rank correlation between the feature's value and its SHAP contribution; `expected direction` is what was written down before training (`ml/phrases.py`). Where they disagree or the relationship is weak, the platform shows the neutral phrase.

| feature | plain label | mean abs shap | value vs shap (spearman) | measured direction | expected direction | agrees with economics | wording | share of total |
|---|---|---:|---:|---|---|---|---|---:|
| amount_usd | Amount requested | 0.3494 | -0.9740 | higher lowers risk | higher lowers risk | yes | direction | 48.30% |
| sector | Business sector | 0.1896 | - | no order (category) | no order (category) | yes | neutral | 26.21% |
| employees | Number of employees | 0.0897 | -0.6348 | higher lowers risk | higher lowers risk | yes | direction | 12.40% |
| new_business | New business | 0.0724 | 0.6810 | higher raises risk | higher raises risk | yes | direction | 10.00% |
| franchise | Franchise | 0.0223 | 0.4817 | higher raises risk | higher lowers risk | no | neutral | 3.09% |
