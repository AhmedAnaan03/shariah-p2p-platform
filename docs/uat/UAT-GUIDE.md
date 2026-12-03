# Amanah P2P: user acceptance testing guide

Amanah P2P is a final-year project prototype: a web platform where borrowers and small
businesses (SMEs) in the Maldives ask for financing and investors fund them, with a
Shariah-compliant mode (Murabahah and Mudarabah) and an AI-assisted risk grade.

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
      at every grade from A to E, and list the tester logins below.
- [ ] **Start everything:** `cd web && composer run dev`. This runs the web app, queue worker,
      scheduler and risk service. Leave it running for the whole session.
- [ ] **Check the risk service:** open <http://127.0.0.1:5001/health>. It should answer
      `"status": "ok"` and `"model_version": "1.0.0"`. Without it, new requests stay
      "Score pending".
- [ ] **Open the app:** <http://localhost:8000>. Sign in once as `admin-tester@amanah.test` to
      check it works, then sign out.
- [ ] Give each tester one account from the table below, a printed or open copy of this guide,
      and the questionnaire (see the end).

---

## Tester accounts

Every tester account uses the same password: **`Uat#2026`**

| Account | Role | Starts with |
|---|---|---|
| `tester1@amanah.test` | Investor | Verified, MVR 50,000 in the wallet, no investments |
| `tester2@amanah.test` | Investor | Same |
| `tester3@amanah.test` | Investor | Same |
| `tester4@amanah.test` | Investor | Same |
| `borrower-tester1@amanah.test` | Individual borrower | Verified, no requests. Strong finances |
| `borrower-tester2@amanah.test` | Individual borrower | Verified, no requests. Good finances |
| `borrower-tester3@amanah.test` | Individual borrower | Verified, no requests. Average finances |
| `borrower-tester4@amanah.test` | Individual borrower | Verified, no requests. Weak finances (recent late payments) |
| `sme-tester1@amanah.test` | SME borrower | Lagoon Bites Cafe (food and beverage), healthy figures |
| `sme-tester2@amanah.test` | SME borrower | Baa Atoll Reef Fish (fisheries), a young business with tighter figures |
| `admin-tester@amanah.test` | Administrator | Full admin access |

> **Different grades for the same task are expected.** The borrower testers' financial profiles
> differ on purpose, from strong (tester 1) to weak (tester 4), and so do the two SMEs. If you
> and another tester submit the same request and get different risk grades, that is the system
> working, not a bug. Please don't report it as an issue. Do tell us if the explanation of
> *why* you got your grade is unclear.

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

## Investor tasks (`tester1` to `tester4`)

### I1. Sign in and look around

1. Go to <http://localhost:8000> and choose **Sign in**. Use your tester email and `Uat#2026`.
2. Look at **Overview**. You have no investments yet.
3. Open **Wallet**. Check the balance.

**Expected:** Overview has nothing invested yet and a button to the marketplace. The
wallet shows **MVR 50,000.00**, from one top-up.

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

**Expected:** The phone number changes at once. The address change waits for an administrator,
and your old address stays in force until then. Your account stays verified throughout.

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

**Expected:** The risk grade appears within a few seconds. The request also shows the
**business health check**: six checks (cover, years trading, revenue trend, commitments,
documents, sector), each passed, a warning or flagged, with a sentence explaining why. The
two SME testers will get different results.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

Your grade: ______ Health check: ___ of 6

### S2. Compare with a Murabahah request

1. Submit a second request: **Murabahah**, **Growth**, asset cost **25,000**, **24 months**,
   asset "Commercial blender and fridge", fixed markup **2,000**.

**Expected:** The request shows the total sale price (asset cost plus the fixed markup) and
never a yearly rate.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### S3. Check your business figures

1. Open **Update KYC** and find your business figures (monthly profit, revenue, commitments).

**Expected:** The figures are the ones the health check used. Changing them would wait for an
administrator.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

---

## Administrator tasks (`admin-tester`)

### A1. Approve a request

1. Sign in as `admin-tester@amanah.test` with `Uat#2026`.
2. Open **Campaigns** and look at the requests waiting for review.
3. Open **Roof and kitchen repairs after the monsoon**.
4. Read the risk assessment and the borrower's finances.
5. Choose **Approve**, then confirm.

**Expected:** The request becomes live with a 30-day deadline and leaves the waiting list. An
investor tester can now find it in **Marketplace**.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### A2. Reject a request with a reason

1. In **Campaigns**, open **Delivery tricycles and crates** (Fuvahmulah Fresh Produce).
2. Look at its business health check (2 of 6) and grade.
3. Choose **Reject**, write a reason the business would understand, and confirm.

**Expected:** A reason is required. The request shows as rejected, with your reason.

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

### A6. Verify a new account

1. Open **Verifications** and **Fathimath Shaheema**.
2. Check her profile and documents, then approve.

**Expected:** Her account becomes verified and leaves the queue.

| Did it work? | What happened, or what was confusing | Severity |
|---|---|---|
| | | |

### A7. Read the Shariah rules (look only, please don't save)

1. Open **Shariah rules**.
2. Read the history: three versions, the reason for each, and what changed.

**Expected:** It's clear which sectors are prohibited for Murabahah and Mudarabah and why each
version was made. The page says the rules are not a formal Shariah certification.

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
