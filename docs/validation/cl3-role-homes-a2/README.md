# CL3 role homes A2: CA Supervisor desk (29 Nov 2026)

**Updated 29 Nov after Daniel's duplication note:** the approvals count now shows once, in "Approvals on your desk" (with its own "Open Approvals & tasks" link). The strip tile above Right now, the branch card's tile and the Waiting for me block are no longer shown when the desk is. Shots below are the new ones (head 7c5903764 of #1432).

For #1432 (and the desk card from #1428). Sizes: 1440 light, 1440 dark, 390 light. No sideways scroll in any shot.

- `supervisor-desk-full-*`: "Approvals on your desk" with the three new rows populated: Medicine returns to check, Stock count variances to approve, Stock write-offs to approve (one of each, "oldest today"). The strip tile and the Waiting for me block no longer repeat the 3.
- `supervisor-desk-empty-*`: the same page with nothing waiting. The desk card is left out, as is Waiting for me.

How they were made: a throwaway test (not committed) built synthetic records in a disposable test database (a return recorded by a CA, a stock count variance counted and recounted by two others, a write-off proposed by another person) and captured the `desk` and `waiting` page props that the real `MyDayPage` returned for a CA Supervisor. A browser then replayed those two props onto the demo account's My day page. **Everything else on the page (tiles, hero, branch cards) is the demo database's own, so any figure outside the desk card is not tied to the desk's data in these shots.**

Refunds ("Refunds to approve") are not in these shots: a CA Supervisor does not hold the refund approve permission, so that row shows for Finance Officer and Director.
