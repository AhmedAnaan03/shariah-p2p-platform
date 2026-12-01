# Content rules

Wording carries the Shariah mode as much as colour does. These rules are **hard requirements**. A screen that breaks them cannot ship.

## Banned words

| Context | Never write | Why |
|---|---|---|
| Shariah mode, any screen | "interest", "guaranteed" (and "guarantee", "guarantees") | Riba is prohibited. No return on a risk-sharing product can be guaranteed. |
| Mudarabah screens (also Shariah) | "owed", "owe", "instalment", "installment", "late", plus the two above | Mudarabah is a profit-sharing partnership, not a debt: nothing is owed and nothing can be late. |
| Conventional mode | No banned words. Still never promise an outcome ("risk-free", "safe", "sure"). | Regulatory tone. |

A **Mudarabah screen** is any screen that shows one Mudarabah contract: its campaign page, its investment detail, its distribution schedule and its statements. Portfolio-wide screens in Shariah mode (the dashboard, investments list) follow the Shariah rules. Their rows for Mudarabah contracts use Mudarabah words in the row itself (for example the status "Distributing").

## Words by context

Components never hard-code these. They call `useAmanah().t(key)`, and the key resolves by mode and contract.

| Key | Conventional | Shariah · Murabahah | Shariah · Mudarabah |
|---|---|---|---|
| `rate` | Interest rate | Profit rate | Expected profit share |
| `returnLabel` | Interest | Profit | Profit share |
| `returnEarned` | Interest earned | Profit earned | Profit share received |
| `expectedReturn` | Expected interest | Expected profit | Projected profit share |
| `payment` / `payments` | Repayment / Repayments | Payment / Payments | Distribution / Distributions |
| `schedule` | Repayment schedule | Payment schedule | Distribution schedule |
| `nextPayment` | Next repayment | Next payment | Next distribution |
| `outstanding` | Outstanding balance | Remaining payments | Capital at work |
| `financing` | Loan | Financing | Investment |
| `financingAmount` | Loan amount | Financing amount | Capital raised |
| `principal` | Principal | Cost price | Capital |
| `invested` / `received` | Invested / Received | Invested / Received | Capital invested / Distributed |
| `status_overdue` | Overdue | Overdue | Distribution delayed |
| `status_due_soon` | Due soon | Due soon | Distribution soon |
| `status_repaying` | Repaying | Repaying | Distributing |
| `contractName` | Term loan | Murabahah | Mudarabah |

Other status words (Completed, Pending, Failed, Under review, Funded, Draft, Closed) are the same everywhere.

## Writing Mudarabah copy

- Describe roles. Investors provide capital, the business runs it, and profit is shared at the agreed ratio ("60 / 40 in favour of investors").
- State the downside plainly. "A loss reduces capital in proportion to what each investor put in, so returns can be lower than projected."
- Every forward-looking figure is "projected" or "expected", never just a number with a date. Label chart bars "Projected" and hatch them.
- Replace "late" with what actually happened: "Distribution delayed", "The business has not reported Q3 results yet".

## Writing Murabahah copy

- The profit is a fixed, disclosed mark-up on the cost price of a real asset: "13.5% (fixed mark-up)". Name the asset and who owns it until it is sold: "Laundry equipment, owned by Amanah until sold to you".
- Borrowers make **payments**, not repayments of interest. "Payment" is allowed, and so is "Overdue". Avoid penalty language. Describe charity late-payment arrangements only as the Shariah board approves them.

## Examples

| Don't | Do |
|---|---|
| Earn 14% guaranteed interest | Expected profit rate 12.5% a year (Shariah) · Interest rate 14.0% a year (Conventional) |
| Your instalment of MVR 2,100 is late | Your Q3 distribution is delayed. The business has not reported results yet. |
| Amount owed: MVR 40,000 | Capital at work: MVR 40,000 |
| Repayment schedule (on a Mudarabah campaign) | Distribution schedule · projected, depends on profit |

## Enforce it

`lintCopy(text, mode, contract)` (exported by the bundle) returns the banned patterns it finds. In the app:

1. Keep all product copy in translation files keyed by context (`copy.conventional.*`, `copy.murabahah.*`, `copy.mudarabah.*`). A unit test runs `lintCopy` over every Shariah and Mudarabah string.
2. An end-to-end test renders each Shariah screen and lints `document.body.innerText` plus every `aria-label`. The six example screens here pass this check.
3. Server-generated text (emails, PDF statements, notifications) goes through the same keys and the same test.
