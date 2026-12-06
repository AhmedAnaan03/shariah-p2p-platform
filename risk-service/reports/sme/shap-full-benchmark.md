# PB-66: global SHAP for the full benchmark set (XGBoost)

Refitted on the development set and explained on the primary holdout, only to report the share each benchmark feature takes, `urban` above all. Never saved; decides nothing.

| feature | plain label | mean abs shap | value vs shap (spearman) | measured direction | expected direction | agrees with economics | wording | share of total |
|---|---|---:|---:|---|---|---|---|---:|
| amount_usd | Amount requested | 0.3153 | -0.8396 | higher lowers risk | higher lowers risk | yes | direction | 29.40% |
| jobs_created | Jobs to be created | 0.1484 | -0.7837 | higher lowers risk | no clear expectation | no | neutral | 13.84% |
| sector | Business sector | 0.1394 | - | no order (category) | no order (category) | yes | neutral | 12.99% |
| employees | Number of employees | 0.1075 | -0.8675 | higher lowers risk | higher lowers risk | yes | direction | 10.02% |
| jobs_retained | Jobs kept | 0.1051 | 0.7035 | higher raises risk | no clear expectation | no | neutral | 9.80% |
| new_business | New business | 0.1010 | 0.7516 | higher raises risk | higher raises risk | yes | direction | 9.42% |
| naics_sector | Industry group | 0.0841 | - | no order (category) | no order (category) | yes | neutral | 7.84% |
| urban | City or atoll | 0.0481 | 0.7038 | higher raises risk | higher lowers risk | no | neutral | 4.48% |
| franchise | Franchise | 0.0236 | 0.3797 | higher raises risk | higher lowers risk | no | neutral | 2.20% |
