# The development database was wiped twice (5 Dec 2026, PB-65)

**What happened.** While building PB-65, the AI agent working on the code wiped the development
database `shariah_p2p` twice.

1. It ran `php artisan migrate:fresh --env=testing`, assuming `--env=testing` meant the testing
   database. There was no `.env.testing`, so Laravel fell back to `.env` and reset the
   development database: the schema came back, every row was gone.
2. While testing the new guard against this, an in-process test pointed the connection at
   another database name and called `db:wipe`. The guard listened to Laravel's
   `CommandStarting` event, which Laravel never fires while `APP_ENV` is `testing`, so the wipe
   ran and dropped every table. The test still passed: PHPUnit's own failure exception extends
   `RuntimeException`, and the test caught that type.

**How it was found.** Straight after each command (the account was written up the same day in
`docs/decisions.md`).

**Impact.** Only generated demo data was lost; `php artisan demo:reset` rebuilt it.

**Fix.**
- A git-ignored `.env.testing` (with a committed `.env.testing.example`) that points at
  `shariah_p2p_testing`, so `--env=testing` can no longer reach the development database.
- `App\Support\DestructiveCommandGuard`: Laravel's own `Prohibitable` switch on `migrate:fresh`,
  `migrate:refresh`, `migrate:reset`, `db:wipe` and `db:seed`. Each command checks it in
  `handle()`, before connecting, however it is started. Any database not named `*_testing` is
  refused: always in the testing environment, and without `--force` elsewhere. `demo:reset`
  lifts it only after its own confirmation.
- The guard's tests run `php artisan` as a separate process against a database the app's user
  cannot reach, so a broken guard fails with "access denied" instead of wiping anything.

**Lesson.** Test a guard through the same entry point the dangerous command uses, against a
target it cannot harm, and never catch a broad exception type in a test that also calls
`fail()`. A wrong assumption about configuration is fixed in the configuration and in code
that refuses, not by remembering to be careful.

Sources: `docs/decisions.md` (5 Dec 2026), `docs/report-notes/PB-65.md`.
