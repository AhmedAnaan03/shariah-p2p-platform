# Worked examples: why each application scored as it did

One primary-holdout loan per grade, scored and explained by the saved model. `size` is the SHAP contribution in log-odds and `share` that factor's part of the application's total movement.

## Grade A - probability of default 8.6%

The model does not flag this application at the saved threshold. What actually happened to this loan: **repaid**.

| feature | value |
|---|---|
| sector | other_services |
| new_business | 0.0000 |
| amount_usd | 370,000.0000 |
| employees | 5.0000 |
| franchise | 0.0000 |

| label | direction | strength | size | share | phrase |
|---|---|---|---:|---:|---|
| Amount requested | lowers | strong | 0.5445 | 68.78% | The amount requested is large, and larger business financing was repaid more often in the training data. |
| New business | lowers | slight | 0.0882 | 11.15% | The business is established: it has been trading for more than two years. |
| Number of employees | raises | slight | 0.0811 | 10.24% | The business has few employees, so it has less to fall back on. |

## Grade B - probability of default 10.3%

The model does not flag this application at the saved threshold. What actually happened to this loan: **repaid**.

| feature | value |
|---|---|
| sector | other_services |
| new_business | 1.0000 |
| amount_usd | 480,000.0000 |
| employees | 2.0000 |
| franchise | 0.0000 |

| label | direction | strength | size | share | phrase |
|---|---|---|---:|---:|---|
| Amount requested | lowers | strong | 0.4559 | 55.54% | The amount requested is large, and larger business financing was repaid more often in the training data. |
| New business | raises | moderate | 0.1643 | 20.01% | The business is new: it has been trading for two years or less. |
| Business sector | lowers | slight | 0.0779 | 9.48% | The sector the business works in, such as retail, tourism or manufacturing. |

## Grade C - probability of default 14.8%

The model does not flag this application at the saved threshold. What actually happened to this loan: **repaid**.

| feature | value |
|---|---|
| sector | construction |
| new_business | 0.0000 |
| amount_usd | 140,000.0000 |
| employees | 2.0000 |
| franchise | 0.0000 |

| label | direction | strength | size | share | phrase |
|---|---|---|---:|---:|---|
| Amount requested | lowers | strong | 0.0680 | 33.78% | The amount requested is large, and larger business financing was repaid more often in the training data. |
| Number of employees | raises | moderate | 0.0395 | 19.63% | The business has few employees, so it has less to fall back on. |
| Business sector | raises | moderate | 0.0395 | 19.60% | The sector the business works in, such as retail, tourism or manufacturing. |

## Grade D - probability of default 17.2%

The model flags this application at the saved threshold. What actually happened to this loan: **repaid**.

| feature | value |
|---|---|
| sector | manufacturing |
| new_business | 0.0000 |
| amount_usd | 100,000.0000 |
| employees | 11.0000 |
| franchise | 0.0000 |

| label | direction | strength | size | share | phrase |
|---|---|---|---:|---:|---|
| Amount requested | raises | strong | 0.3106 | 76.45% | The amount requested is small, and smaller business financing was repaid less often in the training data. |
| Number of employees | lowers | moderate | 0.0719 | 17.70% | The business has many employees, which usually means a more established business. |
| Business sector | lowers | slight | 0.0168 | 4.13% | The sector the business works in, such as retail, tourism or manufacturing. |

## Grade E - probability of default 26.1%

The model flags this application at the saved threshold. What actually happened to this loan: **repaid**.

| feature | value |
|---|---|
| sector | manufacturing |
| new_business | 0.0000 |
| amount_usd | 35,000.0000 |
| employees | 1.0000 |
| franchise | 0.0000 |

| label | direction | strength | size | share | phrase |
|---|---|---|---:|---:|---|
| Amount requested | raises | strong | 0.6237 | 87.48% | The amount requested is small, and smaller business financing was repaid less often in the training data. |
| Number of employees | raises | slight | 0.0422 | 5.92% | The business has few employees, so it has less to fall back on. |
| Business sector | lowers | slight | 0.0397 | 5.57% | The sector the business works in, such as retail, tourism or manufacturing. |
