# CL3 shots from the Patients & Registration session (Nurul), synthetic .test data only

- `registration-board/`: branch `feature/cl3-registration-board-nurul` (Registration board in the demo layout, with one row expanded). 1440 light, 1440 dark and 390 light.
- `patient-board/`: branch `feature/cl3-patient-board` @ 922d4efd (on top of #1345): the Queue board as a resident doctor, at 1440 light, 1280 light, 1440 dark and 390 light. Registration uses the #1345 rows layout, so it is not shown here.

Demo for comparison: https://claude.ai/artifact/KUkn7hc8xW9k2REtRUCFbG (project/Registration.dc.html). It could not be rendered locally.
Data: task-owned PostgreSQL 18.7 (kpone_cl3_reg_test), fictional patients "Test Patient ..." and staff "Dr Synthetic Alpha/Beta".
