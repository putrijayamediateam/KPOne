# HR-A (self-service and HR hub): Clean Look Stage 2 and 3 notes

Written 28 Nov 2026 by the HR-A session (Liyana, Lead; Suresh, Reviewer; Hui Min, designer). Frontend only: no PHP,
route, payload, permission, migration or money change was made in any PR below. Screenshots are on
`validation/cl3-hr-shots` (`docs/clean-look-stage3/hr-a-shots/`). Synthetic data only.

## PRs

| PR | Page | What |
|---|---|---|
| #1266 | Dashboard, Attendance, Claims, Leave, Memos, Open shifts | Stage 2: figures, link colour, table headers, 10 px field radius, page frame |
| #1302 | Attendance confirmation (DOC-05) | PageHeader and standard frame; the paper preview stays white (PRINT-1) |
| #1311 | Leave, Approvals | list + open request beside it; Approve filled, Reject outline; tab edge fade |
| #1319 | Staff claims, Approvals | same pattern; Approve filled |
| #1341 | Open shifts (HR) | shift list + open shift beside it |
| #1350, #1371 | Memos | list + open memo; Write a memo filled; Withdraw plain outline; even buttons at 390 |
| #1366, #1385 | SOPs | same as Memos |
| #1377 | Attendance clock page | two columns; Clock in / Clock out on Me filled |
| #1382 | HR dashboard | branches side by side from 1280 px; button wraps inside the card at 390 |
| #1394, #1397 | Roster | Week / Month pill control; one controls row; ring on the selected chip; Clock in on Me filled; Discard draft plain outline with a dialog that names the branch and week |
| #1402 | Letters, Issued | list + open letter beside it; Void plain outline |
| #1404 | Appraisals, Cycles | cycles and the open cycle's people side by side |

## Rules applied (owner and Daniel)
- One filled button per view; row actions outline. HR "never red": Withdraw, Void and Discard draft are plain outline buttons; the
  confirm dialog keeps its destructive confirm button and names the item. The "…" menu's Void item on Letters keeps its
  existing destructive item style (pinned by a test; logged for the owner).
- A list + detail layout is only built when the detail is already in the page's props (browser-only selection).

## Not changed, and why
- Payslip: white A4 print page (PRINT-1). Credentials: another session. MyCredentials: the demo board is the clinician-credentials
  dialog, outside HR. Records, Payroll, Payroll run, Staff file: the other HR session.
- Roster planner grid, month calendar and station views: looked right with seeded data; no structural change.

## Demo vs KPOne for the six pages not restyled (for the owner to choose after Monday)

Each item is marked **layout only** (could be done from data the page already has) or **needs server data** (the demo shows
data or a behaviour KPOne's props do not carry, so it would be a PHP / payload change and is off limits without a decision).
I read the demo boards' structure and KPOne's code; these pages were seen with empty data only, so treat the first column of
each list as a reading of the code, to be confirmed with data.

### Incidents
- Demo: left "Reports" list, middle report detail (kind, status, "Add an action"), right "Report an incident" form. KPOne: a
  list whose rows open `/hr/incidents/{id}`; reporting is a sheet.
- Report detail beside the list: **needs server data** (detail is on its own page).
- "Report an incident" as a right-hand column instead of a sheet: **layout only**.
- Summary strip / expanding panel: **needs server data** (counts the page does not receive).

### Discipline
- Demo: left "Cases" list, case detail (person, outcome, "What KPOne will not do"), "Open a case" column. KPOne: case list
  linking to `/hr/discipline/{id}`.
- Case detail beside the list: **needs server data**.
- "Open a case" column instead of a sheet: **layout only**.
- "What KPOne will not do" notice block: **layout only** if the wording already exists on the case page (not checked).

### Job applications
- Demo: Steps list, applicant list with a selected-applicant panel and a "Phone screening checklist". KPOne: 2,030-line page
  with Applications, Talent pool, Positions and Settings tabs, filters and applicant dialogs.
- Steps as a left list instead of the Step select: **layout only**.
- Selected-applicant panel beside the list: **needs server data** unless the list rows already carry the applicant's detail
  (not fully inspected; check before deciding).
- Phone screening checklist as an inline panel: **needs server data** (checklist state is loaded per applicant).

### Messages
- Demo: two columns, "Sent messages" with "Channel settings" and "What staff can be told" in the right column. KPOne: tabs My
  messages, Settings and Sent with stacked cards.
- Sent list + channel settings side by side: **layout only** (both are on the page).
- "What staff can be told" (templates) in the right column: **layout only** (templates are already in props).

### Locum pay
- Demo: two columns, Statements and Rates, "My pay" and a statement panel beside the list. KPOne: a list of locums with Open
  statement, which opens the statement in a sheet; Rates as cards.
- Statements and Rates side by side: **layout only**.
- Statement inline beside the list instead of a sheet: **needs server data in practice** (the statement is requested when a
  locum is opened) and it changes behaviour, so it needs a decision.

### Labour cost
- Demo: "Labour cost by branch" table with a "What counts" explanation, month control. KPOne: the same table (cards below
  1024 px), the month select, the estimate badge and the notes.
- Everything shown in the demo is already on the page; any remaining difference is spacing or order: **layout only**, and none
  was found with empty data. Check again once a pay run is approved.

## Demo-only on every page (not built)
Summary strips with expanding panels, ⌘K search, and the "View as" role switcher.
