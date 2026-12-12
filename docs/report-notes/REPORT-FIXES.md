# Fixes from the report screenshots and the PB-56 run (10 Dec 2026, PR #125)

No backlog item: small bugs seen while reviewing the final report screenshots at full size, and
one found by the full accessibility and layout run (PB-56) at 820 px (incidents note "Smaller
incidents"), fixed before the screenshots were taken again.

## What was built

- **Error pages in the design system.** 403, 404, 419 (an expired page), 500 and 503 were
  Laravel's bare pages. They are now one Inertia page, `ErrorPage`: inside the portal (rail,
  header, search) for someone signed in, and in the sign-in pages' frame for a guest, with a
  plain title, a one-sentence message and one link back (the portal's overview, the home page,
  or for 419 the page the form was sent from). The status code is kept.
- **"MMA credit report"** on the upload actions: the label was lowercased for use inside a
  sentence ("Remove mMA credit report"). `lowerFirst()` now leaves a word written in capitals.
- **"Date of birth matches the application."** The identity checks wrote "The {label} matches",
  which gave "The Date of birth" and "The National ID".
- **A conventional campaign's yearly rate once.** Its projected return is its interest rate,
  which is already its only term, so the investor's Terms card listed "Interest rate" twice.
- **Shariah rules version 1 dated when the demo platform opened** (500 days back, when the
  administrators joined), not the day `demo:reset` ran. Its migration inserts it with the build
  time; the demo story now sets the history.
- **A short portal page on a phone started 250 px down.** The portal grid's empty rail row (the
  rail is fixed to the bottom on a phone) took half the spare height. `content-start` keeps the
  rows at their own height.
- **The page title on a tablet.** From 768 px the portal header put the title and the chips
  (Shariah mode, search, bell, settings, account) on one row, which only fits from about 1280 px.
  Between 768 and 1279 px the title was squeezed to nothing and the page scrolled sideways by up
  to 49 px, on 70 pages. The development checks ran at 1440 and 390 px only; the PB-56 layout pass
  at 820 px found it. The chips now have their own row until 1280 px, and the account chip shows
  the name from 1024 px.

## Key files

| File | What |
|---|---|
| `web/app/Support/ErrorPages.php` | Which statuses get the page, its wording and link, and what is left to Laravel |
| `web/app/Providers/AppServiceProvider.php` | `Inertia::handleExceptionsUsing(...)` registers it |
| `web/routes/web.php` | `/dev/errors/{419,500,503}` (local only), so the accessibility check can reach those pages |
| `web/resources/js/pages/ErrorPage.jsx`, `web/resources/js/app.jsx` | The page, and the layout chosen from `auth.user` |
| `web/resources/js/lib/format.js` (`lowerFirst`), `web/resources/js/lib/campaigns.js` (`termRows`) | The two wording fixes, as tested functions |
| `web/app/Services/CreditReportChecker.php`, `web/database/seeders/Demo/Story.php`, `web/resources/js/components/PortalLayout.jsx` | The check wording, the rules date, the phone layout |
| `web/resources/js/components/PageHeader.jsx` | The header's rows: one from 1280 px, two below |
| `web/scripts/screenshots.mjs` | The error pages in the accessibility check (each must answer with its status and show its link back); `--axe-json` for the PB-56 evidence |

## Design decisions and alternatives

- **Inertia's exception hook, not Blade error views.** Blade views (`resources/views/errors/404.blade.php`)
  can't use the React components or the portal shell, so they would copy the design system by
  hand. The Inertia page reuses `PortalLayout` and `AuthLayout` as they are.
- **What stays Laravel's:** a JSON request keeps its JSON error (the palette's search and the
  uploads read it); on a developer's machine an unexpected exception keeps its stack trace; and
  if the page itself can't be built (the database is down, say) Laravel's plain page is used,
  which still carries the CSP nonce (TC-44-17).
- **The session for an unknown address, not a catch-all route.** An address that matches no
  route never reaches the web middleware, so nothing has read the session and a signed-in user
  would get the guest page. A catch-all `Route::fallback` was tried first and broke three tests:
  `ReturnUrl` and `IntendedUrl` treat "a route matches" as "this is a page of the app", so it
  would have accepted any path on this site as a `return_to`, page or not; `GET /logout` became 404 instead of 405; and
  an unknown `PATCH` became 405. Instead, `ErrorPages` runs just the session part of the web
  middleware (cookies, session) for that one page.
- **Fix at the source.** `lowerFirst()` and `termRows()` are plain functions with table tests,
  instead of special cases in the pages.

## Code excerpt

```php
public static function respond(ExceptionResponse $error): ?Response
{
    $status = $error->statusCode();
    $request = $error->request;

    if (! isset(self::PAGES[$status]) || $request->expectsJson()) {
        return null;
    }
    if (config('app.debug') && ! $error->exception instanceof HttpExceptionInterface) {
        return null;
    }

    $page = fn (Request $request) => $error->render('ErrorPage', self::props($status, $request))->withSharedData()->toResponse($request);

    try {
        if ($request->route() === null && ! $request->hasSession()) {
            return (new Pipeline(app()))->send($request)->through(self::SESSION)->then($page);
        }

        return $page($request);
    } catch (Throwable $e) {
        report($e);

        return null;
    }
}
```

Returning `null` hands the response back to Laravel unchanged. `withSharedData()` runs the
Inertia middleware's `share()`, so the page has the signed-in user and theme even for an error
raised before that middleware ran (a 419 from the CSRF check, say). When no route matched, the
`Pipeline` first runs the three session middleware, so `share()` can see who is signed in.

## Unit tests

`ErrorPagesTest` (PHP):

| TC No | Input | Expected output | Actual output | Result |
|---|---|---|---|---|
| TC-ERR-01 | A guest opens `/no-such-page` | 404, `ErrorPage`, no user, "Go to the home page" | As expected | Pass |
| TC-ERR-02 | A signed-in Individual opens `/individual/no-such-page` | 404, their portal, "Go to your overview" → `/individual` | As expected | Pass |
| TC-ERR-03 | An Individual opens `/admin` | 403, "You can’t open this page", in their portal | As expected | Pass |
| TC-ERR-04 | Each of 403, 404, 419, 500, 503 | Its own status, title, message and a link | As expected | Pass |
| TC-ERR-05 | An Inertia visit to an unknown address | 404 with the `ErrorPage` component | As expected | Pass |
| TC-ERR-06 | A 419 with a Referer on this site, then on another site | Back to that page; to the home page for another site | As expected | Pass |
| TC-ERR-07 | An unexpected exception, debug off | 500 page, without the exception's message | As expected | Pass |
| TC-ERR-08 | An unexpected exception, debug on | Laravel's debug page with the message | As expected | Pass |
| TC-ERR-09 | A JSON request to an unknown address | JSON `{message}`, no page | As expected | Pass |
| TC-ERR-10 | A 429 | Laravel's plain page | As expected | Pass |
| TC-ERR-11 | Every error title and message | Never "interest" or "guaranteed" | As expected | Pass |

The wording fixes (PHP and Vitest):

| TC No | Input | Expected output | Actual output | Result |
|---|---|---|---|---|
| TC-69-U35 | A report whose details all match the application | "Date of birth matches the application.", "National ID matches the application."; no detail has "The" before a capital | As expected | Pass |
| `lowerFirst` | `null`, `''` | `''` | As expected | Pass |
| `lowerFirst` | "MMA credit report", "ID card (front)", "KYC" | Unchanged | As expected | Pass |
| `lowerFirst` | "Salary slip", "Business registration certificate", "A" | "salary slip", "business registration certificate", "a" | As expected | Pass |
| `termRows` | Conventional terms ["Interest rate", "9.0% a year"] and the same projected return | One row | As expected | Pass |
| `termRows` | Murabahah terms and an "Expected markup" projected return | The terms, then the projected return | As expected | Pass |
| `termRows` | Same label, different value | Both rows | As expected | Pass |
| `termRows` | No terms | Only the projected return | As expected | Pass |
| TC-R1-H07 | The header's classes | One row only from `bp-xl`; the chips to the right from `bp-md`; the account name from `bp-lg` | As expected | Pass |
| PB-56 layout pass | Every page at 820 px in four themes | No sideways scroll, no text in a 0 px box (812 failures before the fix) | As expected | Pass |
| DemoSeedTest | The seeded demo | Version 1 dated before the first submitted request and before version 2 | As expected | Pass |
