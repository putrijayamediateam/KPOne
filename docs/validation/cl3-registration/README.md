# CL3 Registration board: screenshots

Taken on 28 Nov 2026 from `feature/cl3-registration-board` (a5051e9bc). Built assets, served from a task-owned
PostgreSQL 18 database with synthetic `.test` accounts and fictional patients. Signed in as the demo CA at Cheras.

- `registration-board-1440-light.png`: 1440 px, light, first row's details open.
- `registration-board-1440-dark.png`: 1440 px, dark, first row's details open.
- `registration-board-390-light.png`: 390 px, light.

Demo page beside them: `project/Registration.dc.html` in the Clean Look demo artifact.
No console or page errors were recorded while taking them.

## Register visit (create)

Taken on 28 Nov 2026 from `feature/cl3-registration-create` (f9477e18d), with the same setup, after choosing a
synthetic patient.

- `registration-create-1440-light.png`, `registration-create-1440-dark.png`, `registration-create-390-light.png`.

Full-page captures place the sticky "Register visit" bar where the window ended; in use it stays at the bottom of the
screen while the form scrolls.

Added for the coordinator's checks (from c360a75de):

- `registration-create-390-bottom.png`: a 390 x 844 viewport scrolled to the bottom. Below 1024 px the Register bar
  is pinned to the top of the screen, so section 4 and its summary are fully visible.
- `registration-create-1440-panel.png`: Panel coverage chosen (Panel, member reference and Panel note shown; the
  summary reads Coverage: Panel).

## Visit details (show)

From `feature/cl3-registration-show`, a registered synthetic consultation visit, signed in as the demo CA:
`registration-show-1440-light.png`, `registration-show-1440-dark.png`, `registration-show-390-light.png`.

## Board follow-ups

From `feature/cl3-registration-board-followups` (3d092bb6d), with nine synthetic rows (five Registered):
`registration-board-followup-1440-light.png`, `-1440-dark.png`, `-390-light.png`. Only the first next-step button is
filled; doctor names wrap; on phones the pill strip fades at its right edge.

## Rail on visit pages

From `fix/cl3-rail-visit-pages` (d2bd0698b) against `main`: `rail-visit-details-before.png` (Today highlighted),
`rail-visit-details-after.png` (Front desk highlighted), and `rail-home-before.png` / `rail-home-after.png` (Today
highlighted in both).
