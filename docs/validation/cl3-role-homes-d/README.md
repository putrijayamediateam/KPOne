# CL3 role homes D: Branch money and targets on the CA Supervisor's My day (29 Nov 2026)

For `feature/cl3-role-homes-d` (stacked on #1478). Sizes: 1440 light, 1440 dark, 390 light. No sideways scroll in any shot.

- `ca_supervisor-*`: the real My day for the demo CA Supervisor. The demo has no cash counts, nothing below its reorder level and nothing expiring, so the card reads "No difference", 0 and 0.
- `ca_supervisor-mocked-*`: the same real page with the card's props rewritten in the browser ("RM 12.50 short" with 2 days with a difference and 1 day not counted, 7 items below reorder level, 3 batches expiring within 90 days). **Mocked props**; nothing is stored. A shortfall and any count above 0 use the amber text.

No sales target is shown: the only page with a branch target needs `sales_targets.manage.organisation`, which a Supervisor does not hold.
