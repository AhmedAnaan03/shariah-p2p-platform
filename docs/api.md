# Risk service API

The Flask risk service (`risk-service/`) is called by the Laravel web app, server to server. The
browser never talks to it. Base URL in development: `http://127.0.0.1:5001` (`RISK_SERVICE_URL`).

Every response is JSON, errors included: `{"error": "<HTTP reason>", "message": "..."}`, plus
`errors` on a 422.

## Authentication

`POST /score` needs the shared secret in a header:

```
X-Risk-Service-Key: <RISK_SERVICE_KEY>
```

The same value is set in `risk-service/.env` and `web/.env`, both git-ignored. It is never in the
code. The comparison takes constant time (`hmac.compare_digest`).

| Situation | Status |
|---|---|
| Header missing or wrong | `401 Unauthorized` |
| `RISK_SERVICE_KEY` not set on the service | `503 Service Unavailable`: scoring is off rather than open |

`GET /health` needs no key.

## `GET /health`

```json
{"status": "ok", "service": "risk-service", "service_version": "0.1.0", "model_version": "1.0.0"}
```

`model_version` is the committed model that `/score` uses (`null` before any model is trained).

## `POST /score`

Scores one application. The body is the ten `self_declared` features, worked out by the web
app's `App\Support\RiskFeatures`. The shared fixture `risk-service/tests/fixtures/feature_parity.json`
proves the PHP and Python sides compute the same values.

### Request

```json
{
  "features": {
    "term_months": 36,
    "purpose_group": "business",
    "loan_to_income": 0.25,
    "repayment_burden": 0.0833333333,
    "dti": 15.0,
    "emp_length_years": 7,
    "home_ownership": "MORTGAGE",
    "open_acc": 3,
    "delinq_2yrs": 1,
    "pub_rec": 0
  }
}
```

| Feature | Type | Allowed | Meaning |
|---|---|---|---|
| `term_months` | whole number | 1–120 | Tenure in months |
| `purpose_group` | text | `business`, `education`, `personal` | Purpose of the financing |
| `loan_to_income` | number | 0–100 | Amount ÷ yearly income |
| `repayment_burden` | number | 0–100 | (Amount ÷ tenure) ÷ monthly income |
| `dti` | number | 0–1000 | Existing monthly debt repayments ÷ monthly income × 100 |
| `emp_length_years` | whole number | 0–10 | Years in the job or business (10 = ten or more) |
| `home_ownership` | text | `RENT`, `OWN`, `MORTGAGE`, `OTHER` | Housing (family home is `OTHER`) |
| `open_acc` | whole number | 0–100 | Open loans, financing facilities and cards |
| `delinq_2yrs` | whole number | 0–100 | Times 30+ days late in the past two years |
| `pub_rec` | whole number | 0–100 | Court judgments, bankruptcies, written-off debts |

All ten are required, in any order. An unknown feature is refused rather than ignored. These
limits are sanity limits, not the training range: a value inside them but outside what the
model learned from is still scored, and listed in `out_of_range`.

### 200 response

```json
{
  "probability_of_default": 0.2411,
  "grade": "E",
  "flagged": true,
  "model_version": "1.0.0",
  "top_factors": [
    {
      "feature": "purpose_group",
      "label": "Purpose of financing",
      "direction": "raises",
      "phrase": "What the financing is for: business, education or personal use.",
      "size": 0.5365,
      "share": 0.592,
      "strength": "strong",
      "value": "business"
    }
  ],
  "out_of_range": []
}
```

| Field | Meaning |
|---|---|
| `probability_of_default` | Calibrated probability, 0–1, 4 decimal places |
| `grade` | `A`–`E`, from the cut-offs saved with the model (10.0 / 13.5 / 17.0 / 24.0%) |
| `flagged` | At or above the model's review threshold (0.1587 for v1.0.0). Shown to admins as "Above the model's review threshold — look closer"; precision there is only 0.21 |
| `model_version` | The model that made the score |
| `top_factors` | Up to five, biggest first. `size` is the SHAP contribution in log-odds; `share` is its share of this application's total movement; `phrase` is the plain-language sentence (the neutral one where the direction can't be read) |
| `out_of_range` | `{feature, value, reason}` for each feature outside the training range: a tenure other than 36 or 60, a number beyond the 0.5th–99.5th percentile of the development data, or a category held by under 1% of training loans. `null` if the model has no `training_ranges.json` |

### Errors

| Status | When | Body |
|---|---|---|
| `401` | Missing or wrong key | `{"error": "Unauthorized", ...}` |
| `405` | Not a POST | `{"error": "Method Not Allowed", ...}` |
| `422` | Body isn't a JSON object with a `features` object, or any feature is missing, unknown, the wrong type or out of its limits | `{"error": "Unprocessable Entity", "message": "The features are not valid.", "errors": {"dti": ["Must be between 0 and 1000."]}}` |
| `503` | No key configured, or the model can't be loaded | `{"error": "Service Unavailable", ...}` |

Every problem in a 422 is reported at once, each under its feature's name.

## How the web app uses it (PB-25)

- Submitting a request writes a `pending` `risk_scores` row with the exact features, and a
  queued `ScoreCampaign` job calls `/score` after the commit.
- A timeout, refused connection, 401 or 5xx leaves the row pending and retries after 30 s,
  2 min, 10 min and 30 min. After 5 tries it is `failed`.
- A 422 is `failed` straight away, because the same features would be refused again.
- `php artisan risk:rescore [--sync] [--campaign=ID]` scores anything missing, pending or failed.
