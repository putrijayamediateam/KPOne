# CL3 gap audit, part 3: Stock and Panel

Author: Daniel (Lead UI/UX Designer), 29 Nov 2026. Committed by the coordinator.

Method: each demo page's static text (headings, labels, notes, buttons) searched, normalised, in resources/js at 5e688c79d; only STRUCTURAL leads kept (cards, sections, links, row actions), since the owner keeps current wording. A reworded or variable-built string shows as "not found", so every row is a lead to confirm, not a proven gap. Nothing seen with data.

## Stock
| Demo page → real | Structural item not found | Notes |
|---|---|---|
| StockHealth → Stock health (#1353) | Summary tiles as filters; "Show slow-moving stock"; row expand to "Count this stock", "Write off expired stock", "Can another branch use it?"; "Related" card | real tiles static, rows do not expand |
| StockCount, WriteOff (#1354) | "Count sheet" (frozen snapshot line), "Who does what", "Differences after recount", "When you approve"; "3 for you" tag; held-batch write-off note | likely inside the case view |
| BatchHolds (#1360) | "Who can do what" card; link "Recalls (every branch)" | |
| Recalls (#1370) | link "Branch batch holds"; "What to do with the stock" block; lifted-recall message | |
| TreatmentUsage (#1374) | "Choose a batch" step; expired/held note; reversal confirm | |
| SkuEdit → SKUs (#1393) | "This SKU now" summary card; "Who can change SKUs" card | |
| PurchaseOrders (#1368) | printable order preview with letterhead; "Estimated total · 1 line has no price yet"; "No payment in KPOne" note | |
| Transfers (#1368) | "Open differences / From earlier transfers" list; outcomes list | |
| ReorderSuggestions (#1388) | "Clear ticks"; formula note (AI agent card is separate scope) | |
| StockOtherBranches (#1373) | "Clear ticks" | |
| OpeningImport (#1398) | "Record N openings" and recorded state; "Independent sign-off" note | |
| PilotReadiness (#1386) | "Before the pilot", "Checklist · <branch>", "Why this matters" | |
| Receiving (#1343, #1373) | "Scan a box to find its line"; "Lines on the order"; "Rules on this page" | |
| StockValue (#1369) | links to Stock health and Stock movement report | |
| StockMovement | "No total row: units differ" note; "Who sees this" card | |
| Cross-cutting | role-rules cards ("Who does what", "Who can change …", "Rules on this page", "Who sees this") on most demo pages | coordinator: build, list wording for the owner |

## Panel
| Demo page → real | Structural item not found | Notes |
|---|---|---|
| PanelInvoices (#1318, #1365) | "Your downloads" list | |
| PanelPriceChanges | "Propose a Panel price" form and "Also shown" card | page exists |
| PanelResponsibility | "Your approval limit at <branch>: RM … per invoice" with Director link | |
| CreateClaim (#1317) | items table page counter and rate column; date rule note | |
| CorrectPanelPayment | "Recorded Panel payments · <branch>" list with counter | |
| PanelClaims (#1310, #1419) | header search now #1419 | in review |
| PanelPayments → remittances | 3-step flow (payment, split with Fill oldest first / From statement, check) | probably present, not seen |
| PanelSummary, ClaimsFollowUp, CheckoutSettings | none found | |
