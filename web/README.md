# web/: Laravel + Inertia + React + Tailwind

The main web application: Laravel 13 on PHP 8.4+, with React 19 pages rendered through
Inertia.js and styled with Tailwind CSS 4. Data is stored in MySQL 8.

## Requirements

| Tool | Version | macOS install |
|---|---|---|
| PHP | 8.4 or newer | `brew install php` |
| Composer | 2.x | `brew install composer` |
| MySQL | 8.x (not MariaDB) | `brew install mysql@8.4` then `brew services start mysql@8.4` |
| Node.js | 20.19 or newer | `brew install node` |

`mysql@8.4` is keg-only, so add its client to your PATH (for example in `~/.zshrc`):

```sh
export PATH="/opt/homebrew/opt/mysql@8.4/bin:$PATH"
```

## First-time setup

1. Create the databases and a local user (one time):

   ```sh
   mysql -u root <<'SQL'
   CREATE DATABASE shariah_p2p CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE DATABASE shariah_p2p_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'shariah_p2p'@'localhost' IDENTIFIED BY 'choose-a-local-password';
   GRANT ALL PRIVILEGES ON shariah_p2p.* TO 'shariah_p2p'@'localhost';
   GRANT ALL PRIVILEGES ON shariah_p2p_testing.* TO 'shariah_p2p'@'localhost';
   SQL
   ```

2. Install dependencies and configure the app:

   ```sh
   cd web
   composer install
   npm install
   cp .env.example .env        # then set DB_PASSWORD to the password chosen above
   php artisan key:generate
   php artisan migrate
   ```

3. Raise PHP's upload limits (one time). KYC documents may be up to **5 MB**, but PHP's
   defaults (`upload_max_filesize = 2M`, `post_max_size = 8M`) would refuse a larger file
   before Laravel sees it, and the user would get a vague "could not be uploaded" error instead
   of "Files must be 5 MB or smaller". Find the loaded `php.ini` with `php --ini` (Homebrew:
   `/opt/homebrew/etc/php/<version>/php.ini`) and set:

   ```ini
   upload_max_filesize = 10M
   post_max_size = 12M
   ```

   Both are deliberately above 5 MB, so a 5–10 MB file reaches Laravel and gets the app's own
   message. Check with `php -i | grep -E "upload_max_filesize|post_max_size"`, and restart
   `php artisan serve` after changing them. The 5 MB rule itself is
   `KycDocument::MAX_KILOBYTES`; the tests don't depend on `php.ini`.

## Running locally

```sh
composer run dev       # everything in one terminal (recommended)
```

`composer run dev` (Laravel's `php artisan dev`) starts, side by side:

- `server`: Laravel at http://localhost:8000
- `vite`: the Vite dev server (hot reload for React/Tailwind)
- `queue`: the queue worker
- `logs`: the log viewer (`pail`)
- `scheduler`: `php artisan schedule:work`, which runs the scheduled jobs every minute. Added in
  PB-20 (`AppServiceProvider`, local only) so funding deadlines are settled automatically while the
  app runs.
- `risk`: the Flask risk service on port 5001 (`risk-service/bin/serve`, PB-24), so submitted
  requests are scored by the queue worker. It needs the Python environment set up once (see
  `risk-service/README.md`); until then it says so and requests stay "score pending".

Or run the pieces yourself: `npm run dev` and `php artisan serve` in two terminals (no
scheduler; run the deadline job by hand, below), or `npm run build` once and only
`php artisan serve`.

## Demo data and accounts (PB-46)

```sh
php artisan demo:reset                     # local only: wipe the database, rebuild the demo, rescore, reconcile (asks first)
php artisan demo:reset --watch-deadlines   # the same, plus two campaigns closing in 5 and 10 minutes, for a live demo
```

The risk service must be running (`composer run dev`, or check <http://127.0.0.1:5001/health>):
every demo request is submitted, scored by the real model, approved, funded and repaid through
the app's own services, and the seed stops if Flask doesn't answer. `demo:reset` checks that
before wiping anything, then runs `migrate:fresh --seed`, `risk:rescore --sync` (a safety net,
normally "nothing to do") and `wallet:reconcile`, and prints the grade counts and the logins.
Dates count back from today, so run it on the morning of a UAT session or demo to get the right
overdue and due-soon states. Every name, business and figure is invented.

**UAT testers** (password `Uat#2026`), one set for each of four testers, N = 1 to 4. The task
scripts are in [`docs/uat/UAT-GUIDE.md`](../docs/uat/UAT-GUIDE.md), and a one-page login sheet in
[`docs/uat/UAT-LOGINS.md`](../docs/uat/UAT-LOGINS.md). Tester N uses only the accounts ending in N,
so four people can test at once.

| Email | Account |
|---|---|
| `investorN@amanah.test` | Individual who only invests: MVR 50,000 in the wallet, nothing invested |
| `borrowerN@amanah.test` | Individual who borrows and invests: one financing repaid, one repaying, one live. Finances from strong (1) to weak (4), so the same request gets different grades |
| `smeN@amanah.test` | SME: one financing repaid, a Mudarabah with a period report due, and a live request with MVR 3,000 left for investorN to fund |
| `newN@amanah.test` | Registered only, for account setup and applying for financing |
| `returning@amanah.test` | An investor who accepted only the earlier Privacy Policy and Risk Disclosure |
| `admin@amanah.test` | Administrator |

**Demo characters** (password `Demo#2026`), for the presenter, the screenshots and the video:

| Email | What it shows |
|---|---|
| `admin@example.com` | Administrator: 12 requests waiting for review, a business report, a KYC update and an account to verify |
| `investor@example.com` | Investor in 20 campaigns across grades A to E: payouts received, upcoming cash flow, pledges in escrow and a refund |
| `shariah-investor@example.com` | Shariah-only investor; KYC update (new address) waiting for review |
| `borrower@example.com` | Ahmed Shiyam, an Individual who borrows **and invests**: a fully repaid loan, a request under review whose credit report shows an overdue facility, and a pledge that pays distributions. KYC **overdue**, so new requests are blocked |
| `sme@example.com` | Reef Breeze Guest House: a Murabahah repaying on time, a Mudarabah under review, one rejected. KYC **due soon** |
| `prohibited-sector-borrower@example.com` | Resort Cellar Supplies (alcohol and tobacco): conventional only, Murabahah and Mudarabah switched off |
| `ali.nizar@example.com` | Artificial Beach Grill: a Mudarabah with a genuine loss restored by a later profit, and a report waiting |
| `fathimath.shaheema@example.com` | Waiting in the verification queue |
| `hassan.nizam@example.com` | Registered only |

Everyone else is `firstname.lastname@example.com` with `Demo#2026`. There are 60 requests, 30 for
each risk model, whose grades come from the real models and form a bell (3 A, 6 B, 10 C, 8 D and
3 E for each; every grade is waiting for review, live and completed). The people are in
`database/seeders/Demo/People.php` and `Testers.php`, and their requests in `Story.php`. After
changing either, run:

```sh
UPDATE_DEMO_FINGERPRINT=1 php artisan test tests/Feature/Demo/DemoSeedTest.php      # what the seed makes, and what it sends the models
cd ../risk-service && UPDATE_DEMO_GRADES=1 pytest tests/test_demo_grades.py         # the grades the real models give it
```

The data covers every contract in every state: waiting for review, rejected, live, suspended,
repaying on time and overdue, completed, and refunded after missing its target, plus Mudarabah
reports approved, waiting and a genuine loss restored by a later profit; three Shariah rule
versions; KYC current, due soon, overdue and under review.

### Wallet, pledging and funding deadlines (PB-18 to PB-20)

Money is simulated: every movement is a pair of ledger entries (`WalletLedger`), and no real
payment ever happens.

```sh
php artisan campaigns:settle-deadlines   # settle every campaign past its deadline, now
php artisan wallet:reconcile             # prove every balance reconciles with the ledger
php artisan schedule:list                # what the scheduler runs (settle-deadlines, every minute)
```

`campaigns:settle-deadlines` is what the scheduler runs every minute: a live campaign past its
funding deadline becomes **funded** if its target was reached, otherwise **not funded**, and
every pledge goes back from escrow to its investor's wallet. Running it again changes nothing.
In production a cron entry runs `php artisan schedule:run` every minute instead.

For a live demo of both outcomes, `php artisan demo:reset --watch-deadlines` adds two campaigns
whose deadlines pass a few minutes after seeding (times are from when you seeded):

| Campaign | Closes | What happens |
|---|---|---|
| Solar water heaters for the guest house | in 10 minutes | MVR 4,000 is left: pledge it as `investor@example.com` and it is funded and paid out at once; otherwise it is refunded at the deadline. |
| Ironing press for the laundry | in 5 minutes | Far short of its target, with a MVR 1,000 pledge from `investor@example.com`: at the deadline every pledge is refunded. |

With `composer run dev` running, this happens within a minute of the deadline; otherwise run
`php artisan campaigns:settle-deadlines` once the deadline has passed. Emails go to
`storage/logs/laravel.log` (`MAIL_MAILER=log`).

### Risk scores and the business health check (PB-24 to PB-26, PB-61)

Set the same `RISK_SERVICE_KEY` in `web/.env` and `risk-service/.env` (see the two
`.env.example` files). Then:

```sh
php artisan risk:rescore --sync          # score everything unscored, pending or failed, now (no queue needed)
php artisan risk:rescore                 # the same, through the queue worker
php artisan risk:rescore --campaign=12   # score campaign 12 again, even if it has a score
php artisan risk:rescore --refresh --sync  # PB-67: rescore requests awaiting review whose features changed
php artisan risk:compare-models          # PB-67: both models on every SME request, to a CSV; saves nothing
```

- **Two models (PB-67).** An Individual's request is scored by the LendingClub model
  (`POST /score`, "Risk grade (model)"). An SME's request is scored by the business-loan model
  (`POST /score/sme`, "Business risk (model)") from its sector, years trading, employees,
  franchise and the amount in US dollars (MVR ÷ 15.42, from `risk-service/ml/sme/platform.json`).
  Each score records its `model_family`. An SME request whose snapshot has no employees or
  franchise answer (submitted before PB-67) stays on the LendingClub model, as "Owner risk
  (model)". A business grade is marked **Indicative only** with its reason when the amount is
  below MVR 123,360 or the sector is pooled (agriculture, fisheries); a pooled sector shows as
  "not assessed". `/health` lists both models; if the business model can't load, SME scores stay
  pending and Individual scoring carries on.

- Submitting a request saves it with a **pending** score; the queue worker asks Flask and stores
  the grade, factors and model version. If Flask is down the request still goes in, the score
  stays pending and is retried (30 s, 2 min, 10 min, 30 min; then failed). An administrator can
  press **Score again** on a failed one.
- A request can only be **approved** once its latest score is in. The grade itself never
  approves or rejects anything.
- Changing a request's scored figures before review (amount, tenure, purpose or the financial
  snapshot; for an SME, its sector, years trading, employees or franchise answer) starts a new
  score automatically.
- The demo seed (PB-46) scores every request through Flask as it is submitted, so Flask must be
  running to seed; `demo:reset` then runs `risk:rescore --sync` as a safety net.
- SME requests also show the **business health check** (six rules, thresholds in
  `config/business_health.php`).

### Repayments, payouts and Mudarabah reports (PB-35, PB-36, PB-29)

```sh
php artisan repayments:mark-late    # mark instalments past their due date late (the scheduler runs it every minute)
php artisan repayments:remind       # send the payment reminders that are due (the scheduler runs it daily at 08:05, Malé time)
```

- A conventional or Murabahah borrower pays from the campaign page: the next instalment, or
  everything left at once. Each payment goes into the campaign's escrow and straight out to the
  investors, split by their pledges, in one transaction. There are no late fees.
- A Mudarabah business reports each period (revenue, costs, capital returned) from the campaign
  page; an administrator approves or rejects it under **Business reports**. Only approval moves
  money.
- `php artisan wallet:reconcile` also checks every repayment, report and payout, and that no
  Mudarabah capital account goes below zero.

### Uploads (PB-69)

```sh
php artisan uploads:prune    # delete files uploaded from forms never sent, 24 hours on (the scheduler runs it hourly)
```

- Every document slot is the same component (`FileDropzone`): a chosen file uploads at once to
  `POST /uploads` and waits, encrypted, until its form is sent; the form sends its id. Remove offers
  Undo for 8 seconds, then deletes the file. Account setup and Update KYC save each slot as soon as
  its file is up. A new migration adds `staged_uploads`: run `php artisan migrate`.

### Update KYC and the periodic review (PB-62)

```sh
php artisan kyc:remind    # send the review reminders that are due (the scheduler runs it daily at 08:00, Malé time)
```

- Once verified, **Account setup** becomes **Update KYC**: the verified details, what the
  platform knows from the user's own activity (read-only), and **Change** on each section. A
  change waits for an administrator under **KYC updates**; the verified details stay in force
  until it is approved, and stay as they were if it is rejected. The account stays verified
  throughout, so payments, top-ups and withdrawals carry on.
- A review is due 90 days (borrowers and SMEs) or 365 days (investors) after the last approval
  or confirmation (`config/kyc.php`). Reminders go out 14 days before and when it becomes
  overdue. While overdue the user can't submit a new financing request or make a new
  investment; nothing they already have is affected.
- **Nothing has changed — confirm my details** renews the review at once. An SME uploads its
  last 3 months of bank statements instead, which an administrator checks before it renews.
- An SME's business figures (profit, two years' revenue, outside commitments) are on its
  profile; the financing request form no longer asks for them.
- **Seeded accounts**: `borrower@example.com` is overdue on purpose (its investment keeps
  running), `sme@example.com` is due soon, the investors are current, and the Shariah investor
  has an update waiting in the admin's queue. Use `sme@example.com` to create requests.

### Demo commands (local only)

The submitted app has no demo page or demo route: the demo tooling is a set of console commands
that refuse to run anywhere but `APP_ENV=local` (`docs/decisions.md`). `demo:reset` already
creates every state the UAT guide needs (late, due soon, reports waiting, reviews due), so these
are only for showing a state again, run before a session or demo. Each one lists its candidates
when run without an id, takes an id or reference (or a user's email), and audit-logs what it moved.

```sh
php artisan demo:advance-schedule                      # list the campaigns being paid back
php artisan demo:advance-schedule CMP-7KQ2M9             # its next row due today (and its reminder sent)
php artisan demo:advance-schedule CMP-7KQ2M9 --overdue   # its next row 7 days late (--overdue=3: 3 days)
php artisan demo:sample-report CMP-3HX8PD                # a sample Mudarabah report for the next period (--loss: a loss)
php artisan demo:kyc-review sme@example.com            # a verified user's KYC review due soon (--overdue: overdue), with its reminder
php artisan demo:make-credit-report sme@example.com    # PB-69: a SAMPLE credit report matching the account (--variant=overdue, --date=, --out=)
php artisan demo:make-credit-report --uat              # PB-69: the UAT testers' reports and dummy documents in docs/uat/sample-documents
```

PB-69: the generator is the risk service's (`credit_report.generate`), run with the virtualenv's
Python (`RISK_SERVICE_PYTHON`, default `../risk-service/.venv/bin/python`, which needs
`requirements-dev.txt`). Variants: clean, name-mismatch, id-mismatch, dob-mismatch, stale,
overdue, non-performing, suit-or-dishonour, undeclared-debt, scanned. Fictional A99xxxx IDs only.

`php artisan credit-report:check-format <path>` (any environment) shows which sections and fields
of a credit report the parser finds, yes or no, and the PDF type; it never prints, logs or stores
a value from the report.

On a developer machine (`APP_ENV=local`) the design preview at
<http://localhost:8000/dev/design> shows every shared component in every state, with a
conventional / Shariah mode toggle. It is never registered in tests or production.

## Security (PB-44)

**Headers.** `App\Http\Middleware\SecurityHeaders` runs on every response, 404 and error pages
included:
- a Content-Security-Policy with a nonce per request: scripts and stylesheets only from this site,
  no inline script or style without the nonce, no plugins, no framing, forms post only here;
- `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`,
  `Referrer-Policy: strict-origin-when-cross-origin`, a `Permissions-Policy` that switches off
  the camera, microphone, location and payment, and `Cross-Origin-Resource-Policy: same-origin`;
- `Cross-Origin-Opener-Policy` and `Cross-Origin-Embedder-Policy` on HTTPS or this machine;
- HSTS over HTTPS, but never for localhost or an IP address: a browser keeps HSTS for a host on
  every port, so the HTTPS demo on `localhost:8443` would otherwise force `http://localhost:8000`
  onto HTTPS too.

The CSP is left off while the Vite dev server runs, because a CSP can't name its `[::1]`
address. Everywhere else it is enforced. To see the app with the CSP on while `composer run dev`
runs (UAT, the viva demo), run `npm run build` and set `USE_BUILT_ASSETS=true` in `.env`: the app
then ignores the dev server and serves the built files. The UAT guide has both setups, built
assets over HTTP and HTTPS (`docs/uat/UAT-GUIDE.md`, "Running with the security policy on").

**Session cookies** (`.env.example`):

| Setting | Value | Why |
|---|---|---|
| `SESSION_ENCRYPT` | `true` | the session's contents are encrypted in the sessions table |
| `SESSION_HTTP_ONLY` | `true` | page scripts can't read the session cookie |
| `SESSION_SAME_SITE` | `lax` | the cookie isn't sent with another site's form posts or background requests |
| `SESSION_SECURE_COOKIE` | `true` on HTTPS | the cookie never travels over plain HTTP (`false` only for `http://localhost`) |

The `XSRF-TOKEN` cookie is readable by design: Inertia sends its value back as `X-XSRF-TOKEN`.

**CSRF.** Every POST, PUT, PATCH and DELETE is checked by Laravel 13's `PreventRequestForgery`.
It accepts a request the browser marks as coming from this site (`Sec-Fetch-Site: same-origin`),
or one carrying the session's token. Anything else gets 419 (`tests/Feature/Security`).

**HTTPS in the demo environment.** `php artisan serve` only speaks HTTP, so a small proxy serves
the app on HTTPS:

```sh
npm run build                       # the built assets: the Vite dev server is plain HTTP
# in .env: USE_BUILT_ASSETS=true, APP_URL=https://localhost:8443, SESSION_SECURE_COOKIE=true
composer run dev                    # the app on 127.0.0.1:8000 (or just php artisan serve)
npm run serve:https                 # https://localhost:8443 (accept the self-signed certificate once)
```

Laravel trusts the forwarded "this came over HTTPS" headers only from a proxy on this machine
(`trustProxies` in `bootstrap/app.php`). A real deployment gets its certificate and its
static-file headers from the web server.

**Scanning the built app beside `composer run dev`:** start a second server with
`USE_BUILT_ASSETS=true php artisan serve --port=8010`. It serves the built assets, with the CSP
on, and leaves the dev server alone. The OWASP ZAP results are in `docs/report-notes/PB-44.md`.

## Tests

```sh
php artisan test
```

Tests run against the separate `shariah_p2p_testing` MySQL database (set in `phpunit.xml`),
which is wiped and re-migrated by tests that use `RefreshDatabase`. The development database
is never touched by tests.

Copy `.env.testing.example` to `.env.testing` (git-ignored) and fill in `APP_KEY` and
`DB_PASSWORD`. Laravel loads it instead of `.env` whenever `APP_ENV` is `testing`, so a command
run with `--env=testing` also uses the testing database. Without it, `--env=testing` falls back
to `.env` and the development database (the 5 Dec 2026 incident, `docs/decisions.md`).

`migrate:fresh`, `migrate:refresh`, `migrate:reset`, `db:wipe` and `db:seed` are refused on any
database whose name doesn't end in `_testing`: always in the testing environment, and without
`--force` anywhere else (`App\Support\DestructiveCommandGuard`). `demo:reset` asks first instead.

```sh
npm test                 # Vitest: the JS helpers in resources/js/lib (formatting, mode, motion tokens, contract wording)
npm run check:contrast   # every colour pair design system v2 promises (read from resources/design/tokens.json), all four combinations, WCAG AA
npm run design:tokens    # regenerate resources/css/theme.css from resources/design/tokens.json (npm run build runs it first)
```

CI runs all three.

### Accessibility checks and report screenshots

The project's testing and evidence policy:

- **During development, no screenshots.** When an item changes pages or styling, run the
  axe-only check on just the pages it touched, in light conventional mode, and fix anything it
  finds. Nothing is saved.
- **Once, in Sprint 5 (PB-56), the full run:** every page at three widths in all four themes
  (conventional and Shariah, each light and dark), with the report screenshots saved outside
  the repository. Report notes don't include screenshots before then.

Both use `scripts/screenshots.mjs`, which signs in as the demo accounts in headless Chrome
with `prefers-reduced-motion: reduce` (so charts, rings and figures render at their final values)
and, for every page and width, fails on a console error, an uncaught exception or a
horizontal scrollbar or anything still drawn the design system v1 way (a font other than Geist,
a monospace font, a bordered tile, a background pattern, a page off the v2 canvas gradient;
REDESIGN-3), a value that runs out of its place in a description list, anything that scrolls
sideways at 390 px (a row of tabs and a snapping swipe deck are let through), or, on the
dashboards and other StatCard pages, text in a card that overlaps other text or a figure that runs
out of its column, and runs axe-core's WCAG 2.2 AA rules (including the
contrast of the rendered text) at 1440 and 390 px. It uses its own throwaway database, so your development data
is untouched. Its data is the demo platform above (PB-46) plus a few onboarding accounts
(`ScreenshotSeeder`); no risk service is needed there, because requests get sample grades from
a fixed rule (`SampleRiskClient`), not the model:

```sh
mysql -u root -e "CREATE DATABASE IF NOT EXISTS shariah_p2p_screenshots; GRANT ALL ON shariah_p2p_screenshots.* TO 'shariah_p2p'@'localhost';"
DB_DATABASE=shariah_p2p_screenshots php artisan migrate:fresh --seed --seeder=ScreenshotSeeder --force
DB_DATABASE=shariah_p2p_screenshots php artisan serve --port=8010    # terminal 1
npm run build                                                         # terminal 2, then:

# Per item: axe-only, only the pages it touched, light conventional, no screenshots
npm run check:a11y -- onboarding-borrower-profile admin-queue

# REDESIGN: every page, all four combinations, at 1440 and 390 px
npm run check:a11y -- --all --widths=1440,390 --theme=conventional,shariah,conventional-dark,shariah-dark
# ...and once with motion on, checked after the animations settle (REDESIGN-3)
npm run check:a11y -- --all --widths=1440,390 --theme=conventional,shariah,conventional-dark,shariah-dark --motion=full

# Sprint 5 (PB-56): every page, all four themes, screenshots outside the repo
npm run screenshots -- --out=$HOME/amanah-evidence/screenshots
```

Options: page names limit any run (required for `check:a11y` unless `--all`; a wrong name lists
the valid ones); `--widths=1440,390` picks the viewport widths (default 1440, 820 and 390; axe
runs at 1440 and 390); `--motion=full` runs with motion on and waits for animations to settle; `--axe-widths=<list>` chooses the widths axe runs at (default 1440 and 390, with 820 getting the layout checks only; PB-56's full run used `--axe-widths=1440,820,390`); `--axe-json=<file>` also writes every axe run with its violations and their impact (the PB-56 evidence in `scripts/report-context/axe-full/`); `--theme=conventional,shariah,conventional-dark,shariah-dark` picks the themes (default
light conventional for `check:a11y`, all four for `screenshots`); `--out=<dir>` sets where
screenshots go. The full run also checks the Shariah-only switch and theme toggle round trips
and the no-flash first paint (or name `mode-switch` / `theme-toggle` to run them alone).
The error pages are in the list too (`error-404`, `error-403`, `error-419`, `error-500`, `error-503`, and signed-in versions): each must answer with its status and link back to the overview when signed in or the home page for a guest; 419, 500 and 503 are raised by `/dev/errors/{status}`, a local-only route. Each dashboard and StatCard page has a second case, `<page>-large-amounts` (e.g.
`admin-portal-large-amounts`), which shows every amount as MVR 99,999,999.99 to check it still fits.
Re-seed after pulling new migrations. It needs Google Chrome (`CHROME_PATH` to point
elsewhere). Without `--out`, screenshots go to the git-ignored
`docs/report-notes/screenshots/design-system/`. The report's screenshots are made by
`scripts/screenshots/capture.mjs` instead (see "Report screenshots" below).

### Report screenshots

`scripts/screenshots/capture.mjs` takes the final report's screenshots into
`docs/report/screenshots/<section>/<NN>-<role>-<page>-<variant>.png` and writes
`docs/report/screenshots/MANIFEST.csv` (file, section, role, account, URL, mode and theme,
viewport, requirement IDs and a draft caption). Each flow in `scripts/screenshots/flows/` signs in
as a demo account and changes data (it submits requests, approves one, changes the Shariah rules
and restores them), so run it on fresh demo data, with the built assets and the CSP on:

```bash
php artisan demo:reset --force && php artisan demo:make-credit-report --uat
# USE_BUILT_ASSETS=true in .env, npm run build, and composer run dev (with the risk service)
node scripts/screenshots/capture.mjs                       # everything (about 6 minutes)
node scripts/screenshots/capture.mjs --only=admin --parts=queues   # one flow, some of its parts
node scripts/screenshots/capture.mjs --list                # the flows, in run order
```

Desktop shots are 1440 × 900 at 2× and phone shots 390 × 844, light theme, reduced motion,
conventional mode unless the shot is about Shariah mode. A shot fails (and the run exits 1) on a
CSP violation, a console error, a spinner or skeleton still showing, a toast cut off, or a local
path or tunnel URL on screen. It uses the Playwright package with the installed Google Chrome
(`CAPTURE_CHANNEL` to change it). Run `demo:reset` again afterwards, before UAT.

The report's context pack and the two zips are made by `scripts/report-context/generate.py` (see
its header).

## Where things live

| Path | Purpose |
|---|---|
| `routes/web.php` | URL → controller mapping |
| `app/Http/Controllers/` | Controllers; they return `Inertia::render('PageName', [props])` |
| `app/Http/Middleware/HandleInertiaRequests.php` | Inertia middleware; data shared with every page goes in `share()` |
| `resources/views/app.blade.php` | The single HTML shell every page is mounted into |
| `resources/js/app.jsx` | Boots React and maps page names to files in `resources/js/pages/` |
| `resources/js/pages/` | One React component per page (e.g. `Welcome.jsx`) |
| `resources/js/components/` | Shared UI components; pages build their forms and panels from these (see below) |
| `resources/css/app.css` | Tailwind entry point: imports the theme, base layer, control and animation utilities |
| `resources/design/tokens.json` | The design-system v2 tokens (copied from `docs/design-system-v2/`), the source of the theme |
| `resources/css/theme.css` | Generated from `tokens.json` by `npm run design:tokens`; never edit it by hand |
| `resources/js/lib/` | Plain JS helpers: formatting (`format.js`), platform mode (`mode.js`), motion tokens (`motion.js`), contract types and their wording (`contracts.js`) |
| `tests/Feature/` | HTTP-level tests run by `php artisan test` |
| `storage/app/private/kyc/` | Uploaded KYC documents and MMA credit reports, encrypted, never served directly (PB-09, PB-14) |
| `app/Support/RiskFeatures.php` | A stored request → the risk model's features; checked against `risk-service/tests/fixtures/feature_parity.json` (PB-14). PB-67: picks the model family, and builds the business-loan model's features (`sme_feature_parity.json`) |
| `app/Support/SmeRiskWording.php` | PB-67: the business-loan model's labels, factor sentences, "not assessed" and "Indicative only" notices |
| `config/risk.php` | PB-67: the MVR→USD rate and new-business cut-off, read from `risk-service/ml/sme/platform.json` |
| `app/Services/Campaign*Service.php` | Submitting a request (PB-13, PB-14) and an administrator's approve / reject / suspend decision (PB-15) |

## UI components

Design system v2 in `docs/design-system-v2/` is the source of truth for how the UI looks and
moves (v1 in `docs/design-system/` is kept for history); read its `README.md` and numbered guides
before building a page or component. Every page is built from the components in
`resources/js/components/`, which follow the names and props in
`docs/design-system-v2/components/index.d.ts` (keeping an existing component's prop names). In a page, Tailwind classes are only for layout
(flex/grid, spacing, widths); colours, borders, shadows and control styling live in a
component, and only design tokens are used (no raw hex colours, no arbitrary pixel values,
no emoji). If a page needs something no component offers, add or extend a component.

Layouts are persistent (set per page name in `app.jsx`): a page passes its title with
`Page.layout = { title: '...' }`.

| Component | Use |
|---|---|
| `Input`, `Select`, `Textarea`, `FileDropzone` | Labelled form controls with a hint and the server's error (built on `Field`, `TextInput`) |
| `MoneyInput`, `PercentInput` | Amounts in MVR (formatted when the box loses focus) and percentages, in tabular figures (PB-13) |
| `ContractTypePicker` | Conventional / Murabahah / Mudarabah as cards; the Shariah ones carry the `ShariahBadge` (PB-13) |
| `Checkbox`, `RadioGroup`, `RadioCards`, `Switch` | Tick box; plain radio list; options drawn as cards; on/off switch |
| `Button`, `TextLink` | Buttons (also as Inertia links, e.g. sign-out with `method="post"`); in-text links |
| `Alert` / `Banner`, `Toast` / `useToasts`, `StatusMessage`, `Spinner`, `Skeleton`, `EmptyState` | Feedback, loading and empty lists; `Banner` is the page-wide account notice |
| `Badge`, `StatusBadge`, `RoleBadge`, `ShariahBadge`, `ContractBadge` | Small labels, always with an icon and words |
| `Card`, `StatCard` / `StatGrid`, `PageHeading`, `DescriptionList`, `BulletList`, `Table`, `OnboardingStepper`, `DocumentList` / `DocumentRow`, `Money`, `Avatar` | Panels and read-only content |
| `Dialog`, `ConfirmDialog`, `Sheet`, `Tooltip`, `Term`, `Popover`, `DropdownMenu`, `Tabs` | Overlays and navigation (Radix primitives); `Sheet` is v2's side and phone bottom sheet, `Tabs` has underline and segmented variants |
| `Icon`, `KhatamIcon`, `Logo` | Phosphor icons by name (`icons.js`, v2 Lucide names mapped), the khatam on the Shariah-only switch, the "a." logo linking home (`resources/brand/README.md`) |
| `AppRoot`, `ModeScope`, `ModeSwitch`, `ModePanel` | The platform mode (conventional / Shariah) and the investor's Shariah-only switch |
| `AuthLayout`, `PortalLayout`, `NavRail`, `PageHeader`, `SiteHeader`, `PageTransition` | Page frames and the v2 app shell (rail, phone bottom bar, page header) |
