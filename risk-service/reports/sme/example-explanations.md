# Worked examples: why each application scored as it did

One primary-holdout loan per grade, scored and explained by the saved model. `size` is the SHAP contribution in log-odds and `share` that factor's part of the application's total movement.

## Grade A - probability of default 9.1%

The model does not flag this application at the saved threshold. What actually happened to this loan: **repaid**.

| feature | value |
|---|---|
| sector | manufacturing |
| new_business | 0.0000 |
| amount_usd | 300,000.0000 |
| employees | 3.0000 |
| franchise | 0.0000 |

| label | direction | strength | size | share | phrase |
|---|---|---|---:|---:|---|
| Amount requested | lowers | strong | 0.4156 | 69.85% | The amount requested is large, and larger business financing was repaid more often in the training data. |
| New business | lowers | slight | 0.0820 | 13.78% | The business is established: it has been trading for more than two years. |
| Number of employees | raises | slight | 0.0650 | 10.92% | The business has few employees, so it has less to fall back on. |

## Grade B - probability of default 12.1%

The model does not flag this application at the saved threshold. What actually happened to this loan: **repaid**.

| feature | value |
|---|---|
| sector | other_services |
| new_business | 1.0000 |
| amount_usd | 400,000.0000 |
| employees | 1.0000 |
| franchise | 0.0000 |

| label | direction | strength | size | share | phrase |
|---|---|---|---:|---:|---|
| Amount requested | lowers | strong | 0.4068 | 56.44% | The amount requested is large, and larger business financing was repaid more often in the training data. |
| New business | raises | moderate | 0.1736 | 24.09% | The business is new: it has been trading for two years or less. |
| Business sector | lowers | slight | 0.0677 | 9.39% | The sector the business works in, such as retail, tourism or manufacturing. |

## Grade C - probability of default 16.4%

The model flags this application at the saved threshold. What actually happened to this loan: **defaulted**.

| feature | value |
|---|---|
| sector | other_services |
| new_business | 0.0000 |
| amount_usd | 100,000.0000 |
| employees | 6.0000 |
| franchise | 1.0000 |

| label | direction | strength | size | share | phrase |
|---|---|---|---:|---:|---|
| Amount requested | raises | strong | 0.1250 | 31.54% | The amount requested is small, and smaller business financing was repaid less often in the training data. |
| New business | lowers | moderate | 0.1058 | 26.72% | The business is established: it has been trading for more than two years. |
| Franchise | raises | moderate | 0.0597 | 15.06% | Whether the business is part of a franchise. |

## Grade D - probability of default 17.5%

The model flags this application at the saved threshold. What actually happened to this loan: **repaid**.

| feature | value |
|---|---|
| sector | other_services |
| new_business | 1.0000 |
| amount_usd | 255,000.0000 |
| employees | 1.0000 |
| franchise | 1.0000 |

| label | direction | strength | size | share | phrase |
|---|---|---|---:|---:|---|
| Franchise | raises | strong | 0.2212 | 32.52% | Whether the business is part of a franchise. |
| Amount requested | lowers | moderate | 0.1815 | 26.69% | The amount requested is large, and larger business financing was repaid more often in the training data. |
| New business | raises | moderate | 0.1432 | 21.06% | The business is new: it has been trading for two years or less. |

## Grade E - probability of default 26.3%

The model flags this application at the saved threshold. What actually happened to this loan: **defaulted**.

| feature | value |
|---|---|
| sector | retail |
| new_business | 0.0000 |
| amount_usd | 24,000.0000 |
| employees | 8.0000 |
| franchise | 0.0000 |

| label | direction | strength | size | share | phrase |
|---|---|---|---:|---:|---|
| Amount requested | raises | strong | 0.6141 | 68.88% | The amount requested is small, and smaller business financing was repaid less often in the training data. |
| Business sector | raises | moderate | 0.2015 | 22.60% | The sector the business works in, such as retail, tourism or manufacturing. |
| Number of employees | lowers | slight | 0.0497 | 5.57% | The business has many employees, which usually means a more established business. |
