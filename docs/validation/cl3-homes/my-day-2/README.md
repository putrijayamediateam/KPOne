# CL3 My day follow-up shots (evidence only)

PR on `feature/cl3-homes-my-day-2` (stacked on #1305). The demo CA account's My day on a task-owned PostgreSQL 18 database (synthetic data), at 1440 light, 1440 dark and 390 light, no sideways scroll (measured).

- `my-day2-populated-*`: **mocked props**, as in round 1 (approvals, next things, credentials, a clocked-in shift of 44% so the shift bar shows). Playwright rewrote the page's Inertia JSON in the browser; the server and database are untouched and the numbers and names are invented.
- `my-day2-zero-*`: all counts at 0 and no shift data (no shift bar, no tiles, no waiting list).

What changed: the hero card (greeting, live dot and date line, the clock card, the shift bar when the page has rostered minutes, three quick-link pills from the shortcuts); Right now with large figures and "Waiting, longest first" from the waiting rows already on the page; This week beside Your next things; Waiting for me moved down; at 390 Right now and Your next things come before My routine.
