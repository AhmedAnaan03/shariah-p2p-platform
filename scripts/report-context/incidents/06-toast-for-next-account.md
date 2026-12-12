# A toast stayed on screen for the next account (8 Dec 2026, PB-69 hand-test)

**What happened.** Toasts (short confirmation messages) live in `AppRoot`, which Inertia keeps
from page to page. Signing out is an Inertia visit, so a toast shown to one user stayed on screen
after sign-out, and the next person to sign in on that browser saw it. A toast can name an amount
or a request, so this was a privacy bug, not just a visual one.

**How it was found.** By the developer, hand-testing PR #117 before merging.

**Fix.** Toasts belong to the signed-in user: `ToastProvider` takes the user's id as its `owner`
and empties the list in the same render in which the owner changes, with no exit animation. That
covers sign-out, a different user signing in, an expired session and a suspended account sent to
the sign-in page. On the server, sign-in now also drops a message queued before it. Nothing about
toasts is kept in `localStorage` or `sessionStorage`. `npm run check:toasts` plays it in a real
browser; 4 of its checks fail on the old build and all pass now.

**Lesson.** State that survives navigation in a single-page app also survives a change of user,
unless it is tied to the user explicitly.

Source: `docs/report-notes/PB-69.md` ("Hand-test fixes").
