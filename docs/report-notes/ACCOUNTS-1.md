# ACCOUNTS-1 Account types and capabilities: model, migration, registration and access

Sprint 5 · GitHub issue #100 · part 1 of 2 (ACCOUNTS-2, #101: the portals' dashboards, demo data
and the UAT guide) · resolves the one-account decision noted in `docs/decisions.md` on 30 Nov 2026

A person used to register as a **borrower** or an **investor** and keep that one role. Now they
register as an **Individual** or an **SME**. An Individual can switch on investing, borrowing or
both, whenever they need them; an SME can only borrow. What a user may do is decided by these
**capabilities**, not by a role. Eight rows in `docs/decisions.md` (4 Dec 2026) record the
decisions below.

## What was built

### The model

- **`users.account_type`**: `individual`, `sme` or `admin`. It decides the portal (its shell,
  rail and dashboard): `/individual`, `/borrower` (the SME portal, unchanged) or `/admin`.
- **`users.investing_enabled_at`, `users.borrowing_enabled_at`**: when each side was switched
  on; empty means off. `User::canInvest()` and `User::canBorrow()` read them (and the account
  type: an SME can never invest, even if a date were written to the column).
- **`users.signup_intent`**: `financing` when an Individual came from the landing page's
  "Apply for financing", so they land on that step once verified.
- **`kyc_updates.kind`** gains `financing`: an Individual's financing application.
- **Identity on `borrower_profiles` for everyone** (`User::identityProfile()`); `investor_profiles`
  keeps only `shariah_only` and `risk_acknowledged_at`. Logged as a pragmatic compromise; a
  separate `personal_profiles` table is the cleaner future design.
- `role_id` stays, nullable and never read, so the migration rolls back; ACCOUNTS-2 drops it.

### Migration of existing data

`2026_12_04_000001_add_account_types_to_users_table` maps every user with
`LegacyAccounts::map()`, a pure function so each case is a unit test row:

| Before | After | Investing on from | Borrowing on from |
|---|---|---|---|
| investor | individual | the risk acknowledgement (off if never accepted) | — |
| borrower, individual, verified or suspended | individual | — | the verification (audit log), else the KYC review date |
| borrower, individual, pending or rejected | individual | — | — (Apply for financing after verification, finances pre-filled) |
| borrower, SME | sme | — | sign-up |
| admin | admin | — | — |

Investors' identity is copied into a new `borrower_profiles` row (ciphertext copied as is: same
cast, same key). It is safe on a populated database: chunked, inside one transaction, and it only
fills users whose `account_type` is still empty, so running it again changes nothing. Rolling
back rebuilds `role_id` and puts the identity back on `investor_profiles`.

### Registration and onboarding

- **Registration** asks "Individual" or "SME" (RadioCards, each saying what the type can do).
  `?type=individual` pre-selects Individual ("Start investing"); `?intent=financing` pre-selects
  nothing and adds "Individuals can also invest; SMEs can only borrow." An old `?role=investor`
  link still pre-selects Individual.
- **An Individual's wizard is their identity only**: details → address → documents (national ID,
  proof of address) → review. The finances and the risk acknowledgement moved out of it. An
  SME's wizard is unchanged.
- **Start investing** (`/individual/start-investing`, verified Individuals): the risk
  acknowledgement (PB-10's text, the "risk questionnaire") and the Shariah-only choice,
  pre-ticked from the landing page. Accepting switches investing on at once.
- **Apply for financing** (`/individual/apply-for-financing`): the financial profile (PB-58's
  fields) and the salary slips, sent together as one KYC update of kind `financing` into the
  existing admin queue. Approving it applies the finances, makes the salary slip current, switches
  borrowing on and renews the KYC review; rejecting it leaves everything off, with the reason.

### Access

- **`account:` middleware** (`EnsureAccountType`) picks the portal. Opening another portal's home,
  wallet, cash flow, setup or Update KYC page redirects to the same page in your own; anything
  else is 403. The investor portal's old addresses redirect to `/individual`.
- **`capability:` middleware** (`EnsureCapability`) guards the side pages: the financing pages
  need borrowing, the investing pages investing. An Individual without that side gets a short
  "Start investing" or "Apply for financing" screen (or "Finish account setup first"); an SME or
  administrator gets 403; a form always gets 403.
- **The pledge gate** checks `canInvest()`, then two new rules for an account that does both: no
  pledge to your own request, and no new pledge while an instalment of your own financing is
  overdue. Repayments, top-ups and withdrawals don't go through the gate, so they are never
  blocked. The marketplace leaves your own requests out, and opening one at its investor address
  goes to its own page.
- **`CampaignPolicy`** checks `canBorrow()` and `canInvest()` instead of roles.
- **KYC review period**: 90 days once borrowing is on, otherwise 365.
- **Platform mode per side**: investing pages follow Shariah-only, borrowing pages the latest
  request's contract, the shared pages are Shariah only if every side switched on is.
- **Admin queues**: Verifications and KYC updates filter by account type (Individual, SME); KYC
  updates also by kind, with "Financing application" standing out.

### Portal (interim; ACCOUNTS-2 builds the full dashboard)

- The Individual rail: Overview, Marketplace, Investments, Financing requests, Wallet, Cash flow,
  Account setup / Update KYC (Investments and Cash flow out of the 390 px bar).
- The Individual home: setup steps until verified, then an "Investing" and a "Borrowing" section,
  each with its key figures or one `SideStartCard`, and the combined upcoming cash flow and KYC card.
- One wallet; the "Held in pledges" line only for an account that invests (it used to read
  MVR 0.00 for every borrower).

## Key files

| File | What it does |
|---|---|
| `web/database/migrations/2026_12_04_000001_add_account_types_to_users_table.php` | Columns, data migration, rollback |
| `web/app/Support/LegacyAccounts.php` | The role → account mapping (pure function) |
| `web/app/Support/AccountType.php` | Types, the sides each can have, each type's portal |
| `web/app/Models/User.php` | `canInvest()`, `canBorrow()`, `hasOverdueInstalments()`, `identityProfile()`, `portalPrefix()` |
| `web/app/Http/Middleware/EnsureAccountType.php`, `EnsureCapability.php` | The two gates (replace `EnsureUserHasRole`) |
| `web/routes/web.php` | The `/individual` group, the gated `/borrower` and `/investor` groups, old-address redirects |
| `web/app/Http/Controllers/Individual/SideController.php` | Start investing, Apply for financing |
| `web/app/Services/KycUpdateService.php` | `applyForFinancing()`; approval switches borrowing on |
| `web/app/Support/SideStart.php` | What a side that is off says, and why it can't be started yet |
| `web/app/Providers/AppServiceProvider.php` | The pledge gate's new rules |
| `web/app/Support/PlatformMode.php` | Mode per side |
| `web/app/Support/KycReview.php`, `DocumentSlots.php`, `VerificationChecklist.php`, `KycFields.php` | Capability-based periods, slots, checks and sections |
| `web/resources/js/pages/Individual/*.jsx` | Portal, StartInvesting, ApplyForFinancing, SideLocked |
| `web/resources/js/components/SideStartCard.jsx`, `SectionHeading.jsx`, `navigation.js` | New components; the rail per portal |

## Design decisions and alternatives

- **Capabilities as two dates on `users`**, not a `user_capabilities` table or a many-to-many
  roles table: two values, read on almost every request, are cheapest as columns, and the date
  answers "since when" for the admin and the audit. Storing only the date (no separate boolean)
  means the two can't disagree.
- **An SME borrows from sign-up.** Its portal is borrowing, so gating its own pages behind
  verification would show an SME a "start borrowing" screen it can't act on. Verification still
  gates submitting a request (`CampaignPolicy`), as before.
- **Routing.** The starting point was to keep `/borrower` and `/investor` and guard them by
  capability alone. That leaves the shared pages (wallet, cash flow, KYC) behind one side, so an
  Individual who only borrows would have had no wallet. An `/individual` group for the shared
  pages fixes that while the financing and investing pages stay where they were.
- **A screen, not a 403, for a side that is off.** The Individual rail always shows both sides,
  so every item must lead somewhere; forms still get 403.
- **Overdue rule.** "Overdue" is checked from the date (due before today in Malé), not only the
  `late` status the scheduler sets each minute, so there is no gap; a Mudarabah capital return
  is never late (PB-35), so it never counts.
- **The financing application reuses the KYC update** rather than a new table: it is the same
  shape (proposed values, documents, an admin decision), already has the queue, the one-pending
  rule, the audit entries and the notification.

## Sample code

The capability middleware: one rule for every side page, and the reason an Individual sees a
screen while an SME sees 403.

```php
public function handle(Request $request, Closure $next, string $side): Response
{
    $user = $request->user();
    if ($user?->hasCapability($side)) {
        return $next($request);
    }

    abort_unless($user !== null && AccountType::allows($user->account_type, $side), 403);
    abort_unless($request->isMethod('GET'), 403);

    return Inertia::render('Individual/SideLocked', SideStart::props($user, $side))->toResponse($request);
}
```

The two pledge rules for an account that does both, in the gate every pledge passes through:

```php
if ($user->hasOverdueInstalments()) {
    return Response::deny(self::PLEDGE_OVERDUE);
}

if ($campaign !== null && $campaign->borrower_id === $user->id) {
    return Response::deny(self::PLEDGE_OWN_REQUEST);
}
```

## Viva: from roles to account types with capabilities

**What changed.** Before, `users.role_id` held one role, and each route group was guarded by
`role:borrower` or `role:investor`. Now `account_type` says what kind of account it is and two
dates say which sides are switched on. Routes are guarded twice: `account:` (which portal) and
`capability:` (what you may do there).

**Why.** A role is an identity ("you are an investor"). It can't express that the same person
invests today and borrows next month without a second account, and two accounts would mean two
identity checks, two wallets and no way for the platform to see that the borrower and the
investor are the same person. That matters for exactly the rules this item adds: you mustn't
invest in your own request, and an overdue borrower shouldn't take on new investments. With
capabilities those are one-line checks on one user.

**Why the account type still exists.** It answers a different question: which portal and rail to
show, and which sides are possible at all (an SME can never invest). Authorisation never stops at
the type: the pledge gate asks `canInvest()`, the request policy `canBorrow()`.

**Why two dates, not two booleans.** The date is the capability (`can_invest` is "the date is
set") and also its history: when it was switched on, which the admin sees and the migration fills
from the real events (the risk acknowledgement, the verification).

**Why investing switches on at once but borrowing waits.** Investing is self-declared
suitability: the person reads the risks and accepts them, and only their own money is at stake.
Borrowing feeds the risk score and the credit decision that other people's money depends on, so
the finances and salary slip are checked first.

**What the migration guarantees.** Every existing user gets exactly the access they had (an
investor keeps investing, a verified borrower keeps borrowing), it runs safely on real data, and
it can be undone.

## Unit and feature test tables

All run on 4 Dec 2026: PHP 1,740 tests (exit code 0, `PAO_DISABLE=1`, no warnings), Vitest 648,
pytest 324, `check:contrast` passed, `check:a11y --all` in all four themes at 1440 and 390 px:
all pages passed.

### The mapping (`tests/Unit/LegacyAccountsTest.php`)

| TC No | Input (role, profile type, status, dates) | Expected output | Actual output | Result |
|---|---|---|---|---|
| TC-A1-G01 | investor, verified, accepted 2 Nov | individual, investing from 2 Nov | As expected | Pass |
| TC-A1-G02 | investor, pending, accepted 2 Nov | individual, investing from 2 Nov | As expected | Pass |
| TC-A1-G03 | investor, pending, never accepted (blank) | individual, nothing on | As expected | Pass |
| TC-A1-G04 | borrower, individual, verified 3 Nov | individual, borrowing from 3 Nov | As expected | Pass |
| TC-A1-G05 | same, no audit entry, reviewed 4 Nov | borrowing from 4 Nov | As expected | Pass |
| TC-A1-G06 | same, no dates at all | borrowing from sign-up | As expected | Pass |
| TC-A1-G07 | borrower, individual, suspended | borrowing on (status still blocks) | As expected | Pass |
| TC-A1-G08 | borrower, individual, pending | individual, nothing on | As expected | Pass |
| TC-A1-G09 | borrower, individual, rejected | individual, nothing on | As expected | Pass |
| TC-A1-G10 | borrower, no profile (blank) | individual, nothing on | As expected | Pass |
| TC-A1-G11 | borrower, SME, verified | sme, borrowing from sign-up | As expected | Pass |
| TC-A1-G12 | borrower, SME, pending | sme, borrowing from sign-up | As expected | Pass |
| TC-A1-G13 | admin | admin, nothing on | As expected | Pass |
| TC-A1-G14 | role "superuser" (invalid) | refused with an exception, not guessed | As expected | Pass |

### The migration on old data (`tests/Feature/Database/AccountTypesMigrationTest.php`)

| TC No | Input | Expected output | Actual output | Result |
|---|---|---|---|---|
| TC-A1-G20 | Six role-era users (admin, two investors, verified and pending individual borrowers, SME), then `migrate`, `migrate:rollback`, `migrate` | Each mapped as above; investor identity copied with no finances; rollback restores every role and the identity; a financing update rolls back to `update`; migrating again gives the same result with no second copy | As expected | Pass |

### Access by account state (`tests/Feature/Auth/AccountAccessTest.php`, 60 cases)

| TC No | Input | Expected output | Actual output | Result |
|---|---|---|---|---|
| TC-A1-A01 | Individual (any sides) opens `/individual` | 200 | 200 | Pass |
| TC-A1-A02 | SME opens `/individual`, `/individual/wallet` | redirect to `/borrower`, `/borrower/wallet` | As expected | Pass |
| TC-A1-A03 | Individual opens `/borrower`, `/borrower/wallet` | redirect to `/individual`, `/individual/wallet` | As expected | Pass |
| TC-A1-A04 | Individual without borrowing opens `/borrower/campaigns` | "Apply for financing" screen | As expected | Pass |
| TC-A1-A05 | Individual without investing opens `/investor/campaigns` | "Start investing" screen | As expected | Pass |
| TC-A1-A06 | SME opens `/investor/campaigns`, `/investor/investments` | 403 | 403 | Pass |
| TC-A1-A07 | Admin opens any Individual or SME page | 403 | 403 | Pass |
| TC-A1-A08 | Non-admin opens `/admin` | 403 | 403 | Pass |
| TC-A1-A09 | Pledge with investing off; request with borrowing off; SME sets Shariah-only | 403 each | 403 each | Pass |
| TC-A1-A10 | Every route's middleware | `account:` on each portal route, `capability:` on each side route | As expected | Pass |

### An account that does both (`tests/Feature/Individual/TwoSidedAccountTest.php`)

| TC No | Input | Expected output | Actual output | Result |
|---|---|---|---|---|
| TC-A1-S01 | Marketplace of an Individual with their own live request | Only other requests listed | As expected | Pass |
| TC-A1-S02 | `/investor/campaigns/{own id}` | Redirect to `/borrower/campaigns/{id}` | As expected | Pass |
| TC-A1-S03 | Pledge to own request (gate and POST) | Refused: "This is your own financing request…"; 403; wallet unchanged | As expected | Pass |
| TC-A1-S04 | Pledge to someone else's request | Allowed | As expected | Pass |
| TC-A1-O01 | Own instalment due 3 days ago, then a pledge | Refused with the overdue message; marketplace says why | As expected | Pass |
| TC-A1-O02 | Same, then top-up, withdraw, pay the instalment | All succeed; pledging allowed again; ledger reconciles | As expected | Pass |
| TC-A1-O03 | Instalment due today | Not overdue | As expected | Pass |
| TC-A1-O04 | Mudarabah capital return date passed | Not overdue | As expected | Pass |
| TC-A1-O05 | Someone else's overdue financing | Doesn't block you | As expected | Pass |
| TC-A1-K01..05 | Investing only / borrowing only / both / neither / SME | 365 / 90 / 90 / 365 / 90 days | As expected | Pass |
| TC-A1-K06 | Admin | No review | As expected | Pass |
| TC-A1-L01 | Pledge, own request paid out, repay, all in one wallet | Balances add up; held MVR 2,000; 4 movements; ledger reconciles | As expected | Pass |
| TC-A1-P01 | Another investor opens the two-sided user's request | No name, email, ID, income or investing-side data in the page | As expected | Pass |

### Apply for financing (`tests/Feature/Individual/FinancingApplicationTest.php`)

| TC No | Input | Expected output | Actual output | Result |
|---|---|---|---|---|
| TC-A1-F01 | Open the page (verified Individual) | Finance fields and the salary slip slot | As expected | Pass |
| TC-A1-F02 | Valid finances and a PDF salary slip | One pending `financing` update with 7 fields and the slip; borrowing still off; review "under review"; financing pages say it is being reviewed | As expected | Pass |
| TC-A1-F03 | Income blank / 0; housing "castle"; no slip; `.exe`; 5.1 MB | The field's message; nothing sent | As expected | Pass |
| TC-A1-F04 | Admin opens the queue filtered by kind | "Financing application", "Financial profile and salary slips" | As expected | Pass |
| TC-A1-F05 | Admin approves | Borrowing on, finances applied, slip current, review renewed (90 days, current), notification says so, finance section in Update KYC | As expected | Pass |
| TC-A1-F06 | Admin rejects with a reason | Borrowing off, finances not applied, reason sent, can apply again | As expected | Pass |
| TC-A1-F07 | Apply twice; apply with other changes waiting | Refused with the reason each time | As expected | Pass |
| TC-A1-F08 | Not verified yet | "Finish account setup first" screen; POST 403 | As expected | Pass |
| TC-A1-F09 | Profile with finances kept from before account types | Form pre-filled | As expected | Pass |
| — | SME or admin opens or posts | 403 | 403 | Pass |

### Start investing (`tests/Feature/Individual/StartInvestingTest.php`)

| TC No | Input | Expected output | Actual output | Result |
|---|---|---|---|---|
| TC-A1-I01 | Accept with Shariah-only ticked | Investing on at once, both dates, `shariah_only` saved, two audit entries | As expected | Pass |
| TC-A1-I02 | Box not ticked / empty / "0" / "no" | "Tick the box…"; nothing switched on | As expected | Pass |
| TC-A1-I03 | Accept again later | First dates kept | As expected | Pass |
| TC-A1-I04 | Not verified yet | Screen with the setup link; POST 403 | As expected | Pass |
| TC-A1-I05 | SME or admin | 403 | 403 | Pass |

### Platform mode (`tests/Feature/PlatformModeTest.php`)

| TC No | Input (Shariah-only, latest request) | Expected (investing, borrowing, shared pages) | Actual output | Result |
|---|---|---|---|---|
| TC-A1-M01 | on, Murabahah | Shariah, Shariah, Shariah | As expected | Pass |
| TC-A1-M02 | on, conventional | Shariah, conventional, conventional | As expected | Pass |
| TC-A1-M03 | off, Mudarabah | conventional, Shariah, conventional | As expected | Pass |
| TC-A1-M04 | off, conventional | conventional on all | As expected | Pass |

### Registration and landing (`tests/Feature/Auth/RegistrationTest.php`, `tests/Feature/Landing/LandingToRegistrationTest.php`)

| TC No | Input | Expected output | Actual output | Result |
|---|---|---|---|---|
| TC-A1-R01 | Register as Individual | `/individual`, nothing switched on | As expected | Pass |
| TC-A1-R02 | Register as SME | `/borrower`, borrowing on | As expected | Pass |
| TC-A1-R03 | Account type blank / admin / "investor" (invalid) | "Choose whether you are registering as an individual or as a business (SME)." | As expected | Pass |
| TC-A1-R04 | Extra fields setting status or capability dates | Ignored | As expected | Pass |
| TC-64-R01 | `?type=`, `?intent=financing`, `?role=investor` and invalid values | The right pre-selection and intent | As expected | Pass |
| TC-64-R11 | Register from "Apply for financing", get verified, open the portal | Taken to Apply for financing once, then the dashboard | As expected | Pass |

### Interface (Vitest)

| TC No | Input | Expected output | Actual output | Result |
|---|---|---|---|---|
| TC-A1-N01 | `navigationFor('individual', …)` | Seven items, both sides and the shared pages | As expected | Pass |
| TC-A1-N02 | Five URLs across both sides | The right item active | As expected | Pass |
| TC-A1-N03 | SME rail | Borrower pages only | As expected | Pass |
| TC-A1-J01..03 | SideStartCard with an action, with a notice, as h1 | Action link; notice with link and no action; page heading | As expected | Pass |
| TC-A1-J04 | SideStartCard text | Never "interest" or "guaranteed" | As expected | Pass |
| TC-A1-J06 | RadioCards with `helper` | Line under the legend, in `aria-describedby` | As expected | Pass |
| TC-A1-J07 | WalletCard with `held={null}` | No "Held in pledges" line | As expected | Pass |
