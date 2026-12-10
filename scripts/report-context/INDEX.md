# FYP report context pack

Built on {{DATE}} from commit `{{COMMIT}}` by `scripts/report-context/generate.py`. Everything here
comes from the repository, GitHub (issues, pull requests, CI) and the running app; nothing was
written by hand except this index, `incidents/` and the README files.

The screenshots are in the second zip (`FYP-report-screenshots*.zip`), described row by row in its
`MANIFEST.csv` (file, section, role, account, URL, mode and theme, viewport, requirement IDs and a
draft caption).

## Folders and the report sections they feed

| Folder | What is in it | Report sections |
|---|---|---|
| `sprints/` | All issues and pull requests (JSON), the milestones (one per sprint), the project board with its fields, `git log --stat` of main, and `SUMMARY.md`: the sprint table, each sprint's issues with the PRs that closed them, and every PR with its size | 3.1.4 (sprint table, release plan, planned vs completed), 6.4 |
| `report-notes/` | The notes written for each backlog item: what was built, key files, decisions and alternatives, a code excerpt and a unit test table (`TC No / Input / Expected / Actual / Result`) | 4.1, 4.2, 4.5.1.1, 4.6.2, 5.1, 5.4, 5.5 |
| `decisions/` | `decisions.md` (every design and stack decision with alternatives and reasons, dated), the original backlog snapshot with the FR/NFR traceability, the Definition of Done | 3.1.4, 4.2.1, 6.1, 6.4 |
| `architecture/` | Route list (JSON and text), the ERD (Mermaid source, SVG and PNG, `erd.md`), the schema only (`schema.sql`, `schema-columns.tsv`, no data), the migrations, every Laravel class with one line each, the front-end pages and components, the risk-service API, real Laravel ↔ Flask request and response JSON, the Shariah rules (code and versions), the final stack with exact versions | 4.2.1–4.2.8, 4.3.1, 4.3.2 |
| `ml/` | Both models' `metadata.json` and training ranges, every report (CV comparison, imbalance comparison, tuning, holdout metrics, calibration, grade bands, confusion matrices, SHAP, example explanations) with figures, `DATA.md` and `DATA-SBA.md`, the model-transfer note and the PB-67 comparison CSV | 4.2.7, 5.3, 6.2 |
| `testing/` | All three suites run now, with JUnit XML, counts per suite and per file (`RESULTS.md`); the full four-theme axe-core run, 880 axe runs with no violations and the layout checks at 1440, 820 and 390 px (`axe-full/SUMMARY.md`), and the results recorded item by item (`accessibility.md`); CSRF and access-control test lists; the security, cross-browser and layout notes (PB-44 ZAP before and after, PB-45, PB-17, PB-26, PB-40); the UAT guide (tester packs) and login sheet; the last 20 CI runs and `ci.yml` | 4.5, 5.0–5.2, 5.4, 5.5, 5.6, 5.7 |
| `incidents/` | Bugs and incidents worth discussing: what happened, how it was found, the fix, the lesson | 6.2, 6.4 |
| `code-excerpts/` | Whole source files for the sample code, and a README suggesting the best 20–25 lines of each | 4.6.2, Appendix F |

Files per folder:

| Folder | Files |
|---|---|
{{FILES}}

Screenshots per section (second zip):

| Section | Screenshots |
|---|---|
{{SHOTS}}

## What was actually built

- **Three portals on one Laravel 13 + Inertia/React app**: Individual, SME and administrator. There
  are no separate "borrower" and "investor" roles: an **Individual** account can invest and, after
  a financing application is approved, borrow, with one wallet and one history for both sides; an
  **SME** account can only borrow; the **administrator** verifies people and businesses and
  reviews every request.
- **Onboarding and KYC**: a stepped account setup (profile, address, finances, documents, review)
  for Individuals and SMEs, administrator verification, a KYC review cycle with reminders and an
  "Update KYC" flow, an under-18 refusal at registration, and re-acceptance when the legal terms
  change.
- **Financing requests**: conventional (a yearly rate), Murabahah (cost plus a fixed markup) and
  Mudarabah (profit share). Shariah mode is a switch on the account: it offers only Murabahah and
  Mudarabah, hides every rate and never says "interest".
- **Credit reports**: an uploaded credit report (generated sample PDFs in the demo) is parsed by the
  risk service and checked automatically against the application (name, ID, date of birth,
  freshness, uniqueness, overdue or non-performing facilities, legal findings, undeclared
  commitments); the administrator sees each check with both values and can approve despite a flag
  only with a written note.
- **Risk scoring**: two XGBoost models in the Flask service: an Individual model trained on
  LendingClub data and an SME model trained on the US SBA business-loan data, each giving a
  probability of default, an A–E grade and SHAP factors in plain language; plus a rule-based
  "Business health (rules)" check for SMEs. Scores are queued after the request is saved, retried
  when the service is down, and marked "indicative only" outside the training ranges.
- **Marketplace and pledging**: filters, search, campaign pages with the grade and its factors, a
  pledge inside one database transaction with a row lock, all-or-nothing funding with a 30-day
  deadline ending at midnight Malé time, and refunds when a target is missed.
- **Repayments**: schedules, paying an instalment or paying off, pro-rata payouts split to the cent
  (largest remainder), late and overdue states that block new pledges and requests, and
  Mudarabah period reports with a capital account instead of fixed payments.
- **Simulated wallet**: a double-entry ledger with a reconciliation check on the admin overview.
- **Administration**: verification, KYC-update and campaign queues, the review page with the risk
  and credit report panels, versioned Shariah rules, payments oversight, users, the audit log,
  business reports, and a global search.
- **Across the app**: a command palette (Ctrl/Cmd+K) in every portal, a cash flow calendar,
  notifications, settings, light and dark themes, a design system with four checked colour
  combinations, responsive layouts down to 390 px, security headers with a nonce CSP, and an
  HTTPS demo.

## Plan vs reality

Where `docs/report/FYP_Final_Report_Plan.md` names something the app does not have, or misses
something it does. Follow the app.

| Plan says | The app has | Use in the report |
|---|---|---|
| Roles Borrower/SME, Investor, Administrator | Account types Individual (invest and borrow capabilities, one wallet) and SME (borrow only), plus administrator | Describe account types and capabilities; use case actors can stay as roles, with a note |
| "Onboarding/education page" (FR12) | Not built: PB-42 was closed as not planned. The landing page's "How it works", "Two modes", risk and FAQ sections, and glossary terms in the forms, cover part of it | Report FR12 as partly met, with the reason |
| "Create request (Shariah, with a blocked interest field)" | Shariah forms have no rate field at all; the server also refuses a rate sent by hand (5.4 screenshots) | Screenshot shows the Murabahah/Mudarabah form with markup or profit share |
| "Shariah-only filter on" in the marketplace | A Shariah mode switch for the whole account (marketplace shows only Shariah campaigns) | Use the Shariah-mode marketplace screenshot |
| "Risk score and explanation view" for the borrower | The borrower sees their own grade with its reasons in plain sentences on their request page; investors see the grade and factors on the campaign page, the administrator the full assessment | Use both |
| One risk model | Two models (Individual, SME) plus rule-based business health; SME scores can be "indicative only" or "sector not assessed" | 4.2.7 and 5.3 need both models |
| "Returns history" | The activity history (both sides), Investments and the cash flow calendar | Screenshots 4.6.1/29, 30, 32 |
| Notifications as a page | A notifications panel from the bell in the top bar, plus email | Screenshot 4.6.1/33 |
| "Platform reports" (admin) | Overview with platform figures and ledger check, payments oversight, business reports (Mudarabah period reports), audit log | Screenshots 4.6.1/59–87 |
| Campaign states "draft, pending scoring, pending review, live, funded or failed, disbursed, repaying, completed or defaulted" | `Campaign` statuses: draft, submitted, live, rejected, suspended, funded, failed, repaying, completed. Scoring is a separate risk score row (pending, scored, failed), "disbursed" is the move from funded to repaying, and there is no defaulted status: late and overdue are states of schedule rows | Draw 4.2.6 from the code |
| ZAP screenshot | No ZAP report file is in the repository; the before and after results are tables in `report-notes/PB-44.md` | Use the tables |
| Sprint records with retrospectives, supervisor feedback, log sheets | Not in the repository: GitHub has issues, PRs, milestones and the board only | Add by hand |
| UAT results | UAT material is ready (guide, packs, logins); results are not in the repository | Add after UAT |
| Not in the plan | Credit report upload, parsing and checks; command palette; cash flow calendar; Update KYC and KYC review cycle; legal re-acceptance; under-18 check; Mudarabah period reports and capital account; landing page with both modes; dark theme | Add to 4.1, 4.6.1 and the traceability table |

## Generation problems

{{PROBLEMS}}
