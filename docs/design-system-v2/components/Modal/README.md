# Modal

A centred dialog over a blurred scrim that scales in from the button that opened it.

**Consumer provides:** `open`, `onClose`, `title`; optional `description`, `children`, `footer` (Cancel + one primary), `size` (`sm` 400, `md` 520, `lg` 720), `origin` (defaults to the last pointer position).

**States:** entering (scale 0.94 → 1 + fade on `spring.smooth`, scrim fades in with `blur-backdrop`) · open (focus moves into the dialog) · leaving (fast fade + 0.97, `easing-in`).

```jsx
<Modal open={open} onClose={close} title="Confirm investment" description="MVR 5,000.00 into Hulhumalé Fresh Bakery"
  footer={<><Button onClick={close}>Cancel</Button><Button variant="primary" onClick={confirm}>Confirm</Button></>}>…</Modal>
```

- Escape and scrim click close it; return focus to the trigger; trap focus while open.
- Use for confirmations and short focused tasks. Long forms go on a page; filters go in a Sheet.
- Reduced motion: fade only.
