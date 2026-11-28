# CL3 My day, narrow-phone fixes (evidence only)

PR on `feature/cl3-homes-my-day-3` (stacked on `feature/cl3-homes-my-day-2`, which is stacked on #1305). The demo CA account's My day at 1440 light, 1440 dark and 390 light on a task-owned PostgreSQL 18 database (synthetic data), no sideways scroll (measured).

- `my-day3-populated-*`: **mocked props**, as in the earlier rounds.
- At 390 the last count tile ("Credentials due") spans the row, and the "Waiting long" chip sits under the name instead of wrapping the name mid-word, in both Right now's waiting list and Your next things.
