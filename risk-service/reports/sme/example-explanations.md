# Worked examples: why each application scored as it did

One primary-holdout loan per grade, scored and explained by the saved model. `size` is the SHAP contribution in log-odds and `share` that factor's part of the application's total movement.

## Grade A - probability of default 6.9%

The model does not flag this application at the saved threshold. What actually happened to this loan: **repaid**.

| feature | value |
|---|---|
| sector | other_services |
| new_business | 0.0000 |
| amount_usd | 177,000.0000 |
| employees | 25.0000 |
| franchise | 0.0000 |

| label | direction | strength | size | share | phrase |
|---|---|---|---:|---:|---|
| Amount requested | lowers | strong | 0.4727 | 46.19% | The amount requested is large, and larger business financing was repaid more often in the training data. |
| Number of employees | lowers | strong | 0.3220 | 31.46% | The business has many employees, which usually means a more established business. |
| New business | lowers | slight | 0.1140 | 11.14% | The business is established: it has been trading for more than two years. |

## Grade B - probability of default 12.9%

The model does not flag this application at the saved threshold. What actually happened to this loan: **repaid**.

| feature | value |
|---|---|
| sector | food_and_beverage |
| new_business | 0.0000 |
| amount_usd | 292,000.0000 |
| employees | 15.0000 |
| franchise | 0.0000 |

| label | direction | strength | size | share | phrase |
|---|---|---|---:|---:|---|
| Amount requested | lowers | strong | 0.4589 | 49.71% | The amount requested is large, and larger business financing was repaid more often in the training data. |
| Business sector | raises | strong | 0.3106 | 33.65% | The sector the business works in, such as retail, tourism or manufacturing. |
| New business | lowers | slight | 0.1075 | 11.65% | The business is established: it has been trading for more than two years. |

## Grade C - probability of default 16.1%

The model does not flag this application at the saved threshold. What actually happened to this loan: **repaid**.

| feature | value |
|---|---|
| sector | other_services |
| new_business | 1.0000 |
| amount_usd | 75,000.0000 |
| employees | 7.0000 |
| franchise | 0.0000 |

| label | direction | strength | size | share | phrase |
|---|---|---|---:|---:|---|
| Business sector | lowers | strong | 0.0981 | 50.06% | The sector the business works in, such as retail, tourism or manufacturing. |
| New business | raises | moderate | 0.0412 | 21.03% | The business is new: it has been trading for two years or less. |
| Number of employees | raises | moderate | 0.0309 | 15.76% | The business has few employees, so it has less to fall back on. |

## Grade D - probability of default 17.2%

The model does not flag this application at the saved threshold. What actually happened to this loan: **repaid**.

| feature | value |
|---|---|
| sector | retail |
| new_business | 1.0000 |
| amount_usd | 240,000.0000 |
| employees | 4.0000 |
| franchise | 0.0000 |

| label | direction | strength | size | share | phrase |
|---|---|---|---:|---:|---|
| Amount requested | lowers | strong | 0.2894 | 38.82% | The amount requested is large, and larger business financing was repaid more often in the training data. |
| New business | raises | moderate | 0.1858 | 24.92% | The business is new: it has been trading for two years or less. |
| Business sector | raises | moderate | 0.1830 | 24.55% | The sector the business works in, such as retail, tourism or manufacturing. |

## Grade E - probability of default 38.7%

The model flags this application at the saved threshold. What actually happened to this loan: **defaulted**.

| feature | value |
|---|---|
| sector | technology |
| new_business | 0.0000 |
| amount_usd | 10,000.0000 |
| employees | 1.0000 |
| franchise | 0.0000 |

| label | direction | strength | size | share | phrase |
|---|---|---|---:|---:|---|
| Amount requested | raises | strong | 0.9885 | 90.10% | The amount requested is small, and smaller business financing was repaid less often in the training data. |
| Number of employees | raises | slight | 0.0546 | 4.97% | The business has few employees, so it has less to fall back on. |
| Business sector | raises | slight | 0.0281 | 2.56% | The sector the business works in, such as retail, tourism or manufacturing. |
