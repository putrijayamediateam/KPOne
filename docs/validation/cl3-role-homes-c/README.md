# CL3 role homes C: the doctor on My day (29 Nov 2026), updated after Daniel's notes

Updated for `feature/cl3-role-homes-c` head (see #1478): a patient listed under Waiting for me is not repeated in Your next things and there is no Next things tile; the zone and wait chips share one line (and sit under the name at 390 on every row); Urgent is shown once, as a chip, not in the title; the hero fact links are 44 px high at 390. At 390 My routine now follows the Waiting list.

For `feature/cl3-role-homes-c` (stacked on #1458). Sizes: 1440 light, 1440 dark, 390 light. No sideways scroll in any shot.

- `resident_doctor-*`: the real My day for the demo doctor. The demo has no waiting patients, no room chosen and no MMC profile, so the hero shows "No room chosen yet" and "MMC number not set" and there is no Waiting list.
- `resident_doctor-mocked-*`: the same real page with its props rewritten in the browser: a room (Room 2), MMC verified and three waiting patients of the doctor (Red zone, Yellow zone, No triage yet). **Mocked props**; nothing is stored. The "3 Next things" tile and Right now figures in these shots come from the mock.
