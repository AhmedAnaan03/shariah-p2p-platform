# StatusBadge

A soft tinted pill with an icon and a word, never colour alone. Wording comes from the current mode and contract.

**Consumer provides:** `status`; optional `label` override (for row-specific words), `size`.

| Status | Tone | Icon | Conventional | Mudarabah |
|---|---|---|---|---|
| `completed` | success | check | Completed | Completed |
| `funded` | success | badge-check | Funded | Funded |
| `pending` | warning | hourglass | Pending | Pending |
| `due_soon` | warning | calendar-clock | Due soon | Distribution soon |
| `failed` | danger | x | Failed | Failed |
| `overdue` | danger | clock-alert | Overdue | Distribution delayed |
| `under_review` | info | eye | Under review | Under review |
| `repaying` | accent | refresh-cw | Repaying | Distributing |
| `draft` / `closed` | neutral | circle-dashed / lock | Draft / Closed | Draft / Closed |

```jsx
<StatusBadge status="overdue" />   // "Distribution delayed" inside a Mudarabah screen
```

- Text is `-ink` on `-soft`, ≥4.5:1 in all four themes.
- Use the `label` override for a more specific word ("Uploaded", "Verified"), keeping the tone that matches its meaning.
