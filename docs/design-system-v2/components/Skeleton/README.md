# Skeleton

Placeholder blocks with a gentle shimmer while data loads.

**Consumer provides:** `width`, `height`, optional `radius`, `circle`, or `lines` (paragraph, last line 60%).

```jsx
<Skeleton width="70%" height={32} radius={10} />
<Skeleton lines={3} />
```

- Mirror the real layout (same heights and positions) so nothing jumps when content arrives.
- Delay showing it by 150ms; cross-fade to content over `duration-fast`.
- Reduced motion: static blocks, no shimmer. Skeletons are `aria-hidden`; announce loading on the region (`aria-busy`).
