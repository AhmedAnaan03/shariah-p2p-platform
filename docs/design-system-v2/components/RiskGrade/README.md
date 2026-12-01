# RiskGrade

The A–E risk grade as a letter chip plus a 1–5 bar meter, so grades are distinguishable without colour.

**Consumer provides:** `grade` (`A`–`E`); optional `size` (`sm` in tables, `md`, `lg` in explanations) and `showLabel` ("Moderate risk").

```jsx
<RiskGrade grade="C" showLabel />
```

- Colours `risk-a` (teal) … `risk-e` (red) are marks at 3:1; the letter is always `ink` on the grade's `-soft` ground.
- `aria-label` reads "Risk grade C: Moderate risk".
- A grade describes risk; never pair it with words like "safe".
