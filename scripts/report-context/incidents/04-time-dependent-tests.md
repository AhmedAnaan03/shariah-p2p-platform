# Tests that failed only at certain times or dates

**What happened.** Three tests passed for days and then failed with no code change.

1. **A demo test failed between midnight and 5 am in Malé** (PB-67, 7 Dec 2026). The test
   counted funding deadlines in UTC days while the app counts them in Maldives days (UTC+5), so
   for five hours a day the two disagreed by one day.
2. **The demo fingerprint test counted back from the real date** (PB-69, 8 Dec 2026). On 8 Dec,
   two seeded events swapped order and the fingerprint changed.
3. **A random value sometimes equalled the expected one** (PB-32, 2 Dec 2026). A test asserted
   that an income was not 55,000.00, but the factory's random income was sometimes exactly
   55,000, so it failed about once in 106 runs. It failed in CI on that pull request.

**How they were found.** Red runs locally and in CI on unrelated changes.

**Fix.** (1) The test counts deadlines in Malé days, like the app. (2) The test runs on the day it
was recorded (a fixed clock). (3) The test asserts the income is unchanged from its value before
the request instead of comparing with a constant.

**Lesson.** Freeze the clock in any test that touches dates (the PHP tests mostly do, at a fixed
moment in Malé), use the app's own time zone, and never assert against a value a random factory
can produce.

Sources: commit messages of PR #115 (PB-67), #96 (PB-32), and `docs/report-notes/PB-69.md`.
