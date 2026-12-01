# Icon

The Lucide icon subset used by the components, drawn at 1.75 stroke in `currentColor`.

**Consumer provides:** `name`; optional `size` (default 20), `strokeWidth`, `title` (only when the icon is the only content and has no visible label).

```jsx
<Icon name="calendar-clock" size={16} />
```

- In the app, use `lucide-react` with `strokeWidth={1.75}`; names match.
- Icons inherit text colour; status icons take the pill's `-ink` colour, standalone marks the 3:1 tone (`success`, `danger`…).
