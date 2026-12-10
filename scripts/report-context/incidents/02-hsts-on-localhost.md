# HSTS would have locked localhost onto HTTPS (7 Dec 2026, PB-44 and PB-45)

**What happened.** PB-44 added security headers, including Strict-Transport-Security (HSTS) on
HTTPS responses, and an HTTPS demo on `https://localhost:8443` for the viva. HSTS tells a browser
to use only HTTPS for that host, for a year, and browsers apply it to every port of the host. One
visit to the HTTPS demo would therefore have forced `http://localhost:8000` (the app used for
development and UAT) onto HTTPS too, where nothing answers, until the browser's HSTS entry was
cleared by hand.

**How it was found.** Before UAT, while setting up the HTTPS demo for the viva; it was fixed in
the same change as the final Safari pass of PB-45 and the `USE_BUILT_ASSETS` switch for UAT.

**Fix.** HSTS is never sent for `localhost`, a `*.localhost` name or an IP address, by the app or
by the HTTPS demo proxy (browsers ignore HSTS from an IP address anyway). Only a real host name
over HTTPS gets it. Tests TC-44-05 and TC-44-20 cover both sides.

**Lesson.** A security header that is right in production can break the development machine;
"secure by default" needs an explicit rule for local hosts, and a test for it.

Sources: `docs/decisions.md` (7 Dec 2026), `docs/report-notes/PB-44.md`.
