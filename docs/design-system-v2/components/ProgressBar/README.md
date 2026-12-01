# ProgressBar

An 8px rounded track with a fill that grows on first view, with an optional label and value.

**Consumer provides:** `value`, `max` (100); optional `label`, `valueLabel` (replaces the % text), `tone` (`accent`, `success`, `warning`), `size` (`sm` 6px, `md` 8px, `lg` 12px).

```jsx
<ProgressBar label="Repaid" value={82400} max={247200} />
```

- `role="progressbar"` with `aria-valuenow/max`.
- Use for completion of a known total. For time-based progress use Stepper; for loading use Skeleton.
