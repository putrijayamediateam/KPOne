# CL3 Stock A screenshots (28 Nov 2026)

Synthetic data only, on a task-owned PostgreSQL 18 database (`kpone_cl3_stock_shots`): KPOnePresentationSeeder,
KPOneDemoSetupSeeder and KPOneInventoryWalkSeeder, plus, through the domain services as demo accounts, two recalls
(Director), a batch hold and a treatment usage entry (CA Supervisor) and a controlled-register check (second CA
Supervisor), a batch expiring in 60 days with an unsigned opening balance and a reorder level above stock (CA Supervisor, Director). Not populated: shared barcodes (one barcode per SKU is enforced, so none can be created) and Medicine sales rows (they need completed, billed dispensing). Widths: 1440 light, 1440 dark, 390 light, unless the file name says otherwise.

| Files | Page | PR | Demo page |
|---|---|---|---|
| `health-*` | Stock health | #1353 | `project/StockHealth.dc.html` |
| `count-*`, `writeoff-*` | Stock count and Write-off | #1354 | `project/StockCount.dc.html`, `project/WriteOff.dc.html` |
| `holds-*`, `holds-populated-*` (Finance Officer, one held batch) | Batch holds | #1360 | `project/BatchHolds.dc.html` |
| `recalls-*` (two active recalls) | Recalls | #1370 | `project/Recalls.dc.html` |
| `usage-*`, `usage-populated-*` (second CA Supervisor: one entry with Reverse), `usage-record-form-*` (the record dialog) | Treatment room usage | #1374 | `project/TreatmentUsage.dc.html` |
| `controlled-*`, `controlled-populated-*`, `controlled-detail-*` (blind, check waiting for its reason), `controlled-detail-balance-*` (after the count: running balance), `controlled-print-*` (second CA Supervisor, after their count: the print is refused (403) until a person has counted, by design, STK-40) | Controlled register (list changed; detail and print unchanged) | #1376 | `project/ControlledRegister.dc.html` |
| `controlled-detail-cl3-*` (movements full width, checks side by side below, after the count; `-blind-` before it, older layout) | Controlled register detail | #1400 | `project/ControlledRegister.dc.html` (ledger) |
| `review-*`, `review-populated-supervisor-*` (acknowledge rows; At risk without value), `review-populated-director-*` (At risk with the value column) | Stock review | #1383 | `project/Stock.dc.html` (Expiring and held) |
| `readiness-*`, `readiness-populated-*` (second CA Supervisor: an opening waiting for sign-off) | Pilot readiness | #1386 | `project/PilotReadiness.dc.html` |
| `sales-*` (Director) | Medicine sales | #1390 | report cards in `project/Stock.dc.html` |

Demo: https://claude.ai/artifact/KUkn7hc8xW9k2REtRUCFbG

## Follow-ups (branch `feature/cl3-stock-a-followups`)

`fu-health-390-light` (title above the search), `fu-holds-1440-light` (Previous and Next disabled on one page), `fu-count-390-light` and `fu-count-status-390-light` (Status above its select).

More follow-ups: `fu-count-1440-light` (only the first Counts due row filled), `fu-usage-record-form-1440-light` (kind as selected cards), `fu-usage-390-light` (entries before the stock list).

Recalls by role (#1370 layout): `recalls-director-*` (Start a recall; the Director started both, so may not lift them), `recalls-finance-lift-1440-light` (Lift recall).

## Stage 3 server items (29 Nov)

`usage-today-*` (today strip and Expired or held note), `count-people-*` (Who does what names, Differences after recount, rule cards; Finance Officer view).
`holds-filter-*` (All / Held with counts, Selected batch with history, Who can do what; Finance Officer; `-held-` the Held view).
`recalls-next-*` (What to do with the stock and Lift the recall card; Finance Officer).
`health-filters-*` (No use tile pressed, list filtered, Related card), `health-row-open-1440-light` (a row opened to its next steps).
`readiness-checklist-*` (checks strip, Checklist · Cheras and Why this matters; second CA Supervisor, one opening to sign).

## Daniel's notes, second round (29 Nov)

`fu2-usage-*` (#1448: outline Look up from the shared ScanInput; "Not usable" and "On hold" dot chips), `fu2-count-1440-light` (#1449: "1 case"),
`fu2-holds-released-*` (#1456: a released hold in the history, "All batches" with a pale fill; Finance Officer), `fu2-holds-placer-1440-light` (#1456: the person who placed the hold sees no Release hold, and "1 batch"),
`fu2-health-*` (#1471: selected tile and period chip with a pale fill; dot on "No use in this period").
`controlled-medicines-*` (Controlled medicines list above the dates on the register page; second CA Supervisor).
`controlled-medicines-3-*` (#1488 after Daniel: three controlled medicines, outline chips, "Needs another checker").
`readiness-checklist-waiting-1440-light` (#1480 after Daniel: "1 to sign" beside the amber check).
