# Amanah P2P: user acceptance testing guide

Amanah P2P is a final-year project prototype: a web platform where people and small businesses
(SMEs) in the Maldives ask for financing and investors fund them, with a Shariah-compliant mode
(Murabahah and Mudarabah) and an AI-assisted risk grade.

There are two kinds of account. A person opens an **Individual** account: once verified, they
can **start investing**, **apply for financing**, or both, all from one portal and one wallet.
A business opens an **SME** account, which only borrows.

**Please keep in mind:**

- **No real money moves.** Every wallet, pledge and repayment is simulated. "Top up" adds
  pretend money.
- **Everyone and everything in the data is invented.** No real person or business is used.
- **The Shariah mode is rule-based.** It is not a formal Shariah certification.
- **You are testing the system, not yourself.** If something is confusing, that is a finding.
  Write it down.

Each session takes about 45 minutes. Work through the tasks for your role in order. After each
task, fill in its feedback table. Short notes are fine.

---

## Before each UAT session (facilitator)

Do this on the morning of the session, on the machine the testers will use.

- [ ] **Reset the demo data:** `cd web && php artisan demo:reset`, then answer "yes". The data
      counts back from today, so a fresh reset puts the overdue and due-soon states on the
      right days for the session. It checks the risk service first and stops if Flask is down.
- [ ] **Read the end of the reset output.** It should say "The ledger reconciles", show requests
      at every grade from A to E, and list the tester logins below. The risk service must be the
      current version: its <http://127.0.0.1:5001/health> lists two models, `individual` and
      `sme`, and says `"credit_report": true`. If it doesn't, stop `composer run dev` and start
      it again (the reset also stops and says so).
- [ ] **Make the testers' SAMPLE credit reports:** `php artisan demo:make-credit-report --uat`.
      It writes one report per borrowing tester into `docs/uat/sample-documents/`, matching the
      account the reset just made, plus `individual-tester2`'s deliberate name mismatch, and a
      labelled SAMPLE PDF for every other document a tester may be asked for. A report
      counts as recent for 30 days after it was generated, so make them again before every
      session. They are made up, marked SAMPLE, for fictional A99xxxx ID numbers.
- [ ] **Only if a state needs showing again** (for example, a tester has already paid the late
      instalment): run a local-only demo command before the session, not during it. Run one
      without an id to list its choices. These are the only demo tools; the app itself has none.
      - `php artisan demo:advance-schedule <campaign ref> --overdue`: the next instalment 7 days late
      - `php artisan demo:sample-report <campaign ref>`: a Mudarabah report waiting for review
      - `php artisan demo:kyc-review <email> --overdue`: a user's KYC review overdue
- [ ] **Start everything with the security policy on:** follow "Running with the security
      policy on" below (option A for a UAT session). In short: `npm run build`, set
      `USE_BUILT_ASSETS=true` in `web/.env`, then `cd web && composer run dev`. This runs the web
      app, queue worker, scheduler and risk service. Leave it running for the whole session.
- [ ] **Check the risk service:** open <http://127.0.0.1:5001/health>. It should answer
      `"status": "ok"` and `"model_version": "1.0.0"`. Without it, new requests stay
      "Score pending".
- [ ] **Open the app:** <http://localhost:8000>. Sign in once as `admin-tester@amanah.test` to
      check it works, then sign out.
- [ ] Give each tester one account from the table below, a printed or open copy of this guide,
      and the questionnaire (see the end).

---

## Running with the security policy on (UAT and the viva demo)

While the Vite dev server runs (it starts with `composer run dev`), the app leaves its
Content-Security-Policy off: the dev server's address can't be named in one. Testers and the
viva should see the app as it would be deployed, with the policy on. Two ways, both from `web/`:

**A. Built assets over HTTP: for UAT sessions.**

1. Build the front end: `npm run build`.
2. In `web/.env`, set `USE_BUILT_ASSETS=true`.
3. Start everything as usual: `composer run dev`. The dev server still starts but the app ignores
   it and serves the built files.
4. Open <http://localhost:8000>.
5. **Check it took:** `curl -sI http://localhost:8000/login | grep -i content-security-policy`
   prints one line. If it prints nothing, run `php artisan config:clear` and check again.

Front-end edits now show only after another `npm run build`.

**B. HTTPS: for the viva, to show the HTTPS criterion (PB-44).** Do A first, then:

1. In `web/.env` also set `APP_URL=https://localhost:8443` and `SESSION_SECURE_COOKIE=true`,
   then restart `composer run dev`.
2. In a second terminal, from `web/`: `npm run serve:https`.
3. Open <https://localhost:8443>. The first time, the browser warns about the self-signed
   certificate: choose to continue (Chrome: Advanced, Proceed; Safari: Show Details, visit this
   website; Firefox: Advanced, Accept the Risk).
4. Use only `https://localhost:8443` for the demo. The session cookie is now HTTPS-only, so
   `http://localhost:8000` may not keep you signed in.
5. To show it in the viva: open the browser's developer tools, then Network, then select the
   page. The response headers show `content-security-policy` and the other security headers.
   Application (Chrome) or Storage (Safari, Firefox) then Cookies shows the session cookie as
   Secure and HttpOnly.

**Afterwards:** set `USE_BUILT_ASSETS=false`, `APP_URL=http://localhost:8000` and
`SESSION_SECURE_COOKIE=false` again, stop `serve:https` (Ctrl+C) and restart `composer run dev`
for hot reload.

The app never sends HSTS for localhost, so the HTTPS demo can't make a browser force
`http://localhost:8000` onto HTTPS later. A browser that opened `https://localhost:8443` before
this was fixed (PR D's first commit) may still do so. To clear it in Chrome, open
`chrome://net-internals/#hsts` and delete the domain `localhost`. In Firefox, open the History,
right-click a localhost page and choose "Forget About This Site".

---

## Tester accounts

Every tester account uses the same password: **`Uat#2026`**

| Account | Account type | Starts with |
|---|---|---|
| `tester1@amanah.test` | Individual, invests and borrows | Verified, MVR 50,000 in the wallet, no investments or requests |
| `tester2@amanah.test` | Individual, invests and borrows | Same |
| `tester3@amanah.test` | Individual, invests only | Verified, MVR 50,000 in the wallet, no investments |
| `tester4@amanah.test` | Individual, invests only | Same |
| `borrower-tester1@amanah.test` | Individual, borrows only | Verified, no requests. Strong finances |
| `borrower-tester2@amanah.test` | Individual, borrows only | Verified, no requests. Good finances |
| `borrower-tester3@amanah.test` | Individual, borrows only | Verified, no requests. Average finances |
| `borrower-tester4@amanah.test` | Individual, borrows only | Verified, no requests. Weak finances (recent late payments) |
| `individual-tester1@amanah.test` | Individual, neither side on yet | Verified, empty wallet. For "Start investing" and "Apply for financing" |
| `individual-tester2@amanah.test` | Individual, neither side on yet | Same |
| `sme-tester1@amanah.test` | SME (borrows only) | Lagoon Bites Cafe (food and beverage), healthy figures |
| `sme-tester2@amanah.test` | SME (borrows only) | Baa Atoll Reef Fish (fisheries), a young business with tighter figures |
| `returning-tester@amanah.test` | Individual, invests only | Verified, MVR 50,000 in the wallet. Accepted the earlier Privacy Policy and Risk Disclosure only (task R1) |
| `admin-tester@amanah.test` | Administrator | Full admin access |

> **Different grades for the same task are expected.** The borrower testers' financial profiles
> differ on purpose, from strong (tester 1) to weak (tester 4), and so do the two SMEs. If you
> and another tester submit the same request and get different risk grades, that is the system
> working, not a bug. Please don't report it as an issue. Do tell us if the explanation of
> *why* you got your grade is unclear.
>
> **Two risk models.** An Individual's request is graded by a model of personal finances (the
> grade is called **Risk grade (model)**). An SME's request is graded by a business-loan model,
> from the business's sector, years trading, number of employees, franchise and the amount
> (called **Business risk (model)**). Some business grades are marked **Indicative only**, with
> the reason: an amount below MVR 123,360, or a sector the model has too few loans for
> (agriculture and fisheries). That is expected too.

The platform already has other users, campaigns and history in it (the "demo characters"), so
the marketplace and admin queues look like a working platform. All testers share this data, so
some tasks change what other testers see. Those tasks are marked **shared**.

---

## How to note an issue

Every task ends with a table like this one:

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| Yes / Partly / No | | 1 / 2 / 3 |

Severity: **1** = I couldn't finish the task. **2** = I finished, but it was confusing or wrong.
**3** = small or cosmetic (wording, layout, colours).

---

## Anyone, signed out (no tester account needed)

### G1. Try to register when you're under 18

1. Sign out, open **Create account**, and fill in the form with a made-up email address.
2. For the date of birth, enter a date that makes you 17 (for example, today's date 17 years
   ago), and send the form.
3. Change the date to one that makes you 18 today (today's date 18 years ago) and send it again.

**Expected:** The first time, the form says "You must be 18 or over to use Amanah P2P." and no
account is created. The second time, the account is created (it is a test account; the
facilitator removes it at the next reset).

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

---

## Investor tasks (`tester1` to `tester4`)

### I1. Sign in and look around

1. Go to <http://localhost:8000> and choose **Sign in**. Use your tester email and `Uat#2026`.
2. Look at **Overview**. You have no investments yet.
3. Open **Wallet**. Check the balance.

**Expected:** Overview shows your wallet balance and **MVR 0.00** invested. `tester1` and
`tester2` also see their borrowing figures; `tester3` and `tester4` see an **Apply for
financing** tile in their place. The wallet shows **MVR 50,000.00**, from one top-up.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### I2. Find a campaign that suits you

1. Open **Marketplace**.
2. Use the search box and the filters (contract, risk grade, amount and others) to find a
   **Murabahah** campaign with grade **A** or **B**.
3. Clear the filters.

**Expected:** The list updates as you type or choose filters, and **Clear** brings everything
back. Each card shows the contract, the risk grade, how much is raised and how many days are
left.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### I3. Pledge MVR 5,000 to a Shariah campaign and find it in Investments

1. In **Marketplace**, open any **Murabahah** or **Mudarabah** campaign.
2. Read **Terms and expected return** and **Your money is at risk**.
3. Enter **5,000** in **Amount to pledge** and press the pledge button (it names the amount).
4. Open **Investments** and find the campaign.
5. Open **Wallet** and find the pledge in the transactions.

**Expected:** The campaign's raised amount goes up by MVR 5,000. Investments lists it as
waiting to be funded (the money is held until the campaign is funded or its deadline passes).
The wallet balance is MVR 45,000.00. Nowhere on a Shariah campaign do you see the words
"interest" or "guaranteed".

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### I4. Use Shariah-only mode

1. Turn on **Shariah-only** with the switch at the top of the page.
2. Look at **Marketplace**.
3. Turn it off again.

**Expected:** With Shariah-only on, only Murabahah and Mudarabah campaigns are listed and the
page says so. Turning it off brings conventional campaigns back.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### I5. Fund a campaign completely (**shared**: the first tester to do it wins)

1. In **Marketplace**, search for **Bakery deck oven and mixer**. It has MVR 3,000 left to raise.
2. Pledge the amount that is left.
3. Look at the campaign again, then at **Investments** and **Cash flow**.

**Expected:** Your pledge funds it. The campaign is **funded and paid out** to the bakery at
once, and its repayment schedule starts a month from today. **Cash flow** shows your share of
the coming instalments. If another tester got there first, the campaign is no longer open and
the page says so. That is correct: please note what you saw.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### I6. Top up and withdraw

1. In **Wallet**, top up **MVR 2,000**.
2. Withdraw **MVR 1,000**.

**Expected:** Each one appears in the transactions with the new balance. You can't withdraw more
than you have.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### I7. Understand a risk grade

1. Open any campaign graded **D** or **E** in **Marketplace**.
2. Find its risk grade and the explanation of what affected it.

**Expected:** The grade comes with plain-language reasons (for example, the purpose or existing
repayments) and says it is an estimate.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### I8. Read a business's grade

1. In **Marketplace**, open **Hydroponic greenhouse** (Green Atoll Farms), then **Clinic
   ultrasound machine** (Care Plus Clinic).

**Expected:** Each shows **Business risk (model)** next to a separate **Business health
(rules)** check. Hydroponic greenhouse is graded **B**, with an **Indicative only** note: its
sector (agriculture) was not assessed, and the sector row has a grey **Not assessed** label
instead of a bar. Clinic ultrasound machine is graded **A** with no note. You see general
groups (the amount, the business, its sector), not the business's own answers.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

---

## Borrower tasks (`borrower-tester1` to `borrower-tester4`)

### B1. Apply for a Murabahah request and check your risk grade

1. Sign in with your tester email and `Uat#2026`.
2. Open **Financing requests** and choose **New request**.
3. Fill in:
   - **Title:** Household appliances
   - **Purpose:** Personal
   - **Contract:** Murabahah
   - **Asset cost:** 20,000
   - **Tenure:** 36 months
   - **Asset being bought:** Fridge and washing machine
   - **Fixed markup:** 1,500
   - Write a sentence or two about what the money is for.
4. Submit the request.
5. On the request page, wait for the **Risk assessment**.

**Expected:** The request is saved as waiting for review. The risk grade (A to E) appears within
a few seconds ("Score pending" first). It comes with the main reasons behind it. Your grade
may differ from other borrower testers' grades (see the note under Tester accounts).

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

Your grade: ______

### B2. Make a mistake on purpose

1. Start a **New request**, choose **Murabahah**, and leave the markup empty.
2. Then try an amount of **5,000**, below the minimum.

**Expected:** The form refuses each one with a message that says what to fix. On a Murabahah
request, no message mentions "interest".

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### B3. Follow your request through review (**shared**: needs the admin tester)

1. Tell the admin tester the title of your request from B1.
2. When they have approved or rejected it, open it again in **Financing requests**.

**Expected:** An approved request is **live**, with a funding deadline 30 days away and its
funding progress. A rejected one shows the administrator's reason.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### B4. Update your KYC details

1. Open **Update KYC**.
2. Change your phone number. Save.
3. Change your address. Save.
4. Open **Documents**. On your proof of address, choose **Replace** and pick
   `SAMPLE-proof-of-address.pdf` from `sample-documents`. Then choose **Remove** on the new file,
   and wait for the message to go.

**Expected:** The phone number changes at once. The address change waits for an administrator,
and your old address stays in force until then. Your account stays verified throughout. The new
proof of address uploads as soon as you pick it and shows as **New file, waiting for review**
under your verified one. **Remove** takes it back out (with **Undo** for a few seconds); your
verified file stays, and so does the address change.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

---

## Individual tasks: both sides (`tester1`, `tester2`)

Do these after the investor tasks above, so you already have a pledge.

### T1. You can't invest in your own request (**shared**: needs the admin tester)

1. Open **Financing requests** and choose **New request**. Apply for a Murabahah request as in
   B1 (any title you will recognise, for example "Tester 1 appliances").
2. Tell the admin tester your request's title and ask them to approve it.
3. When it is approved, open **Marketplace** and look for your request.
4. Open your request from **Financing requests**, then change the start of the address in the
   browser from `/borrower/campaigns/` to `/investor/campaigns/` and press Enter.

**Expected:** Your own request is **not** in your marketplace (other testers can see it). Opening
it at the investor address takes you back to your request's own page, with no pledge form. You
can still pledge to everyone else's campaigns.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### T2. One history for both sides

1. Open **Overview** and scroll to **Activity history**.
2. Switch between **All**, **Investing** and **Borrowing**.
3. Choose **View full history** and search for your request's title.

**Expected:** All shows your top-up, your pledge and your request together, newest first.
Investing shows only the pledge; Borrowing only your request. The full history page finds your
request by its title, and its amounts add up to your wallet balance.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

---

## Individual tasks: switching a side on (`individual-tester1`, `individual-tester2`)

The files to upload are in `docs/uat/sample-documents/`: `SAMPLE-salary-slip.pdf` and your own
SAMPLE credit report. They are made up and say so; nothing in the salary slip is checked except by
the admin tester.

### N1. Start investing

1. Sign in with your tester email and `Uat#2026`. Look at **Overview**.
2. Open **Marketplace** in the menu.
3. Choose **Start investing**. Read the risks, tick the box, and choose whether you want
   Shariah-only. Accept.

**Expected:** Before you start, Overview shows a **Start investing** tile and an **Apply for
financing** tile instead of figures, and Marketplace shows a short "Start investing" screen.
After you accept, investing is on straight away: the marketplace opens and you can top up and
pledge. With Shariah-only chosen, you see only Murabahah and Mudarabah campaigns.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### N2. Apply for financing (**shared**: needs the admin tester)

1. Open **Financing requests** in the menu, then **Apply for financing**.
2. Fill in your finances and credit history. Use **2,000** for **Monthly repayments outside
   this platform** and **1** for **Open loans, financing facilities and credit cards** (your
   SAMPLE credit report shows one facility of MVR 2,000 a month).
3. Choose **Send my application** before adding any file: it should say which files are missing.
4. In the salary slip box, choose `SAMPLE-salary-slip.pdf` (or drag it onto the box). It uploads as
   soon as you pick it; there is no Upload button. Then choose **Remove**, and **Undo** in the
   message that appears.
5. In the credit report box, choose your SAMPLE credit report from `sample-documents`:
   - `individual-tester1`: `SAMPLE-credit-report-individual-tester1.pdf`;
   - `individual-tester2`: `SAMPLE-credit-report-individual-tester2-name-mismatch.pdf`, the
     wrong one on purpose (it has an extra name on it).

   Choose **Replace** and pick the same file again. Then send the application.
3. Open **Financing requests** again.
4. Tell the admin tester you have applied. When they have approved it, open **Financing
   requests** once more.

**Expected:** Sending with no files says, under each empty box, which file is missing, and nothing
is sent. A chosen file shows a progress bar, then its name, type and size with **View**,
**Replace** and **Remove**; the box to drop files in goes away. **Remove** empties the box and
**Undo** puts the file back. **Replace** opens the file picker straight away. A file of the wrong
type (try a `.txt` file) or over 5 MB is refused under the box, and the box stays empty.
The credit report shows as **Credit report received**; you don't see the
automatic checks. After sending, the page says your application is with an administrator, and you
can't submit a request yet. `individual-tester2`: the admin tester sends the application back
with a reason about the credit report; in **Update KYC**, choose **Replace** on the credit report
and pick `SAMPLE-credit-report-individual-tester2.pdf` (it uploads as soon as you pick it), then
apply again. Once it is approved, **New request** is available and your
Overview shows your borrowing figures. Your KYC review date is now 90 days away (borrowing is
reviewed every 90 days; investing alone, yearly).

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

---

## SME tasks (`sme-tester1`, `sme-tester2`)

### S1. Apply for a Mudarabah request and read the business health check

1. Sign in with your tester email and `Uat#2026`.
2. Open **Financing requests** and choose **New request**.
3. Fill in:
   - **Title:** Kitchen equipment
   - **Purpose:** Growth
   - **Contract:** Mudarabah
   - **Amount needed:** 40,000
   - **Tenure:** 36 months
   - **Investors’ share of the profit:** 60
   - Write a sentence about the business and the plan.
4. Submit the request, then open it.

**Expected:** The grade appears within a few seconds as **Business risk (model)**:
**B** for Lagoon Bites Cafe and **C** for Baa Atoll Reef Fish. Both say **Indicative only**,
because MVR 40,000 is below MVR 123,360. Baa Atoll Reef Fish also says its sector was not
assessed, and its "Business sector" reason has a grey **Not assessed** label instead of
raising or lowering the risk. No reason says that a bigger or smaller amount is riskier in
general. The request also shows the **business health check**: six checks (cover, years
trading, revenue trend, commitments, documents, sector), each passed, a warning or flagged,
with a sentence explaining why. The health check is separate from the grade.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

Your grade: ______ Health check: ___ of 6

### S2. Compare with a Murabahah request

1. Submit a second request: **Murabahah**, **Growth**, asset cost **25,000**, **24 months**,
   asset "Commercial blender and fridge", fixed markup **2,000**.

**Expected:** The request shows the total sale price (asset cost plus the fixed markup) and
never a yearly rate. The grade is the same as in S1 (B or C): the business model looks at the
business and the amount, not the contract.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### S3. Check your business figures

1. Open **Update KYC** and find your business figures (monthly profit, revenue, commitments),
   your number of employees and whether the business is part of a franchise.

**Expected:** The figures are the ones the health check used, and the employees (6 for Lagoon
Bites Cafe, 2 for Baa Atoll Reef Fish) and franchise answer (No) are the ones the business risk
model used. Changing them would wait for an administrator.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### S4. An SME only borrows

1. Look at the menu for **Marketplace** or **Investments**.
2. Type `localhost:8000/investor/campaigns` in the address bar and press Enter.

**Expected:** The SME menu has no investing pages. Opening an investing page directly shows a
plain "403 Forbidden" error page: investing is for Individual accounts only. (The plain error
page itself is a known limitation of the prototype.)

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

---

## Administrator tasks (`admin-tester`)

### A1. Approve a request

1. Sign in as `admin-tester@amanah.test` with `Uat#2026`.
2. Open **Campaigns** and look at the requests waiting for review.
3. Open **Roof and kitchen repairs after the monsoon**.
4. Read the risk assessment, the borrower's finances and the **Credit report** panel.
5. Choose **Approve**, write a short note on what you checked in the credit report (for example,
   that the report adds a family name, Hassan, and her ID card number and date of birth match),
   then confirm.

**Expected:** The credit report shows **Manual review needed**: the name check fails, with both
names shown, and every other check passes. Approving asks for the note first (at least 10
characters). The request then becomes live with a 30-day deadline and leaves the waiting list. An
investor tester can now find it in **Marketplace**.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### A2. Reject a request with a reason

1. In **Campaigns**, open **Delivery tricycles and crates** (Fuvahmulah Fresh Produce).
2. Look at its business health check (2 of 6) and grade: **Business risk (model): B**, with two
   **Indicative only** notes (the amount is below MVR 123,360, and agriculture is a sector the
   model does not assess) and a grey **Not assessed** label on its sector.
3. Read the **Credit report** panel: the repayments on the report are well above what the
   business declared.
4. Choose **Reject**, write a reason the business would understand, and confirm.

**Expected:** The credit report shows **Manual review needed**, with the declared commitments
check failing and both amounts shown. A reason is required. The request shows as rejected, with your reason.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### A3. Approve the testers' requests (**shared**)

1. When borrower and SME testers tell you they have submitted, find their requests in
   **Campaigns** and approve or reject each one.

**Expected:** Each one has its risk grade before you decide. A request without a score can't
be approved yet.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### A4. Review a Mudarabah business report

1. Open **Business reports** and the report waiting for review: **Food truck for Malé
   evenings**, period 4.
2. Look at the capital account. Period 2 was a genuine loss, and period 3's profit restored it.
3. Approve the report.

**Expected:** The page explains what approving does: capital returned and profit shared at
60 : 40. After approval, the period shows as approved.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### A5. Review a KYC update

1. Open **KYC updates** and the update from **Zeena Ahmed** (a new address and proof of address).
2. Compare the changed details with the verified ones, open the new document, and approve.

**Expected:** The new address replaces the old one, and her KYC review is renewed.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### A6. Approve a financing application (**shared**: after N2)

1. When an `individual-tester` says they have applied for financing, open **KYC updates** and
   their **Financing application**.
2. Check their finances and salary slip, and read the **Credit report** panel.
3. For `individual-tester1`, approve. For `individual-tester2`, reject with a reason that tells
   them which report to upload instead.

**Expected:** The panel says the checks can't confirm the report was issued by MMA, and lists
each check. `individual-tester1`'s report shows **No manual review needed** (it may show
**Checking** for a few seconds first). `individual-tester2`'s shows **Manual review needed**, with
the name check failing and both names shown. Approving that one would need a note on the credit
report first. Approved, the tester can submit financing requests; rejected, they see your
reason.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### A7. Verify a new account

1. Open **Verifications** and **Fathimath Shaheema**.
2. Check her profile and documents. Compare the date of birth with the one on her national ID
   card, tick **Date of birth matches ID**, then approve.

**Expected:** Approve needs the tick first. Her account then becomes verified and leaves the
queue.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### A8. Read the Shariah rules (look only, please don't save)

1. Open **Shariah rules**.
2. Read the history: three versions, the reason for each, and what changed.

**Expected:** It's clear which sectors are prohibited for Murabahah and Mudarabah and why each
version was made. The page says the rules are not a formal Shariah certification.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### A9. Read a business risk grade (look only)

1. In **Campaigns**, open **A second wing for the guest house** (Reef Breeze Guest House).
2. Read the risk assessment and **What the risk model sees**.

**Expected:** The grade is **Business risk (model): C**, with no "Indicative only" note
(MVR 450,000 is inside the amounts the model learned from, and tourism is a sector it
assesses). **What the risk model sees** lists the sector, whether the business is new, the
amount in US dollars (at MVR 15.42), the number of employees (5) and the franchise answer (No),
taken from the details the request was submitted with. The health check sits alongside, as a
separate thing.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |


### A10. Find the requests whose credit report needs a look (look only)

1. In **Campaigns**, find the **Credit report** column, then sort by it and filter it to
   **Manual review needed**.
2. Open **Laptop and course fees for an accounting diploma** and read its **Credit report**
   panel, including the 24-month strip. Choose **Open PDF**.
3. Go back to the list. Please don't decide this request.

**Expected:** The filter keeps the requests whose report needs manual review, the list stays
filtered when you come back, and **Clear** shows them all again. On the laptop request, the credit
findings check fails: one facility is overdue now and was up to 75 days late, and the strip
shows the late months. **Open PDF** opens the
SAMPLE report in a new tab.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

---

## Updated documents (`returning-tester`)

### R1. Accept the updated Privacy Policy and Risk Disclosure

1. Sign in as `returning-tester@amanah.test` with `Uat#2026`.
2. Read the screen that appears, open each document from it, and come back.
3. Accept, then open **Settings** and find the documents.

**Expected:** Instead of the home page, a screen asks you to accept the updated **Privacy
Policy** (version 1.2) and **Risk Disclosure** (version 1.1), with links to read them; the Terms
of Use are not listed. The Risk Disclosure explains that individuals and businesses are graded by
two different models trained on US data. The Privacy Policy explains the age check and what is
read and kept from an MMA credit report. Until you accept, other pages bring you back to this
screen, but you can still read the documents or sign out. After accepting you reach your home
page, and **Settings** shows the two new versions, accepted today.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

---

## Questionnaire

After the tasks, please fill in the UAT questionnaire. It asks about ease of use, trust, and
the risk and Shariah information. It is written for PB-47 and will be kept next to this guide
in `docs/uat/`. Until it is there, the facilitator hands it out.

## Any other comments

| What | Where (page) | Severity |
|---|---|---|
| | | |
| | | |
| | | |
