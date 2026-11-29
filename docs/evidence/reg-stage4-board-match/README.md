# Registration board = demo: screenshots

The real `RegistrationBoardRows.vue` (the Registration board's layout) rendered with Vue's server renderer, the real built
Tailwind CSS and the component's own scoped stylesheet, with four synthetic rows and the first row opened. Inertia is
stubbed (links render as plain anchors). This is not the live page and not a live database.

Rows: a waiting Panel patient with the doctor's room, a long wait, a yellow triage zone and the opened details; a
registered urgent row (Send to waiting); a waiting row marked not ready (Call in to Room 2 disabled); a serving row
(Open visit). 1440, 1280 and 390 px, light and dark.

Allergies are not shown on purpose (owner: doctors only; no list-level read exists yet).

## Live page (added for Daniel, 29 Nov)

`live-registration-1440-open.png` and `live-registration-390-open.png`: the real Registration page (real header, tabs,
filters, side panel, the 10-second refresh running) from the app served against a task-owned PostgreSQL 16 database
(`kpone_regboard_live`, seeded with synthetic staff and patients plus five demo visits), signed in as the Director on
Cheras, light mode, with the longest-waiting row opened. The Director also sees the My branch / All branches toggle from
#1464. The "…" menu button measures 44 x 44 px at both widths. At 390 px the sticky top bar shows in the middle of the
full-page capture; that is how a full-page screenshot renders a sticky bar, not a layout fault.
Demo times were set by hand so the long wait stays inside today; the clinic clock is just after midnight in Kuala Lumpur.
