# Model transfer: from US training data to Maldivian borrowers (PB-49)

The platform scores every financing request with one of two models, and both learned from US
loans: individuals with the LendingClub model (`risk-service/models/v1.0.0/`, PB-21 to PB-23)
and SMEs with the business-loan model (`risk-service/models/sme/v1.0.0/`, PB-66). This document
says why, what can be expected to carry over to the Maldives and what cannot, and how the
platform gets from here to a model trained on its own borrowers.

It is a plan, not a finished result: nothing in it has been tested on a Maldivian loan,
because no Maldivian loan with a known outcome is available to the project. That is the gap
the Investigation Report (4.2) left open, and this is how the platform closes it.

## 1. Why both models are trained on US data

A credit model needs loans whose outcome is known: who repaid and who did not. For the
Maldives, none are available to this project.

- **No public Maldivian loan data.** Banks and finance companies do not publish loan-level
  records. The Maldives Monetary Authority's Credit Information System (CIS) holds facility
  and repayment records, but only gives a borrower their own report; it is not a dataset.
- **The platform has no history yet.** It is new, so it has scored requests but seen no loan
  run to the end of its term.
- **The US datasets are large, public and real.** LendingClub (CC0, 777,399 individual loans
  in its modelling population) is peer-to-peer lending, the platform's own business model.
  The SBA 7(a) data (CC BY-SA 4.0, 247,744 small-business loans in PB-66's population) is
  lending to small businesses with the business facts an SME form can collect. Both have real
  outcomes and enough loans for honest cross-validation and an untouched holdout.

So the choice was never US data against Maldivian data. It was a model trained on US data, with
its limits stated, against no model, or a hand-written rule set with no measured accuracy at
all. A human administrator reviews every request either way (PB-15), and the grade is advisory.

## 2. Where each model stands

| | LendingClub model (individuals) | Business-loan model (SMEs) |
|---|---|---|
| Trained on | US consumer peer-to-peer loans, 2007–2018 | US SBA-guaranteed small-business loans, approved FY2001–2005, less two lenders' standardised programmes |
| Features | 10 the borrower declares: amount and debt against income, term, purpose, housing, years employed, three credit-history answers | 5 the SME declares: sector, new business (two years or less), amount (a larger amount never riskier), number of employees, franchise |
| Holdout AUC | 0.625 (0.621 – 0.629) | 0.667 (0.659 – 0.676) on the primary holdout; 0.655 (0.650 – 0.659) on the FY2006–07 stress test |
| On business loans | 0.582 (0.552 – 0.612), close to chance | Business loans are its whole population; the 0.667 is on SBA loans, so it is not comparable with the 0.582 (`reports/sme/lendingclub-comparison.md`) |
| Grades | A–E at 0.100 / 0.135 / 0.170 / 0.240; default rates rise A to E | The same cut-offs; default rates rise A to E on the primary holdout (7.7% to 30.3%) and on the stress test |
| Biggest factor | Housing (21.9% of SHAP) | Amount (45.6% of SHAP), then sector (24.5%) |

Both AUCs sit in the weak-to-moderate range. That is expected for models that see neither a
credit score nor the business's accounts, and it is the reason the grade is advice to a human,
not a decision.

## 3. What transfers, and what does not

The distinction that matters: a model has **a ranking** (which applicant looks riskier than
which) and **a level** (what share of a grade will actually default). Rankings built on
economically sensible relationships often survive a move to a new market; levels almost never
do, because they depend on the local economy, the local law and who chooses to apply.

### What should transfer

- **Ratios, not amounts, for individuals.** The LendingClub model's strongest numeric features
  are currency-free ratios: existing repayments against income, the amount against yearly
  income, the monthly repayment against monthly income. A borrower who already spends half
  their income on repayments is stretched in Malé as in Ohio. These were designed in PB-12 to
  carry over from dollars to rufiyaa.
- **Business maturity and size for SMEs.** New businesses fail more often than established
  ones, and larger businesses have more to fall back on. These are among the most consistent
  findings in small-business lending anywhere, and the business-loan model's SHAP check
  confirms the US data agrees: being new raises the risk, and more employees lower it. (Franchises
  come out slightly riskier, against expectation, so the franchise factor is only ever shown
  with a neutral phrase.)
- **Repayment behaviour.** Late payments and written-off debts in the past predict them in
  the future, wherever the borrower is. The LendingClub model's three self-declared credit
  answers are checked against the borrower's uploaded MMA CIS report.
- **The direction checks.** Every feature's measured direction is compared with what
  economics expects, and a feature that disagrees is never explained to a borrower with a
  "raises"/"lowers" sentence (PB-23). That protection travels with the models.

### What should not be expected to transfer

- **Every probability and every grade's default rate.** LendingClub's modelling population
  (777,399 loans) defaulted 15.2% of the time. The SBA modelling population (247,744 loans,
  FY2001–2007) defaulted 20.4%: 15.2% in its development set (143,472 loans, FY2001–2005; the
  primary holdout has the same rate by design, as both are drawn stratified on approval year ×
  default) and 34.1% in the FY2006–2007 stress-test years. The two 15.2% figures are a
  coincidence. A Maldivian platform's rate is unknown.
  The business-loan model's own stress test shows how far a level can move inside one country:
  on FY2006–07 loans it predicted 17.2% on average against 34.1% observed, while still
  ranking them (AUC 0.655, grades rising A to E). Until local outcomes exist, a grade should be read as "the band a US
  borrower like this would fall in".
- **Housing.** The LendingClub model's largest factor is a US mortgage-market signal. Family
  housing, common in the Maldives, has no LendingClub equivalent and maps to its sparse
  `OTHER` category, and owning with a home loan will be rare. It is also a possible proxy for
  wealth and for Malé against the atolls (see the PB-21 to PB-23 report notes).
- **Location.** The SBA data says urban businesses default slightly more than rural ones; in
  the Maldives the reverse is at least as plausible, since atoll businesses face smaller
  markets and dearer supplies. The business-loan model therefore does not use urban/atoll at
  all; its share in the benchmark set is 4.5% of SHAP.
- **Sectors that matter most here.** **Fisheries** has only 202 SBA loans in the development set
  (0.14%), and 53% of them defaulted: the record of a handful of US fishing businesses, which on
  its own graded every Maldivian fishing business E. So fisheries is pooled with the other rare
  sectors (agriculture, gambling and adult entertainment, unknown) into one category. That
  alone would replace one borrowed estimate with another: inside our range the pooled group is
  mostly US agriculture, defaulting 11–12%, so a fishing request would grade A. So the platform
  scores these sectors sector-neutral: the probability is averaged over the common sectors,
  weighted by their US shares, and the explanation says the sector was not assessed. The grade
  then rests on the business's size, age and amount only. The training-range check still flags
  the sector as rare. This is also the first thing local data should replace: a Maldivian
  fisheries rate, once the platform has repayments to estimate one. **Tourism** is
  mapped from US accommodation, which is small US hotels and motels (NAICS 721110), not island
  resorts or guest houses, whose seasonality, capital needs and exposure to foreign arrivals
  are different. US accommodation defaulted 6.0%, among the lowest of any sector, so a tourism
  request is graded more favourably than most on the strength of motels. A tourism or fisheries grade deserves
  the most scepticism of any.
- **Loan length.** LendingClub loans are 36 or 60 months only; SBA loans are of every length
  (median 84 months), because the SBA term column leaks the outcome and cannot be used even to
  filter (PB-66). The platform offers 3 to 60 months, and short financing behaves differently.
- **Amounts in the business model.** SBA amounts are nominal 2001–07 US dollars, converted at
  the fixed MVR 15.42 per dollar. The platform's range (MVR 10,000 to 2,000,000) sits at the
  bottom of the SBA range: the smallest SBA loan is USD 4,000 (MVR 61,680), and half the
  SBA loans are larger than our largest request. At the small end the US data reflects
  lenders' programmes as much as borrowers: two lenders' standardised USD 5,000 loans
  (defaulting 56% and 0.2%) were left out for that reason. Every request below USD 8,000
  (MVR 123,360) is outside the training range and flagged, and the platform will show its
  grade as indicative only, next to the business health check. Held at one firm size, US risk
  rises with the amount up to about USD 75,000 before it falls, so the model is not forced in
  either direction: a larger request is not guaranteed to score lower, and the shape it
  follows is the US one (PB-66 report notes).
- **The guarantee and who applies.** Every SBA loan was made by a bank with a government
  guarantee, to businesses the bank would not finance unaided; every LendingClub loan passed
  LendingClub's own screen first. Neither population is "everyone who applies", and neither is
  the platform's.
- **Shariah contracts.** A Murabahah instalment missed is a default much like a loan's; a
  Mudarabah loss without misconduct is not a default at all, but the agreed sharing of a
  business loss. Neither US dataset has that distinction, and a local model must not treat a
  Mudarabah loss as a borrower failure.

## 4. The path to a model trained on local data

### Step 1: collect, from the first request (already in place)

Retraining needs three things for every request, kept from the day it was scored:

1. **The inputs as they were.** `campaign_financials` (PB-58) and `campaign_business_details`
   (PB-61) snapshot the borrower's answers per request, so a later profile change cannot
   rewrite what was scored.
2. **The score as it was.** `risk_scores` stores the probability, grade, factors and model
   version, so any outcome can be matched to the model that predicted it.
3. **The outcome.** The repayment schedules (PB-34, PB-35) record every instalment, when it
   was due and when, or whether, it was paid; Mudarabah profit reports (PB-29) record losses
   separately from missed payments.

What should be added before outcomes start to accumulate:

- **Structured MMA CIS fields.** Today the administrator reads the uploaded CIS report and
  checks the borrower's answers against it. Typing a few fields from it into the review form -
  number of active facilities, the worst days-past-due in the past 24 months, any written-off
  facility, the date of the oldest facility and, for SMEs, the business's own facilities -
  would give a local model the credit-history information that both US models lack, and whose
  absence costs the LendingClub model 0.043 AUC against its bureau benchmark.
- **The two PB-66 form fields** (number of employees, franchise yes/no), added in PB-67.
- **A written default definition** stored with each outcome (below).

### Step 2: define a default locally

- **Murabahah:** an instalment 90 or more days past due, or the remaining balance written off.
  90 days is the usual regulatory point at which a facility is treated as non-performing.
- **Mudarabah:** a missed profit report or a finding of misconduct or negligence, not a loss
  in itself. A trading loss honestly reported is the contract working as agreed.
- **Observation window:** the full tenure plus 90 days, so a loan only counts once it could
  have defaulted. As for the US data, only loans whose window has ended are used, so recent
  requests do not look safer than they are.

### Step 3: recalibrate (keep the US ranking, fix the level)

The cheapest useful step. Keep each model as it is and refit only the calibration curve on
local outcomes (isotonic, as now, or a simpler logistic recalibration of the intercept and
slope while data is scarce). This changes the probabilities and therefore the grade mix, and
leaves the ranking alone.

- **Minimum:** about 50 local defaults per model, matured. At a default rate of 10%, that is
  about 500 completed financings per model. With fewer, the local default rate itself is
  uncertain by several percentage points, and the recalibration would move with every new
  loan.
- **Check:** the reliability table and the grade table on local data, as in PB-22. The grades
  should still rise A to E.

### Step 4: retrain on local data

Train the same pipeline (`ml.train`, `ml.sme.train`: imbalance comparison, tuning, out-of-fold
calibration, holdout, SHAP direction checks) on local features, including the structured CIS
fields.

- **Minimum:** a common rule of thumb is at least 10 events (here, defaults) per candidate
  feature for a logistic regression (Peduzzi et al., 1996); boosted trees need more. With 8 to
  12 features, that is **at least 100 to 200 matured defaults per model**, so roughly 1,000 to
  2,000 completed financings each for individuals and SMEs at a 10% default rate. Below that,
  stay with Step 3.
- **Holdout:** time-based. Train on earlier financings and test on the latest, as PB-66's
  stress test does, because the platform's future borrowers come after its past ones.
- **Compare honestly:** the local model replaces the US one only if it beats it on that
  time-based holdout, on AUC and on calibration.
- **Fairness first:** check `home_ownership` and any location feature before deploying. A
  local model that keeps roughly its AUC without them is the better model to deploy.
- **Version and record:** a new version folder, a `docs/decisions.md` row, and the old model
  kept, so every stored score can still be explained by the model that made it.

### Step 5: monitor for drift, continuously

The models were trained on one population and will meet another. Three checks, monthly:

1. **Inputs.** The share of requests flagged outside the training range (`out_of_range` on
   every score, PB-24), and a population stability index (PSI) per feature against the
   development data. By common convention a PSI under 0.1 is stable, 0.1 to 0.25 worth
   watching and over 0.25 a real shift.
2. **Outputs.** The grade mix month by month. A sudden move into E with no change in who
   applies points at the inputs or the model, not the borrowers.
3. **Outcomes,** once financings mature: the observed default rate per grade against its
   band, and the AUC on matured local loans. When a grade's observed rate leaves its band for
   two quarters running, recalibrate (Step 3); when the AUC falls clearly below the US
   holdout's, retrain (Step 4).

## 5. In one paragraph, for the report

Both risk models are trained on US data because no Maldivian loan data with outcomes is
available; that is a limitation, stated rather than hidden. What should carry over is the
ranking built on ratios, business maturity and size, and repayment behaviour; what will not is
every probability, the housing and location signals, and the sectors that matter most locally
(fisheries and tourism). The platform already keeps the inputs, the scores and the repayments
it would need to do better. With about 50 local defaults per model it can recalibrate the
probabilities, and with about 100 to 200 per model, plus a few structured fields from the
MMA CIS report, it can retrain on its own borrowers, while monitoring the inputs, the grade mix
and the outcomes for drift from the first month.
