# CL3 Dashboard and Insights shots (evidence only)

PRs on `feature/cl3-homes-dashboard` (head `eb111247b`) and `feature/cl3-homes-insights`. The demo Director's `/dashboard`, `/insights/today` and `/insights/overview` on a task-owned PostgreSQL 18 database (synthetic data, so the figures are 0), at 1440 light, 1440 dark and 390 light, with no sideways scroll (measured). Taken from a build holding both branches' changes.

- Dashboard: sentence-case 17/600 group titles instead of the small all-caps labels, `shadow-card` cards with the ring token for focus (no hardcoded pink), a 26/30 title, 13 px muted lines.
- Insights: the report tabs are the demo's pill segmented control (muted track, selected pill on a card with a shadow, 44 px targets below 1024 px), and the all-caps eyebrow is sentence case. No Insights figure, label or metric changed.

Still Classic in the Insights pages: the all-caps table column headers come from the shared table component, which is outside this area.
