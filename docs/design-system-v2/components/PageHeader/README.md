# PageHeader

The large page title on the canvas with notifications and the profile chip (name + role) on the right.

**Consumer provides:** `title`; optional `subtitle`, `back` (`label`, `href`), `actions` (one primary button at most), `user` (`name`, `role`, `avatar`), `notifications` (unread count; shows the dot).

```jsx
<PageHeader title="Review queue" subtitle="KYC, campaigns and exceptions waiting on a decision" user={{ name: 'Mariyam Shifa', role: 'Admin · Compliance' }} notifications={4} />
```

- Title in `page-title` (44px; 32px on mobile). One per page. Matches the nav item name.
- The bell and the chip are 56px tiles with `shadow-card`; they press to 0.97.
- On mobile the chip shows the avatar only.
