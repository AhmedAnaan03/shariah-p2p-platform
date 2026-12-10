# The scheduler raced the demo seeder (8 Dec 2026, PB-69)

**What happened.** `composer run dev` also runs the scheduler, whose every-minute task settles
campaigns whose funding deadline has passed. During `php artisan demo:reset`, the seeder builds
campaigns step by step, back-dating some of them. The scheduler ran in real time on the
half-built demo and closed a campaign the seeder was still pledging to, so the demo came out
different from its script.

**How it was found.** The first real reset after PB-69, with the full development stack running.
The PHP tests could not catch it, because they don't run the scheduler alongside the seeder.

**Fix.** The reset leaves a marker in the file cache while it runs, and every scheduled task
skips while the marker is there (TC-69-M06).

**Lesson.** Background workers share the database with everything else; a long multi-step
write needs either one transaction or a way to tell the workers to stand back.

The same first reset also found two generator bugs: clean credit reports gained an undeclared
facility (TC-69-P29), and two borrowers could share a report number because it was a sum of
character codes; it is a crc32 now (TC-69-P30).

Source: `docs/report-notes/PB-69.md`.
