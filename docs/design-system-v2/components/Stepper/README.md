# Stepper

Numbered steps for multi-step flows (KYC, campaign application), horizontal on desktop, vertical in narrow panels.

**Consumer provides:** `steps` (`label`, optional `description`), `current` (0-based), `orientation`.

**States per step:** done (accent dot with check, connector filled `accent-strong`) · current (ring dot, `aria-current="step"`) · to do (sunken dot, `ink-muted` label).

```jsx
<Stepper current={1} steps={[{ label: 'Personal details' }, { label: 'Identity document' }, { label: 'Proof of address' }, { label: 'Review' }]} />
```

- 3–5 steps. Labels are nouns for the thing collected.
- Connectors fill on `spring.fill` when a step completes.
