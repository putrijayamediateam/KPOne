# Inventory & Stock builder team

Status: **set up with the owner on 2026-11-05.** This folder is the team's memory: what is built, what
the owner decided, the rules, and what to build next. The team reads it before every task and updates it in
the same PR as the code.

## 1. Team

| Role | Name | Job |
|---|---|---|
| Lead | **Zulkifli** | Plans each piece, builds it (backend, pages, tests), keeps this file current |
| Reviewer | **Mei Ling** | Checks every piece against the rules below, the tests and the owner's decisions before it reaches the owner |
| UI/UX designer | **Wei Jie** | Sketches every screen change before it is built and checks the 390 and 1440 px light and dark screenshots before hand-off; works under the Lead UI/UX Designer, Daniel (Design team) |

Both are Claude builder sessions working for the owner through the coordinator session. Names chosen by the
coordinator at the owner's request (2026-11-05).

## 2. What this area covers

**In scope (the team builds and maintains):**
- Stock references: items, SKUs, verified base stock units, locations, batches, medicine-to-SKU mapping.
- Opening balances and their independent sign-off (Pilot readiness).
- Verified receiving: delivery references, split lots, accepted / quarantined / rejected outcomes, delivery
  exception approval, reversing corrections.
- Batch safety holds and release; one shared batch eligibility rule; FEFO exception reasons.
- Stock review worklists (low stock, expiring, expired) and acknowledgements.
- Governed stock count, recount and write-off approval.
- Transfers and stock requests; reorder levels; suppliers.
- The stock movement ledger and balances, and the Stock movement report's data source.
- The 2026-11-11 programme (section 6 item 32): purchase requests, PO approval and print, supplier invoice match,
  supplier price lists and lead times, reorder and min/max suggestions, stock other branches need, cycle counts,
  the draft controlled-drug register, recalls across branches, GS1 hints at receiving, the opening-stock import,
  and the pilot procedure and pharmacist pack under `docs/pilot/inventory/`.
- Pages: `Inventory/Index.vue`, `Readiness.vue`, `BatchHolds.vue`, `StockReview.vue`, `GovernedStock.vue`, the
  Suppliers settings screen, and the programme pages (`PurchaseRequests.vue`, `PurchaseOrderPrint.vue`,
  `SupplierInvoices.vue`, `SupplierTerms.vue`, `SupplierReturns.vue`, `TreatmentUsage.vue`,
  `ReorderSuggestions.vue`, `BranchReplenishment.vue`, `ControlledRegister.vue`, `ControlledRegisterShow.vue`,
  `ControlledRegisterPrint.vue`, `Recalls.vue` and `Skus.vue`).

**Shared with other teams (change only through a small agreed change):**
- Dispensing allocation and stock debit at Complete; drug-label batch and expiry: **Dispensary & OTC** team
  (Aisyah and Hakim). Their DSP-2 prints batch and expiry on labels; scanning stays here.
- Stock figures in reports: **Reports** team.
- Medicine catalogue and Unified Catalogue Setup: **Catalogue & settings** team.
- Agents that read stock (Hana, Rizal): **Agent platform** team, read-only through data sources.
- Permissions catalogue: changed only by an owner-approved migration.

## 3. Where the code lives

| Kind | Files |
|---|---|
| Domain services | `app/Domain/Organisation/Inventory/Services/` — `InventoryMovementService`, `InventoryBatchEligibility`, `InventoryBatchHoldService`, `GovernedStockService`, `InventoryStockReviewService`, `InventoryReadinessService`, `ProcurementService`, `ReceivingReviewService`, `ReceiptCorrectionService`, `StockRequestService`, `SupplierReturnService`, `TreatmentUsageService`, `InventoryCodeLookupService`, `InventoryReferenceAdministrationService`, `SupplierSettingsService`, `InventoryPickerService`, `InventoryMovementProjection`, `StockUnitQuantity`, `LegacyStockPath` and others |
| Models | `app/Domain/Organisation/Inventory/Models/` — items, SKUs, batches, locations, balances, movements, purchase orders, goods receipts, stock requests, stocktakes, adjustments, reorder levels, suppliers |
| Pages | `resources/js/pages/Inventory/*.vue` |
| Analysis | `docs/reports/ANALYSIS-STOCK.md` (proposals STK-1 to STK-10, owner and pharmacist questions) |
| Delivery reports | `docs/reports/STK-1.md` to `STK-9.md`, `STK-10B.md`, `STK-11.md` |
| Tests | `tests/Feature/Inventory/*` (including the PostgreSQL contention tests), `PostgresDispensaryInventoryRegressionTest`, `InventoryOperationsTest`, `NAV01ExplicitRedirectsTest` |

## 4. Permissions (who can do what today)

Source of truth: `app/Domain/Access/PermissionCatalogue.php`. Key ones:

| Permission | Holders | Use |
|---|---|---|
| `inventory.view.branch` | Director, CA, CA Supervisor, Finance Officer, Administrator | See stock and worklists |
| `inventory.references.manage.organisation` | Director, CA Supervisor, Administrator | Items, SKUs, units, locations, batches |
| `inventory.opening.verify.branch` | CA Supervisor, Finance Officer, Director | Independent opening sign-off |
| `inventory.receiving.exceptions.approve.branch` | CA Supervisor, Finance Officer, Director | Delivery exception approval |
| `inventory.batch_holds.place.branch` / `.release.branch` | place: CA Supervisor, Finance Officer, Director; release: Finance Officer, Director | Batch holds |
| `inventory.stock_reviews.manage.branch` | CA Supervisor, Finance Officer, Director | Stock review acknowledgements |
| `inventory.variances.approve.branch` | CA Supervisor, Finance Officer, Director | Count and write-off approval |
| `inventory.supplier_returns.request.branch` | CA Supervisor | Request, cancel (own) and dispatch supplier returns (STK-7) |
| `inventory.supplier_returns.approve.branch` | Finance Officer, Director | Approve or reject supplier returns (never their own request) and record the credit note (STK-7) |
| `inventory.usage.record.branch` | CA, CA Supervisor | Record treatment-room usage and waste (STK-8); reversal uses `inventory.variances.approve.branch` |
| `inventory.cost.view.organisation` | Director, Finance Officer | See inventory cost (STK-13) |
| `inventory.medicine_sales.view.organisation` | Director, Finance Officer | The medicine sales page (STK-44, P9) |
| `inventory.purchase_orders.approve.organisation` | Director, Finance Officer | Approve purchase orders, never one they raised or submitted (STK-19) |
| `inventory.purchase_requests.create.branch` | CA, CA Supervisor | Raise purchase requests; converting one uses the purchase order create permission (STK-18) |
| `inventory.supplier_invoices.record.branch` / `.approve.branch` | record: Account Assistant, Finance Officer; approve: Finance Officer | Supplier invoice match; the recorder never decides (STK-22; STK-51 removed the Director, who sees the list read only through `finance.work.view.branch`). `.approve.branch` also records Paid in Bukku (STK-49) |
| `inventory.controlled_register.view.branch` / `.check.branch` | CA Supervisor, Finance Officer, Director | Draft controlled-drug register and its second-person checks (STK-24) |
| `inventory.recalls.manage.organisation` / `.lift.organisation` | start: Director; lift: Director, Finance Officer | Recalls across branches; never lifted by the starter (STK-25) |

## 5. What is built (history)

| Slice | What it did | PR |
|---|---|---|
| I1A / I1B | Inventory reference governance, demo workspace | #20, #21 |
| I2 | Inventory operations demo v1 (suppliers, purchase orders, receiving, requests, transfers, stocktake, adjustment, reorder levels) | #25 to #29 |
| UI-1 / NAV-01 | Stock setup screens; explicit Inventory redirects | #36, #40 |
| Unified Catalogue Setup | Medicine setup creates or reuses its item and SKU, optional batch and opening stock | #43 |
| SET-03 | Suppliers settings | #106 |
| Pilot scale limits | Bounded inventory picker, smaller Inventory payload | #176 |
| STK-1 | One verified base stock unit per SKU; Pilot readiness; independent opening sign-off | #180 |
| STK-2 | Branch batch holds, shared eligibility, FEFO exception reasons | #182 |
| STK-3 | Verified receiving with delivery reference, split lots, outcomes, exception approval, corrections; real expiry required | #183 |
| STK-4 | Stock review worklists and acknowledgements | #185 |
| STK-5 | Governed count, recount and write-off approval | #186 |
| STK-6A | Legacy stocktake and manual adjustment closed; ledger writer allowlist | #188 |
| RPT-01e | Stock movement summary (quantities only) | #148 |
| CLOCK-1 | Stock review test uses branch dates | #208 |
| STK-6 | Transfer shortages: receipt lines (accepted, short, damaged, extra), only accepted enters stock, append-only differences resolved by a different write-off approver (domain and PostgreSQL) | #217 |
| STK-7 | Supplier returns: request from a verified receipt lot, approval by a different person (Finance Officer or Director), dispatch through a new `supplier_return` ledger movement, credit-note reference (no payment); append-only evidence guarded by PostgreSQL | #233 |
| STK-8 | Treatment-room usage and waste: CA or CA Supervisor records stock used or wasted outside dispensing (new `treatment_usage` and `treatment_waste` ledger movements), optional treatment room, no patient link or bill; a different CA Supervisor, Finance Officer or Director may reverse an entry once (credit back as `adjustment_in`); append-only evidence guarded by PostgreSQL | #244 |
| STK-9 | Barcode scanning on Inventory screens (receiving, governed count and write-off, treatment-room usage, supplier returns): handheld scanner, typing, or the browser's built-in camera reader; one barcode, one SKU per organisation (domain and PostgreSQL, existing duplicates listed on Pilot readiness); a scan only finds | merged in PR #253 (`4445021`) |
| STK-11 | Patient returns location for DSP-7: a `dispensary_returns` location type that is never picked or dispensed from, the `dispensary_return` movement written only by `InventoryMovementService::recordDispensaryReturn` (for the Dispensary return check), returns stock kept out of every usable-stock figure, and out only by STK-5 or a move to another returns location | merged in PR #279 (`d3fcea1`) |
| STK-10B | Receipt cost evidence (option B of the STK-10 analysis): each delivered batch records the total paid, as on the supplier invoice, marked actual; a blank cost keeps the order estimate, marked estimate; both receiving forms take the total; the order estimate says it is per stock unit; no cost shown anywhere | merged in PR #309 (`a1a44d8`) |
| DD-12 | Inventory page header and task links | #496, #512 |
| STK-12 | Patient-returns stock listed by itself ("Patient returns only" filter) | #497 |
| STK-13 | Supplier price list and lead time per SKU; cost seen only by Director and Finance Officer | #500 |
| STK-14 | General SKU edit screen | #505 |
| STK-15, STK-15b | Treatment-room waste and approved write-offs on Insights → Inventory | #604 (carries #506) |
| STK-15c | A reversed governed count loss leaves Recorded wastage | #614 |
| STK-16 | Read-only reorder suggestions (usage and lead time) | #509 |
| STK-17 | Return several lots from one delivery together | #518 |
| STK-18 | Purchase requests: a CA asks, another person turns it into a draft purchase order | #565 |
| STK-19 | Purchase orders approved by a different Finance Officer or Director (domain and PostgreSQL) | #520 |
| STK-20 | Printable A4 purchase order | #522 |
| STK-22 | Supplier invoice three-way match; a difference decided by a Finance Officer or Director who did not record it; KPOne pays nothing | #527 |
| STK-23 | Cycle counts by ABC class, with blind counting, feeding the STK-5 governed count | #528 |
| STK-24 | Controlled-drug register with second-person checks (DRAFT, pending pharmacist review) and its review sheet `docs/pilot/controlled-register/REVIEW.md` | #533 |
| STK-25 | Recalls across branches: a Director starts, another Director or a Finance Officer lifts | #539 |
| STK-26 | Verified receiving names the GS1 carton's batch and expiry on the scanned line (hint only) | #598 (in batch #601) |
| STK-30 | Optional maximum on reorder levels; suggestions fill up to it | #606 |
| STK-30b | Version and idempotency key on saving a reorder level | #611 |
| STK-31 | Stock other branches need: suggestions sent as an ordinary stock request from the branch that holds the stock; a stock request may now point at another branch | #615 |
| STK-21 | Close the rest of a partly received purchase order (short close by a Finance Officer or Director who did not raise or submit it; no stock or money change) | #525 |
| STK-35 | Import opening stock from one CSV: check first, then every row or none; each opening still needs STK-1 sign-off by someone else | #617 |
| STK-34 | Draft stock admission procedure, `docs/pilot/inventory/STOCK-ADMISSION.md` (docs) | #618 |
| STK-36 | Pharmacist review pack for the controlled register and FEFO, `docs/pilot/inventory/PHARMACIST-REVIEW-PACK.md` (docs) | #619 |
| STK-37 | Stock moves use the STK-2 usable-batch rule: dispatch always; a direct transfer too, except between returns locations and within a branch into a store that is neither a dispensary nor returns (the STK-25 quarantine shelf) | #624 |
| STK-33 | Stock health (`/inventory/stock-health`): days on hand, turnover and expiry loss per SKU and location, quantities only | #626 |
| DD-75, DD-76 | Inventory task links: three groups side by side from 1024 px, folding groups with a count on phones (44 px summaries); a two-line Pilot readiness card pointing to the pharmacist review pack | #629 |
| DD tiles | Inventory summary tiles (SKUs with stock, Total batches, Expired batches) stay in one row at every width, sentence case; fits 320 px | #633 (in batch #634) |
| CL2-STOCK-A | Clean Look Stage 2, restyled in place (classes only): Inventory hub, the hub's operations panel outside the purchasing and transfer sections, Stock health, Stock count and Write-off, Batch holds, Recalls, Treatment room usage, Controlled register and its detail, Stock review | #1270, merged 27 Nov as `228446747` |
| CL2-STOCK-A2 | Clean Look for Pilot readiness, Medicine sales and the difference row menu (classes only) | #1275, merged 27 Nov as `d4a42f8a5` |
| STK-51 | Only a Finance Officer who did not record it accepts or rejects a supplier invoice mismatch; the Director loses `inventory.supplier_invoices.approve.branch` (migration `2026_12_03_100100`, `down()` gives it back) and sees the invoice list read only. Purchase order approval unchanged (Director and Finance Officer). Rebuilt from `main`; the old `feature/stk-50-51-*` branches were not merged | #1646 |
| STK-47 / STK-60 | Central store page (`/inventory/central-store`, warehouse holders, read only: This week, Store stock with cover weeks, Branch stock against reorder levels, Requests to the store) and the weekly request day (default Thursday; one versioned, audited setting in `inventory_store_settings`, migration `2026_12_03_100200`). The off-day warning and the in-KPOne reminder never block a request. Ported from `feature/stk-47-60-central-store` onto `main` and restyled to the demo look | #1648 |
| STK-48 | Requests for quotation before the purchase order (`/inventory/rfqs`): one RFQ per supplier in a quote round, A4 print without prices (KPOne sends nothing), quotes recorded as append-only versions, comparison per stock unit, choose with a reason when not the cheapest, convert the chosen quote into a draft purchase order with the quoted estimates (migration `2026_12_03_100300`). Every action uses `inventory.purchase_orders.create.organisation`; prices need `inventory.cost.view.organisation`. Ported from `feature/stk-48-rfq` onto `main` | #1649 |
| STK-49 | Supplier payment terms (days) on the Suppliers settings page, frozen on each supplier bill with its due date; a Due line and an Unpaid / Overdue / Paid filter; Finance records "Paid in Bukku" and may undo a wrong tick with a reason (both kept). KPOne pays nothing. Migration `2026_12_03_100400`. No new permission | #1650 |
| STK-46 | Costs to fill in (`/inventory/hand-costs`): a Finance Officer or Store Admin types the total paid for a receipt or opening with a missing or estimated cost; another Finance Officer, Store Admin or the Director accepts or rejects it; an accepted cost replays the weighted average from that entry with a "Changed on" note on Stock value and the journal CSV. Append-only evidence with guards (migrations `2026_12_03_100500`, `2026_12_03_100600`). Ported from `feature/stk-46-ui-publication` onto `main` | #1651 |
| STK-62a | Delivery note numbers match ignoring case, spaces and punctuation, and one note may be used once per purchase order of that supplier (one note covering two orders). The typed number is kept; PostgreSQL computes the matching key and guards it. Migration `2026_12_11_100100`. No new permission. Design note `STK-62-DESIGN.md` (also plans STK-62b, delivery photos) | #1667 |
| STK-62b | Delivery order photos are required when receiving against a purchase order: 1 to 10 JPG or PNG photos up to 5 MB, checked by content, stored privately and append-only (`inventory_receipt_photos`). Shown as "Photos (n)" on the receipt list and the supplier invoice to receivers at the branch, the Finance Officer, the Account Assistant and the Director; each view is audited. No new permission. Migration `2026_12_11_100200`. Design note `STK-62-DESIGN.md`. | this PR |
| STK-63 | Holding limit: 90 days of stock at the 90-day pace on Stock health ("Too much on hand", replacing 180 days) and a warning chip on Reorder suggestions when an order would hold more; nothing is cut or blocked. No migration, no new permission. |
| STK-64 | Hold the bill: the Finance Officer holds an unpaid matched or accepted supplier bill with a reason (short delivery, wrong price, damaged goods, waiting for a credit note, other with a note) while a claim with the supplier is open. A held bill is off the Unpaid and Overdue lists, shows "On hold" and cannot be marked paid until released; holds are append-only (`inventory_supplier_invoice_holds`, guarded in PostgreSQL), the note is encrypted and never audited. Migration `2026_12_14_100100`. No new permission (the Paid in Bukku permission) | #1680 |
| STK-65a | The supplier's own invoice name on its supplier price list row (optional, up to 120 characters, plain text, trimmed with single spaces, kept in the row's history; the audit names the field, never the value). Within one supplier a name points to one active row, ignoring case and spacing (service check and PostgreSQL index). The price list shows it under the supplier and finds rows by it; the supplier invoice record form shows "On the invoice as ..." under each order line. Migration `2026_12_14_100200`. No new permission (the supplier permission) | this PR |

**1 Dec 2026 update (coordinator docs refresh).** Merged since the CL2-STOCK notes: Clean Look stage 3 stock pages (the CL3-STOCK PRs from #1327 to #1488); the 1:1 demo port: stock B screens and forms (#1528, #1544), Stock health and Stock other branches need (#1537), stock safety pages (#1550), Inventory hub (#1552), Stock count sheet (#1560), Fast moving and Slow moving labels (#1567), Supplier invoices at 1366 px (#1576), Purchase orders with the owner's approval sentence (#1604), Receiving (#1605), Treatment usage (#1606), one search-as-you-type picker (#1607), SKUs (#1609), Write-off cards (#1613), New purchase order dialog (#1614), Pilot readiness (#1615), Transfers (#1618) and Stock value and cost (#1619). **Owner decisions:** the two receipt forms both stay, headed "Quick receipt" and "Split lots and exceptions" (28 Nov); purchase order approval stays with the Director and the Finance Officer (27 Nov); Fast moving and Slow moving reuse the cycle-count ABC classes over 90 days (30 Nov); the picker keeps its 25-result limit (30 Nov); the clinic's real inventory and prices may go on kpjaya.com for the Puchong test (25 Nov, written exception; patients stay fictional). The roles review of 30 Nov: the Branch Manager gets `inventory.variances.approve.branch` and the controlled register view; the CA Supervisor loses organisation-wide master data, purchase order create, warehouse and organisation transfer and supplier invoice recording; the Store Admin loses the legacy `inventory.stocktake.branch`; the Finance Officer keeps purchase order approve and create. That permissions PR is not built yet. Left out of the port: InventoryFlow, InvMyWork and HqView (demo proposals). Open owner questions from 28 Nov: should the opening import's `unit_cost` column be limited to Finance and Store Admin, and may a branch-only person see other branches' stock through the analyst?

## 6. Owner decisions already made (never ask again)

1. One verified base stock unit per SKU; dispensing refused when units differ (2026-10-27).
2. A real, human-entered expiry date is required on every new receipt; no substitute date (2026-10-28).
3. A delivery reference is required on every new receipt (2026-10-28).
4. Independent people: the opening recorder cannot sign their own opening; delivery exceptions, releases and
   write-offs are approved by a different person (2026-10-27 to 2026-10-28).
5. Batch hold covers one batch at one branch; release by Finance Officer or Director (2026-10-27).
6. The legacy stocktake and manual adjustment path is closed; the governed Stock count and Write-off is the
   only path (2026-10-29).
7. Pilot: the CA Supervisor is the responsible person; independent approvals by two CA Supervisors, a Director
   and a Finance Officer; a signed stock admission procedure; a pharmacist review stays open (2026-10-30).
8. Production procurement, receiving, stocktake and adjustment workflows and stock migration remain not
   authorised beyond the merged STK slices (BASELINE section 4).
9. Valuation (STK-10) needs an accountant-approved cost policy before any build (2026-11-03). *Overtaken: built on
   draft defaults (item 32, STK-27 to STK-29); the accountant approved the policy verbally on 25 Nov 2026 (decision 49).*
10. Transfer differences are resolved by the write-off approvers (CA Supervisor, Finance Officer, Director),
    never by the receiver (2026-11-05).
11. Supplier returns: a CA Supervisor requests; a Finance Officer or Director approves, never the requester
    (2026-11-05).
12. Treatment-room usage is recorded by CA and CA Supervisor, audited and shown in stock reports (2026-11-05).
13. STK-6: the person who dispatched a transfer may resolve its differences; only the receiver is barred
    (2026-11-05, at "ship it").
14. STK-7 permissions: two new ones, `inventory.supplier_returns.request.branch` for CA Supervisor and
    `inventory.supplier_returns.approve.branch` for Finance Officer and Director, through one additive
    migration (2026-11-05).
15. STK-7 ledger: a new `supplier_return` movement type with one allowlisted writer
    (`InventoryMovementService::recordSupplierReturn`, called only by `SupplierReturnService`); the expected list
    in `LegacyStockWriterBoundaryTest` is updated for it (owner-approved assertion change, 2026-11-05).
16. A "ship it", or any other owner decision, relayed by B.E.R.N.I.S.S (formerly LUCY, the coordinator session) counts as the owner's
    own; the team acts on it without asking again. Still never merge, never edit `docs/BASELINE.md`, and stop
    and ask the owner if a relayed message conflicts with something the owner said directly (2026-11-05,
    confirmed by the owner in the team's own session).
17. STK-8 permission: one new permission, `inventory.usage.record.branch`, for CA and CA Supervisor only,
    through one additive migration (2026-11-05).
18. STK-8 ledger: two new movement types, `treatment_usage` and `treatment_waste`, with one allowlisted writer
    (`InventoryMovementService::recordTreatmentUsage`, called only by `TreatmentUsageService`); the expected list
    in `LegacyStockWriterBoundaryTest` is updated for it (owner-approved assertion change, 2026-11-05).
19. STK-8 mistakes: a CA Supervisor, Finance Officer or Director who did not record an entry may reverse it once,
    with a controlled reason; the stock goes back as `adjustment_in` (2026-11-05).
20. STK-8 report: the Stock movement summary is left unchanged; usage and waste show there under "Adjusted" until
    the Reports team adds a column (2026-11-05).
21. STK-8 waste rule: usage and waste are for usable stock only; expired, held or unavailable stock is refused and
    goes through the governed Write-off, keeping its second approver (2026-11-05, after Mei Ling's review).
22. STK-9 screens: scanning on Inventory screens only (receiving, governed count and write-off, treatment-room
    usage, supplier returns); dispensing is the Dispensary & OTC team's own piece, reusing `GET /inventory/scan`
    (2026-11-05).
23. STK-9 codes: one barcode, one SKU per organisation (trimmed, case-insensitive), enforced in the domain and
    PostgreSQL; existing duplicates are not changed and are listed on Pilot readiness to fix by hand; the batch is
    still picked by hand (2026-11-05).
24. STK-9 hardware: handheld USB or Bluetooth scanners, typing, and the phone or tablet camera through the
    browser's built-in barcode reader only (Android Chrome); no barcode library, so iPhone and iPad fall back to a
    scanner or typing (2026-11-05).
25. Design team rule (relayed by LUCY, 2026-11-05): every piece that changes a screen has Wei Jie sketch it before
    building and check the screenshots against `docs/design/CHECKLIST.md` before hand-off; a new page or page layout
    change also goes to Daniel through B.E.R.N.I.S.S. Pieces with no screen change skip this.
26. Backup push (relayed by LUCY, 2026-11-05): whenever the team stops to wait for the owner (a "ship it", a
    question or the end of a turn) with work not yet on GitHub, it commits that work to the piece's own feature
    branch and pushes it (`git push -u origin <branch>`). Backup only: no PR, never `main` or another team's branch,
    never merge, never force-push. If the branch already has an open PR, push only when the change is ready (a push
    re-runs CI). The PR still opens only after "ship it", from the same branch, with the latest `origin/main`
    merged first. After a session restart on a fresh machine, fetch the branch before continuing.
27. STK-11 for DSP-7 (the owner's "go with recommendations for DSP-7", relayed by B.E.R.N.I.S.S, 2026-11-05):
    - a patient returns location type, `dispensary_returns`, at a branch: never allocated, picked or dispensed
      from, enforced in the domain and PostgreSQL; a location never changes to or from that type;
    - one new movement type, `dispensary_return`, written only by `InventoryMovementService::recordDispensaryReturn`,
      called only by the Dispensary return check (DSP-7); `LegacyStockWriterBoundaryTest` lists it (assertion change
      approved by the owner in the team's own session, 2026-11-05: "yes, approve the test change for STK-11"; the
      same kind as STK-7 and STK-8);
    - the Stock movement summary counts it under "Adjusted", as for the STK-8 types;
    - returns stock is never usable stock: it is left out of availability, pickers, STK-4 low stock and expiring,
      Insights inventory figures and the agent inventory sources;
    - it leaves only by an STK-5 count or write-off, or a direct move to another returns location (coordinator's
      rule, so returned medicine never becomes dispensable again; a move back to normal stock would need the
      owner);
    - no new permission (the Dispensary checker uses `inventory.variances.approve.branch`); migration
      `2026_11_07_000400`. The contract was agreed with Aisyah (Dispensary & OTC).
28. STK-10 analysis docs PR: "ship it", given as **B.E.R.N.I.S.S for the owner** (2026-11-05, ~22:25 UTC, under
    the owner's overnight hand-over of 22:12 UTC), because it is docs only and approves no valuation, like #172 to
    #174. On the owner's board for review. Waiting on the owner in person: the accountant's name and package,
    whether to do option B, and who may see cost.
29. STK-10B, the owner's own choices in the team's session (2026-11-06): "yes, do option B"; staff type the **total
    paid for each delivered batch**, exactly as on the supplier invoice, so no per-unit cost is rounded; cost stays
    **optional**, and a blank cost keeps the order's estimate **marked as an estimate**; **both** receiving forms take
    the lot total, and the owner approved changing the existing assertions in `i2-inventory-operations.test.mjs` and
    `unified-catalogue-setup.test.mjs` for it. Still waiting on the owner: the accountant's name and package.
    Migration `2026_11_07_000700`.
30. Who may see cost (owner, relayed by B.E.R.N.I.S.S in the owner's words, 2026-11-06): "only Director sees cost".
    If KPOne ever shows a stock cost, only the Director sees it. *Superseded by item 33 (STK-13): the Director and
    the Finance Officer see cost.* The same relay said "option A" for STK-10; that
    conflicted with "yes, do option B" in this session, so the team asked the owner here, and the owner chose
    "Option B, keep building".
31. STK-10B "ship it" from the owner in the team's session (2026-11-06); PR #309. Design review by Daniel (Lead UI/UX
    Designer): OK with changes. His must-fix (the cost help sat under the required delivery reference) was fixed
    before merge: each cost field has its own help line and the label says "(RM, optional)". Labels for the
    placeholder-only Batch, Expiry and Quantity boxes on the Post receipt row stay with design debt DD-12, agreed
    with Daniel. Merged as `a1a44d8` (head `703f534`, CI green).

32. **Inventory programme (owner, 2026-11-11):** "ill agree to add those but no need to wait for accountant, just do
    it until done." and "so a until g will be build right? u have my approval". The team builds STK-12 to STK-36
    slice by slice (section 9). Valuation figures are labelled "Management report — cost policy to be confirmed by
    the clinic's accountant" (*until REL-STK, decision 49, 25 Nov 2026*); the pharmacist review does not block building; each slice still needs its new
    permissions approved, Daniel's look for new screens, and green CI.
33. Programme choices (owner, "agree all", 2026-11-11, and later answers): only a Director or Finance Officer sees
    inventory cost (STK-13); a Finance Officer also approves purchase orders, never one they raised or submitted
    (STK-19); a CA Supervisor or Finance Officer records a supplier invoice and a Finance Officer or Director, never
    the recorder, decides a mismatch (STK-22); the controlled-drug register is viewed and checked by a CA
    Supervisor, Finance Officer or Director, with a second-person check (STK-24); purchase requests by a CA or CA
    Supervisor ("agree purchase requests", 2026-11-12, STK-18); a Director starts a recall and a Director or Finance
    Officer who did not start it lifts it ("recall A", 2026-11-12, STK-25).
34. Always brought to the owner: go-live, real data, legal, PDPA, tax, new permissions or modules, money or
    stock policy, deleting data, and anything that costs money. The owner's own words in a team session always
    win. (The delegation note recorded here on 2026-11-12 was removed on the owner's decision of 2026-11-13, "1b".)
35. Merging (B.E.R.N.I.S.S, 2026-11-12): she merges team PRs in batch PRs and may refresh a PR's head herself. The
    team does not push to a PR while it is in a batch, except for a tweak she asked for.
36. STK-31 (B.E.R.N.I.S.S for the owner, 2026-11-12): option (A), push from the branch that holds the stock. A stock
    request may point at an active location of another branch when the stock comes from a branch; only the
    destination branch receives; a cross-branch line is capped at what the source can spare; the page is visible
    with `inventory.view.branch` (cross-branch on-hand and levels, no cost or patient data) and "Request these"
    needs `inventory.stock_requests.create.branch`.
37. Pilot documents (B.E.R.N.I.S.S for the owner, 2026-11-12): the stock admission procedure (STK-34) and the
    pharmacist review pack (STK-36) stay DRAFT, say they are not legal or regulatory advice, quote only screens on
    `main`, and leave responsible-person names and retention years blank for the clinic.
38. STK-37 (B.E.R.N.I.S.S for the owner, 2026-11-12): moving held, recalled or expired stock is a safety gap, not a
    policy question. Dispatch always needs a usable batch; a direct transfer needs one except between two returns
    locations and within one branch into a location that is neither a dispensary nor returns. Stock in an
    organisation store has no branch hold. The FEFO trail and a short-dated warning wait for the pharmacist's
    answers (pack questions B6.6 and B6.7).
39. STK-33 (B.E.R.N.I.S.S for the owner, 2026-11-12): Stock health is read-only, quantities only, with
    `inventory.view.branch` and no cost; the Reports team (Farah) was told. STK-32 (seasonal forecast) is parked
    until there is real history.
40. Approved changes to existing tests (B.E.R.N.I.S.S for the owner, 2026-11-12): the STK-35 readiness pin
    ('No import' → 'No balance correction'); the STK-33 Inventory task link pin (adds '/inventory/stock-health');
    and, in STK-21, `SupplierInvoiceTest` closing its part-received order through the real short close instead of
    raw SQL (setup only).
41. Approved changes to existing tests (B.E.R.N.I.S.S for the owner, 2026-11-12): in DD-75, the DD-12 task link pin
    expects each link twice (`[...grouped, ...grouped]`), once in the desktop groups and once in the phone groups.
    The compact tiles (#633, Daniel's OK) changed no existing assertion; they add one test.
42. STK-40 blind count (owner, "blind count yes", 2026-11-15; option A approved by B.E.R.N.I.S.S for the owner):
    while someone may check a controlled register now, the server sends no figure that gives its balance away (the
    list's on hand, the register's balances, in and out, earlier checks' quantities) and the print waits. Everything
    comes back once they have checked, or whenever a rule blocks them; their check then shows the expected balance and
    the difference. The checker rules, locks and audit are unchanged; a count that differs is still refused until a
    reason is chosen, which tells the checker only that it differs. Known limit, accepted: other stock pages still
    show levels; a determined checker could look there.
43. STK-40 follow-ups (B.E.R.N.I.S.S for the owner, 2026-11-15): each refused "differs" try (no reason, or "other"
    with no note) writes one audit row, `inventory.controlled_register.check_refused`, with ids and the code only,
    after the check transaction has rolled back. Approved changes to existing tests: in `ControlledRegisterTest` the
    list's first row expects `[null, true, 'never', null]` (balance, blind, status, last checked) plus two lines for
    the recorder, and three tests view as the supervisor who recorded the movements (`$f['proposer']`), assertions
    unchanged; in `v2-inventory-controlled-register.test.mjs` the intro regex drops "since the last check." and a new
    assertion pins the blind sentence. A new test shows a Finance Officer and a Director get the full register after
    their own check. Each check also shows "N earlier attempts" (refused tries since the previous check, read from
    those audit rows; nothing when there were none). Option (b), never saying "differs" before recording, is an open
    owner question.
44. STK-40b (owner, 16 Nov 2026: "go with option b for blind count"): option (b) chosen. Record check always records
    what was counted, so KPOne never says "differs" before the count is saved. A check that differs is recorded with
    no reason, and the person who recorded it adds the reason afterwards, once, in an append-only step
    (`inventory_controlled_register_check_reasons`; PostgreSQL refuses anyone else, a second reason, a check that
    matches, and any change). Until then the medicine shows "Difference: reason needed" in words, on the list, the
    register and the print. The owner decided: no second person on the reason; a reason still needed never blocks the
    next check; `check_refused` is no longer written, older rows stay readable so checks recorded before STK-40b keep
    "N earlier attempts", and the live "since the last check" line is retired. The checker rules (second person, not
    the previous checker) and the locks are unchanged; a new audit event, `inventory.controlled_register.check_explained`,
    holds ids and the reason code only. The owner approved the changed assertions, listed before and after in the PR.
    Daniel's look (OK with two changes): while "Add the reason" shows, Record check is an outline button, so only one
    filled button is on screen; and a later checker sees "Check N differs from the register and still waits for its
    reason from the person who recorded it. You can still record your check." The owner then decided (16 Nov, his
    own choice): **only the recorder adds the reason, for now**; a missing reason keeps showing "Difference: reason
    needed" to everyone, and later checks still go ahead.
45. DEMO-2 (owner, 16 Nov 2026: "build the inventory walk seeder", for Kavitha's Malay CA Supervisor guide):
    `KPOneInventoryWalkSeeder`, run after DEMO-1 on a disposable database, adds a Cheras store, two fictional
    suppliers, a controlled medicine with stock, a second, earlier-expiring Paracetamol batch, and one approved
    purchase order waiting to be received, all through the domain services as demo accounts (recorder and
    verifier, raiser and approver kept apart). Local and testing only; `.test` accounts only; reruns add nothing.
    Commands and details in `docs/DEVELOPMENT.md`.
46. STK-41 (owner, 18 Nov 2026, "Approve prepares real work"; plan agreed with Irfan and approved by B.E.R.N.I.S.S for the
    owner): approving Hana's transfer suggestion may prepare a governed stock request, and a restock suggestion a purchase
    request, through `InventoryProposalPreparer` (the agent platform's `PreparesWork`, behind `agents.prepare_enabled`,
    OFF by default). The record is made by the normal service as the approver (`createFromProposal`, `sendFromProposal`),
    so every permission, branch, lock, spare-stock and audit rule applies; the audit row gains `source: ai_proposal` and
    the proposal id, and `ai_proposal_id` on the request is a trail only (unique, never changed). Owner decisions: a
    Finance Officer or Director decides these types as a decision only (preparing needs the create permission, so in
    practice a CA Supervisor); an agent-prepared stock request is never approved by its requester (service and
    PostgreSQL); the approver may lower the quantity and change the locations. A transfer is prepared only at the branch
    that sends the stock (STK-31); a restock is refused when the live Stock review row shows stock back above the level,
    and the inbox may warn when an open purchase request or order already holds the item for that location.
47. Purchasing order and answers (owner, 22 Nov 2026, relayed by B.E.R.N.I.S.S: "order ok, (a) Finance only, (b) existing
    warehouse, (c) warn"): build in this order: STK-44 medicine sales, STK-45 report a difference, STK-50 Director-only
    purchase order approval, STK-51 Finance-only supplier bill acceptance, STK-46 hand-typed cost, STK-49 payment terms
    and due dates with "paid in Bukku", STK-48 RFQ, STK-47 central store. (a) Only Finance accepts supplier bills, so the
    Director loses accept (a revoke; the existing assertions go to the owner first). (b) The Cheras central store is the
    existing organisation warehouse. (c) The Thursday request day warns only, never blocks.
48. STK-44 medicine sales (owner decision 26; P9 permission `inventory.medicine_sales.view.organisation`, Director and
    Finance Officer only, separate from cost view): rank by Sales or Gross profit only, never by units, because units
    can't be compared across medicines (B.E.R.N.I.S.S for the owner, 23 Nov). A line charged RM 0.00 is a "free line",
    not sold below cost, and its cost still counts. The link sits on the Inventory home, not in Clinic management; the
    phone count becomes `reportsCount` (owner-approved change to `dd-12-inventory-headers.test.mjs`, 23 Nov).
49. REL-STK cost policy approved (owner, 25 Nov 2026, relayed by B.E.R.N.I.S.S: "Lulus + stok pembukaan juga"): the
    clinic's accountant approved the weighted average cost policy verbally, as built in STK-27 (rules in
    `docs/teams/inventory/REL-STK.md`), and opening stock at its entered unit cost. The disclaimer becomes "Weighted
    average cost, as approved verbally by the clinic's accountant on 25 Nov 2026; not a statutory financial
    statement."; the banner drops "cost policy to be confirmed by the clinic's accountant"; the journal account
    "Opening stock (to be confirmed by accountant)" becomes "Opening stock"; the `AGENTS.md` inventory clause is
    reworded in the same PR. Two owner-approved existing assertion changes (`StockJournalSummaryTest.php:133`,
    `stk35-opening-import.test.mjs:11`). No change to how cost is worked out, who sees it, or any stored figure.
    When the accountant's approval is written down, REL-STK.md can point to it.
50. STK-45 Report a difference (owner, 25 Nov 2026, relayed by B.E.R.N.I.S.S: "Lulus nota + kebenaran", then
    "Lulus + ship it"): note `docs/teams/inventory/STK-45-DESIGN.md` revision 4; P10 permission
    `inventory.differences.report.branch` for CA, CA Supervisor, Store Admin, Branch Manager and Medical Assistant. A
    report opens the governed STK-5 count or joins the newest live one and never moves stock; the reporter never counts,
    recounts or approves that case (service and PostgreSQL: STK-5's `guard_governed_stock_action` gains the reporter
    exclusion, and `down()` restores the STK-5 body). Owner-approved existing assertion changes: one line each in
    `RoleOneRolesTest::tables()` (branch_manager, store_admin) and `MedicalAssistantRoleTest::EXPECTED`.
51. IMP-1 catalogue import (owner, 25 Nov 2026, relayed by B.E.R.N.I.S.S, for the Puchong live test): a one-off console
    command, `inventory:import-catalogue {catalogue} --branch-prices= --actor= --branch= --dry-run`, run by the
    coordinator. It creates medicines, SKUs (stock unit = dispensing unit, conversion 1), HQ Self-pay prices, branch
    Self-pay prices and the controlled flag through the existing services (UnifiedCatalogueSetupService,
    MedicineAdministrationService, PricingReferenceAdministrationService, PricePublicationService) as one named actor,
    in one transaction: both files are checked first and refused with every problem listed, then everything is written
    or nothing. `--dry-run` does every write and rolls it back. An existing medicine code, inventory item code, SKU code
    or barcode is refused, so a second run changes nothing. Branch prices only for medicines in the same file; the actor
    must be assigned to the home branch and every priced branch; an inactive branch book is refused, never switched
    back on, and every charge is new (Mei Ling's review). No new permission, screen or migration; one audit row
    `inventory.catalogue_import.recorded` with counts only. The actor must hold all four of
    `medicines.manage.organisation`, `prices.publish.organisation`, `pricing.references.manage.organisation` and
    `inventory.references.manage.organisation` (on main: Administrator and CA Supervisor; the Director lacks
    `prices.publish`); the owner chose a named Administrator. Panel prices (owner, 25 Nov 2026): `hq_panel_rm` is never
    published; each value is filed through PanelPriceProposalService as a proposal for the default Panel book, as a
    named Panel Officer (`--panel-proposer`, `--panel-reference`, today's date), and a Director or Finance Officer
    approves it (decision 27 unchanged). Opening stock and its unit cost stay with the STK-35 opening import and its STK-1 sign-off.
52. STK-51 only (owner, 2-3 Dec 2026, option (b) for the `feature/stk-50-51-*` branches): keep only the supplier bill
    half. Only a Finance Officer who did not record it accepts or rejects a supplier invoice mismatch; the Director role
    loses `inventory.supplier_invoices.approve.branch` (revoke migration `2026_12_03_100100`; decisions already recorded
    keep their decider). STK-50 is dropped: purchase order approval, cancelling an approved order and closing the rest
    stay with the Director **and** the Finance Officer (decisions of 27 and 30 Nov). The owner accepted the risk that a
    mismatch waits when a branch has only one Finance Officer and that officer recorded it. The Director still sees the
    invoice list and amounts, read only, through the existing `finance.work.view.branch` (Director and Finance Officer);
    Store Admin and Account Assistant visibility is unchanged. Owner-approved existing assertion changes:
    `SupplierInvoiceTest.php` (approve holders; the decider in four tests becomes a second Finance Officer),
    `ApprovalSourceContractTest.php:64` (the waiting count is for a second Finance Officer) and
    `stk22-supplier-invoices.test.mjs:33` (the sentence drops "or Director"). Rebuilt from `main`; the old branches are
    not merged. A Director account given the Finance Officer role as well would decide as a Finance Officer; only another
    Director can change a Director's roles.
53. STK-47 and STK-60 answers (owner, 3 Dec 2026): the Central store link sits in the Inventory page's "Stock Requests
    & Transfers" section for warehouse holders, **not** in the Inventory task links (so `dd-12-inventory-headers.test.mjs`
    is unchanged). The request-day reminder and the off-day warning go only to someone who can actually send a request
    to the store: `inventory.stock_requests.create.branch` **and** `inventory.warehouse.organisation` (today the CA
    Supervisor). CAs and Medical Assistants do not see them and still cannot request from the store; no permission
    changes. Daniel's "No use in 30 days" replaces "No dispensing data". Known limits: the Store Admin home's "Thursday requests"
    ring from the demo is not built; an "Open" link reaches only requests the Inventory panel lists (the branch's 50
    newest).
54. STK-48 RFQ port (3 Dec 2026): no new permission (decision 21 and the design note); the "Ask for quotes (RFQs)" link
    sits beside "New purchase order" in the Purchase Orders section, following the owner's answer for the Central store
    link (decision 53), so the Inventory task links are unchanged. Approval of the converted order is unchanged
    (Director or Finance Officer who did not raise it). The New purchase order dialog shows its cost field only with
    cost view. An independent review replaced Mei Ling's cut-off re-check (see the PR).
55. STK-49 build (3 Dec 2026, decision 23 and the 25 Nov answers): Paid in Bukku uses the bill decision permission
    (Finance Officer only after STK-51) with no second person; payment terms are changed by holders of both the
    settings page permission and `inventory.suppliers.manage.organisation`; bills recorded before STK-49 show "Terms not
    set" and nothing is backfilled. No existing assertion changed.
57. STK-49 Bukku reference (owner, 3 Dec 2026: "Bukku is where the Finance Officer works with their assistant"): the
    reference on a bill marked paid is sent only to holders of the bill record or decision permission (Finance Officer,
    Account Assistant); the Director's read-only view shows the date paid without the reference.

56. STK-46 hand-typed cost (owner, 26 Nov 2026, relayed by B.E.R.N.I.S.S, and confirmed by the owner on 3 Dec 2026):
    two new permissions, `inventory.cost.enter.organisation` (Finance Officer, Store Admin) and
    `inventory.cost.check.organisation` (Finance Officer, Store Admin, Director); the page also needs the existing
    `inventory.cost.view.organisation`. The hand-cost evidence migration and the grant migration (renamed on the port
    to `2026_12_03_100500` and `2026_12_03_100600`) keep the approved no-op downs that preserve history, guards and
    grants. Replay rule (a): an accepted hand cost restates the average from the entry onward, with a "Changed on" note
    on Stock value and the journal CSV; pre-STK-10B receipts may take a hand cost. Existing assertion changes approved
    by the owner: `RoleOneRolesTest` store_admin list (+2 permissions), `dd-12-inventory-headers.test.mjs` (Costs to fill
    in before Stock value; the Reports and checks count adds the `canFillCosts` link) and
    `classic-only-co6-kept-v2-inventory-home.test.mjs` (the guarded link is not one of the 16 common links).
58. Central store access (owner, 3 Dec 2026: "bagi akses jugak kepada dorang"): the page opens for holders of
    `inventory.warehouse.organisation` **or** `inventory.references.manage.organisation`, so the Director and the
    Administrator reach the request-day setting (and see the page's stock quantities, never cost). No new permission.
    Owner-approved existing assertion change: `CentralStoreTest` no longer expects the Director to be refused.
59. STK-62 answers (owner, 11 Dec 2026, coordinator session): delivery note numbers match ignoring case, spaces and
    punctuation; one note may be used once per purchase order of that supplier at that branch (still refused twice on
    the same order). Delivery order photos (STK-62b, built 11 Dec 2026) are **required** when receiving, JPG or PNG up to
    5 MB, 1 to 10 per receipt, and are seen by receivers at that branch, the Finance Officer, the Account Assistant and
    the Director; no new permission. Existing assertion change for the owner's OK at the PR:
    `PostgresVerifiedReceivingTest` (the second order with the same note is now received, not refused).
60. Inventory prototype review (owner, 11 Dec 2026, coordinator session; review page "Inventory prototype review"):
    (1) receiving keeps showing the ordered quantity (no blind receive); (2) Stock, SKUs, Stock review, Stock health
    and Batch safety holds become one Stock page with four tabs (Live stock, Masterlist, Expiry and batches, Not
    moving), not built yet; (3) today's catalogue and SKU codes stay (no new item ID format); (4) each supplier's own
    invoice name is saved on its supplier price list row, and an unknown name goes to the admin to pick or create the
    item (needs a migration), not built yet; (5) the holding limit is 90 days of stock; (6) "Too much on hand" uses
    that limit instead of 180 days; (7) Purchase Hub becomes one page with a basket (tick items, then RFQ, PO or
    transfer request; PO approval unchanged), not built yet; (8) the admin may "Hold the bill" while a supplier claim
    is open (off the due list, audited), not built yet.
61. STK-63 holding limit (built 11 Dec 2026, decision 60 items 5 and 6): days of stock = usable stock ÷ average daily
    use over the last 90 days (dispensed plus unreversed treatment-room use), whichever period Stock health shows.
    More than 90 days is "Too much on hand". Reorder suggestions show "Holds N days (over 90)" or "No use in 90 days"
    when stock, orders on their way and the suggestion together would pass the limit; the suggestion is not cut and
    still uses the 30-day average. Existing assertion change for the owner's OK at the PR: `StockHealthTest`
    (the 30-day view now counts the 810-day item as too much on hand: `slow` 0 becomes 1).
62. STK-64 Hold the bill (owner, 14 Dec 2026, "go with 8 then 4a"; decision 60 item 8). Built with two defaults the
    owner had not answered, to confirm at the PR: (a) who holds: the Finance Officer only, through the Paid in Bukku
    permission `inventory.supplier_invoices.approve.branch`, so no new permission (the Store Admin would need a new
    permission and the owner's OK); (b) a "supplier claim" is a typed reason on the hold, not a linked record, since
    KPOne has no claim record. The Director sees the reason but not the note. No existing assertion changed.
63. STK-65a supplier invoice name (owner, 14 Dec 2026, "go with 8 then 4a"; decision 60 item 4, first part). Saved on
    the price list row and shown when recording that supplier's invoice. Unknown names going to the admin to pick or
    create the item is STK-65b, not built yet. No existing assertion changed.
64. STK-65b unknown invoice names (owner, 16 Dec 2026, "C, then commit"; decision 60 item 4, second part). The person
    recording a supplier invoice may type the name printed on each line; a name not saved for that supplier, and not
    already waiting, waits in `inventory_invoice_name_checks` (migration `2026_12_16_100100`). The supplier manager
    (`inventory.suppliers.manage.organisation`, no new permission) sees a dark island on the Supplier price list that
    opens a side panel, one name at a time, with a live preview: Save name puts it on one of that supplier's active
    price list rows through `SupplierTermsService::update` (unique name, history, audit), Not needed closes it. A new
    medicine is added in Setup and given a price list row first. The audit holds ids and counts, never the name.
    `resolved_term_id` has no foreign key, so STK-13's own rollback test still drops its table alone. No existing
    assertion changed.
65. STK-61 Return and partial dispatch (owner tick box, 25 Nov 2026; design note `STK-61-DESIGN.md` rev 2, Daniel's
    conditions; built 16 Dec 2026 under the owner's overnight go-ahead). **Return:** an independent approver (not the
    proposer, reporter, counter or recounter) may return a write-off, count or reversal case waiting for approval, with
    a fixed reason (wrong quantity, wrong batch or location, wrong reason, not needed, other with a 200-character
    encrypted note). Nothing moves in stock; the case shows "Returned" and the proposer starts a new one. A returned
    reversal frees its original, so `reverses_case_id` is no longer unique: the case trigger refuses a second live
    reversal under the original's row lock (migration `2026_12_16_100200`). **Partial dispatch:** each stock request
    line goes in full, in part or not at all (0), never more; less needs a reason (not enough stock, batch expires
    too soon, keeping stock for this branch, other with a note), checked in the service and the line constraint
    (migration `2026_12_16_100300`). An all-not-sent dispatch is refused. A not-sent line moves nothing and gets no
    receipt line; "6 of 10" received in full is not a shortage. The rest is not kept open: the receipt offers "Ask
    for the rest", a new request pre-filled with the shortfall. The audit holds reason codes and counts, never the
    note. No existing assertion changed: no test pinned the old "must match the approved request" rule.
66. STK-72 delivery order quantity (owner, 16 Dec 2026, after the inventory audit: build the DO column of the prototype's
    matching table). Each received line may carry the quantity printed on the delivery order ("On the delivery order",
    optional, on both receiving forms), stored on `inventory_receipt_line_evidence.delivery_note_quantity` (migration
    `2026_12_16_100400`, nullable, not negative). It is added to the receiving payload only when given, so earlier
    receipts and reviews keep their hash. Supplier bills show "On the DO" beside ordered, received and invoiced, summed
    over receipts not reversed, and only when every such receipt recorded it ("Not recorded" otherwise). It changes no
    stock, match result or approval. No new permission.
67. STK-73 Item not on this list (owner, 16 Dec 2026, "Hold for review"). On PO receiving, an order row has an "Item
    not on this list" button: the receiver (`inventory.receiving.branch`) picks the SKU with the search-as-you-type
    picker and records quantity, batch, expiry and the delivery order number. The SKU must not already be on the order.
    The stock goes into the order's destination as `adjustment_in` (reference `inventory_unordered_item`, not
    `purchase_receipt`, so it never shows on Costs to fill in, whose hand-cost guard needs a goods receipt) and the
    batch is held exactly as a quarantined receiving lot (`other_safety`; a batch already held keeps its own hold). A
    Finance Officer or Director (`inventory.supplier_returns.approve.branch`, the supplier return approvers), never the
    recorder (service, inbox and a PostgreSQL check), decides once: **Add to the order** (needed, agreed with the
    supplier) adds a purchase order line with ordered = received = the quantity and the estimated cost from the
    supplier's active price row (null if none), or grows that line for a second extra of the same SKU; the order
    status is recomputed and its `lock_version` bumped; the item's own hold is released. **Return to the supplier**
    (not needed, wrong item, damaged, expiry too short; credit note number optional) posts `adjustment_out` and releases
    the hold. The STK-7 supplier return path was not used: it needs a goods receipt lot and its PostgreSQL trigger ties
    every `supplier_return` movement to one. No delivery photo (ReceiptPhotoService is tied to a goods receipt). Table
    `inventory_unordered_items` (migration `2026_12_16_100500`, decided once, never deleted); an "Items not on the
    order to decide" Approvals source. No new permission. Known limits: a Store Admin can receive but holds no batch
    hold permission, so recording refuses for them, as a quarantined receiving lot already does; the stock-in is
    uncosted (no `purchase_receipt`), so weighted average cost and the journal summary count it as an adjustment.
68. STK-74 Supplier claims (owner, 16 Dec 2026, "Finance, open to settled"). The Finance Officer opens a claim from a
    supplier bill (not a rejected one) through the bill decision permission `inventory.supplier_invoices.approve.branch`,
    so no new permission: a fixed reason (short delivery, damaged, wrong item, over-charged, other with a 200-character
    encrypted note), the bill lines it concerns with a quantity and/or amount each (never more than billed or received,
    or than the line's amount), and the amount claimed in sen (not more than the bill). Status: Open, Sent (the date
    only; KPJaya sends nothing), Credit note received (the supplier's number and amount), Closed; Open or Sent may close
    with a fixed reason (supplier refused, settled another way, opened by mistake). One claim not closed per bill; a new
    claim may follow a closed one. **Hold link:** the open form offers "Hold the bill too", ticked when the bill can be
    held (Finance, matched or accepted, unpaid, not already held); it calls the STK-64 hold service in the same
    transaction with a key derived from the claim's key and the claim reason mapped to a hold reason, so a retry holds
    nothing twice. Otherwise the bill's hold state shows as before. Closing a claim does not release the hold: Finance
    releases it with the existing button. Others who see supplier bills see claims read only; amounts only with
    `inventory.cost.view.organisation`; the note and credit note number only to bill recorders and deciders (like the
    hold note and Bukku reference). A claim chip on the bill row and an "Open claims" filter on Supplier bills. Tables
    `inventory_supplier_claims` and `inventory_supplier_claim_lines` (migration `2026_12_16_100600`) with PostgreSQL
    checks keeping each status and its fields consistent. The audit holds ids, codes and amounts, never the note or the
    credit note number. No existing assertion changed.

## 7. Open items and known limits

### Handoff, 27 Nov 2026 (Zulkifli's session retired; owner decision: one slice per fresh session)

**Next slice: Clean Look Stage 1 restyle** of the Inventory pages in place (stock, receiving, count, Report a
difference), due Sat 28 Nov 20:00 MYT, for the Puchong live test on Mon 30 Nov. Stage 0 (tokens #1120, shell #1125,
card and sheet tokens #1129, spec #1119) is on main. Shared components only, no duplicate pages; fast process (Daniel
OK + Mei Ling OK + green CI on the exact head with main contained). B.E.R.N.I.S.S put it FIRST, before the HQ slices.

**Merged since 24 Nov:** REL-STK (#1105), STK-45 Report a difference (#1110), TOAST-INV (#1111), IMP-1 catalogue
import (#1122; decision 51).

**Open branches (all pushed; no PR open for any of them; each was built on main of 25 Nov and needs main merged in
only when B.E.R.N.I.S.S calls its turn):**

| Slice | Branch | Head | State |
|---|---|---|---|
| STK-47 + STK-60 (central store HQ page, Thursday request day) | `feature/stk-47-60-central-store` | `a3d41c388` | **Superseded 3 Dec 2026:** ported to `main` as `feature/stk-47-60-central-store-v2` (decision 53); do not merge this branch. Was: Built; Mei Ling code OK. **To do:** change "No dispensing data" to Daniel's "No use in 30 days" (muted, no colour); shots 1440 and 390, light and dark; owner answers (below); TEAM.md decision. |
| STK-50 + STK-51 (Director-only PO approval, close and short-close; Finance-only supplier bill decisions) | `feature/stk-50-51-approver-narrowing` | `4e1bed537` | **Superseded 3 Dec 2026 (decision 52):** STK-50 dropped, STK-51 rebuilt from `main`; do not merge this branch. Was: Built; Mei Ling code OK. Owner ticked it and every listed assertion. **Open:** owner tick for `tests/Feature/InventoryWalkSeederTest.php:87-90` (approver Finance Officer → Director); that one test fails until then. Adds TEAM.md decision 52 on the branch. Pre-deploy check: `model_has_permissions` has no rows for the two narrowed permissions. |
| STK-48 (RFQ before the PO) | `feature/stk-48-rfq` | `caf642d0c` | **Superseded 3 Dec 2026:** ported to `main` as `feature/stk-48-rfq-v2` (decision 54); do not merge this branch. Was: Built incl. Mei Ling's fixes (edit form keeps estimates for cost-view holders, two-process races). **To do:** Mei Ling's re-check of `a4852e0e8..caf642d0c` (cut off by the usage limit); shots; owner link answer; TEAM.md decision. |
| STK-49 (payment terms, bill due dates, Paid in Bukku) | `feature/stk-49-supplier-bill-due-dates` | `92408ed5a` | **Superseded 3 Dec 2026:** built on `main` as `feature/stk-49-supplier-bill-due-dates-v2` (decision 55); the design note is now on main. Was: Design note final (rev 2 + Daniel); **not built**. Merge after STK-51. |
| STK-46 (cost typed by hand, second-person check) | `feature/stk-46-hand-typed-cost` | `b62d84357` | **Superseded 3 Dec 2026:** ported to `main` as `feature/stk-46-hand-typed-cost-v2` from `feature/stk-46-ui-publication` (decision 56); do not merge the old `feature/stk-46-*` branches. Was: Design note final (rev 2 + Daniel); **not built** (the build was cut off before any commit). |
| STK-61 (Return on a waiting write-off; Change quantity / Not sent at dispatch) | `feature/stk-61-writeoff-return-dispatch-quantity-v2` | see PR | **Built 16 Dec 2026** (decision 65). No existing assertion changed. |

Design notes for all six live on their branches as `docs/teams/inventory/STK-<n>-DESIGN.md` (STK-47-60 and STK-61
as named). Backup branches pushed on 27 Nov: `backup/feature-stk-52-pack-conversion-local`,
`backup/validation-stk-43-reorder-sold-shots-local`, plus several old `validation/*-shots` branches and `pr678`.

**Owner decisions of 25 Nov not yet in section 6** (each slice's PR records its own decision; do not ask again):
- STK-50/51 approved with all listed assertion changes (decision 52 on its branch).
- STK-46: new permissions `inventory.cost.enter.organisation` (finance_officer, store_admin) and
  `inventory.cost.check.organisation` (finance_officer, store_admin, director); replay rule (a), correct the average
  from the start with a "Changed on <date>" note on Stock value and the journal CSV; pre-STK-10B receipts may take a
  hand cost labelled "pre-STK-10B cost".
- STK-49: "Payment terms (days)" on the Suppliers settings page, with the one changed assertion in
  `tests/Frontend/supplier-settings.test.mjs` approved; Paid in Bukku has no second check. Adlina agreed the label
  and asked for a small update route on `SupplierSettingsController`/`SupplierSettingsService` (field map, so contacts
  can follow; don't reuse the old PATCH); she reviews the diff.
- STK-61: the remainder after a partial dispatch becomes a NEW request.

**Questions still with the owner (via B.E.R.N.I.S.S):**
1. May the Central store (STK-47) and Quotes/RFQs (STK-48) links go in the Inventory task links? That changes
   `tests/Frontend/dd-12-inventory-headers.test.mjs` (lines ~21-50, the exact list of 18 links; line ~69, "Orders and
   suppliers · 7").
2. The request-day reminder: show it only to people who can send a store request (stock-request create plus
   `inventory.warehouse.organisation`; recommended), or let CAs request from the store.
3. `InventoryWalkSeederTest.php:87-90` (above).

**Known limits recorded by the builds:** the central store's "Open" links reach only requests the Inventory panel
lists (the branch's 50 newest); a store-wide request list is a follow-up. RFQ prices and quote versions are on the RFQ
(`current_quote_id`), not the PO.

### CL2-STOCK-B, 27 Nov 2026: Clean Look Stage 2 for purchasing, receiving, suppliers and transfers

Session stock-b (Hana Lead for this slice, Mei Ling Reviewer, Wei Jie designer), coordinator B.E.R.N.I.S.S. Look-only
restyle in place for the owner's boss's test on Mon 30 Nov 08:30 MYT. No PHP, route, prop, payload, permission,
migration, validation, money or test-assertion change in any of the PRs below.

| PR | Branch @ head | Scope | State (28 Nov, 00:30 UTC) |
|---|---|---|---|
| #1268 (1/2) | `feature/cl2-stock-b-1` @ `2ea29ce2` | `PurchaseRequests`, `SupplierInvoices`, `SupplierReturns`, `SupplierTerms`, `ReorderSuggestions`, `BranchReplenishment`, `Skus`, `OpeningImport`; components `VerifiedReceivingForm`, `ReceivingReviews`, `TransferReceiptForm`, `TransferDifferences`, `MyDifferenceReports`, `ReportDifferenceSheet`, `PackConversionBlock` | **Merged** 27 Nov 2026, 20:39 UTC |
| #1284 (2/2) | `feature/cl2-stock-b-2` @ `79a1252b` | Only the "Purchase Orders & Receiving" and "Stock Requests & Transfers" sections of `InventoryOperationsPanel.vue` (13 lines) | **Merged** 27 Nov 2026, 21:23 UTC. Opened at the owner's request ahead of the coordinator's hold for stock-a's #1270; #1270 merged first and no conflict arose (different lines of the same file) |
| PR 3 | `feature/cl2-stock-b-3` @ `7fc631a9` | `InventoryServicesSettings/Suppliers.vue`, `MedicineDetails.vue` | **Dropped** (coordinator): Adlina restyled both in #1264. Branch left unused; do not open it |

**File ownership agreed through B.E.R.N.I.S.S (27 Nov):** stock-a owns `Inventory/Index.vue` and
`InventoryOperationsPanel.vue` except the two sections above, which stock-b owns; stock-b owns `BranchReplenishment`
and every page and component in PR 1. The Suppliers and Medicine details settings pages are Catalogue & settings
(Adlina), as CLEAN-LOOK-SPEC section 11 says.

**How the restyle was done (copy it for later Inventory pages):** page frame `mx-auto flex w-full max-w-7xl flex-col
gap-6 px-4 py-6 lg:px-8`; top-level boxes `rounded-xl border bg-card p-4 shadow-card sm:p-5`; long lists as one card
with `divide-y`; a box inside a card is a `rounded-[10px] bg-card-quiet` well (never a bordered box, never a well in a
well); raw buttons are pills (`rounded-full`, outline `border-input` for row actions, one `bg-primary` fill per view);
raw fields `rounded-[10px] border-input bg-field-fill`; status chips get a `bg-current` dot plus the word; card titles
15/600, labels 13/500, help 12.5; palette classes replaced by `warning-wash`, `success-wash`, `destructive/10`.

**Pinned class strings kept on purpose** (changing them changes an assertion, which needs the owner's tick):
`stk16` select `h-11 rounded-md border bg-background px-3 lg:h-9` (ReorderSuggestions); `stk18` summary
`rounded-md border bg-muted p-2 text-sm` (PurchaseRequests); `stk10b` `grid gap-1 text-sm` before "Total paid"
(VerifiedReceivingForm); `stk13` the SupplierTerms price label needs `canSeeCost` within 80 characters, so its labels
stay `gap-1 text-sm`; `stk30`/`stk43` the ReorderSuggestions `<dt class="text-muted-foreground">`; `stk6` needs a
`dark:` class in `TransferDifferences`; `co6` pins the two panel `<section>`/`<h3>` lines; `receipt-row-labels` pins
the receipt line labels and `rounded-lg border p-2 sm:grid-cols-2`.

**Demo-only (not built):** InvRfq (STK-48 not merged); the demo's three-column work layout with Approval and
Printable order side panels; the "Ask for these" side card on reorder suggestions; toasts with "Next" links.

**Left as is, for a later look PR:** `PurchaseOrderPrint` (prints stay white); the filled Approve buttons on panel
rows (B.E.R.N.I.S.S: OK for now); the pinned `stk16` select and `stk18` summary still use the old look.

**Evidence:** screenshots on `validation/cl2-stock-b-shots` (folder `cl2-stock-b-shots/`, with `pr2/` and `pr3/`),
1440 light, 1440 dark and 390 light, none scrolls sideways. Task-owned Postgres 18 with `KPOneDemoSetupSeeder` and
`KPOneInventoryWalkSeeder`, plus synthetic records made through the app: one purchase request, one partial receipt
(200 capsule) and one stock request Store → Dispensary.

**Working notes for the next session:** the walk seeder needs `KPOnePresentationSeeder` then `KPOneDemoSetupSeeder`
first, and a local Postgres container needs `DB_SSLMODE=disable`. Serve with PHP's built-in server and Laravel's
`vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php` router, or the built assets get redirected.
`nav-02-top-bar` fails unless a `php` shim pointing to `kphp` is first on PATH. If Docker Hub rate-limits the
`postgres:18` pull, retry after a minute.


- **Recall lifting with one Director (owner, 16 Nov 2026: "note it, decide before go-live"):** only a Director
  holds `inventory.recalls.lift.organisation`, and the Director who started a recall can never lift it (STK-25:
  service and PostgreSQL). With one Director, a recall started in the pilot cannot be lifted. Options to decide
  before go-live: (a) a second Director account; or (b) let a Finance Officer lift a recall a Director started,
  which grants a new permission and needs the owner's approval. Found while checking Kavitha's guide (#906); the
  guide says it plainly.
- **STK-10 valuation:** built as STK-27 to STK-29; policy approved verbally by the accountant (decision 49). STK-10B (cost evidence) is merged; its
  limits: opening balances still take a whole-sen cost per stock unit with no cost source; the legacy goods
  receipt line keeps only `unit_cost_sen`; Ask KPOne does not show `cost_total_sen` or `cost_source` until the
  Agent platform's AG-7b. Label batch and expiry is the Dispensary
  team's DSP-2 (merged).
- **Parked review (2026-10-21):** supplier invoice match (STK-22), the printable purchase order (STK-20) and reorder
  suggestions (STK-16, STK-30) are now built. `InventoryController::referenceData()` is bounded: since the pilot scale
  limits (PR #176) each list comes from `InventoryPickerService::choices()`, 25 rows by default and 100 at most, with
  search for the rest (checked 2026-11-15; this line said "unbounded" until then).
- **Found while writing the pharmacist pack (STK-36):** the transfer gaps are closed by STK-37 (#624). Still open:
  the FEFO audit entry records that an exception was chosen, not which reason,
  and a re-save before completion loses the earlier reason; no report lists FEFO exceptions; no short-dated
  warning at Dispensary. Each waits for the pharmacist's answers and the owner.
- **STK-40 blind count limits:** other stock pages (Inventory home, stock movement report, reorder list) still show
  levels; a determined checker could look there. Guessing is closed by STK-40b: every count is recorded, so nothing is
  learnt before it is saved.
- **STK-40b limits:** only the person who recorded a differing check may add its reason, so if they leave, the check
  stays "Difference: reason needed" (no fallback person; the owner decided on 16 Nov that only the recorder adds the
  reason for now).
- **Pilot staffing:** the controlled-register checker cannot be anyone who recorded a movement on that register
  since the last check, so a controlled-delivery day needs a third person (raised with the owner, 2026-11-12).
- STK-31 limits: the cross-branch guard is insert-only; stock request creation takes an optional retry key since
  STK-39 (a double press or retry returns the request already made); one low-stock query per other branch.
- STK-37 limits (Mei Ling, low risk, the same as for dispensing): stock in transit is not re-checked on receipt, so
  a batch recalled or held while in transit still lands (dispensing refuses it there); a recall locks only the
  chosen SKU's batches, so a sibling SKU's batch with the same number is not serialised against it; item
  deactivation and expiry edits do not take the batch lock. Direct transfer has no screen today.
- STK-35 limits: the organisation lock is held while a large import records (up to 500 rows); an import racing a single opening
  is covered by a two-process test since STK-38 (`PostgresOpeningImportTest`: one opening, the other refused); `crypto.randomUUID()` needs a secure context; a held existing batch is
  reused without the row saying so. The file is never stored, only its SHA-256.
- STK-33 limits: about 8 queries per page and the whole branch loaded before slicing, not load-tested; an index on
  `(source_location_id, occurred_at)` and `(destination_location_id, occurred_at)` may be needed later; "used"
  leaves out a treatment usage reversed after the period, as Reorder suggestions and Insights do.
- STK-21 limits: a short close cannot be undone (raise a new order for the rest); the printed purchase order does
  not show a short close.
- **Professional questions** for a pharmacist or the regulator: regulated items, registers, FEFO policy,
  retention. They are collected in `docs/pilot/controlled-register/REVIEW.md` and
  `docs/pilot/inventory/PHARMACIST-REVIEW-PACK.md` (STK-36).
- Quarantine holds the whole batch at that branch; corrections reverse a whole untouched receipt; a wrong
  item is rejected, never substituted.
- Privileged direct SQL is outside the ledger guard; no PostgreSQL guard was added in STK-6A. STK-6 adds one
  narrow guard: a new `transfer_receipt` movement must have receipt-line or resolution evidence.
- STK-6 limits: a difference is resolved whole, once (no partial resolution); extra stock never enters stock
  through a transfer (keep it via a governed stock count); an item that arrived but was never on the dispatch
  is not recorded here; receiving without lines still means "everything arrived"; direct one-step transfers
  within a branch have no in-transit stage and are unchanged; a warehouse destination needs the existing
  warehouse permission to receive or resolve.
- STK-7 limits: one return covers part or all of one receipt lot (several lots need several returns); only
  lots from a verified, uncorrected receipt at the branch's own receiving location can be returned; a credit
  note is a reference and an optional amount only (no payment, invoice match or supplier balance); once
  dispatched a return cannot be undone in KPOne (a supplier that sends stock back is received as a new
  delivery); the Stock movement summary shows supplier returns under "Adjusted" (report owned by the Reports
  team); returning stock never releases a batch hold.
- STK-8 limits: one entry is one batch at one location; expired, held or unavailable batches are refused for
  use and waste (use the governed Write-off); a reversal is refused once a governed count or write-off has
  posted for that batch and location; entries are not linked to a patient or visit and create no bill; no kits
  or bundles; the treatment room is optional and only a label; a reversal returns the whole entry (no partial
  reversal) and an entry can be reversed once; the Stock movement summary shows usage, waste and their reversals
  under "Adjusted" (report owned by the Reports team).
- STK-9 limits: a scan only finds a SKU (or highlights a receiving line); it never ticks, fills or posts anything,
  and the batch is still picked by hand; supplier GS1 batch and expiry data in a barcode is not read; camera
  scanning works only where the browser has a built-in barcode reader and on a secure (https) page, so iPhone and
  iPad use a scanner or typing; a legacy shared code is refused by the lookup until it is fixed on Pilot readiness
  (reference managers only); a typed exact SKU code also matches; dispensing has no scanning yet (Dispensary team);
  there is still no general SKU edit screen in Stock setup.
- STK-11 limits: nothing writes `dispensary_return` until DSP-7 merges; the pairing of each such movement with its
  check row is Dispensary's deferred trigger (in DSP-7's migration); expired returned stock stays on the STK-4
  "expired on hand" list, on purpose, because it still has to be written off; a two-stage transfer never touches a
  returns location; there is no page that lists returns stock by itself (it shows in the stock view and STK-5).
- Debt (Daniel, V2 page 5 review): supplier-return server messages print quantities as "6.000 unit" (three decimals,
  singular unit), the Classic wording. The V2 page shows them as "6 units" in the browser; the server text and the
  Classic page are unchanged. A server fix would change existing assertions, so it waits for its own approval.
- **STK-42 limits (Mei Ling's code review):** for a cost viewer, every Stock review load (including searching or
  paging the other lists) reads every at-risk row and replays the stock history of those SKUs to value them. Fine at
  clinic scale; above `AT_RISK_VALUE_SORT_LIMIT` (2,000 rows) the list falls back to expiry order and says so. Hana
  caps a SKU's own alert days at 90, so a SKU set above 90 can be expiring on the page before the analyst sees it.
  Patient-returns stock is left out of the at-risk list by the same rule as "Expiring soon" (tested by STK-11), not by
  a test of its own.

### Clean Look Stage 2, stock pages (Mei Ling, 27 Nov 2026)

**PRs:** #1270 (`feature/cl2-stock-a`) merged 27 Nov 16:59 UTC as `228446747` (head `7574bab6`, CI green on that
head). #1275 (`feature/cl2-stock-a-2`) merged 27 Nov 21:48 UTC as `d4a42f8a5` (head `d3707d3a`). The coordinator updates
branches from main (do not merge main in yourself). Shots:
`validation/cl2-stock-a-shots`, folders `docs/validation/cl2-stock-a/` and `docs/validation/cl2-stock-a-2/` (1440
light, 1440 dark, 390 light; synthetic data from `KPOneInventoryWalkSeeder`).

**File ownership (coordinator, 27 Nov):** stock-a owns `Inventory/Index.vue`, `InventoryOperationsPanel.vue` except
the "Purchase Orders & Receiving" and "Stock Requests & Transfers" sections, StockHealth, GovernedStock, BatchHolds,
Recalls, TreatmentUsage, ControlledRegister and Show, StockReview, Readiness, MedicineSales, DifferenceRowMenu and
InventoryReferenceDataPanel (no change needed). Stock-b owns BranchReplenishment, the purchasing, receiving,
supplier and transfer pages and the other `components/inventory` files. `StockValue.vue` is in the Reports PR.
`ScanInput.vue` (shared with Dispensary) and the print pages stay unchanged.

**What changed:** spec page padding (16/24/32), `rounded-xl border bg-card` cards (shared shadow), token fields
(`border-input`, `bg-field-fill`, 10 px), pill buttons 44 px below 1024 and 36 px from 1024 (`self-center` in
stretched flex rows, or they become circles on phones), `card-quiet` table headers and wells, `warning-wash` and
destructive washes instead of amber or red palette classes, one filled button per view (Treatment room usage
Search buttons are outline). No wording, route, prop, server, permission, migration or assertion change.

**Pinned classes kept as they are (tests):** `min-h-11 w-full rounded border px-3 disabled:opacity-40 sm:w-auto
lg:min-h-9` (stk23, GovernedStock Start count); `group rounded-lg border bg-card` (stk44, Medicine sales
disclosure); the hub's `[&_thead_th]:text-sm`, `font-semibold`, `grid grid-cols-3 gap-2 sm:gap-3`, `lg:grid
lg:grid-cols-3`; the title-case headings in InventoryOperationsPanel (i2-inventory-operations). Prettier sorts
Tailwind classes, so a class added inside a pinned string moves into it and breaks the test: leave pinned strings
alone. StockHealth keeps its flat template (the side card is placed by grid columns), because extra nesting
re-wraps the explanation text that stk33 matches across lines.

**Demo-only, not built:** InvLanes, InvTimeline, InvMyWork, InventoryFlow (maps and trackers); the demo's
master-detail layouts (pick a row, selected-batch panel, "Who does what" side help) on holds, counts, write-off,
recalls, usage and the controlled register; Stock health's expandable rows and clickable filter tiles.

**Tooling notes:** the cloud session's system PHP is 8.3, so `npm run build` (Wayfinder) and frontend tests that call
PHP need a `php` shim to `kphp` first on PATH. A task-owned Postgres 18 needs `DB_SSLMODE=disable`. Serve with
`php -S` and Laravel's `server.php` router, or built assets return HTML. Seed order for populated stock shots:
`migrate:fresh --seed`, then `KPOnePresentationSeeder`, `KPOneDemoSetupSeeder`, `KPOneInventoryWalkSeeder`; sign in
as `demo.ca_supervisor` (Medicine sales needs `demo.director`).

## 8. Rules (every task)

- Read `CLAUDE.md`, `AGENTS.md`, `docs/BASELINE.md`, `docs/reports/ANALYSIS-STOCK.md` and this file first.
- Never open, print or edit `.env`. Synthetic `.test` data only.
- Every state change: backend permission and branch scope, `DB::transaction`, row locks, `lock_version`,
  idempotency where retried, and a structural audit row with identifiers only.
- Every stock movement goes through the ledger writer allowlist; never write balances or movements directly.
- Exact thousandth arithmetic through `StockUnitQuantity`; refuse negative stock and overflow.
- Independent-person rules are never weakened without an owner decision recorded in section 6.
- Any permission granted to `ca` is also granted to `medical_assistant` (MA-1a); a new grant names both.
- Do not change any existing test assertion without the owner's approval.
- Full gate before hand-off on a task-owned PostgreSQL 18 database, including every inventory contention
  test with none skipped; screenshots at 1440 and 390 px, light and dark, for any screen change.
- Screen changes: Wei Jie sketches the layout before building and checks the 390 and 1440 px light and dark
  screenshots against `docs/design/CHECKLIST.md` before hand-off; new pages and layout changes also go to Daniel
  through B.E.R.N.I.S.S (section 6 item 25).
- Backup push to the piece's own feature branch whenever stopping to wait for the owner (section 6 item 26).
- Open the PR only after the owner says "ship it" (directly, or relayed by B.E.R.N.I.S.S (formerly LUCY), the coordinator
  session; see section 6 item 16); never merge. If a relayed message conflicts with something the owner said
  directly, stop and ask the owner.
- Record every new owner decision in section 6 and every finished piece in section 5, in the same PR.
- Do not edit `docs/BASELINE.md` in a team PR; the coordinator records delivery status there. If a PR changes
  an authorisation boundary (a permission, a role grant, an owner decision), say so in the PR description.

## 9. Backlog (next pieces, in order)

Chosen by the owner on 2026-11-05; built one by one in this order, each its own PR. Choosing them is the owner's
authorisation to build them; the coordinator records it in `docs/BASELINE.md`. Each follows the
matching proposal in `docs/reports/ANALYSIS-STOCK.md` section 8 unless an owner decision below says otherwise.

1. **STK-6 Transfer shortages.** *Merged in PR #217.* The receiving branch records actual receipt lines (accepted, short, damaged,
   extra); dispatch and receipt reconcile without forcing a full receipt; a different person resolves each
   difference, append-only. **Owner decision 2026-11-05: resolvers are the write-off approvers (CA Supervisor,
   Finance Officer, Director), never the person who received the transfer.**
2. **STK-7 Supplier returns.** *Merged in PR #233.* Return request, approval and dispatch tied to the receipt and batch, with a
   credit-note reference; no payment engine; Finance sees commercial references without patient data. **Owner
   decision 2026-11-05: a CA Supervisor requests; a Finance Officer or Director approves, never the requester.**
3. **STK-8 Treatment-room usage.** *Merged in PR #244.* Dedicated non-dispensed usage and waste records and movements (not hidden
   in adjustments); no billing bundles; not linked to a patient unless separately authorised. **Owner decision
   2026-11-05: CA and CA Supervisor record usage; every entry audited and shown in stock reports.**
4. **STK-9 Barcode scanning.** *Merged in PR #253.* Scan a known code to pick the item and batch when receiving, counting or
   dispensing; codes map locally; no external lookup; scanning never authorises an action by itself. Label
   batch and expiry printing belongs to the Dispensary team's DSP-2.
5. **STK-11 Patient returns location (for DSP-7).** *Merged in PR #279.*
6. **STK-10 Valuation.** *Analysis merged in PR #289; option B (STK-10B) merged in PR #309 (`a1a44d8`), on
   the owner's "yes, do option B" (section 6 items 29 to 31).* Valuation was later built on draft defaults (item 7
   below) and the accountant approved the policy verbally on 25 Nov 2026 (decision 49, REL-STK). *Analysis only (owner request 2026-11-05):* `docs/reports/ANALYSIS-STK-10.md` lists what
   KPOne records about cost today, the gaps, and the questions an accountant must answer. Nothing is built until
   the owner chooses an option and, for a valuation or export, the accountant's written policy exists.
7. **The 2026-11-11 programme (section 6 item 32), status on 2026-11-12:**
   - Merged: STK-12 to STK-26, STK-30, STK-30b, STK-31, STK-33 to STK-37, STK-15b and STK-15c (section 5).
     Design follow-ups merged: DD-75 and DD-76 (#629) and the compact summary tiles (#633).
     STK-37 was added on 2026-11-12 from a gap found while writing STK-36.
   - Unparked on 2026-11-15: the owner has no accountant or clinic policy ("just do first ... act like one"), so
     B.E.R.N.I.S.S set draft defaults as the accountant. STK-27 (weighted average cost, the read-only engine
     `WeightedAverageCostService`, gap defaults a to f) is built; STK-28 (stock value, COGS, margin and RM losses,
     with a "supplier credit difference" line and the new permission `inventory.valuation.view.organisation` for the
     Director, to be approved) and STK-29 (monthly journal summary CSV) follow. Every figure said "Set by KPOne
     defaults at the owner's instruction; not professional accounting advice." until REL-STK (decision 49).
   - STK-28 merged (#829): the permission is the owner's decision (Director only, with margin). STK-29 (this PR): the
     monthly journal summary CSV on the Stock value page, one calendar month, plain journal lines with debit and
     credit columns, a check line that must be exactly 0.00 (an unbalanced journal is refused), and one audit row per
     download. The supplier credit difference sits between Stock losses and Accounts payable (a credit note does not
     move the average); All branches counts stock in transit, so transfers net to zero (B.E.R.N.I.S.S for the owner).
     For the accountant's review (Daniel, readability, not built): a header line "Lines are dated at the end of the
     period shown."; and the memo amounts (opening, closing, check) in their own "Memo (RM)" column or block rather
     than in the Note column.
   - Parked until there is real usage history: STK-32 (seasonal usage forecast).
