# CL3 role homes B: CA items on My day (29 Nov 2026)

For `feature/cl3-role-homes-b` (stacked on #1432). Sizes: 1440 light, 1440 dark, 390 light. No sideways scroll in any shot.

- `ca-*`, `ca_supervisor-*`, `resident_doctor-*`: the real My day for the demo accounts. Hero pills now read Registration board, Queue board and My attendance, each with an arrow, per permission; the live line under the cards replaces the manual Refresh. The demo has nothing to read, no expiring credential, no waiting claim and no leave entitlement, so For you is left out and the leave tile says "Not set up yet" without Apply.
- `ca-mocked-*`: the same real page with its props rewritten in the browser to show For you (SOPs and memos to read, a credential expiring, a claim waiting) and the leave tile with "Annual leave: 12 days left" and Apply. **Mocked props**; nothing is stored.
