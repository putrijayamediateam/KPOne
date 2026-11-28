# CL3 homes shots (evidence only)

## My day (PR on `feature/cl3-homes-my-day`, head `963391d06`)

The demo CA account's My day on a task-owned PostgreSQL 18 database (synthetic data), at 1440 light, 1440 dark and 390 light, with no sideways scroll (measured).

- `my-day-populated-*`: **mocked props.** The demo data has no approvals, next things or due credentials, so Playwright rewrote the page's Inertia JSON in the browser to show every block. The server and database are untouched; numbers and names are invented.
- `my-day-zero-*`: all counts at 0 (blocks that need data are absent).
- `demo-HomeCA-1440.png`: the demo's HomeCA page rendered in the artifact viewer **without its data** (the `{{...}}` placeholders are unfilled, because the demo's shell supplies the data). It shows the layout only: greeting card spanning two columns beside My routine, Right now across the row, Your next things (two columns) beside My week, then For you.

Differences from the demo that remain: the demo's hero card has a gradient, shift progress bar and board links; Right now has a large "waiting" figure and a "waiting longest first" list; My week has a leave balance. Those need data or markup KPOne's My day does not have, so they are listed as demo-only in the PR.
