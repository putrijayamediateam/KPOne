# Registration board = demo: screenshots

The real `RegistrationBoardRows.vue` (the Registration board's layout) rendered with Vue's server renderer, the real built
Tailwind CSS and the component's own scoped stylesheet, with four synthetic rows and the first row opened. Inertia is
stubbed (links render as plain anchors). This is not the live page and not a live database.

Rows: a waiting Panel patient with the doctor's room, a long wait, a yellow triage zone and the opened details; a
registered urgent row (Send to waiting); a waiting row marked not ready (Call in to Room 2 disabled); a serving row
(Open visit). 1440, 1280 and 390 px, light and dark.

Allergies are not shown on purpose (owner: doctors only; no list-level read exists yet).
