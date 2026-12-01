# Alert

An inline message tinted by tone, or a full-width **banner** at the top of a page. `Banner` is `Alert` with `variant="banner"`.

**Consumer provides:** `tone` (`info`, `success`, `warning`, `danger`, `accent`), `title`, `children`; optional `action` (a Button), `onDismiss`, `icon`.

```jsx
<Alert tone="warning" variant="banner" title="Next payment due in 5 days" action={<Button variant="primary">Pay now</Button>}>
  MVR 8,240.00 on 5 December.
</Alert>
```

- One banner per page, above the first tiles. Text is `-ink` on `-soft` (≥4.5:1).
- `accent` tone is for neutral platform notices in the mode's colour ("Shariah mode is on"), not for warnings.
