# CL3 role homes A2: CA Supervisor desk (29 Nov 2026)

For #1432 (and the desk card from #1428). Sizes: 1440 light, 1440 dark, 390 light. No sideways scroll in any shot.

- `supervisor-desk-full-*`: "Approvals on your desk" with the three new rows populated: Medicine returns to check, Stock count variances to approve, Stock write-offs to approve (one of each, "oldest today"). The Waiting for me block below shows the same 3.
- `supervisor-desk-empty-*`: the same page with nothing waiting. The desk card is left out, as is Waiting for me.

How they were made: a throwaway test (not committed) built synthetic records in a disposable test database (a return recorded by a CA, a stock count variance counted and recounted by two others, a write-off proposed by another person) and captured the `desk` and `waiting` page props that the real `MyDayPage` returned for a CA Supervisor. A browser then replayed those two props onto the demo account's My day page. **Everything else on the page (tiles, hero, branch cards) is the demo database's own, so the "3 waiting for my approval" tile in the branch card and the desk figures come from different data and need not agree in these shots.**

Refunds ("Refunds to approve") are not in these shots: a CA Supervisor does not hold the refund approve permission, so that row shows for Finance Officer and Director.
