# RiskExplanation

Why a campaign got its grade: the grade, a one-sentence summary, the A–E scale with the current step raised, and factor rows with impact icons.

**Consumer provides:** `grade`, `summary`, `factors` (`label`, `value`, `impact`: `positive` | `neutral` | `negative`, optional `note`), optional `updated` date.

```jsx
<RiskExplanation grade="C" updated="18 Nov 2026" summary="Steady sales; depends on tourism-season demand."
  factors={[{ label: 'Trading history', value: '6 years', impact: 'positive' }, { label: 'Revenue concentration', value: '41%', impact: 'negative' }]} />
```

- 3–5 factors. Each impact has its own icon (check, dash, warning), not just colour.
- The footer sentence "Grades describe risk; they do not promise an outcome." is part of the component when `updated` is set.
- In Mudarabah context, avoid debt factors (debt service cover); use capital and profit factors.
