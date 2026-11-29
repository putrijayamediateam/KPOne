# CL3 role homes F: the Panel Officer's My day (29 Nov 2026)

For `feature/cl3-role-homes-f` (stacked on #1487). Sizes: 1440 light, 1440 dark, 390 light. No sideways scroll in any shot.

- `panel_officer-*`: the real My day for the demo Panel Officer. The demo has no Panel claims, so Panel work reads 0, 0 and 0, the Panel figures read RM 0.00, and the price changes waiting read 0.
- `panel_officer-mocked-*`: the same real page with its `panelHome` props rewritten in the browser (6 to claim, 3 overdue, 2 to follow up; RM 4,250.00 waiting for a decision with RM 1,480.00 over 90 days; RM 9,120.50 accepted, not paid yet; RM 1,960.00 not claimed yet; 2 price changes waiting). **Mocked props**; nothing is stored. A PHP test builds real claims (one submitted, one prepared) and checks the figures the server returns.
