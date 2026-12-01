# EmptyState

What to show when there is nothing yet: an icon in a soft circle, a title, one sentence, and the next action.

**Consumer provides:** `title`; optional `icon`, `description`, `action`, `compact` (inside tables and side panels).

```jsx
<EmptyState icon="briefcase" title="No investments yet" description="Browse open campaigns and start with as little as MVR 500." action={<Button variant="primary">Browse marketplace</Button>} />
```

- Say what will appear here and how to make it appear. No illustrations, no jokes.
- For "no results", offer "Clear filters".
