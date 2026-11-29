# CL3 role homes D: Branch money and stock on the CA Supervisor's My day (29 Nov 2026), updated after Daniel's notes

Updated for #1484 (head f21a7fae1): the card is now "Branch money and stock" (no target is shown); amber figures carry a word ("7 items", "3 batches"); the cash row says "this month"; the stock figure is "Items to order" (at or below reorder level and not already on order) and Branch watch no longer has its own Low stock figure.

For `feature/cl3-role-homes-d` (stacked on #1478). Sizes: 1440 light, 1440 dark, 390 light. No sideways scroll in any shot.

- `ca_supervisor-*`: the real My day for the demo CA Supervisor. The demo has no cash counts, nothing below its reorder level and nothing expiring, so the card reads "No difference", "0 items" and "0 batches".
- `ca_supervisor-mocked-*`: the same real page with the card's props rewritten in the browser ("RM 12.50 short" with 2 days with a difference and 1 day not counted, 7 items to order, 3 batches expiring within 90 days). **Mocked props**; nothing is stored. A shortfall and any count above 0 use the amber text.

No sales target is shown: the only page with a branch target needs `sales_targets.manage.organisation`, which a Supervisor does not hold.
