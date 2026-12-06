# PB-66: global SHAP summary for the chosen model (deployable set)

Over the primary holdout. `measured direction` is the sign of the rank correlation between the feature's value and its SHAP contribution; `expected direction` is what was written down before training (`ml/phrases.py`). Where they disagree or the relationship is weak, the platform shows the neutral phrase.

| feature | plain label | mean abs shap | value vs shap (spearman) | measured direction | expected direction | agrees with economics | wording | share of total |
|---|---|---:|---:|---|---|---|---|---:|
| amount_usd | Amount requested | 0.4163 | -0.8770 | higher lowers risk | higher lowers risk | yes | direction | 52.11% |
| sector | Business sector | 0.1808 | - | no order (category) | no order (category) | yes | neutral | 22.63% |
| employees | Number of employees | 0.1018 | -0.7233 | higher lowers risk | higher lowers risk | yes | direction | 12.74% |
| new_business | New business | 0.0740 | 0.6271 | higher raises risk | higher raises risk | yes | direction | 9.26% |
| franchise | Franchise | 0.0261 | 0.3884 | higher raises risk | higher lowers risk | no | neutral | 3.26% |
