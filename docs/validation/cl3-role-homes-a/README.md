# CL3 role homes A: shots of My day (29 Nov 2026)

Branch `feature/cl3-role-homes-a`. Sizes: 1440 light, 1440 dark, 390 light. No sideways scroll in any shot.

- `ca-*`, `ca_supervisor-*`, `resident_doctor-*`: the real My day page for the demo accounts (Puchong, Sungai Besi, Cheras), synthetic data from a task-owned database. The demo has no visits and no approvals, so the figures are 0 and the Approvals on your desk card is correctly left out.
- `ca_supervisor-mocked-*`: the same real page with its page props rewritten in the browser (42 patients today against 37, average wait 18 min, three approval sources, low stock 5, staff on shift 9, not ready 2). **Mocked props**, only to show the populated look; nothing is stored.

Known layout note: when "Your next things" is empty or short, the left column shows white space beside the taller "<Branch> today" card at 1440.
