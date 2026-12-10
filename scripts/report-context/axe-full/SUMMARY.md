# PB-56: the full four-theme accessibility and layout run (axe-core)

Run on 10 Dec 2026, on the app code of commit `b476590` (branch `docs/report-evidence`, PR #125). The second pass adds only the check script's `--axe-widths` option. Finished 2026-12-10T08:46:51.694Z.

## Summary

| Pages | Widths | Themes | Page checks | axe runs | Critical | Serious | Moderate | Minor | Other check failures |
|---|---|---|---|---|---|---|---|---|---|
| 110 | 1440, 820, 390 px | 4 | 1320 | 1320 | 0 | 0 | 0 | 0 | 0 |

The four themes are the two modes, each in light and dark: conventional, shariah, conventional-dark and shariah-dark.

**Result:**
- No axe violations at any impact level, in any theme, at any of the three widths.
- No layout failures at any of the three widths.
- Nothing serious or critical to fix, and no minor issues to list.

In the same session, three round-trip checks all passed (`round-trips.log`):
- the Shariah mode switch
- the theme toggle
- the first paint, with no flash when the device setting changes

### Found and fixed on the way

An earlier run, at 1440 and 390 px only (880 axe runs), found no violations.

The 820 px layout pass then failed on 70 pages, all for one cause. Between 768 and 1279 px, the portal header squeezed the page title to nothing, and the page scrolled sideways by up to 49 px. No development check had caught it, because they all ran at 1440 and 390 px only.

The header was fixed (PR #125, TC-R1-H07), and so were the error pages, which now load the real session. The whole run was then repeated from the start. The figures above come from that final run.

## How it was run

- **Tool:** `web/scripts/screenshots.mjs --axe-only` (`npm run check:a11y`).
  - Runs in headless Google Chrome through Puppeteer, with axe-core 4.14.0.
  - Uses the WCAG 2.0, 2.1 and 2.2 A and AA rule tags.
  - Measures colour contrast on the rendered text.
  - It ran in two passes on the same code. The first ran every check at 1440, 820 and 390 px, with axe at 1440 and 390 px (the script's default during development). The second ran axe at 820 px (`--axe-widths=820`, added for this run).
- **Command:**
  - The first pass: `npm run check:a11y -- --all --widths=1440,820,390 --theme=conventional,shariah,conventional-dark,shariah-dark --axe-json=<file>`.
  - The second pass: `npm run check:a11y -- --all --widths=820 --axe-widths=820 --theme=… --axe-json=<file>`.
  - The round trips: `npm run check:a11y -- mode-switch theme-toggle --widths=1440,390 --theme=…`.
- **Its own data and server:** the development data was not touched.
  - Database: the throwaway `shariah_p2p_screenshots`, seeded with `ScreenshotSeeder` (the demo platform plus the onboarding accounts).
  - Server: `php artisan serve --port=8010`.
- **Built assets, CSP on:** `npm run build` with `USE_BUILT_ASSETS=true`, so every page was checked under the production Content-Security-Policy.
- **Every page:** every page and state in the script's list, each in all four themes. Reduced motion is on, so charts and counters show their final values. The list covers:
  - the public pages
  - the onboarding steps
  - the three portals and the review pages
  - the command palette, open
  - a large-amounts version of every dashboard
  - the 403, 404, 419, 500 and 503 error pages, for a guest and signed in
- **Not only axe:** at every width and in every theme, each page also fails if it has:
  - a console error or an uncaught exception
  - sideways scrolling
  - text squeezed to one letter per line
  - a value that overflows its description list
  - overlapping stat text
  - styling left over from v1
  - an error page with the wrong status or layout

## Per page

Each page has 12 axe runs and 12 page checks (3 widths × 4 themes).

| Page | axe runs | Critical | Serious | Moderate | Minor |
|---|---|---|---|---|---|
| `landing` | 12 | 0 | 0 | 0 | 0 |
| `landing-signed-in` | 12 | 0 | 0 | 0 | 0 |
| `login` | 12 | 0 | 0 | 0 | 0 |
| `register` | 12 | 0 | 0 | 0 | 0 |
| `register-financing` | 12 | 0 | 0 | 0 | 0 |
| `forgot-password` | 12 | 0 | 0 | 0 | 0 |
| `reset-password` | 12 | 0 | 0 | 0 | 0 |
| `borrower-portal` | 12 | 0 | 0 | 0 | 0 |
| `onboarding-borrower-profile` | 12 | 0 | 0 | 0 | 0 |
| `onboarding-borrower-address` | 12 | 0 | 0 | 0 | 0 |
| `onboarding-borrower-finances` | 12 | 0 | 0 | 0 | 0 |
| `onboarding-individual-documents` | 12 | 0 | 0 | 0 | 0 |
| `onboarding-individual-review` | 12 | 0 | 0 | 0 | 0 |
| `onboarding-individual-profile` | 12 | 0 | 0 | 0 | 0 |
| `onboarding-individual-documents-empty` | 12 | 0 | 0 | 0 | 0 |
| `onboarding-sme-documents` | 12 | 0 | 0 | 0 | 0 |
| `settings-individual` | 12 | 0 | 0 | 0 | 0 |
| `date-of-birth-prompt` | 12 | 0 | 0 | 0 | 0 |
| `account-date-of-birth` | 12 | 0 | 0 | 0 | 0 |
| `settings-sme` | 12 | 0 | 0 | 0 | 0 |
| `settings-admin` | 12 | 0 | 0 | 0 | 0 |
| `legal-terms` | 12 | 0 | 0 | 0 | 0 |
| `legal-privacy` | 12 | 0 | 0 | 0 | 0 |
| `legal-risk-disclosure` | 12 | 0 | 0 | 0 | 0 |
| `confirm-password` | 12 | 0 | 0 | 0 | 0 |
| `individual-dashboard-investing` | 12 | 0 | 0 | 0 | 0 |
| `individual-dashboard-empty` | 12 | 0 | 0 | 0 | 0 |
| `individual-dashboard-borrowing` | 12 | 0 | 0 | 0 | 0 |
| `individual-dashboard-both` | 12 | 0 | 0 | 0 | 0 |
| `individual-history` | 12 | 0 | 0 | 0 | 0 |
| `individual-dashboard-nothing-on` | 12 | 0 | 0 | 0 | 0 |
| `investor-investments` | 12 | 0 | 0 | 0 | 0 |
| `borrower-dashboard` | 12 | 0 | 0 | 0 | 0 |
| `individual-cash-flow` | 12 | 0 | 0 | 0 | 0 |
| `borrower-cash-flow` | 12 | 0 | 0 | 0 | 0 |
| `borrower-cash-flow-mudarabah` | 12 | 0 | 0 | 0 | 0 |
| `start-investing` | 12 | 0 | 0 | 0 | 0 |
| `apply-for-financing` | 12 | 0 | 0 | 0 | 0 |
| `side-locked-invest` | 12 | 0 | 0 | 0 | 0 |
| `side-locked-borrow` | 12 | 0 | 0 | 0 | 0 |
| `side-locked-unverified` | 12 | 0 | 0 | 0 | 0 |
| `individual-portal-setup` | 12 | 0 | 0 | 0 | 0 |
| `admin-portal` | 12 | 0 | 0 | 0 | 0 |
| `admin-queue` | 12 | 0 | 0 | 0 | 0 |
| `admin-review` | 12 | 0 | 0 | 0 | 0 |
| `borrower-campaign-create-unverified` | 12 | 0 | 0 | 0 | 0 |
| `borrower-campaigns` | 12 | 0 | 0 | 0 | 0 |
| `borrower-campaign-create` | 12 | 0 | 0 | 0 | 0 |
| `borrower-campaign-create-prohibited-sector` | 12 | 0 | 0 | 0 | 0 |
| `borrower-campaign-show` | 12 | 0 | 0 | 0 | 0 |
| `borrower-campaign-live` | 12 | 0 | 0 | 0 | 0 |
| `borrower-schedule` | 12 | 0 | 0 | 0 | 0 |
| `borrower-mudarabah` | 12 | 0 | 0 | 0 | 0 |
| `borrower-report-form` | 12 | 0 | 0 | 0 | 0 |
| `marketplace` | 12 | 0 | 0 | 0 | 0 |
| `marketplace-campaign` | 12 | 0 | 0 | 0 | 0 |
| `individual-wallet` | 12 | 0 | 0 | 0 | 0 |
| `pledged-campaign` | 12 | 0 | 0 | 0 | 0 |
| `borrower-wallet` | 12 | 0 | 0 | 0 | 0 |
| `admin-campaigns` | 12 | 0 | 0 | 0 | 0 |
| `admin-campaigns-live` | 12 | 0 | 0 | 0 | 0 |
| `admin-search` | 12 | 0 | 0 | 0 | 0 |
| `individual-search` | 12 | 0 | 0 | 0 | 0 |
| `admin-campaign-review` | 12 | 0 | 0 | 0 | 0 |
| `admin-campaign-review-sme` | 12 | 0 | 0 | 0 | 0 |
| `marketplace-campaign-sme` | 12 | 0 | 0 | 0 | 0 |
| `admin-reports` | 12 | 0 | 0 | 0 | 0 |
| `admin-report-review` | 12 | 0 | 0 | 0 | 0 |
| `borrower-kyc` | 12 | 0 | 0 | 0 | 0 |
| `borrower-kyc-finances` | 12 | 0 | 0 | 0 | 0 |
| `borrower-kyc-business` | 12 | 0 | 0 | 0 | 0 |
| `borrower-kyc-documents` | 12 | 0 | 0 | 0 | 0 |
| `individual-kyc` | 12 | 0 | 0 | 0 | 0 |
| `individual-kyc-documents` | 12 | 0 | 0 | 0 | 0 |
| `individual-kyc-finances` | 12 | 0 | 0 | 0 | 0 |
| `admin-kyc-updates` | 12 | 0 | 0 | 0 | 0 |
| `admin-kyc-update-review` | 12 | 0 | 0 | 0 | 0 |
| `admin-shariah-rules` | 12 | 0 | 0 | 0 | 0 |
| `admin-users` | 12 | 0 | 0 | 0 | 0 |
| `admin-user` | 12 | 0 | 0 | 0 | 0 |
| `admin-audit-log` | 12 | 0 | 0 | 0 | 0 |
| `admin-audit-entry` | 12 | 0 | 0 | 0 | 0 |
| `admin-payments` | 12 | 0 | 0 | 0 | 0 |
| `admin-campaign-funding` | 12 | 0 | 0 | 0 | 0 |
| `design-preview` | 12 | 0 | 0 | 0 | 0 |
| `admin-portal-palette` | 12 | 0 | 0 | 0 | 0 |
| `admin-portal-palette-results` | 12 | 0 | 0 | 0 | 0 |
| `individual-dashboard-palette` | 12 | 0 | 0 | 0 | 0 |
| `individual-dashboard-palette-results` | 12 | 0 | 0 | 0 | 0 |
| `borrower-dashboard-palette` | 12 | 0 | 0 | 0 | 0 |
| `borrower-dashboard-palette-results` | 12 | 0 | 0 | 0 | 0 |
| `error-404` | 12 | 0 | 0 | 0 | 0 |
| `error-404-signed-in` | 12 | 0 | 0 | 0 | 0 |
| `error-403` | 12 | 0 | 0 | 0 | 0 |
| `error-419` | 12 | 0 | 0 | 0 | 0 |
| `error-419-signed-in` | 12 | 0 | 0 | 0 | 0 |
| `error-500` | 12 | 0 | 0 | 0 | 0 |
| `error-500-signed-in` | 12 | 0 | 0 | 0 | 0 |
| `error-503` | 12 | 0 | 0 | 0 | 0 |
| `admin-portal-large-amounts` | 12 | 0 | 0 | 0 | 0 |
| `individual-dashboard-investing-large-amounts` | 12 | 0 | 0 | 0 | 0 |
| `individual-dashboard-empty-large-amounts` | 12 | 0 | 0 | 0 | 0 |
| `individual-dashboard-borrowing-large-amounts` | 12 | 0 | 0 | 0 | 0 |
| `individual-dashboard-both-large-amounts` | 12 | 0 | 0 | 0 | 0 |
| `individual-dashboard-nothing-on-large-amounts` | 12 | 0 | 0 | 0 | 0 |
| `borrower-dashboard-large-amounts` | 12 | 0 | 0 | 0 | 0 |
| `individual-cash-flow-large-amounts` | 12 | 0 | 0 | 0 | 0 |
| `borrower-cash-flow-large-amounts` | 12 | 0 | 0 | 0 | 0 |
| `borrower-kyc-large-amounts` | 12 | 0 | 0 | 0 | 0 |
| `individual-kyc-large-amounts` | 12 | 0 | 0 | 0 | 0 |

## Files

- `results.json`: all 1320 axe runs from both passes (page, width and theme), with their violations (none) and the runs' other failures (none).
- `run.log`: the first pass's console output, one line per page, width and theme.
- `run-axe-820.log`: the second pass (axe at 820 px).
- `round-trips.log`: the mode switch, theme toggle and first-paint checks.
