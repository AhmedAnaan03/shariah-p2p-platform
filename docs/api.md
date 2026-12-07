# Risk service API

The Flask risk service (`risk-service/`) is called by the Laravel web app, server to server. The
browser never talks to it. Base URL in development: `http://127.0.0.1:5001` (`RISK_SERVICE_URL`).

Every response is JSON, errors included: `{"error": "<HTTP reason>", "message": "..."}`, plus
`errors` on a 422.

## Authentication

`POST /score` and `POST /score/sme` (PB-67) need the shared secret in a header:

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
{
  "status": "ok", "service": "risk-service", "service_version": "0.1.0", "model_version": "1.0.0",
  "models": {"individual": {"version": "1.0.0", "loaded": true}, "sme": {"version": "1.0.0", "loaded": true}},
  "libraries": {
    "installed": {"scikit-learn": "1.9.1", "xgboost": "3.4.1", "numpy": "2.5.4", "python": "3.12.2"},
    "models": {"individual": {"scikit-learn": "1.9.1", "...": "..."}, "sme": {"...": "..."}},
    "match": true
  }
}
```

`model_version` is the committed model that `/score` uses (`null` before any model is trained).
PB-67: `models` gives each family's version and whether it loaded; `libraries` compares the
installed scikit-learn, xgboost and numpy with the versions each model was trained with
(`match` is false on any difference, and the service logs a warning at startup). The Python
version is reported but not compared. PB-69: `credit_report: true` says this version has the
two credit report endpoints below; `demo:reset` stops if it is missing (an older Flask).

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

## `POST /score/sme` (PB-67)

Scores one SME request with the business-loan model (`models/sme/v1.0.0`, trained on the US SBA
loan data in PB-66). The web app sends an SME's request here and an Individual's to `/score`,
which is unchanged. The same key, limits and error shapes apply. The model is loaded at startup
separately from the individual one: if it can't be loaded, this endpoint answers `503` ("The
business risk model could not be loaded.") and `/score` keeps working; it is picked up when it
can be loaded again.

The body is five features, worked out by `App\Support\RiskFeatures::forSme` from the request's
business snapshot (`campaign_business_details`). The shared fixture
`risk-service/tests/fixtures/sme_feature_parity.json` proves the PHP and Python sides agree, and
the MVR rate comes from one file, `risk-service/ml/sme/platform.json`, read by both.

```json
{"features": {"sector": "fisheries", "new_business": 1, "amount_usd": 6485.084306095979, "employees": 3, "franchise": 0}}
```

| Feature | Type | Allowed | Meaning |
|---|---|---|---|
| `sector` | string | one of the platform's sector keys | The business's sector. Agriculture, fisheries and gambling/adult entertainment are pooled (`less_common`) and scored sector-neutral |
| `new_business` | whole number | 0 or 1 | 1 if trading for two years or less |
| `amount_usd` | number | 0–10,000,000 | The amount requested in MVR ÷ 15.42 |
| `employees` | whole number | 0–100,000 | People the business employs, owner not counted (the web app allows up to 1,000) |
| `franchise` | whole number | 0 or 1 | 1 if part of a franchise |

The business's location (Malé or an atoll) is never sent: the model was trained on US
urban/rural codes, which don't carry over.

### Response

```json
{
  "probability_of_default": 0.1047,
  "grade": "B",
  "flagged": false,
  "model_version": "1.0.0",
  "model_family": "sme",
  "indicative": [{"code": "below_training_range", "min_amount_mvr": 123360}, {"code": "sector_not_assessed"}],
  "top_factors": [
    {"feature": "amount_usd", "label": "Amount requested", "direction": "lowers", "size": 0.3177, "share": 0.6134, "strength": "strong", "value": 6485.0843, "phrase": "..."},
    {"feature": "sector", "label": "Business sector", "direction": "not_assessed", "size": 0.0, "share": 0.0, "strength": "not_assessed", "value": "fisheries", "phrase": "Sector not assessed: too few comparable loans in the training data."}
  ],
  "out_of_range": [
    {"feature": "sector", "value": "fisheries", "reason": "A rare sector: pooled with the others ..."},
    {"feature": "amount_usd", "value": 6485.084306095979, "reason": "Below the training range (0.5th percentile 8000)."}
  ]
}
```

As `/score`, plus:

| Field | Meaning |
|---|---|
| `model_family` | Always `sme`; the web app refuses an answer without it |
| `indicative` | Why the grade is only indicative: `below_training_range` (the amount is under the model's 0.5th percentile, with `min_amount_mvr`) and/or `sector_not_assessed` (a pooled sector). Empty when neither applies |
| `top_factors[].direction` | `raises`, `lowers`, or `not_assessed` for a pooled sector, whose probability is the weighted average over the twelve common sectors |
| `grade`, `flagged` | From the cut-offs and threshold saved in the SME model's metadata (10.0 / 13.5 / 17.0 / 24.0%; threshold 0.1663) |

The web app does not show `phrase` for this model: the model has no monotone constraint, so
its amount and employee sentences ("the amount requested is large…") can be wrong for the
request. `App\Support\SmeRiskWording` words each factor by its direction instead.

## `POST /credit-report/parse` (PB-69)

Reads an MMA Self Inquiry Consumer Credit Report. Needs the key. The body is the PDF itself
(`Content-Type: application/pdf`), at most 10 MB. The PDF is read in memory: nothing from it is
logged or stored. Only SAMPLE reports are used in development and tests.

A report it can read, with the whitelisted fields only (amounts are numbers; "ND" is `null`;
`days_past_due` is 24 months, each `"OK"`, a number of days or `null`):

```json
{"readable": true, "report": {
  "report_number": "W-0000102321/2026", "generated_on": "2026-11-30",
  "name": "AISHA MOHAMED IBRAHIM", "date_of_birth": "1990-03-12", "national_id": "A990001",
  "overview": {"performing": 2, "non_performing": 0, "max_days_overdue_12m": 0, "facilities_overdue_12m": 0,
               "secured_open": 1, "unsecured_open": 1, "suits": 0, "dishonours": 0, "backed_for_others": 0, "inquiries_6m": 0},
  "open_accounts": [{"product": "Personal Loan", "sanctioned": 59000, "outstanding": 45500, "instalment": 1500,
                     "overdue": null, "classification": "Pass", "restructured_on": null, "days_past_due": ["OK", "..."]}],
  "closed_accounts": [{"classification_at_closure": "Pass", "written_off": null}],
  "suits": 0, "dishonours": 0, "inquiries": 0}}
```

One it can't: `{"readable": false, "reason": "image_only"}`, where `reason` is `image_only` (a
scan or photo), `unrecognised` (a PDF that isn't this report) or `invalid` (not a PDF).

Errors: `401` without the key, `400` with no body, `413` over 10 MB.

## `POST /credit-report/format` (PB-69)

The same body and key. Answers only whether each part was found, never a value; used by
`php artisan credit-report:check-format`:

```json
{"pdf_type": "text", "title_found": true,
 "sections": {"report": true, "subject": true, "overview": true, "open": true, "closed": true, "suits": true, "dishonours": true, "inquiries": true},
 "fields": {"report_number": true, "generated_on": true, "name": true, "...": true, "open_accounts.days_past_due": true}}
```

`pdf_type` is `text`, `image_only` or `invalid`.

## How the web app uses it (PB-25)

- Submitting a request writes a `pending` `risk_scores` row with the exact features, and a
  queued `ScoreCampaign` job calls `/score` after the commit.
- A timeout, refused connection, 401 or 5xx leaves the row pending and retries after 30 s,
  2 min, 10 min and 30 min. After 5 tries it is `failed`.
- A 422 is `failed` straight away, because the same features would be refused again.
- `php artisan risk:rescore [--sync] [--campaign=ID]` scores anything missing, pending or failed.
- PB-67: each `risk_scores` row records its `model_family` (`individual` or `sme`) and, for an
  SME score, the `indicative` reasons. `php artisan risk:rescore --refresh [--sync]` rescores
  requests still waiting for review whose features have changed (an SME request moving to the
  business-loan model counts); approved, live and decided requests keep the score they were
  decided on.
- `php artisan risk:compare-models [--output=PATH]` sends every SME request to both endpoints and
  writes the two answers side by side to a CSV (default
  `docs/report-notes/evidence/PB-67-model-comparison.csv`). It never saves a score.
