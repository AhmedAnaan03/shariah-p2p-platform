# PB-66: global SHAP for the full benchmark set (XGBoost)

Refitted on the development set and explained on the primary holdout, only to report the share each benchmark feature takes, `urban` above all. Never saved; decides nothing.

| feature | plain label | mean abs shap | value vs shap (spearman) | measured direction | expected direction | agrees with economics | wording | share of total |
|---|---|---:|---:|---|---|---|---|---:|
| amount_usd | Amount requested | 0.3914 | -0.8946 | higher lowers risk | higher lowers risk | yes | direction | 36.07% |
| sector | Business sector | 0.1379 | - | no order (category) | no order (category) | yes | neutral | 12.71% |
| jobs_created | Jobs to be created | 0.1230 | -0.6787 | higher lowers risk | no clear expectation | no | neutral | 11.34% |
| jobs_retained | Jobs kept | 0.1036 | 0.6894 | higher raises risk | no clear expectation | no | neutral | 9.55% |
| employees | Number of employees | 0.0994 | -0.8508 | higher lowers risk | higher lowers risk | yes | direction | 9.16% |
| new_business | New business | 0.0821 | 0.7298 | higher raises risk | higher raises risk | yes | direction | 7.56% |
| naics_sector | Industry group | 0.0727 | - | no order (category) | no order (category) | yes | neutral | 6.70% |
| urban | City or atoll | 0.0453 | 0.6860 | higher raises risk | higher lowers risk | no | neutral | 4.18% |
| franchise | Franchise | 0.0296 | 0.4451 | higher raises risk | higher lowers risk | no | neutral | 2.73% |
