# Input

A 48px text field with a label above, optional prefix/suffix (MVR, %), hint or error below.

**Consumer provides:** `label` (always visible, never placeholder-only), `value`/`onChange` or `defaultValue`, `hint` or `error`, optional `prefix`, `suffix`, `icon`, `optional`.

**States:** default (1px `control-border`, 3:1) · hover (border `ink-muted`) · focus (border `accent-strong` + 3px `accent` halo) · filled · error (border `danger`, message in `danger-ink` with an icon, `aria-invalid`, message wired by `aria-describedby`) · disabled (sunken, 60%) · read-only (sunken, dashed border).

```jsx
<Input label="Amount" prefix="MVR" inputMode="decimal" className="amn-num" hint="Minimum MVR 500" />
<Input label="ID number" error="ID numbers are a letter and 6 digits." />
```

- Money inputs: `inputMode="decimal"`, tabular figures, format on blur, never block typing.
- Errors say what to do, in one sentence: "This ID expired on 12 March 2026. Upload a current one."
- Placeholders show an example in `ink-subtle`; they never replace the label.
