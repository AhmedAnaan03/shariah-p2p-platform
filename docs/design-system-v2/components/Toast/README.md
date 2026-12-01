# Toast

A short confirmation or error that slides in at the bottom right and leaves on its own.

**Consumer provides:** via `useToast().toast({ tone, title, description, action, duration })` inside `ToastProvider`; or render `<Toast>` directly.

**Tones:** `success` · `info` · `warning` · `danger` (danger uses `role="alert"`, others `status`). The tone shows as a coloured icon on a `surface-raised` card, plus the title word.

```jsx
const { toast } = useToast();
toast({ tone: 'success', title: 'Investment confirmed', description: 'MVR 5,000.00 in Addu Dive Co.' });
```

- At most 3 visible; 5s by default; pause on hover. Errors that need action belong in an Alert, not a toast.
- Enters y 16px → 0 on `spring.smooth`; leaves x +12px fast. Reduced motion: fade.
