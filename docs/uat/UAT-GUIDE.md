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
- **Only upload the SAMPLE files we give you.** Never upload a real ID card, payslip or credit
  report.
- **The Shariah mode is rule-based.** It is not a formal Shariah certification.
- **You are testing the system, not yourself.** If something is confusing, that is a finding.
  Write it down.

A session takes about an hour. Do the tasks in order: some need the one before. After each task,
fill in its feedback table. Short notes are fine. If time is short, skip the tasks marked
*optional*.

**Your tester number.** The facilitator gives you a number from 1 to 4. Wherever this guide
writes **N**, use your number: tester 2 signs in as `investor2@amanah.test`, uploads
`SAMPLE-credit-report-new2.pdf`, and so on. Please only use accounts and requests with your own
number, so that four people can test at once.

---

## Before each UAT session (facilitator)

Do this on the morning of the session, on the machine the testers will use.

- [ ] **Start everything with the security policy on:** follow "Running with the security
      policy on" below (option A for a UAT session). In short: `npm run build`, set
      `USE_BUILT_ASSETS=true` in `web/.env`, then `cd web && composer run dev`. This runs the web
      app, queue worker, scheduler and risk service. Leave it running for the whole session.
- [ ] **Check the risk service:** <http://127.0.0.1:5001/health> should say `"status": "ok"`,
      list two models, `individual` and `sme`, and say `"credit_report": true`. If it doesn't,
      stop `composer run dev` and start it again.
- [ ] **Reset the demo data:** `cd web && php artisan demo:reset`, then answer "yes" (about 2
      minutes). The data counts back from today, so a fresh reset puts the overdue and due-soon
      states on the right days. **Between two sessions that share a tester number, reset again.**
- [ ] **Read the end of the reset output.** It should say "The ledger reconciles", show requests
      at every grade from A to E for both models, and list the logins.
- [ ] **Make the SAMPLE files:** `php artisan demo:make-credit-report --uat`. It writes every
      file the testers upload into `docs/uat/sample-documents/`. A credit report counts as recent
      for 30 days. They are made up, marked SAMPLE, for fictional A99xxxx ID numbers.
- [ ] **Open the app:** <http://localhost:8000>. Sign in once as `admin@amanah.test` to check it
      works, then sign out.
- [ ] Give each tester a **number**, a copy of this guide, the printed
      [login sheet](UAT-LOGINS.md), the `sample-documents` folder and the questionnaire (see the
      end). One tester does task R1: there is one account for it.

The app has no demo tools in it. To show one state again before a session, without a full reset,
there are local-only commands; run one without an id to list its choices:
`php artisan demo:advance-schedule <campaign ref> --overdue` (an instalment 7 days late),
`php artisan demo:sample-report <campaign ref>` (a Mudarabah report waiting for review) and
`php artisan demo:kyc-review <email> --overdue` (a user's KYC review overdue).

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

## Remote session (a tester on another computer)

A tester who can't sit at this Mac uses the app through a Cloudflare quick tunnel: a random
`https://….trycloudflare.com` address that reaches this Mac only while the tunnel runs. The
address is public, and every UAT account shares the password `Uat#2026`, so treat the link like
a password.

**Once:** `brew install cloudflared`.

**Before each tester:**

1. Stop `composer run dev` if it is running (Ctrl+C in its terminal). The remote session starts
   the app itself.
2. `cd web && php artisan demo:reset` (answer "yes"), then `php artisan demo:make-credit-report --uat`.
3. Send the tester this guide, the [login sheet](UAT-LOGINS.md) and the files with their number
   from `docs/uat/sample-documents/` (all SAMPLE, all invented). The login sheet's address is for
   this Mac: they use the link instead.

**Start:** `cd web && composer run uat:remote`. It:

- prints the reminders: the link is public and the passwords are shared, so send it only to
  the tester; stop the tunnel as soon as the session ends; reset before each new tester;
- backs up `web/.env` to `web/.env.before-tunnel`;
- runs `npm run build` and sets `USE_BUILT_ASSETS=true` (the security policy on);
- opens the tunnel (`cloudflared tunnel --url http://localhost:8000`) and sets `APP_URL` to its
  address, with `SESSION_SECURE_COOKIE=true` and `APP_DEBUG=false` (no error details on a
  public link);
- starts the web app, queue worker, scheduler and risk service, as `composer run dev` does;
- keeps the Mac awake (`caffeinate`) while it runs;
- checks the link from this Mac (Laravel sees HTTPS, cookies are Secure, the security policy is
  on) and prints it.

**Only one tester's email (optional):** `composer run uat:remote -- --email=tester@example.com`
does all of the above, and also passes `--allowed-mail` to `cloudflared` (version 2026.9.2 or
later). Anyone opening the link first sees Cloudflare's "Sign in" page, enters their email and
types the one-time PIN Cloudflare sends there. Only then does the app appear, where they sign
in as usual. Several addresses can be given separated by commas (no spaces), and `*@domain`
lets a whole domain in. To let in someone else, stop and start again with the new address. Every
path is protected, not only the sign-in page. Start checks this, and checks the app's own
security headers from this Mac, because the link itself answers only to the tester's browser.
Not yet tried: the whole path through the PIN into the app. Check it once with your own
address (the link opens, the PIN arrives, signing in to the app works) before relying on it
with a tester.

Laravel treats the tunnel's requests as HTTPS without any change: `cloudflared` connects from
this Mac and says the request came over HTTPS, and the app trusts that only from this machine
(PB-44).

Quick tunnels can't carry Server-Sent Events, and the app uses none (no websockets either).
The pages that update by themselves (a risk score being worked out, a credit report being
checked, the administrator's verification and Update KYC queues) ask the server again every
few seconds with ordinary requests (Inertia polling), which work through the tunnel like any
other page.

**Check, then send:** open the link in a private window, sign in as `admin@amanah.test`, open
the search (Ctrl K) and a request's credit report, then sign out. Send the link to the tester
privately (not in a group chat). Keep the terminal open, and the Mac plugged in with the lid
open.

**Stop as soon as the session ends:** press Ctrl+C in that terminal, or run
`composer run uat:remote-stop` in another one. Either way it closes the tunnel (the link stops
working for good), stops the app and `caffeinate`, puts `web/.env` back from the backup and
rebuilds the front end. Ctrl+C always does this, even if a step failed partway; pressed while a
step is running, it stops when that step ends. Then start `composer run dev` again for local
work.

**If the link stops working** (the tester sees an error page from Cloudflare, or the terminal
says the tunnel closed): stop the session if it is still running, run `composer run uat:remote`
again and send the tester the new link. Each start gives a new address and the old one never
works again. The tester signs in again; their work so far is kept. If the start says Cloudflare
is limiting new tunnels (status 429), wait 10 to 15 minutes and try again.

**If the terminal was closed or the Mac restarted** during a session, run
`composer run uat:remote-stop` before anything else: it stops whatever is left and restores
`web/.env`. `composer run uat:remote` refuses to start until then.

---

## Tester accounts

Every tester account uses the same password: **`Uat#2026`**

| Account (N = your number) | What it is | Used in |
|---|---|---|
| `newN@amanah.test` | A person who has registered and nothing else | Part 1 |
| `investorN@amanah.test` | An Individual who invests: MVR 50,000 in the wallet, nothing invested yet | Part 2 |
| `borrowerN@amanah.test` | An Individual who borrows and invests: one financing fully repaid, one being repaid, one live | Part 3 |
| `smeN@amanah.test` | A business that borrows: one financing repaid, a Mudarabah with a business report due, one request almost funded | Part 4 |
| `admin@amanah.test` | The administrator (everyone shares it) | All parts |
| `returning@amanah.test` | An investor who hasn't accepted the latest documents (one tester only) | R1 |

Your own requests and people:

| N | newN | borrowerN: being repaid | borrowerN: live | smeN (business) | smeN: Mudarabah | smeN: live, MVR 3,000 left |
|---|---|---|---|---|---|---|
| 1 | Aminath Raaya | Postgraduate diploma in management | Washing machine and fridge | Lagoon Bites Cafe | Catering kitchen | Second cafe in Hulhumalé Phase 2 |
| 2 | Mohamed Ziyan | Air conditioners for the house | Laptop and home office | Baa Atoll Reef Fish | Fish processing tables and scales | Ice plant for the landing site |
| 3 | Mariyam Eenas | A new kitchen | Bedroom furniture | Faru Stationery | Printing and copying service | Bookshop and reading corner |
| 4 | Ahmed Layaan | Home extension for my parents | Nursing degree, first year | Addu Speedboat Transfers | Third transfer speedboat | Passenger jetty and ticket office |

> **Keep two windows open.** Use a normal window for your customer accounts, and a **private
> (incognito) window** for `admin@amanah.test`. Steps marked **[Admin]** happen in the private
> window. In the normal window, sign out (choose your name at the top right, then
> **Sign out**) before signing in as the next account.
>
> **The menu** is the strip of icons on the left. The button at the bottom of it (**Expand
> sidebar**) shows the names.
>
> **As the administrator, only decide your own people and requests.** Everyone shares the admin
> account, so you will see other testers' work in the lists. Please leave it alone.
>
> **Different grades for the same task are expected.** The four borrowers and the four businesses
> differ on purpose, so you and another tester can get different risk grades for the same
> request. That is the system working. Do tell us if the explanation of *why* you got your grade
> is unclear.
>
> **Two risk models.** An Individual's request is graded by a model of personal finances (the
> grade is called **Risk grade (model)**). An SME's request is graded by a business-loan model
> (called **Business risk (model)**). Some business grades are marked **Indicative only**, with
> the reason: an amount below MVR 123,360, or a sector the model has too few loans for
> (agriculture and fisheries). That is expected too.

---

## How to note an issue

Every task ends with a table like this one:

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| Yes / Partly / No | | 1 / 2 / 3 |

Severity: **1** = I couldn't finish the task. **2** = I finished, but it was confusing or wrong.
**3** = small or cosmetic (wording, layout, colours).

---

## Part 1: a new customer (`newN`)

The files to upload are in the `sample-documents` folder. They are made up and say so.

### G1. Try to register when you are under 18

1. Signed out, go to <http://localhost:8000> and choose **Start investing** at the top right.
2. Choose **Individual**, and fill in the form with a made-up name, email address and password
   (for example, `Testing#2026`). For the date of birth, enter today's date 17 years ago. Tick the
   box and choose **Create account**.

**Expected:** The form says "You must be 18 or over to use Amanah P2P." and no account is created. (Don't go
on with a correct date: use `newN` for the next task.)

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### N1. Set up your account

1. Sign in as `newN@amanah.test`. Choose **Continue setup**.
2. **Your details:** phone number `7771234`, national ID card number **A99010N** (tester 1:
   `A990101`, tester 2: `A990102`, and so on). The date of birth is already there. **Continue**.
3. **Address:** type any house name and road, choose **Malé City** and then **Malé**, postcode
   `20094`. **Continue**.
4. **Documents:** choose `SAMPLE-national-id-card.pdf` for the ID card and
   `SAMPLE-proof-of-address.pdf` for the proof of address. Each uploads as soon as you pick it.
   Try **Replace** on one of them, and pick the same file again. **Continue**.
5. Check the review page and choose **Submit for verification**.

**Expected:** Each step is ticked off at the top, and you can go back to a finished one. A chosen file shows a
progress bar, then its name, type and size with **View**, **Replace** and **Remove**. After
submitting, your account is waiting for an administrator; Marketplace still asks you to finish
setting up.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### A1. [Admin] Verify the new account

1. In your private window, sign in as `admin@amanah.test`.
2. Open **Verifications** and find your newN person (see "Your own requests and people").
3. Read the profile and open both documents. Choose **Approve**, then **Approve and notify user**
   without ticking anything.
4. Tick **Date of birth matches ID** and choose **Approve and notify user** again.

**Expected:** Approving needs the tick first. The account then leaves the queue. (The SAMPLE ID card is a
placeholder, so there is no real date of birth on it to compare.)

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### N2. Start investing

1. Back as `newN`, refresh the page. Look at **Overview**.
2. Open **Marketplace** in the menu, then **Start investing**.
3. Read the risks, tick the box and choose **Accept and start investing**.

**Expected:** Before you start, Overview shows a **Start investing** tile and an **Apply for financing** tile.
After you accept, investing is on straight away and the marketplace opens.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### N3. Apply for financing, with a credit report that has the wrong name

1. Open **Financing requests** in the menu, then **Apply for financing**.
2. Choose **Send my application** without filling anything in.
3. Fill in: monthly income `20000`, monthly repayments `2000`, time in job **5 years**, housing
   **Rent**, loans and cards open `1`, late repayments `0`, court judgments `0`.
4. **Salary slip:** choose `SAMPLE-salary-slip.pdf`. Then choose **Remove**, and **Undo** in the
   message that appears.
5. **MMA credit report:** choose `SAMPLE-credit-report-newN-name-mismatch.pdf`. This is the wrong
   one on purpose: it has an extra name on it.
6. Send the application.

**Expected:** Sending it empty says which two files are missing, and nothing is sent. **Remove** empties the box
and **Undo** puts the file back. You don't see the automatic checks on your credit report. After
sending, Overview says your application is with an administrator.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### A2. [Admin] Reject the application

1. Open **KYC updates** and your newN person's **Financing application**.
2. Read the **Credit report** panel. (It may say **Checking** for a few seconds: refresh.)
3. Choose **Reject**, write a reason that tells the applicant what to fix (for example, "The name
   on the credit report isn't yours"), choose **Reject and notify user** and confirm.

**Expected:** The panel shows **Manual review needed**: the name check is marked **Check**, with both names
shown, and every other check passes. It says the checks can't confirm that MMA issued the report.
Rejecting needs a reason.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### N4. Apply again with the right credit report

1. As `newN`, open the bell at the top, then **Update KYC**, and find the reason.
2. Open **Financing requests**, then **Apply again**. Fill it in as in N3, but with
   `SAMPLE-credit-report-newN.pdf` as the credit report. Send it.
3. **[Admin]** Open the new application in **KYC updates**, read the credit report panel, choose
   **Approve** and **Approve and notify user**.
4. As `newN`, open **Financing requests** once more.

**Expected:** The bell says the application was not approved, and **Update KYC** shows your reason. **Financing
requests** says your last application wasn't approved, quotes the reason, and offers **Apply again**. The form
starts empty again: both files are needed again. This time the credit report panel says **No
manual review needed**. Once approved, **New request** is available, and Overview shows your
borrowing figures.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

---

## Part 2: investing (`investorN`)

Sign out of `newN` and sign in as `investorN@amanah.test`.

### I1. Look around

1. Look at **Overview**.
2. Open **Wallet** and check the balance.

**Expected:** Overview shows your wallet balance and **MVR 0.00** invested, with an **Apply for financing** tile.
The wallet shows **MVR 50,000.00**, from one top-up.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### I2. Find a campaign that suits you

1. Open **Marketplace**.
2. Use the search box and the filters to find a **Murabahah** campaign with grade **A** or **B**.
3. Clear the filters.

**Expected:** The list updates as you type or choose, and **Clear** brings everything back. Each card shows the
contract, the risk grade, how much is raised and how many days are left.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### I3. Pledge MVR 5,000 to a Shariah campaign and find it in Investments

1. In **Marketplace**, search for **your** borrowerN's live request (tester 1: "Washing machine
   and fridge"; see "Your own requests and people"). Open it.
2. Read **Terms and expected return** and **Your money is at risk**.
3. Enter `5000` in **Amount to pledge**, press the pledge button, which names the amount, and
   confirm.
4. Open **Investments** and find the campaign, then find the pledge in **Wallet**.

**Expected:** The raised amount goes up by MVR 5,000. Investments lists it as **Live**: your money is
held in escrow until the campaign is funded or its deadline passes. The wallet balance is **MVR 45,000.00**.
The borrower is shown as "Individual borrower", never by name. Nowhere on the page do you see the
words "interest" or "guaranteed".

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### I4. Use Shariah mode

1. Turn on **Shariah mode** with the switch at the top of the page, and look at **Marketplace**.
2. Turn it off again.

**Expected:** With it on, only Murabahah and Mudarabah campaigns are listed. Turning it off brings conventional
campaigns back.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### I5. Fund a campaign completely

1. In **Marketplace**, search for **your** smeN's live request (tester 1: "Second cafe in
   Hulhumalé Phase 2"). It has MVR 3,000 left to raise.
2. Pledge `3000` and confirm.
3. Look at **Investments**, then **Cash flow**, and go on to next month.

**Expected:** Your pledge funds it, and the campaign is paid out to the business at once: Investments now says
**Repaying**. Next month's **Cash flow** shows your share of the first instalment. The wallet balance is
**MVR 42,000.00**.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### I6. Top up and withdraw

1. In **Wallet**, top up `2000`.
2. Withdraw `1000`.

**Expected:** Each one appears in the transactions with the new balance: **MVR 43,000.00** at the end. You can't
withdraw more than you have.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### I7. Understand a risk grade

1. In **Marketplace**, open **Move to a bigger shop** (a business, grade E) and then **Flat
   renovation in Malé** (a person, grade C). Read each **Risk assessment**.

**Expected:** Each grade comes with plain-language reasons and says it is an estimate. The business has
**Business risk (model)**; the person has **Risk grade (model)**.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### I8. Read a business's grade (*optional*)

1. In **Marketplace**, open **Hydroponic greenhouse** (Green Atoll Farms), then **Dive compressor
   and tanks** (Reef Dive Supplies).

**Expected:** Each shows **Business risk (model)** next to a separate **Business health (rules)** check.
Hydroponic greenhouse is graded **D**, with an **Indicative only** note: its sector (agriculture)
was not assessed, and the sector row says **Not assessed** instead of showing a bar. Dive
compressor and tanks is graded **C**, with no note. You see general groups (the amount, the
business, its sector), not the business's own answers.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### I9. Search from anywhere

1. Open **Investments** and note the reference of your pledge to the campaign you funded in I5,
   your latest pledge (it starts `PLG-`).
2. Go back to **Overview**. Press **⌘K** on a Mac or **Ctrl K** on Windows (or choose **Search** at
   the top of the page).
3. Type your pledge's reference, then press **Enter**.
4. Press **⌘K** or **Ctrl K** again, type `wallet`, and open **Wallet** from the list with the
   arrow keys and **Enter**.
5. Press **⌘K** or **Ctrl K** once more, then **Esc**.

**Expected:** The search opens over the page with the cursor already in the box, and the top bar's
**Search** button shows the shortcut for your computer. Your pledge is the first result, with its
reference, **Settled** and **MVR 3,000.00**, and **Enter** opens its campaign. Typing `wallet`
lists the **Wallet** page, and opening it takes you there. With the box empty, you see links to your
main pages, never your earlier searches. **Esc** closes the search and puts you back on the
**Search** button. Nothing from another tester ever appears.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

---

## Part 3: borrowing as a person (`borrowerN`)

Sign out of `investorN` and sign in as `borrowerN@amanah.test`.

### B1. Pay an instalment

1. Open **Financing requests** and the request that is **Repaying** (see "Your own requests and
   people").
2. Choose **Pay instalment**, which names the amount, and confirm.
3. Open **Wallet**.

**Expected:** The instalment shows as **Paid** and your wallet goes down by that amount. The page says there are
no late fees or penalty charges.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### B2. Ask for financing and read your risk grade

1. Open **Financing requests** and choose **New request**.
2. Choose **Submit request for review** without filling anything in, and read the messages.
3. Fill in:
   - **Title:** Household appliances N (with your number)
   - **What is the financing for?** Personal
   - **What the money will be used for:** Replacing the old fridge and washing machine at home.
   - **Contract type:** Murabahah (the one with the description)
   - **Asset cost:** `5000`
   - **Tenure:** 36 months
   - **Asset being bought:** Fridge and washing machine
   - **Fixed markup:** `1500`
4. Submit it, and read the message. Change the asset cost to `20000` and submit again.
5. On the request page, find the **Risk assessment**.

**Expected:** The form refuses the empty form and the MVR 5,000 (below the minimum), saying what to fix; on a
Murabahah request, no message mentions "interest". The request is then saved as **Awaiting review**.
The grade may say "Score pending" for a few seconds, then shows with its main reasons. Expected
grade: tester 1 **A**, tester 2 **C**, tester 3 **D**, tester 4 **E**.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

Your grade: ______

### A3. [Admin] Approve the request

1. Open **Campaigns** and your "Household appliances N".
2. Read the risk assessment, the borrower's finances and the **Credit report** panel.
3. Choose **Approve**, then **Approve and notify borrower**, and confirm.
4. As `borrowerN`, open the request again.

**Expected:** The credit report says **No manual review needed**. The request becomes **Live**, with a funding
deadline 30 days away.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### T1. You can't invest in your own request

1. As `borrowerN`, open **Marketplace** and search for "Household appliances N".
2. Open it from **Financing requests** instead. In the browser's address bar, change
   `/borrower/campaigns/` to `/investor/campaigns/` and press Enter.

**Expected:** Your own request is **not** in your marketplace. The investor address takes you back to your
request's own page, with no pledge form.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### T2. One history for both sides

1. Open **Overview** and find **Activity history**. Switch between **All**, **Investing** and
   **Borrowing**.
2. Choose **View full history** and search for "Household appliances".

**Expected:** All shows your investing and your borrowing together, newest first; the other two show one side
each. The full history finds your request by its title.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### B3. Update your KYC details

1. Open **Update KYC**. Next to **Address**, choose **Change**, type a different house name and
   send it.
2. Open **Update KYC** again and choose **Upload new documents**. On your proof of address, choose
   **Replace** and pick `SAMPLE-proof-of-address.pdf`.
3. **[Admin]** Open **KYC updates** and your borrowerN's update. Compare the new address with the
   verified one, then approve it.
4. As `borrowerN`, look at **Update KYC** again.

**Expected:** The address change waits for an administrator, and your old address stays in force until then. The
new proof of address uploads as soon as you pick it and shows as waiting for review under your
verified one. Your account stays verified throughout. Once approved, the new address replaces the
old one.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

---

## Part 4: borrowing as a business (`smeN`)

Sign out of `borrowerN` and sign in as `smeN@amanah.test`.

### S1. Send a business report

1. Open **Financing requests** and your Mudarabah (see "Your own requests and people"). Choose
   **Report period 3**.
2. Enter revenue `60000`, costs `45000`, and the **planned** capital amount shown on the page.
3. Choose `SAMPLE-business-report-document.pdf` as the supporting document, and submit.
4. **[Admin]** Open **Business reports** and your business's period 3. Read what approving does,
   approve it and confirm.
5. As `smeN`, look at the Mudarabah and your **Wallet** again.

**Expected:** The preview shows a profit of MVR 15,000.00, shared 60 : 40: MVR 9,000.00 to the investors and
MVR 6,000.00 to the business. Nothing moves until the report is approved. Then the capital and the
investors' profit share leave your wallet, and period 3 shows as **Approved**.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### S2. Ask for a Mudarabah and read the business health check

1. Open **Financing requests** and choose **New request**.
2. Fill in:
   - **Title:** Business growth N (with your number)
   - **What is the financing for?** Growth
   - **What the money will be used for:** Equipment to serve more customers this season.
   - **Contract type:** Mudarabah (the one with the description)
   - **Amount needed:** `40000`
   - **Tenure:** 36 months
   - **Investors’ share of the profit:** `60`
3. Submit it, then read its grade and the health check.

**Expected:** The grade appears within a few seconds as **Business risk (model)**, expected: tester 1 **B**, tester 2 **B**, tester 3 **D**, tester 4 **A**. It says
**Indicative only**, because MVR 40,000 is below MVR 123,360. (Tester 2's also says its sector was
not assessed.) The **business health check** is separate from the grade: six checks, each passed, a
warning or flagged, with a sentence explaining why. Nowhere do you see the words "interest" or
"guaranteed".

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

Your grade: ______ Health check: ___ of 6

### A4. [Admin] Reject the request with a reason

1. Open **Campaigns** and your "Business growth N".
2. Choose **Reject**, write a reason the business would understand, and confirm.
3. As `smeN`, open the request again.

**Expected:** A reason is required. The business sees the request as **Rejected**, with your reason.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### S3. An SME only borrows (*optional*)

1. Look at the menu for **Marketplace** or **Investments**.
2. Type `localhost:8000/investor/campaigns` in the address bar and press Enter.
3. Go back, open **Update KYC** and find the number of employees and whether the business is part
   of a franchise.

**Expected:** The SME menu has no investing pages. Opening one directly shows a plain "403 Forbidden" page:
investing is for Individual accounts only. (The plain page is a known limitation.) The employees
and the franchise answer are what the business risk model uses.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

---

## Part 5: the administrator's other pages (look only)

In your private window, as `admin@amanah.test`. **Please don't approve, reject or save anything in
this part:** these requests are for everyone to look at.

### A5. Find the requests whose credit report needs a look

1. In **Campaigns**, filter **Credit report** to **Manual review needed**.
2. Open **Laptop and course fees for an accounting diploma**. Read its **Credit report** panel,
   with the 24-month strip, and choose **Open PDF**.
3. Go back and open **Roof and kitchen repairs after the monsoon**, then **Delivery tricycles and
   crates**.

**Expected:** The list stays filtered when you come back, and each report fails exactly one check:

| Request | What fails |
|---|---|
| Laptop and course fees | Credit findings: a facility is overdue, and the strip shows the late months |
| Roof and kitchen repairs | Name: the report has an extra name |
| Delivery tricycles and crates | Declared commitments: the report's monthly repayments are higher than the business declared |

Delivery tricycles and crates is graded **B**, with two **Indicative only** notes (the amount, and
a sector the model doesn't assess), and passes 2 of its 6 health checks.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### A6. Read a business risk grade (*optional*)

1. In **Campaigns**, choose **Clear filters** and open **A second wing for the guest house** (Reef Breeze
   Guest House).
2. Read the risk assessment and **What the risk model sees**.

**Expected:** The grade is **Business risk (model): C**, with no "Indicative only" note. **What the risk model
sees** lists the sector, whether the business is new, the amount in US dollars (at MVR 15.42), the
number of employees and the franchise answer.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### A7. Read the Shariah rules

1. Open **Shariah rules** and read the history.

**Expected:** There are three versions, each with its reason and what changed. It's clear which sectors are
prohibited for Murabahah and Mudarabah. The page says the rules are not a formal Shariah
certification.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### A8. Find a person and a transaction without leaving the page

1. As `investorN`, open **Wallet** and note the reference of your top-up from I6 (it starts
   `TXN-`). Then sign in as `admin@amanah.test` and stay on **Overview**.
2. Press **⌘K** or **Ctrl K** and type `investorN@amanah.test` (with your number).
3. Clear the box and type the top-up's reference.

**Expected:** Your investorN account is the first result under **Records**, with its `USR-`
reference, email and **Verified** status. The top-up is the first result for its reference:
**Top-up of MVR …**, from outside the platform to investorN's wallet, with its amount. Both show
in the search, over the Overview, without opening another page. **See all results** opens the
full list.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

---

## Updated documents (`returning`, one tester only)

### R1. Accept the updated Privacy Policy and Risk Disclosure

1. Sign in as `returning@amanah.test`.
2. Read the screen that appears, open each document from it, and come back.
3. Accept, then open **Settings** and find the documents.

**Expected:** Instead of the home page, a screen asks you to accept the updated **Privacy Policy** (version 1.2)
and **Risk Disclosure** (version 1.1), with links to read them; the Terms of Use are not listed.
Until you accept, other pages bring you back to this screen, but you can still read the documents
or sign out. After accepting you reach your home page, and **Settings** shows the two new versions,
accepted today.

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
