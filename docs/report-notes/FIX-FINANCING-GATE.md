# Fix: the financing gate names the missing step (found in UAT, 12 Dec 2026)

No backlog item: a bug found during user acceptance testing, fixed on `fix/financing-gate`.

## The bug, as found in UAT

A tester's account menu said **Verified**, but the financing pages said "Your account must be
verified before you can submit a financing request". The page's only button, "See your
verification steps", went to Overview, and Overview had no verification steps, so the tester went
round in a loop.

The tester remembered the account as verified with borrowing not yet switched on. That exact state
did not reproduce on `main`: there, the financing pages already showed the "Apply for financing"
screen, with a button to the application. The same symptom did reproduce for a verified borrower
with borrowing **on** and something else missing. On the demo data, `borrower@example.com`, whose
periodic KYC review is overdue, got the "must be verified" text and the Overview link on the
request list. Every state below is now covered either way, including verified with borrowing off.

## Root cause

The request list (`Borrower/Campaigns/Index.jsx`) did not ask why a request couldn't be made. Any
refusal showed the same hard-coded "must be verified" sentence, with a link to Overview. The
new-request page asked the policy, but any reason without its own link (under 18, the credit
report waiting) fell back to the same "See your verification steps" link to Overview. So each page
wrote its own reason, and two of them were wrong.

## What was built

- **`App\Support\FinancingGate`:** one class decides every reason a financing request is blocked,
  in a fixed order. For each it returns the state, a message naming the missing step, and a
  button straight to it.
- **`CampaignPolicy::create`:** now just asks the gate, and refuses with its message, using the
  state as the refusal's code.
- **The request list and the new-request page:** both get the gate's answer as `blocked` and show
  it with a new shared component, `FinancingBlock`.
- **The Apply for financing screen** (shown on the financing pages while borrowing is off):
  - It takes its reasons from the gate (not verified, verification pending, application pending,
    another change waiting).
  - It now starts with "Borrowing isn't switched on yet".
  - After a rejected application, it quotes the administrator's reason and its button reads
    **Apply again**.
  - The Overview tile keeps its invitation.
- **The words:** "verify" is only said to an account whose identity isn't verified. No button
  goes to Overview. **Verified** means the same everywhere, the identity check: the account menu
  badge, the admin user list and page, and search all show `user.status`. Borrowing is shown
  separately, as "Switched on: Investing and Borrowing".

| State | Message (start) | Button | Goes to |
|---|---|---|---|
| Not verified (set-up not finished) | Your account isn't verified yet. Finish your account setup and send it… | Finish account setup | Account setup |
| Not verified (sent back by an administrator) | Your account isn't verified yet: an administrator asked you to change something… | Finish account setup | Account setup |
| Verification pending | Your identity is being checked… | See your account setup | Account setup |
| Borrowing off (Individual) | Borrowing isn't switched on yet. Apply for financing… | Apply for financing | Apply for financing form |
| Application pending | Your financing application is with an administrator… | See your application | Update KYC |
| Application rejected | Your last financing application wasn't approved, so borrowing isn't switched on yet. The administrator's reason: "…" | Apply again | Apply for financing form |
| Another KYC change waiting | You have changes to your details waiting for an administrator… | See your changes | Update KYC |
| Under 18 | Your account is restricted because the date of birth on it is under 18. An administrator will contact you. | none (nothing the user can do) | none |
| Date of birth missing | Your date of birth is missing… | Add your date of birth | Date of birth form |
| Financial profile missing | Your financial profile is missing… | Add your finances | Update KYC, finances |
| KYC review overdue | Your KYC review is overdue, so you can't submit a new financing request… | Go to Update KYC | Update KYC |
| SME business figures missing | Add your business's figures, its number of employees… | Add your business figures | Update KYC, business |
| Credit report missing | Your MMA credit report is missing… | Upload your credit report | Update KYC, documents |
| Credit report waiting | Your new MMA credit report is waiting for an administrator… | See your credit report | Update KYC |
| Credit report older than 90 days | Upload a recent credit report. Your report was generated on … | Upload a newer credit report | Update KYC, documents |

## Key files

| File | What it does |
|---|---|
| `web/app/Support/FinancingGate.php` | Every state, its message and its button, in order |
| `web/app/Policies/CampaignPolicy.php` | `create()` asks the gate |
| `web/app/Http/Controllers/Borrower/CampaignController.php` | Passes `blocked` to the list and the new-request page |
| `web/resources/js/components/FinancingBlock.jsx` | The block: title, message, button to the step |
| `web/resources/js/pages/Borrower/Campaigns/Index.jsx`, `Create.jsx` | Show `FinancingBlock` instead of their own text |
| `web/app/Support/SideStart.php` | The Apply for financing screen's reasons, from the gate |
| `web/tests/Feature/Borrower/FinancingGateTest.php` | One test per state |

## Design decisions and alternatives

- **One class, not a fix to the one alert.** Replacing the list page's sentence would have fixed
  what UAT saw. But the reason the pages disagreed was that each one worked out its own reason.
  The policy, both pages and the locked screen now read the same answer, so they can't drift
  apart again, and each state is tested in one place.
- **The state is the refusal's code.** Before, the policy returned a code for some refusals and
  the controller turned codes into links. A refusal with no code got the Overview link. Now every
  refusal has a state, and the link travels with it.
- **No button for under 18.** There is no step the user can take; an administrator contacts
  them. Linking to Overview just to have a button is exactly the bug.
- **The Overview tile keeps its invitation.** On Overview, "Apply for financing" is an offer,
  not a refusal. The words "Borrowing isn't switched on yet" are only used where someone has gone
  to a financing page.

## Code excerpt

```php
// CampaignPolicy: the policy asks the gate, and refuses with its words and state.
public function create(User $user): Response
{
    $block = FinancingGate::check($user);

    return $block === null ? Response::allow() : Response::deny($block['message'], $block['state']);
}

// FinancingGate: an Individual with borrowing off, and why.
if ($last?->status === KycUpdate::STATUS_REJECTED) {
    return self::block(self::APPLICATION_REJECTED,
        'Your last financing application wasn’t approved, so borrowing isn’t switched on yet.'
            .($last->reason ? ' The administrator’s reason: “'.rtrim($last->reason, '.').'.”' : '')
            .' Fix that and apply again.',
        'Apply again', route('individual.apply-for-financing'));
}

return self::block(self::BORROWING_OFF,
    'Borrowing isn’t switched on yet. Apply for financing: …',
    'Apply for financing', route('individual.apply-for-financing'));
```

## Tests

Each test checks three things:
- the gate's answer: the state, the message, and where the button goes;
- the refusal from `CampaignPolicy::create`, which must match it;
- what the page shows.

For a verified account, the test also checks that the message never says "verify". For every
account, it checks that the button never goes to Overview.

| TC No | Input | Expected output | Actual output | Result |
|---|---|---|---|---|
| TC-FG-01 | Individual, set-up not finished | `not_verified`; "Finish account setup" → account setup | As expected | Pass |
| TC-FG-02 | SME sent back by an administrator | `not_verified`; message says an administrator asked for a change; → account setup | As expected | Pass |
| TC-FG-03 | SME, set-up sent, waiting | `verification_pending`; "See your account setup" | As expected | Pass |
| TC-FG-04 | **The UAT case:** verified Individual, borrowing off | `borrowing_off`; both financing pages show the screen starting "Borrowing isn't switched on yet", button "Apply for financing" → the form, which opens; no "verif", no notice; the account menu's status is `verified` | As expected | Pass |
| TC-FG-05 | Same account, Overview | The tile keeps "Raise financing…" and links to the form | As expected | Pass |
| TC-FG-06 | Financing application pending | `application_pending`; the screen's notice links to Update KYC; no apply button | As expected | Pass |
| TC-FG-07 | Application rejected with a reason | `application_rejected`; the reason quoted; "Apply again" → the form | As expected | Pass |
| TC-FG-08 | Another KYC change waiting | `kyc_change_pending`; "See your changes" | As expected | Pass |
| TC-FG-09 | Under 18 | `age_restricted`; no button; both pages show it | As expected | Pass |
| TC-FG-10 | Date of birth missing | `date_of_birth_missing`; → date of birth form | As expected | Pass |
| TC-FG-11 | Financial profile missing | `finances_missing`; → Update KYC, finances | As expected | Pass |
| TC-FG-12 | KYC review overdue (the symptom as reproduced) | `kyc_review_overdue`; the request list shows "Go to Update KYC", not "must be verified" | As expected | Pass |
| TC-FG-13 | SME without business figures | `business_figures_missing`; → Update KYC, business | As expected | Pass |
| TC-FG-14 | No credit report | `credit_report_missing`; → Update KYC, documents | As expected | Pass |
| TC-FG-15 | New credit report waiting | `credit_report_waiting`; → Update KYC | As expected | Pass |
| TC-FG-16 | Credit report generated 91 days ago | `credit_report_stale`; → Update KYC, documents | As expected | Pass |
| TC-FG-17 | Nothing missing | No block; the policy allows; the list has "New request" | As expected | Pass |
| TC-FG-J01 | `FinancingBlock` with a message and an action | Title, message and a button to the step; no "verif" | As expected | Pass |
| TC-FG-J02 | `FinancingBlock` with no action | The message and no link | As expected | Pass |

Four older tests were updated to the new prop (`blocked`) and codes (CampaignSubmissionTest,
OverdueReviewTest, AgeCheckTest, SmeModelFieldsTest).

**Accessibility:** six pages, each at 1440, 820 and 390 px in all four themes, with axe at every
width and the built assets and CSP on (72 checks, no violations):
- the locked borrowing screen;
- the blocked request list (newly added to the check);
- the blocked and open new-request pages;
- the open request list;
- the Apply for financing form.

**Screenshot re-taken:** `5.5/05-individual-request-blocked-kyc-overdue.png`, whose button now has
its arrow. Its caption is unchanged. No other report screenshot shows a changed page.
