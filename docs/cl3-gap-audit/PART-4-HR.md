# CL3 gap audit, part 4: HR

Author: Daniel (Lead UI/UX Designer), 29 Nov 2026. Committed by the coordinator. Method as part 3 (text-search leads at 5e688c79d, structural only, nothing seen with data).

| Demo page → real | Structural item not found | Notes |
|---|---|---|
| HrDashboard | "Staff cost · <month>" card; per-branch KPIs (no clock-in/out, approved overtime, leave days); "On leave today" list; "Open roster planner" link | |
| Leave | "Decided this week" list; "Balance now" per request; "Roster on those days" panel with "Open roster" | |
| Payroll | run-steps strip; "Staff pay / Employer pays / Total cost" cards | managers' pay outside KPOne by decision |
| Payslip | "Paid to … ending …" line | |
| StaffClaims | "Who decides" card; "Reverse payment…" action | |
| MyCredentials | separate read-only "My clinician credentials" page with "Where these print" | |
| Memos | "How reading works" card | |
| Sops | "Your acknowledgement" card | |
| Letters | server-side letter preview | |
| OpenShifts | "Locum who asked" block | |
| HrMessages | "What staff can be told" card | |
| LocumPay | "My pay" view | |
| Incidents | "Add an action" sub-section | |
| Attendance and others | role-rules card (cross-cutting) | |
| Credentials, Appraisals, Discipline, LabourCost, JobApplications | none found by name | |

Overall (parts 1-4): remaining gaps are mostly (a) role-rules cards, (b) summary/"Related" cards and cross-links, (c) per-row table actions; figure cards (HR dashboard staff cost, branch KPIs, Branch watch) need server reads.
