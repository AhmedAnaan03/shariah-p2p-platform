# Money

Every amount at 28px and larger: tabular figures, a half-size `ink-muted` currency prefix, and a roll to new values on `spring.number`.

**Consumer provides:** `value`; optional `currency` (default from AmanahProvider, `null` to hide), `decimals` (2), `signed`, `compact` (MVR 1.28M), `roll` (default true).

```jsx
<Money value={248350} />               // MVR 248,350.00, rolls when value changes
<Money value={-3456} roll={false} />   // −MVR 3,456.00 with a true minus sign
```

- Screen readers get the final value in `aria-label`, not the animation frames.
- Reduced motion: no roll; the new value appears at once.
- In table cells use `formatMoney()` strings with `tabular-nums`; `Money` is for display figures.
