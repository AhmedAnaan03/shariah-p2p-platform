**Amanah P2P is an academic prototype.** It was built for a university final-year project and is not a licensed platform. This policy describes what the prototype actually does with personal data. It has not been reviewed by a lawyer.

## At a glance

- We do not sell your data or share it with anyone else. If the prototype were hosted, the hosting and email providers would process it on our behalf.
- Investors never see your personal details. An individual borrower is shown as "Individual borrower", never by name.
- You must be 18 or over, so we ask for your date of birth. It is encrypted, like your ID card number and your documents, and only you and administrators can open your documents.
- A machine-learning model gives each financing request a risk grade (one model for individuals, another for businesses), and your MMA credit report is read automatically and compared with what you told us, but an administrator makes every decision.
- You can download a copy of your data and choose most of your emails in Settings.

## What we collect

- **Account details:** your name, email address and password (stored only as a one-way hash), and your account type.
- **Identity:** your date of birth (for an SME, the date of birth of the person who registers it), phone number, national ID card number, and address. For an SME, also the business name, registration number, sector and years operating.
- **Documents:** the files you upload for verification and Update KYC, such as your ID card, proof of address, salary slips, bank statements, financial statements, business registration and credit reports.
- **What is read from your MMA credit report:** see "Credit report checks" below.
- **Finances:** for borrowing, your monthly income and debt repayments, years employed, housing, and your answers about your credit history (open credit lines, late payments, public records). For an SME, also its business figures, its number of employees and whether it is part of a franchise.
- **Activity on the platform:** your financing requests, pledges, wallet movements, payments, business reports, notifications, and the choices you make in Settings (including Shariah mode, theme, motion, sidebar and emails).
- **Records kept for security and proof:** the IP address and time with each legal document you accept, an audit log of important actions (with the IP address they came from), and your active sign-in sessions (IP address and browser).

## Why we use it

- **Age check:** your date of birth shows that you are 18 or over, the platform's minimum age. If someone under 18 tries to register, no account is created and nothing they entered is kept beyond the server's normal request log.
- **Verification and KYC:** an administrator uses your identity and documents to check that you are who you say you are, and to review your details again periodically.
- **Credit report checks:** your MMA credit report is read automatically and compared with your application (see below).
- **Risk scoring:** when you submit a financing request, a set of figures is worked out from it and sent to the platform's risk-scoring service.
    - For an individual: your finances and the request's amount, term and purpose, turned into figures such as income ratios and your credit history counts.
    - For an SME: the business's sector, whether it has traded for two years or less, its number of employees, whether it is a franchise, and the amount requested converted to US dollars. The business's location (Malé or an atoll) is not sent.
    - The service never receives your name, contact details, ID number or documents.
- **Shariah screening:** a Murabahah or Mudarabah request's contract is checked against the platform's Shariah rules, and for an SME its business sector too.
- **Running the platform:** your wallet, pledges, payments and notifications.
- **Proof of consent:** the IP address and time stored with each acceptance show when, and from where, you agreed to a document.

## Automated risk grades

Every financing request gets a risk grade (A to E) worked out automatically by a machine-learning model, with the main factors behind it. An individual's request is graded by a model trained on US personal loans (LendingClub); an SME's by a model trained on US small-business loans (the US Small Business Administration loan dataset compiled by Li, Mickel and Taylor, 2018, used under CC BY-SA 4.0). Neither model was trained on Maldivian data. The grade is **advisory**. An administrator reviews every request, and decides whether to approve or reject it; no request is approved or rejected by the model alone. You can see your own grade and its factors on your request.

## Credit report checks

Borrowers give their MMA Self Inquiry Consumer Credit Report (an SME, the owner's or a director's). When you upload it, the platform's risk service reads it and the platform compares it with your application. Only these details are kept from it:

- the report number and the date it was generated;
- your name, date of birth and national ID card number as the report shows them;
- the report's summary counts (performing and non-performing facilities, overdue facilities, suits, dishonoured cheques, inquiries);
- for each open facility: its type, amounts, monthly instalment, any overdue amount, its classification, any restructuring date and its 24-month payment history; for each closed facility, its classification when it closed and any amount written off.

Nothing else is kept: not your address, phone number, employer, lenders' names or account numbers. The PDF is read in memory and not stored by the risk service; the platform keeps your uploaded file encrypted, like your other documents.

The checks look at whether the report can be read, is recent, has not been used by another account, matches your name, date of birth and ID number, shows anything overdue or other findings, and agrees with the monthly repayments you declared. The result is "No manual review needed" or "Manual review needed". It is **advisory**: nothing is approved or refused automatically. An administrator reviews every account and request, and can approve one whose report needs review only after writing a note on what they checked. If something doesn't match, the administrator asks you for changes with a note. You see that your credit report was received, not the checks. These checks compare the report with your application; they can't confirm the report was issued by MMA.

## Who sees what

- **Administrators** see what they need to verify accounts and review requests: your identity (including your date of birth), documents, finances, the credit report checks and the risk assessment.
- **Investors** see an approved request's campaign page: its title, purpose and description, any business background you wrote, the amount, term, contract and its terms, the expected return, how much has been pledged and by how many investors, the funding deadline, the risk grade with the general groups of factors behind it, and your repayment record on this platform. An individual borrower is shown as "Individual borrower". For an SME, investors also see the business name, sector and years operating, and the business health check as plain sentences, without the figures behind it.
- **Investors never see a borrower's personal details:** not your own name, your date of birth, your income or business figures, your address, your ID card number, your credit history answers, your credit report or its checks, or your documents.
- **Other users** see nothing about you.
- We do not sell your data or share it with anyone else. If the prototype were hosted, the hosting and email providers would process data on our behalf.

## How we protect it

- Passwords are stored only as a one-way hash, never in a form that can be read back.
- Dates of birth, national ID card numbers, the name, date of birth, ID number and checks kept from a credit report, and details waiting in a KYC update, are encrypted in the database.
- Uploaded documents are encrypted with the platform's secret key before they are stored, kept on private storage that is never served directly, and only opened for you and administrators.
- Every page that shows personal data requires you to be signed in, and checks that the data is yours or that you are an administrator.

## How long we keep it

This is a prototype, and it does not delete data on a schedule.

- Your account, profile, documents and activity are kept while the prototype runs. The demonstration data is rebuilt from scratch before demonstrations and testing sessions, which removes everything.
- Wallet transactions, the audit log and legal acceptances are append-only records: they are kept for as long as your account is, so the ledger and your consent can always be checked. The IP address stored with each acceptance is kept for the same time, as proof of consent.
- Sign-in sessions end after 120 minutes without activity, and expired sessions are deleted from the database over time.
- Closing an account is handled by the administrator by hand, on request (the prototype has no closure tool); nothing is deleted automatically.

## Your rights

- **See your data:** Settings, Privacy & data, Download my data gives you a copy of your profile, KYC history, a list of your documents, your requests, pledges, wallet transactions, settings and legal acceptances, in one file. You confirm your password first.
- **Correct it:** change your phone number in Settings, and anything else (including your date of birth) through Update KYC, which an administrator checks.
- **Close your account:** see Settings for when this is possible and how to ask.
- **Choose your emails:** Settings, Notifications lets you turn most emails off. Messages about your account's verification and KYC decisions are always sent.

## Cookies

Amanah P2P uses only the cookies below. They are all needed for the platform to work or to remember a choice you made; there are no tracking or advertising cookies.

| Cookie | What it is for | How long it lasts |
|---|---|---|
| `amanah-p2p-session` | Keeps you signed in and remembers your session | 120 minutes after the last page you opened, or until you sign out |
| `XSRF-TOKEN` | Security: protects your forms from being sent by another website | 120 minutes, renewed with each page |
| `remember_web_…` (followed by a fixed code) | Signs you back in automatically, only if you tick Remember me | 400 days, or until you sign out; Sign out of other devices also stops it working |
| `landing_mode` | Remembers whether you were viewing the home page in conventional or Shariah mode, and starts a new account in that mode | Until you close the browser |
| `theme_choice` | Remembers a visitor's light or dark choice before signing in | 1 year |
| `theme_system_at_choice` | Remembers whether your device was set to light or dark when you made that choice, so a later change on the device wins | 1 year |

When you are signed in, your theme, motion, sidebar and Shariah mode choices are saved to your account instead.

## Changes to this policy

If this policy changes, the new version gets a new number and date. If you accepted an earlier version, the next page you open asks you to accept the new one before you carry on; until then you can still read the documents or sign out. Settings shows the version you accepted and when.

## Contact

Questions about your data go to the platform administrator.
