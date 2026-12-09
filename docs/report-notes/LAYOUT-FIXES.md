# Layout fixes after PB-70 (9 Dec 2026)

These four problems were found while fixing the admin dashboard's overflow (#120). They are
follow-ups to PB-37/38 and PB-51 (DescriptionList), PB-68 (thin lists), PB-63/PB-70 (the cash flow
calendar) and PB-40 (the repayment ring). One PR, on `fix/layout-leftovers`.

## What was built

**1. DescriptionList `columns={1}` really is one column.** The list had `grid-cols-2` always, plus
`grid-cols-1` for one column. When two classes set the same property, the browser applies the one
that comes **later in the stylesheet**, not the one later in the `class` attribute, and Tailwind
writes `grid-cols-2` after `grid-cols-1`. So every `columns={1}` drew two columns. Each column
count now has a single rule of its own. Then each of the 17 places that asked for one column was
measured with two columns (the new `checkDescriptionLists` check, plus a measurement of the pledge
dialog). Where two columns fit and were approved, the list now says `columns={2}`, so nothing
moves. Where values ran into each other it stays `columns={1}`:

| # | Place | Now | Why |
|---|---|---|---|
| 1 | `ConfirmDialog.jsx:59` (pledge, Shariah rules confirmations) | {2} | Short values; measured in the open pledge dialog at 1440 and 390 px: 109 px of text in 139–160 px |
| 2 | `RiskAssessment.jsx:124` (outside what the model was trained on) | {2} | Wrapping text, no figures; no overlap |
| 3 | `Admin/Search.jsx:33` (one record's details) | {2} | One item; no overlap |
| 4 | `Admin/Campaigns/Show.jsx:133` (what the money is for) | {2} | Wrapping text; no overlap |
| 5 | `Admin/Campaigns/Show.jsx:210` (credit history) | {2} | No overlap |
| 6 | `Admin/Campaigns/Show.jsx:275` (what the risk model sees) | {2} | No overlap |
| 7 | `Borrower/Campaigns/Show.jsx:83` (funding details beside the ring) | {2} | Measured on a live request (new `borrower-campaign-live` page): fits at 1440, 1280, 1024 and 390 px |
| 8 | `Borrower/Campaigns/Show.jsx:123` (what the money is for) | {2} | Wrapping text; no overlap |
| 9 | `Borrower/Campaigns/Show.jsx:132` (your credit history) | {2} | No overlap |
| 10 | `Borrower/Campaigns/Show.jsx:141` (your business figures) | {2} | No overlap |
| 11 | `Borrower/Campaigns/Create.jsx:211` (Murabahah sale price) | {2} | One item beside its input; no overlap |
| 12 | `Borrower/Campaigns/Create.jsx:228` (Mudarabah business share) | {2} | One item beside its input; no overlap |
| 13 | `Investor/Campaigns/Show.jsx:95` (funding details beside the ring) | **{1}** | Two columns: "MVR 119,000.00" ran 41 px into "Target" at 1440 px, 21 px at 1024 |
| 14 | `Investor/Campaigns/Show.jsx:103` (funding deadline) | {2} | One item; no overlap |
| 15 | `Investor/Campaigns/Show.jsx:177` (about this campaign) | {2} | Wrapping text; no overlap |
| 16 | `Investor/Campaigns/Show.jsx:325` (your wallet, left to raise, pledged) | **{1}** | Two columns: values ran 2–21 px into each other at 1024 px |
| 17 | `Admin/Portal.jsx:218` (repayment performance) | **{1}** | Was `stacked` (#120), which this replaces |

`Admin/Campaigns/Show.jsx:481` also says `columns={1}`, but it is RadioCards, not a DescriptionList,
and is unchanged. The new check also found the admin review's Summary card (a two-column list by
default), where the contract and Shariah badges (158 px) ran past their 139–156 px column. A
DescriptionList item can now be `wide` (its fourth value): it takes the whole row until the list is
28rem wide. Contract is wide and comes first, so the pairs after it stay whole.

**2. Thin lists fit a 390 px phone.** On a phone a list has 318 px for the title column, the amount
and its status, and the chevron. The title's minimum was 9rem (10rem for a column shown at every
width), so seven lists were 5–38 px too wide; the investments page scrolled sideways. Below the
`list` width every title now has a 7rem minimum (a few lists already opted into it with
`growMin: 'narrow'`, now gone), the cells take 8 px of side padding instead of 12, and the chevron
cell 40 px instead of 52. The open row's details are one field a row until the panel is 28rem wide:
in two columns of ~127 px, a badge pair or a long status ran over its neighbour.

**3. The calendar's day items never shrink to nothing.** Whether a chip showed its words depended on
the window (`max-lg`, 1024 px), not on the day: at 1024 px a day is 105 px wide and the words got
0 px. Each day is now a size container (`@container`). Below 9rem of its own width a chip is the
compact one (arrow and figure, as on a tablet); from 9rem it adds the words, never narrower than
1.5rem, ending in an ellipsis. 1280 px (142 px days) is now compact too: its words had 12–48 px,
sometimes just "…".

**4. The repayment ring's tooltip shows counts.** Checked in the browser first: hovering the ring
said "Paid on time MVR 135.00". DonutChart always wrote its tooltip as money. It now takes `format`
(as HorizontalBarChart does), and the admin ring passes "135 instalments". The other Recharts
charts were checked in the browser too: the four money donuts and the repayment schedule's bars
(capital and markup) show money, which is right.

**The check (`npm run check:a11y`).** Two new checks run on every page: a value in a description list
must stay inside its own place (`checkDescriptionLists`), and at 390 px nothing may scroll sideways,
neither the page nor any part of it (`checkPhoneScroll`). Two things scroll sideways by design and
are let through by name: a row of tabs (`role="tablist"`) and a swipe deck that snaps card by card
(`scroll-snap`, the landing page).

## Key files

- `web/resources/js/components/DescriptionList.jsx`, `ExpandableTable.jsx`, `CashFlowChip.jsx`, `CashFlowGrid.jsx`, `DonutChart.jsx`
- `web/resources/js/pages/Investor/Campaigns/Show.jsx`, `Admin/Campaigns/Show.jsx`, `Admin/Portal.jsx` and the 12 places set to `columns={2}`
- `web/scripts/screenshots.mjs` (`checkDescriptionLists`, `checkPhoneScroll`, the `borrower-campaign-live` page)

## Design decisions and alternatives

| Decision | Alternatives | Why |
|---|---|---|
| One rule per column count | `tailwind-merge` to resolve clashing classes | No new dependency; the bug was two rules where one was meant |
| `columns={2}` where approved, `{1}` only where measured overlap | Switch all 17 to one column | Pages already approved don't move; the measurement decides, not taste |
| Funding details in one column | Two columns with "MVR" wrapping above the figure | Three short rows beside the ring read better than broken amounts |
| Smaller phone minimums and padding in the shared list | Fix each of the seven pages | Every thin list gets the same rule; a new list can't repeat the bug |
| The calendar day as its own size container | A wider viewport breakpoint (`max-xl`) | The day's width depends on the rail and the window; only the day knows |
| Tabs and swipe decks let through by name | No exceptions; turn the tabs into a menu | Both scroll sideways by design and are keyboard-reachable; anything else fails |

## Code excerpt

```jsx
// DescriptionList: each column count is one rule. Two grid-cols classes on one element don't win
// by their order in the class list but by their order in the stylesheet.
const COLUMNS = {
    1: 'grid-cols-1',
    2: 'grid-cols-2',
    3: 'grid-cols-2 @bp-sm:grid-cols-3',
    4: 'grid-cols-2 @bp-md:grid-cols-4',
};
```

## Unit test table

| TC No | Input | Expected output | Actual output | Result |
|---|---|---|---|---|
| TC-LF-01 | DescriptionList `columns={1}` | Only `grid-cols-1`, no `grid-cols-2` | As expected | Pass |
| TC-LF-02 | `columns={2}`; no `columns` | `grid-cols-2` at every width, both | As expected | Pass |
| TC-LF-03 | `columns` 3, 4, 7 | Two on a phone, then 3 (bp-sm) or 4 (bp-md); 7 falls back to two | As expected | Pass |
| TC-LF-04 | An item with `wide`, one without | Wide: `col-span-full @md:col-span-1`; the other unchanged | As expected | Pass |
| TC-LF-05 | A thin row | Cells `px-2 @list:px-3`; chevron cell `px-0.5 @list:px-2` | As expected | Pass |
| TC-LF-06 | An open row's details | One column, then 2 (28rem), 3 (`list`), 4 (`list-full`) | As expected | Pass |
| TC-68-J31 | A thin row (changed) | Title `min-w-28 @list:min-w-40`; phone title `min-w-28`; fitted cells don't wrap | As expected | Pass |
| TC-LF-07 | A chip with an amount; a marker without | Words `min-w-6 truncate`, hidden below 9rem; the marker's words always shown | As expected | Pass |
| TC-70-16 | A chip with its below-9rem parts removed (changed) | "1.2K" and its arrow | As expected | Pass |
| TC-LF-08 | The month grid | Each day button is a size container | As expected | Pass |
| TC-LF-09 | Tooltip of a slice of 135, then 1, with a count format | "135 instalments", "1 instalment", no "MVR" | As expected | Pass |
| TC-LF-10 | Tooltip of 1666.68 without a format | MVR 1,666.68 | As expected | Pass |
| TC-LF-11 | Tooltip, nothing hovered | Nothing | As expected | Pass |
