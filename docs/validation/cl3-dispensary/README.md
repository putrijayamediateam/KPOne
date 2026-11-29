# Clean Look Stage 3: Dispensary case page (synthetic data)

Code head: `f558ca49` on `feature/cl3-dispensary-case`. Evidence only; not for merge. 1440 light, 1440 dark and 390
light, deviceScaleFactor 2. Task-owned PostgreSQL 18.7 database `kpone_cl3_shots`, seeded through the real services
(consultation case with five medicines: saved, edited by the CA, unsaved, and added by the CA; a second case waiting
for the doctor's check).

- `case-ca-*`: the CA's case page (dispensing).
- `case-doctor-view-*`: the Resident Doctor's view-only case page.

Demo page to compare: `project/PharmacyCase.dc.html` in demo artifact `KUkn7hc8xW9k2REtRUCFbG`.

Matched to the demo: back link and status pill in the header; patient card with round initials and divided rows;
the prominent scan bar with the checked count; the Medicines card with its own header and add action; the Services
header with its add action; Start or Complete as the one filled button below the actions card.

Demo-only (owner kept the current wording, 28 Nov): title "Dispensary case" (ours "Dispensary") and the "Case · queue
name" subtitle; "Summary" (ours "This dispensary"); a "Patient" actions card (ours "Actions"); "Print labels (n)" in
the actions card (ours "Print all labels" in the header); "Complete dispensing" (ours "Complete Dispensary"); the
demo's "Doctor ordered beside what you give" subtitle; the demo's age and Pays facts (not in the page data); the
"Helpful info" panel.

Overflow 0 px and no console errors at every width (measurements.txt).

`case-ca-390-light-sticky.png`: Daniel's fix, the main action as a bar fixed to the bottom of the phone screen (same button, disabled state and reason).

## Dispensary list page (feature/cl3-dispensary-list)

- `list-prepare-1440-light.png`, `list-prepare-1440-dark.png`, `list-prepare-390-light.png`: To prepare tab with the count tiles and the search card.
- `list-check-1440-light.png`: the doctor's-check tab (the existing note stays above the search). `list-done-1440-light.png`: empty Done today.
- Synthetic seed, one case per tab. No horizontal overflow and no page errors (`list-measurements.txt`).
- Demo page: `project/Pharmacy.dc.html`. Demo-only, not built: row filters, expandable row details, the Helpful information panel, the Ready to hand over and Returns tabs, the filled row button (a pinned test keeps row actions outline).

## Waiting for doctor's check (feature/cl3-dispensary-doctor-checks)

- `doctor-checks-1440-light.png`, `doctor-checks-1440-dark.png`, `doctor-checks-390-light.png`: the CA Supervisor's branch list, one synthetic case.
- No horizontal overflow and no page errors (`doctor-checks-measurements.txt`).
- Demo page: `project/DoctorChecks.dc.html`. Demo-only, not built: the summary strip ("waiting for you", "longest wait"), the Mine / All doctors tabs (the doctor's view; this page is the supervisor's), the How it works panel, and queue numbers and item counts (not in the payload).

## Dispensary completed (feature/cl3-dispensary-completed)

- `completed-ca-*`: the CA's completed case with five returnable lines; `completed-doctor-view-*`: the Resident Doctor's view-only page. Each at 1440 light, 1440 dark and 390 light.
- No horizontal overflow and no page errors (`completed-measurements.txt`).
- Demo page: `project/PharmacyCompleted.dc.html`. Demo-only, not built: the dialog-over-the-list frame, the side panels (What the check does, Labels, the Follow-up proposal) and the actions moved to a footer (they stay in the header, which the doctor's back link relies on).

## Returns to check (feature/cl3-dispensary-returns-to-check)

- `returns-waiting-*` (1440 light, 1440 dark, 390 light): two synthetic returns waiting; `returns-checked-*` (1440 and 390 light): one disposed return.
- No horizontal overflow and no page errors (`returns-measurements.txt`).
- Demo page: `project/ReturnsToCheck.dc.html`. Demo-only, not built: the master-detail layout with the inline outcome picker (in KPOne the check happens on the case page, so it would be a behaviour change).

## Medicine label preview (feature/cl3-dispensary-labels)

- `labels-1440-light.png`, `labels-1440-dark.png`, `labels-390-light.png`: the screen preview with the instructions in a card; `labels-1440-light-print.png`: print media emulated, showing the same labels and no panels.
- Five synthetic labels; no horizontal overflow and no page errors (`labels-measurements.txt`).
- Demo page: `project/DrugLabel.dc.html`. Demo-only, not built: the dialog over the case, the left line list and the Label limits / Print log side panels (new wording, and a rebuilt print page would put the approved 100 × 62 mm label at risk).
- `labels-controlled-1440-light.png` (screen) and `labels-controlled-1440-light-print.png` (print media): one synthetic medicine flagged controlled in the task database, showing "Ubat Terkawal/Controlled Medicine" below the border on the PR #1410 build.

## Settings (`/dispensary-settings`, feature/cl3-dispensary-settings)

Signed in as a synthetic CA Supervisor on the task database `kpone_cl3_shots`. Shots in `settings/`: 1440 light,
1440 dark and 390 light. One switch, no horizontal overflow, no page errors. Layout only: the card gets the
shared shadow and centres the switch from `sm`; the demo's "Last changed" row, "who can change it" note and
link are new wording and data, so they are not built in Stage 3.

## Completed follow-up (`fix/cl3-dispensary-completed-polish`)

The coordinator's three points on the Completed page, shot on `kpone_cl3_shots` as a synthetic CA and the doctor
(view only). Shots in `completed-polish/`. `measurements.txt` records each header button's position. At 390,
Continue to Billing is first (top 249, left 16), the KPV number wraps as a whole, and the Completed chip has a dot.
At 1440 the order is unchanged. No overflow and no page errors.

## Doctor checks with server data (`feature/cl3-dispensary-doctor-checks-data`)

After the owner's Stage 3 rule change (both sides), shot on `kpone_cl3_shots` as a synthetic CA Supervisor.
Shots in `doctor-checks-data/`: the summary strip (branch total, longest wait), queue number, medicine count and
wait on each row, and the How it works panel with the Dispensary settings link. No overflow and no page errors.

## Case page with server data (`feature/cl3-dispensary-case-data`)

Shot on `kpone_cl3_shots` as a synthetic CA after one recorded TV call to the dispensary. Shots in `case-data/`:
age and queue number beside the KP number, the Pays row, the last TV call line with Call again, and Helpful info.
`measurements.txt` records the shown facts. No overflow and no page errors.

## Settings with server data (`feature/cl3-dispensary-settings-data`)

Shot on `kpone_cl3_shots` as a synthetic CA Supervisor after one recorded switch change. Shots in `settings-data/`:
the Last changed row, the who-can-change note and the link to waiting cases. No overflow and no page errors.

## Dispensary list with server data (`feature/cl3-dispensary-list-data`)

Shot on `kpone_cl3_shots` as a synthetic CA. Shots in `list-data/`: the Type and Doctor filters, one row's details
open (Visit, Allergies, Items), the OTC filter with no rows, and Waiting for doctor's check at 390 with the two
summary cards side by side. No overflow and no page errors.

## Completed with server data (`feature/cl3-dispensary-completed-data`)

Shot on `kpone_cl3_shots` (a completed case with returns) as a synthetic CA (1440 light, 1440 dark, 390), CA
Supervisor (1440, with the All returns to check link) and doctor (view only, no side cards). Shots in
`completed-data/`; `measurements.txt` records which cards each person sees. No overflow and no page errors.

## Labels with server data (`feature/cl3-dispensary-labels-data`)

Shot on `kpone_cl3_shots` as a synthetic CA after two recorded prints of a completed case. Shots in `labels-data/`:
the Label limits and Print log panels under the labels (1440 light, dark, 390) and the print view, where both
panels are hidden (`measurements.txt` records their computed display). No overflow and no page errors.
