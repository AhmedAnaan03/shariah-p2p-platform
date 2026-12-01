# Button

A pill-shaped action that presses to 0.97 on a spring; `primary` is the one accent action per view.

**Consumer provides:** a verb-first label (`children`), `onClick` or `type="submit"`, optionally `icon` / `iconRight` (Lucide names), `loading`, `disabled`.

| Variant | Use |
|---|---|
| `primary` | The single thing the view is for: Invest, Pay now, Continue. `accent` fill, `on-accent` label. At most one per view. |
| `secondary` (default) | Everything else: Save for later, Filters. `surface-sunken` fill. |
| `outline` | Secondary actions on a sunken ground (upload boxes). 1px `control-border`. |
| `ghost` | Back, Cancel, Reject inside a group. No fill until hover. |
| `danger` | Irreversible confirmation in a modal only (Reject application). `danger` fill, `on-danger` label. |
| `icon` | Square/round icon-only button. **Must** have `aria-label`. |

**States:** default · hover (fill steps up one surface) · pressed (`scale-press` 0.97, `spring.press`) · focus (2px `focus-ring`, 2px offset) · loading (spinner replaces the icon, `aria-busy`, label kept so width does not jump) · disabled (45% opacity, `not-allowed`).

**Sizes:** `sm` 36px · `md` 44px · `lg` 52px (hero CTA, full-width on mobile).

```jsx
<Button variant="primary" iconRight="chevron-right">Continue</Button>
<Button loading>Saving</Button>
<Button variant="icon" icon="ellipsis-vertical" aria-label="Row actions" />
```

- Do: sentence case, a verb that names the outcome ("Invest capital", not "Submit").
- Don't: two primary buttons side by side; white text on `accent`; icon-only without a label.
- Reduced motion: no scale on press; colour change remains.
