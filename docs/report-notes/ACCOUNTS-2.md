# ACCOUNTS-2 The Individual portal: dashboard, activity history, demo data and UAT guide

Sprint 5 · GitHub issue #101 · part 2 of 2 (ACCOUNTS-1, #100: the account types, capabilities,
migration, registration and access)

ACCOUNTS-1 replaced the single role with **account types** (Individual, SME, admin) and
**capabilities** (investing and borrowing, each switched on with a date). This part finishes the
change for the people using it: an Individual's dashboard now shows both sides of their account
as one picture, their history across both sides is one list, the landing page sends visitors to
the right account type, the demo and the UAT accounts show every kind of account, and the last
trace of roles (`users.role_id` and the `roles` table) is gone. The developer added six interface
items to the scope on 4 Dec: full-width forms, the dashboard redesign, the cash flow as a table,
alternating rows, separate calendar cells and a bug fix for the canvas gradient. Seven rows in
`docs/decisions.md` (4 Dec 2026) record the decisions below.

## What was built

### The Individual dashboard (`/individual`)

Four rows, every figure from the server (`App\Support\Dashboard\IndividualDashboard`):

1. **Key figures**: one even row of stat tiles: wallet balance, then *Invested* (capital at
   work) for investing, and *Amount outstanding* and *Next payment* (or *Next capital return*
   for a Mudarabah) for borrowing. A side that is off has one "Start investing" or "Apply for
   financing" tile in place of its slots (the borrowing tile spans two), so the row never has
   holes: four slots on a desktop, two on a tablet, one on a phone.
2. **Charts** for the sides that are on, each in `ChartFrame` with its takeaway sentence and a
   "View as table" alternative: the portfolio by contract type (a donut), by risk grade (the
   existing bars), and *Financing paid so far*, a ring of paid against still to pay with the
   percentage in the centre.
3. **Upcoming cash flow** as a table, two thirds wide, beside the compact KYC card.
4. **Activity history**: the last 10 rows of the person's own history, with an All / Investing
   / Borrowing segmented control and "View full history".

### Activity history (`App\Support\ActivityHistory`, `/individual/history`)

One list of a person's own activity across both sides, newest first, from two sources:

- **Money rows** from the ledger: every entry on the person's own wallet account (top-up,
  withdrawal, pledge, refund, distribution received, financing paid out, payment made). Each is
  signed (into the wallet positive, out of it negative), so together they add up to the wallet
  balance. A movement's campaign is the escrow account on the other leg of the same transfer.
- **Status rows** from the audit log: the audit entries of the person's own financing requests
  (submitted, approved, not approved, fully funded, closed without full funding) and of their
  Mudarabah business reports (submitted, approved, returned). They have no amount.

Each row has its date, the activity in plain words, the request or campaign (a link to the
person's side of it), a status pill and the amount. The words come from a fixed table, never the
audit log's event name (`campaign.approved` becomes "Your financing request was approved"), and
pass the Shariah wording rule (no "interest" or "guaranteed") and the Mudarabah rule (no repay,
instalment, late or owed). The full page is paginated (15 a page) with the shared `ListFilters`
bar: search the activity or campaign, filter by side.

### Interface changes across the app

- **Full-width forms.** Start investing, Apply for financing, the "side is off" screen, Change
  password, the admin Decision cards and the Shariah rules switches lost their narrow `max-w-*`
  caps. Fields and panels sit in two columns on desktop and one on phones. The "side is off"
  card lays its icon, words and button in one row when it is wide (a container query).
- **Cash flow as a table** (`CashFlowTable`), on the dashboard widget and the calendar's phone
  agenda: date ("5 Dec", the year only if it isn't this year's), what it's for (type and a
  linked campaign on one line, the note in small muted text), a status pill, and the amount
  with an in/out arrow. Overdue rows first, compact 40 px rows, dates and amounts never wrap. It
  stays a real table on phones: below 30 rem the status column is dropped and its pill moves
  under the words. On the agenda, each date is a button that opens that day's panel.
- **Alternating rows.** Two new colour tokens for all four mode and theme combinations:
  `surface-stripe` (every other row, one step off `surface`: darker in light, lighter in dark)
  and `surface-hover-strong` (a hovered row, stronger so it shows on a striped row). The shared
  `Table` uses them, and a new `list-row` utility gives the wallet, document, health-check and
  risk-factor lists the same look instead of divider lines.
- **Calendar cells.** Each day is its own filled cell (`surface-hover`) with a gap between
  cells and a darker fill on hover (`surface-hover-strong`); today keeps its ring. No striping
  on the calendar.
- **Canvas gradient bug.** The blue (conventional) and sage (Shariah) gradient at the top of the
  page didn't show in light mode. A headless-browser check of the computed styles showed that
  nothing covered it: the `body` painted the gradient in all four combinations. The cause was
  the token values: the light top stops were within 1.08:1 of the canvas, invisible under the
  tiles, while the dark ones read as a glow. The light stops are now `#D5E1F6` and `#D3E7DA`,
  about 1.16:1 from the canvas, still quiet, with `ink-muted` keeping AA on them (4.78 and 4.96).
  The landing page uses the same tokens, so it changed with the app.

### Two review fixes

- **A past date on the next-payment tile.** "Next planned capital return" showed a date that
  had passed. The next row now carries the cash flow table's pill: "Overdue" for a fixed payment
  past its date, and for a Mudarabah "Planned date passed, awaiting business report" (or the
  report's own state, such as "Report submitted, awaiting review"). The Individual and the SME
  tiles both show it, in the same words as the matching cash flow row
  (`BorrowerDashboard::pill()`).
- **Amounts never wrap.** In the grade bars "MVR 8,000.00" broke onto two lines: Recharts wraps a
  value label when the space after the bar runs out. `HorizontalBarChart` is now a three-column
  grid (label, bar, value) where the value has its own column and stays on one line. The same
  rule now holds everywhere an amount appears: `Money` never wraps (including the stat tiles'
  scaling figure, which used to let "MVR" drop to its own line), `Table` keeps right-aligned and
  figure columns on one line, the donut's centre steps down a size instead of wrapping, and the
  paid ring's table has the same name, share, amount columns as the other chart tables. A browser
  check measured every amount on both demo dashboards at 1440, 1024 and 390 px: none wrapped.

### Landing page

"Start investing" opens registration with an Individual account chosen (`?type=individual`);
"Apply for financing" shows both account cards with the hint "Individuals can also invest; SMEs
can only borrow" (`?intent=financing`), and an Individual who came that way lands on Apply for
financing once verified. The FAQ "Who can apply for financing?" now explains the two account
types. The Shariah-only pre-tick from the landing page's mode still works (unchanged).

### Dropping roles

A migration drops `users.role_id` and the `roles` table, and the `Role` model is deleted. Its
`down()` rebuilds the table, its three rows and the column, and fills every user's role from
their account type and capabilities (admin; SME to borrower; an Individual who borrows or has a
request to borrower, otherwise investor), so rolling back loses nothing.

### Demo data and the UAT guide

- **Ahmed Shiyam** (`borrower@example.com`) is now a two-sided Individual: he started investing
  280 days ago, topped up and pledged MVR 2,000 to the bakery's Murabahah, which pays him
  distributions, while his own food truck and juice kiosk Mudarabah are paid from the same
  wallet. His activity history shows both sides and adds up to his balance.
- **Testers**: two Individuals who invest and borrow, two who only invest, four who only borrow,
  two verified Individuals with neither side on (for "Start investing" and "Apply for
  financing"), two SMEs and the admin. `demo:reset` prints them with their account type.
- **UAT guide**: the new tester table; tasks T1 (you can't invest in your own request), T2 (one
  history for both sides), N1 (Start investing), N2 (Apply for financing), S4 (an SME only
  borrows) and A6 (approve a financing application). The README's logins match.

## Key files

| File | What it does |
|---|---|
| `web/app/Support/Dashboard/IndividualDashboard.php` | Composes the dashboard's figures, charts, cash flow and history |
| `web/app/Support/ActivityHistory.php` | The person's own history from the ledger and the audit log, in plain words |
| `web/app/Http/Controllers/Individual/HistoryController.php` | The full history page: filter, search, paginate |
| `web/app/Support/PlatformActivity.php` | `repaidCents()`, the other half of the paid ring |
| `web/resources/js/pages/Individual/Portal.jsx` | The four-row dashboard |
| `web/resources/js/pages/Individual/History.jsx` | The full history page with `ListFilters` |
| `web/resources/js/components/ActivityTable.jsx`, `CashFlowTable.jsx` | The history and cash flow tables |
| `web/resources/js/components/Table.jsx` | Striped rows; `stack="never"`, `density="compact"`, `nowrap` and `narrow: 'hide'` columns |
| `web/resources/css/app.css` | The `list-row` utility |
| `web/resources/design/tokens.json` | `surface-stripe`, `surface-hover-strong`, the new light `canvas-top` |
| `web/database/migrations/2026_12_04_000002_drop_roles_from_users_table.php` | Drops `role_id` and `roles`, with an exact rollback |
| `web/database/seeders/Demo/Cast.php`, `Story.php`, `Testers.php` | Two-sided Ahmed Shiyam and the new testers |
| `docs/uat/UAT-GUIDE.md`, `web/README.md` | The testers and their tasks |
| `web/scripts/screenshots.mjs` | New pages in the a11y run, and a check that nothing covers the canvas gradient |

## Design decisions and alternatives

- **History from the ledger and the audit log, merged in PHP**, instead of a new `activities`
  table every service writes to, or a SQL `UNION`. The two sources already record every event
  with its time; a third table would duplicate them and could drift from them. One person's
  history is small, so building it in memory and paginating in the controller is simple, and
  the dashboard and the full page share the same code.
- **Plain words from a fixed table.** Each audit action maps to a sentence written for the
  person. An action that isn't in the table never appears, so a new internal event can't leak
  its name onto the page.
- **One even row of figures, not two sections.** The ACCOUNTS-1 interim home had an "Investing"
  and a "Borrowing" section each with its own stat grid, so a side that was off left a large
  tile in the middle of the page. One row reads at a glance; the tiles and chart titles name
  their side.
- **The paid ring uses the same schedules as "amount outstanding"** (the paid and unpaid rows of
  financing being paid back), so paid plus still to pay always equals what those schedules ask
  for. Taking "paid" from the ledger instead would mix in financing already finished.
- **A token fix for the gradient**, not a new glow layer: the cause was the colour values, and
  one change fixes the app and the landing page together.
- **The cash flow table never stacks.** The shared `Table` turns into stacked cards below
  720 px; four short columns fit a phone, and a table scans down dates and amounts better.

## Sample code

How a status row is written for the person, never as the audit event's name
(`app/Support/ActivityHistory.php`):

```php
/** Audit action => [activity, status, tone], all on the borrowing side. */
private const EVENTS = [
    'campaign.submitted' => ['You submitted a financing request', 'Submitted', 'info'],
    'campaign.approved' => ['Your financing request was approved', 'Approved', 'success'],
    'campaign.rejected' => ['Your financing request was not approved', 'Rejected', 'danger'],
    'campaign.funded' => ['Your financing request was fully funded', 'Funded', 'success'],
    // ...
];

return AuditLog::whereIn('action', array_keys(self::EVENTS))
    ->where(fn ($query) => $query
        ->where(fn ($q) => $q->where('subject_type', (new Campaign)->getMorphClass())->whereIn('subject_id', $campaigns->keys()))
        ->orWhere(fn ($q) => $q->where('subject_type', (new BusinessReport)->getMorphClass())->whereIn('subject_id', $reports->keys())))
    ->get()
    ->map(function (AuditLog $log) use ($user, $campaigns, $reports) {
        [$activity, $status, $tone] = self::EVENTS[$log->action];
        // ...
    });
```

Only actions in the table are queried, and only for the person's own requests and reports, so
the list can't show someone else's history or an internal name.

## Viva: from roles to account types with capabilities

- **What changed, in one sentence.** A user used to *be* a borrower or an investor; now a user
  *has* an account type (which portal they see) and capabilities (what they may do), and each
  capability is a date: set means on, and it says when.
- **Why not keep roles?** A role answers "who are you", which can't change. What someone may do
  does change: an Individual may invest today and borrow next month. With roles, that person
  needed two accounts, two identity checks and two wallets, and the platform couldn't see they
  were one person, so it couldn't stop them investing in their own request.
- **What ACCOUNTS-2 adds to the argument.** Because one person has one wallet and one ledger
  account, their whole history is one list, and its money rows add up to their balance. With
  two role accounts this dashboard couldn't exist: half the history would be on another login.
- **Why drop `role_id` now?** Since ACCOUNTS-1 nothing reads it. A column nobody keeps up to date
  goes stale and misleads the next developer. Every role can be worked out again from the
  account type and capabilities, which is why the rollback can rebuild it exactly.
- **New ideas to explain.**
  - *Container queries* (`@container`, `@xl:`): a tile lays itself out by its own width, not
    the screen's, so the same "Start investing" card works as a quarter-width tile or a full
    page.
  - *Design tokens*: colours are named by role (`surface-stripe`), with one value per mode and
    theme, and `check:contrast` proves every text colour stays readable on them.
  - *A `LengthAwarePaginator` over a collection*: Laravel's paginator can page any list, not
    only a query, which is how the merged history is paginated.

## Unit and feature test tables

All suites pass with warnings as failures: PHP (`PAO_DISABLE=1 php artisan test`, exit 0),
Vitest and pytest; `check:contrast` passes 364 pairs. `check:a11y --all` ran in all four themes
at 1440 and 390 px.

### Activity history (`tests/Feature/Individual/ActivityHistoryTest.php`)

| TC No | Input | Expected output | Actual output | Result |
|---|---|---|---|---|
| TC-A2-H01 | Two-sided user: top-up, pledge, own financing paid out, a payment, a withdrawal | Money rows add up to the wallet balance; the ledger reconciles | As expected | Pass |
| TC-A2-H02 | Same user | Each row on its side, signed, linked to its campaign (own request: borrower page; pledge: investor page) | As expected | Pass |
| TC-A2-H03 | Filters All / Investing / Borrowing | All shows every row; the others only their side; top-ups only under All | As expected | Pass |
| TC-A2-H04 | Same user | Rows newest first | As expected | Pass |
| TC-A2-H05 | A held pledge | Status "Held" | As expected | Pass |
| TC-A2-H06 to H10 | Audit entries submitted, approved, rejected, funded, not funded | Plain sentence, status, borrowing side, linked request, no amount, never the event name | As expected | Pass |
| TC-A2-H11 | A Mudarabah's business report submitted then approved | Two plain rows, no debt words (repay, instalment, late, owed) | As expected | Pass |
| TC-A2-H12 | Every activity and status text | No "interest" or "guaranteed", nothing like an internal name; Mudarabah texts pass the Mudarabah rule | As expected | Pass |
| TC-A2-H13 | Another user's top-up and approved request | Never in this user's history | As expected | Pass |
| TC-A2-H14 | 12 more top-ups | Dashboard has the last 10 for All, and only that side's rows for each filter | As expected | Pass |
| TC-A2-H15 | 15 more top-ups, `/individual/history` | 15 a page, total and last page right, page 2 has the rest | As expected | Pass |
| TC-A2-H16 | `?side=borrow`, `?search=bakery`, a search that matches nothing | Only borrowing rows; only the bakery request's rows; no rows | As expected | Pass |
| TC-A2-H17 | `?side=everything` (invalid) | Ignored: every row | As expected | Pass |
| TC-A2-H18 | No history (blank) | `hasAny` false, no rows | As expected | Pass |
| TC-A2-H19 | Guest, SME, admin open the history | Sign in; 403; 403 | As expected | Pass |

### The dashboard (`tests/Feature/Individual/IndividualDashboardTest.php`)

| TC No | Input | Expected output | Actual output | Result |
|---|---|---|---|---|
| TC-A2-D01 | Both sides on | Investing and borrowing figures; no call-to-action | As expected | Pass |
| TC-A2-D02 | Investing only | Borrowing null; "Apply for financing" tile | As expected | Pass |
| TC-A2-D03 | Borrowing only | Investing null; "Start investing" tile | As expected | Pass |
| TC-A2-D04 | Neither side | Both tiles | As expected | Pass |
| TC-A2-D05 | Not verified | Setup steps, no dashboard | As expected | Pass |
| TC-A2-D06 | Murabahah paid out, first payment made | Paid = that row; outstanding = the rest; percentage; next payment is the second row | As expected | Pass |
| TC-A2-D07 | Borrowing on, nothing being paid | Percentage null (no ring) | As expected | Pass |
| TC-A2-D08 | MVR 1,000 pledged to a Murabahah | Wallet MVR 4,000; capital at work MVR 1,000; by contract: Murabahah | As expected | Pass |
| TC-A2-D09 | `shortDate` of this year, last year, next year | "5 Dec", "28 Nov 2025", "3 Jan 2027" | As expected | Pass |
| TC-A2-D10 | An SME's `/borrower` | Its own dashboard, unchanged | As expected | Pass |
| TC-A2-D11 | Mudarabah, planned date 3 days ago, no report | Pill "Planned date passed, awaiting business report", same as the cash flow row; the SME tile the same | As expected | Pass |
| TC-A2-D12 | Murabahah, payment 3 days past its date | Pill "Overdue", same as the cash flow row | As expected | Pass |
| TC-A2-D13 | Murabahah, next payment still to come (valid) | No pill | As expected | Pass |

### Dropping roles (`tests/Feature/Database/DropRolesMigrationTest.php`)

| TC No | Input | Expected output | Actual output | Result |
|---|---|---|---|---|
| TC-A2-M01 | `migrate:fresh` | No `users.role_id`, no `roles` table | As expected | Pass |
| TC-A2-M02 | Populated database (admin, SME, investor, both, neither, an Individual with a draft), roll back, migrate | Roles rebuilt: admin, borrower, investor, borrower, investor, borrower; then dropped again; no user lost | As expected | Pass |

### Interface (Vitest)

| TC No | Input | Expected output | Actual output | Result |
|---|---|---|---|---|
| TC-A2-J01 | Dashboard, both sides on | Four figures in one row, no call-to-action | As expected | Pass |
| TC-A2-J02 | Investing off | Its slot is the Start investing tile | As expected | Pass |
| TC-A2-J03 | Borrowing off | One Apply for financing tile spanning two slots | As expected | Pass |
| TC-A2-J04 | Both sides on | Contract donut, grade bars, paid ring with its takeaway; three table views | As expected | Pass |
| TC-A2-J05 | Neither side | No charts row; two tiles | As expected | Pass |
| TC-A2-J06 | Dashboard | Cash flow two thirds beside the KYC card | As expected | Pass |
| TC-A2-J07 | Dashboard | History table, All / Investing / Borrowing control, full history link | As expected | Pass |
| TC-A2-J08 | A history amount | Signed, right-aligned, tabular | As expected | Pass |
| TC-A2-J09 | Next row past its date (Mudarabah, then Murabahah); still to come | The pill under the date; "Overdue"; no pill | As expected | Pass |
| TC-A2-W01 | Grade bars with MVR 8,000.00 and a zero row | The value in its own column, on one line | As expected | Pass |
| TC-A2-W02 | A table with a right-aligned amount column | The amount cell never wraps; the text column still can | As expected | Pass |
| TC-A2-W03 | `Money` (plain and scaling), donut centre "MVR 150,000.00" | One line; the long centre steps down a size | As expected | Pass |
| TC-A2-C01 to C06 | Cash flow table | Columns date, for, status, amount; overdue first; linked campaign and muted note; signed amount with arrow and words, never wrapping; a dash for no amount; compact rows and the narrow layout | As expected | Pass |
| TC-A2-R01 to R03 | Table, wallet, document and health-check lists | Striped rows and the stronger hover; `list-row`, no dividers | As expected | Pass |
| TC-A2-R04 to R06 | Calendar | 31 filled cells with gaps and a darker hover; one ring, on today; no stripes | As expected | Pass |
| TC-A2-F01 | Every portal page | No narrow `max-w-*` cap on a card or form | As expected | Pass |
| TC-A2-F02 | Start investing, Apply for financing, Change password | Two columns on desktop, one on phones | As expected | Pass |
| TC-A2-G01 to G07 | Canvas gradient, all four combinations | Painted on the body and the landing layer; both stops in each theme block; top differs from canvas by 1.10:1 to 1.25:1; ink-muted AA on canvas-top; blue leans blue, sage leans green | As expected | Pass |
| TC-A2-JS01 | Landing links | "Start investing" → `/register?type=individual`; "Apply for financing" → `/register?intent=financing` | As expected | Pass |
