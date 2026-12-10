# Smaller incidents

| When | What happened | How it was found | Fix | Lesson |
|---|---|---|---|---|
| 30 Nov 2026 (PB-62, PR #83) | PHPUnit warnings in `KycDecisionTest` (two test signatures) were reported but the suite still "passed" | CI output read in full | Signatures fixed; warnings now fail PHPUnit (`phpunit.xml`), pytest (`pytest.ini`) and Vitest (`test-setup.js`), locally and in CI | A passing summary can hide warnings; make warnings fail |
| 8 Dec 2026 (PB-69 hand-test) | Long titles in admin lists ran 95 px into the next cell once the Credit report column was added | Developer's hand-test of PR #117 | The minimum width sits on the table cell, names truncate with an ellipsis, two new column tiers; `scripts/screenshots.mjs` fails if text runs out of its cell | Add an automatic check for each layout bug found by eye |
| 9 Dec 2026 (PB-40) | Dashboard figures overflowed their stat cards at some widths | Layout review | Figures scale with their card; stats stack; a check for overlapping stat text | As above |
| 10 Dec 2026 (report screenshots) | Small wording bugs seen while capturing the report screenshots: "mMA credit report" in lower case on the upload actions; "The Date of birth matches" with a capital D; a conventional campaign's Terms show the yearly rate twice; the seeded Shariah rules version 1 is dated the day of the reset | Reviewing each screenshot | Not fixed: development closed on 8 Dec 2026; recorded as known issues | — |
