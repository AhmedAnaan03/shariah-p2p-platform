# PB-66: global SHAP for the full benchmark set (XGBoost)

Refitted on the development set and explained on the primary holdout, only to report the share each benchmark feature takes, `urban` above all. Never saved; decides nothing.

| feature | plain label | mean abs shap | value vs shap (spearman) | measured direction | expected direction | agrees with economics | wording | share of total |
|---|---|---:|---:|---|---|---|---|---:|
| amount_usd | Amount requested | 0.3597 | -0.9658 | higher lowers risk | higher lowers risk | yes | direction | 32.88% |
| jobs_created | Jobs to be created | 0.1444 | -0.7361 | higher lowers risk | no clear expectation | no | neutral | 13.20% |
| sector | Business sector | 0.1400 | - | no order (category) | no order (category) | yes | neutral | 12.80% |
| jobs_retained | Jobs kept | 0.1066 | 0.7284 | higher raises risk | no clear expectation | no | neutral | 9.74% |
| employees | Number of employees | 0.0887 | -0.7041 | higher lowers risk | higher lowers risk | yes | direction | 8.11% |
| naics_sector | Industry group | 0.0883 | - | no order (category) | no order (category) | yes | neutral | 8.08% |
| new_business | New business | 0.0860 | 0.7813 | higher raises risk | higher raises risk | yes | direction | 7.86% |
| urban | City or atoll | 0.0531 | 0.7109 | higher raises risk | higher lowers risk | no | neutral | 4.86% |
| franchise | Franchise | 0.0272 | 0.4954 | higher raises risk | higher lowers risk | no | neutral | 2.48% |
