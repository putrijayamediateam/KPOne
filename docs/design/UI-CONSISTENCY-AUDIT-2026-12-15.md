# KPOne UI/UX consistency audit, 15 Dec 2026

Read-only audit of the staff and patient frontend. **No code was changed.** Not committed; for the owner's review.

- **Scope:** `resources/js` (555 `.vue`, 672 `.ts`), `resources/css` (3 files, 2,218 lines), `resources/views` (15 Blade files,
  including the MC, referral and attendance prints and the 403 page), the Tailwind 4 tokens in `resources/css/app.css`.
- **References read first:** `docs/design/PAGE-REVIEW-PLAYBOOK.md`, `TABLE-RULE.md`, `CLEAN-LOOK-SPEC.md` (tokens, type,
  components), `GUIDE.md` (headings), `docs/teams/design/TEAM.md`.
- **Base:** working tree on `main` at `168228bcb` (after #1662). The NAV-2/NAV-3 side panel is included as it is in this tree.
  The inventory StockHealth and ReorderSuggestions pages are owned by another session; they were read, not judged in depth.
- **Paths** in this report are relative to `resources/js/` unless they start with `resources/`, `app/`, `routes/` or `bootstrap/`.

## 1. Executive summary

### Method

1. **Counts** come from `grep` and small Python scanners over every `.vue`/`.ts` file (class tokens, element tags,
   attributes, label text). Scanners that read multi-line tags are heuristics: treat counts as about ±10 %.
2. **Judgement checks** (safety screens, status badge mapping, forms, tables, formatting) were done by reading the files.
   Three read-only helper agents did the per-file reading for Dispensary/Clinical/Billing/Panel Claims, status badges,
   and forms/tables/formatting. I re-read the worst example of every one of their findings in the source before
   putting it here; where I could not confirm something it is marked **unsure**.
3. **Verdicts:** PASS (one pattern, no real defect), INCONSISTENT (several patterns, no harm), BROKEN (wrong for users or
   unsafe). Anything that needs a browser is **NEEDS VISUAL CHECK** with the route.
4. **Scores (0–100)** are a heuristic, not a measurement: each category starts at 100 and loses 20 per BROKEN finding,
   8 per INCONSISTENT finding and 3 per minor finding, then +10 back where a strong shared component already carries most
   screens. They are for ranking categories, not for tracking over time.
5. Server code (controllers, FormRequests) was **not** audited. Several safety findings below are client-side gaps that the
   server may already catch (`lock_version`, validation). They still matter for the user (they get a late error or none).

### Scores

| Category | Score | One-line reason |
|---|---|---|
| Colour tokens and semantics | 62 | Good token set with contrast tests; status colours disagree across modules (18 conflicts) |
| Typography | 70 | One clear page-title style in `PageHeader`; 223 text sizes below the 12 px floor; 5 page-title sizes |
| Spacing, radius, shadow | 72 | Card recipe used 307 times; 10 arbitrary radii, 4 field shapes |
| Buttons | 66 | Strong `Button` component (1,358 uses); 566 raw `<button>`s, ~25 hand-built blue main buttons |
| Forms | 64 | Labels and `InputError` are excellent; required marker done 4 ways; no IC/phone input help |
| Tables and lists | 50 | `OperationalTable` scrolls sideways by default against TABLE-RULE; 43 files with raw tables |
| Status badges | 45 | 8 shared pieces + ~20 local maps; Panel "Paid" shows grey; queue colours inverted on one page |
| Overlays and feedback | 52 | Good dialog component; 19 irreversible writes with no confirm on safety screens |
| State screens | 48 | `EmptyState`/`ErrorState` widely used; 404/419/500/503 fall back to Laravel's default pages; 403 is a bare "Forbidden" |
| Navigation | 68 | Back button and active state consistent; unsaved-changes warnings only in a few areas |
| Terminology and language | 82 | Staff English, patient BM respected; one English error on the BM form; a few Title Case labels |
| Data formatting | 58 | RM spacing consistent; ~20 local money formatters; 12 h vs 24 h clock both "shared" |
| Accessibility (static) | 70 | Icon buttons named, focus rings on shared parts; forbidden grey `#86868b` text; confirm focus on destructive OK |
| Responsive (static) | 66 | Controls grow to 44 px below 1024 px; tablet landscape (1024–1366) gets 32–36 px |
| Safety-critical screens | 40 | Void/Finalize/Remove without confirm; dispensing quantity unchecked; clinical note editable after completion |

### Top 10

| # | ID | Severity | Finding | Where (worst) |
|---|---|---|---|---|
| 1 | S-01 | P0 | **Void for reissue** posts straight away, no confirm, no invoice number or amount shown | `components/billing/BillingWorkspace.vue:1762-1772` |
| 2 | S-02 | P0 | Dispensing medicine quantity has no client-side check (0, negative, text go to the server) | `components/dispensary/PackQuantityField.vue:123-128` |
| 3 | S-03 | P0 | Clinical note, vitals and diagnoses stay editable after the consultation is completed; saving just fails silently | `pages/Clinical/Show.vue:2131` (note), guard only at `:1055` |
| 4 | S-04 | P0 | **Remove service** sits next to **Confirm and save**, same look, no confirm | `pages/Dispensary/Show.vue:3195-3212` |
| 5 | B-01 | P0 | Panel claims marked Paid, Accepted, Partially paid show **grey**; status values with spaces miss the colour table | `lib/presentation.ts:43,54` (no `paid`/`accepted`), `pages/PanelClaims/Index.vue:1883` |
| 6 | B-02 | P1 | Queue status colours inverted on the Patient directory (waiting = blue, serving = amber; elsewhere the reverse) | `pages/Patient/Index.vue:445-450` vs `lib/presentation.ts:27,32` |
| 7 | S-05 | P0 | Confirm dialogs focus the **Confirm** button, so Enter confirms even for Dispose and other destructive dialogs | `components/ui/OperationalConfirmDialog.vue:101` |
| 8 | T-01 | P1 | `OperationalTable` wraps every table in `overflow-x-auto` (TABLE-RULE "Do not"); 26 of 29 uses lack `fit` | `components/ui/table/OperationalTable.vue:165` |
| 9 | E-01 | P1 | No KPOne 404/419/500/503 page; 403 is "403 / Forbidden" with no way back | `bootstrap/app.php:200-220`, `resources/views/errors/403.blade.php:62-63` |
| 10 | F-01 | P1 | No shared money formatter: `myr` lives in `types/billing.ts:255` and ~20 files copy it; 12 h and 24 h clocks both used by "shared" helpers | `lib/presentation.ts:229` vs `lib/clinic-time.ts:13,33` |

### What is already consistent (do not touch)

- **`Button`** (`components/ui/button/index.ts`): one CVA recipe, pill shape, 36 px and 44 px below 1024 px (568
  `max-lg:*-11` fixes applied across the app), focus ring, disabled state. 1,358 uses.
- **Icon-only buttons are named:** 73 of 76 have `aria-label`/`title`/`sr-only`; the 3 without are in dead code (`AppHeader.vue`).
- **Field labels:** of 1,051 fields scanned, effectively 0 have no label; `OperationalSelect` requires a label prop.
- **Field errors:** `InputError` 792 uses in 130 files; every `<form>` (252) uses `@submit.prevent`.
- **`PageHeader`** (107 uses): one title style (26/30 px, 600) and the active-branch line under the title, a safety feature.
- **Pill tabs:** `SlidingPill` (160 uses) and `OperationalTabs` (37) follow PAGE-REVIEW-PLAYBOOK section 3.
- **Row links:** 57 rows use `useRowLink` (`openRow`) with a real `Link` inside, as the playbook says.
- **`BackLink`** (61 uses) and `lib/back-trail.ts`.
- **Pagination:** one component, `CompactPagination` (38 uses).
- **Toasts:** flash messages go through one handler, `lib/flashToast.ts`; only 8 direct `toast.*` calls.
- **Money text:** always "RM 12.00" with a space (no "RM12.00" found); 72 of 77 money table cells right-aligned; 1,103 `tabular-nums`.
- **Keyboard path:** queue Call / Call next and every dispensing action are real `Button`s (`components/queue/CallNextControl.vue:252`, `pages/Dispensary/Show.vue:3482,3498`).
- **Double-submit:** every writing button on the safety screens is disabled while busy except one (`components/panel/PanelStatementHelper.vue:671`).
- **Tokens and contrast:** `resources/css/app.css` tokens match CLEAN-LOOK-SPEC section 2 and are pinned by `tests/Frontend/clean-look-tokens.test.mjs`.
- **Language rule:** no Malay on staff screens (only the bilingual letter labels in `pages/HR/Letter.vue:39,44`, by design); the QR form and status page are Malay apart from one string (L-01).

## 2. Findings

Severity: **P0** safety, data integrity or accessibility; **P1** high-traffic inconsistency; **P2** cosmetic.

### 2.1 Safety-critical screens (check 13)

| ID | Category | Severity | Finding | Evidence | Occurrences | Canonical fix |
|---|---|---|---|---|---|---|
| S-01 | Safety | P0 | Irreversible or money writes with **no confirm** | `components/billing/BillingWorkspace.vue:1762` Void for reissue, `:748` Finalize invoice, `:1684` Approve responsibility; `components/billing/ReceiptRefunds.vue:222,242` refund reject/approve; `pages/Billing/CashClosings.vue:569` Approve closing (locks the day); `pages/PanelClaims/Show.vue:1016` Submit claim, `:1099` Panel decision incl. Rejected; `components/panel/PanelStatementHelper.vue:676` Remove file; `pages/Dispensary/Show.vue:3525` Return to doctor; `pages/Clinical/Partials/TreatmentPlanPanel.vue:1438` Reopen consultation; `pages/Dispensary/Settings.vue:98` turning the doctor's check off | 19 | `OperationalConfirmDialog` with the item named (invoice number, amount, patient) and what is lost |
| S-02 | Safety | P0 | Quantity, dose and amount inputs with no client-side check | `components/dispensary/PackQuantityField.vue:123-128` (base units, `inputmode` only); `pages/Dispensary/Show.vue:3176,3328` service quantity; `pages/Clinical/Partials/TreatmentPlanPanel.vue:1060` dose, `:1132` duration (no `min`), `:1044,1391` (has `min` but Save is `@click`, so never enforced), `:1503`; `pages/Clinical/Show.vue:1565-1666` vitals (no max for BP, pulse, temperature, weight, height); `components/billing/ReceiptRefunds.vue:91` refund amount may be sent as null | 9 | One shared quantity parser (the pattern in `MedicineReturnsSection` `quantityProblem` and `ReturnCheckPanel` `validate`) with inline error |
| S-03 | Safety | P0 | Fields editable after finalisation | `pages/Clinical/Show.vue:2131` note, `:1565-1666` vitals, `:2374,2397,2414,2441` diagnoses; only Save (`:2089`) and `save()` (`:1055`) are gated. `pages/Clinical/Partials/TreatmentPlanPanel.vue:816,993,1368` stay live after "Sent to Dispensary" | 2 screens, ~12 inputs | Wrap the editable area in `<fieldset :disabled="consultationCompleted">` and show a read-only banner (`ReadOnlyBanner.vue` exists) |
| S-04 | Safety | P0 | Destructive button in the same row as, and styled like, the main action | `pages/Dispensary/Show.vue:3195-3212` Remove beside Confirm and save; `:2563-2631` Remove line; `components/dispensary/DoctorCheckActions.vue:135,143` Send back beside Verify; `pages/Clinical/Partials/TreatmentPlanPanel.vue:1433-1442` Reopen beside Save; `components/billing/ReceiptRefunds.vue:222,242`; `components/billing/PanelAdjustmentPanel.vue:549,558`; `pages/Billing/CashClosings.vue:561,569`; `components/billing/InvoiceAdjustmentDialog.vue:153,160`; `components/billing/BillingWorkspace.vue:1058,1464,1533`; `components/billing/InvoiceBillTo.vue:500,517` | 15 | Destructive actions go left (or into a "More" menu), as `variant="ghost"` with destructive text, and always behind a confirm |
| S-05 | Safety / a11y | P0 | Confirm dialog puts keyboard focus on **Confirm**, also for destructive ones | `components/ui/OperationalConfirmDialog.vue:101` (deliberate, comment at `:18-22`) | 102 dialog uses | Add a `destructive` prop: focus Cancel and colour Confirm destructive; keep today's behaviour for non-destructive dialogs |
| S-06 | Safety | P1 | Confirms that do not name the item | `components/clinical/ClinicalSafetyConfirmDialog.vue:45,56,65` ("Mark this allergy as entered in error?" without the allergen); `components/dispensary/DoctorCheckActions.vue:103` (no patient or medicines); `pages/Clinical/Partials/TreatmentPlanPanel.vue:1461` "Complete consultation?" (no patient); `components/billing/InvoiceAdjustmentDialog.vue:180` (amount not shown); `pages/Billing/CashClosings.vue:855` | 6 | Title names the record: "Mark penicillin allergy as entered in error?" |
| S-07 | Safety | P2 | Ambiguous confirm label "Confirm" on safety data | `pages/Dispensary/Show.vue:1904` (OTC allergy statement); `components/billing/OutstandingBills.vue:282`; default in `components/clinical/ClinicalSafetyConfirmDialog.vue:78` | 3 | Verb + object: "Record allergy statement" |
| S-08 | Data integrity | P1 | Writes without an idempotency key, or with a key made fresh on every click (no retry protection) | No key: Dispensary line writes `pages/Dispensary/Show.vue:394-1189`, Clinical saves `pages/Clinical/Show.vue:1059`, `BillingWorkspace.vue` finalize/build/void/approve (only payment has a key, `:344`), `pages/PanelClaims/Show.vue` (only remittance, `:247`). Fresh per click: `pages/Dispensary/Show.vue:1307`, `components/billing/ReceiptRefunds.vue:103`, `pages/Billing/CashClosings.vue:262`, `components/billing/IssuedCopies.vue:53` | ~30 writes | The pattern in `DoctorCheckActions` / `ReceiptCorrections`: one key per attempt, reset on success. **Unsure** whether the server needs it for each (CLAUDE.md says "where retries are possible") |
| S-09 | Data integrity | P1 | Approval-limit Save/Clear: no in-flight guard, Clear has no confirm | `pages/BillingApprovalLimits/Index.vue:99-150,397-410` | 4 buttons | Busy ref + `:disabled`; confirm "Clear Aisyah's Panel approval limit of RM 500.00?" |

### 2.2 Colour and status badges (check 2)

| ID | Category | Severity | Finding | Evidence | Occurrences | Canonical fix |
|---|---|---|---|---|---|---|
| B-01 | Status | P0 | Panel claim Paid / Accepted / Partially paid / Partially accepted render **neutral grey**; labels come out "Partially Paid", "Panel Query" | `lib/presentation.ts:43,54` normalise only `-`→`_` and have no `paid`/`accepted`; used at `pages/PanelClaims/Index.vue:1883,2030,2188`, `Show.vue:444`, `FollowUp.vue:260` | 4 statuses × 5 places | Add the Panel statuses to the one status table; normalise spaces too |
| B-02 | Status | P1 | Queue waiting/serving colours inverted on the Patient directory | `pages/Patient/Index.vue:445-450` (waiting accent, serving warning) vs `lib/presentation.ts:27,32` | 1 page, high traffic | Remove the local `:tone`; use the default |
| B-03 | Status | P1 | Same status, different colour across modules | waiting (4 tones), completed (`pages/Patient/Show.vue:537` success vs `pages/Visits/History.vue:201` neutral), cancelled (danger vs neutral in `lib/rfq.ts`, Leave), approved (`pages/Inventory/CentralStore.vue:178` neutral), rejected (`components/panel/PanelStatementHelper.vue:70` neutral), void (`components/billing/BillingWorkspace.vue:880` neutral), returned (`lib/presentation.ts:28` accent vs `pages/Billing/CashClosings.vue:130` danger), not_counted, expired (warning / danger / outline), held (`pages/Inventory/Index.vue:859` neutral vs `BatchHolds.vue:332` warning), overdue, original/revised (`components/billing/IssuedCopies.vue:156` vs `layouts/IssuedCopyLayout.vue:93-97`) | 18 status values | One registry: status → tone + label, per module where meanings truly differ |
| B-04 | Status | P1 | Same status, different label | "Serving / Serving Now / Serving now"; MC "Issued" (`pages/Visits/History.vue:804`) vs "Current" (`pages/MedicalCertificates/Index.vue:180`); "Waiting for approval" vs "Awaiting approval" on the same page (`pages/Inventory/GovernedStock.vue:150` vs `:390`) | 5 | Registry labels |
| B-05 | Status | P1 | Two tone tables disagree although a comment says they match | `lib/presentation.ts:107` `statusToneClasses` (accent = brand pink wash) vs `components/ui/status/StatusBadge.vue:16-25` (accent = info wash) | 1 (used by `components/queue/TreatmentProgressBadge.vue:79`) | Delete `statusToneClasses`; render `StatusBadge` |
| B-06 | Status | P1 | Badge implementations: 8 shared pieces, ~20 local class maps, 58+ one-line ad-hoc chips in 37 files | Local maps: `components/patient-board/PatientBoard.vue:242`, `MyQueueBoardRows.vue:139`, `RegistrationBoardRows.vue:260` (three drifting copies, plus `durationClass` and `triageDotClass` ×3), `pages/Visits/History.vue:98`, `pages/MedicalCertificates/Index.vue:184`, `pages/Inventory/GovernedStock.vue:379`, `pages/HR/Incidents.vue:53` … | >3 implementations | `StatusBadge` only (295 uses already) |
| B-07 | Colour | P1 | "Urgent" built 4 ways | `components/queue/CallNextControl.vue:316` (StatusBadge), board files `RegistrationBoardRows.vue:400`, `MyQueueBoardRows.vue:268`, `pages/Registration/Index.vue:1515`, raw `bg-red-500/25` at `pages/Queue/Index.vue:1003` | 4 | `StatusBadge tone="danger"` |
| B-08 | Colour / a11y | P1 | Status by colour alone | `pages/Inventory/GovernedStock.vue:891,1076` (state only in `title` on desktop); board long-wait chips (`durationClass` ×3: colour + screen-reader text only, visible words only in `pages/Spaces/Show.vue:477`); `pages/Registration/Show.vue:362-368` open vs closed dot; `components/shell/WorkspaceRail.vue:429` approvals dot (`aria-hidden`) | 4 places | Add the word ("Long wait", "Overdue") next to the colour |
| C-01 | Colour / a11y | P0 | Forbidden grey `#86868b` (3.62:1, CLEAN-LOOK-SPEC section 2 "Never") used for text | `components/hr/incidents/OpenReport.vue:50-187` (10), `components/hr/discipline/OpenCase.vue:35-93` (4), `components/MyRoutine.vue:599`, `components/spaces/CaHome.vue:995,1165` | 17 | `text-muted-foreground` |
| C-02 | Colour | P2 | Hard-coded hex in classes instead of tokens | 55 files; top: `text-[#0062cc]` 21, `text-[#f5f5f7]` 13, `bg-[#1c1c1e]` 13, `bg-[#2c2c2e]` 13 (dark islands, approved), `text-[#8a8a93]` 12, `from-[#006ae0]` 12 | ~250 | Tokens: `text-link`, `text-muted-foreground`, an `--island` token for the approved dark island |
| C-03 | Colour | P2 | Brand pink used outside the logo | `Button variant="accent"` = `bg-brand` (`components/ui/button/index.ts`, variant kept for compatibility, 0 uses found as `variant="accent"`); `selection:bg-brand` in `components/ui/input/Input.vue`; `bg-[#be185d]` ×3 | 4 | Remove the variant; selection to `--accent-blue` |
| C-04 | Colour | P2 | Raw Tailwind palette colours beside tokens | amber 79, red 45, emerald 37, neutral 34, zinc 27 | 237 | `warning`/`destructive`/`success` tokens and `-wash` |

### 2.3 Typography (check 3)

| ID | Category | Severity | Finding | Evidence | Occurrences | Canonical fix |
|---|---|---|---|---|---|---|
| Y-01 | Type / a11y | P1 | Text below the 12 px floor (CLEAN-LOOK-SPEC section 3, TABLE-RULE) | `text-[11.5px]` 107, `text-[11px]` 101, `text-[10px]` 7, `text-[10.5px]` 6, `text-[9px]` 2. Worst: `pages/HR/Leave.vue` (13), `pages/HR/Letters.vue` (7), `pages/HR/OpenShifts.vue`, `pages/HR/Attendance.vue`, `components/hr/open-shifts/FreeTimes.vue` (6 each) | 223 | `text-xs` (12) or `text-[12.5px]`. Exception: the pill count badge at 11 px is written into PAGE-REVIEW-PLAYBOOK section 3 (owner-approved) |
| Y-02 | Type | P1 | Five page-title sizes | `PageHeader` 26/30 px (107 pages); custom `<h1>` in 52 pages: 19 px (all Panel pages, e.g. `pages/PanelClaims/Index.vue:742`), 22 px (`pages/Visits/History.vue`), 24 px (`text-2xl`, `pages/RegistrationReview/Index.vue`), 20 px (`text-xl`, `pages/Clinical/Show.vue:1320`) | 52 | `PageHeader`, or its h1 classes where a custom title row is needed. Popup pages (Register visit etc.) keep 19 px as dialog titles |
| Y-03 | Type | P2 | 38 distinct text sizes (`text-sm` 2,544, `text-xs` 1,759, `text-[13px]` 845, `text-[12.5px]` 687 …) where the spec has about 9 | appendix A.2 | 38 | Scale in Phase 3 |
| Y-04 | Type | P2 | Weights beyond the scale | `font-extrabold` 26, `font-black` 4, `font-light` 1 | 31 | 400/500/600, 700 only for big figures |
| Y-05 | Type | P2 | All-caps labels (spec: never) | `uppercase` 31 | 31 | Sentence case |
| Y-06 | Type | PASS | Tabular numbers on money | 1,103 `tabular-nums`; money cells checked use it | — | Keep |

### 2.4 Buttons (check 1)

| ID | Category | Severity | Finding | Evidence | Occurrences | Canonical fix |
|---|---|---|---|---|---|---|
| U-01 | Buttons | P1 | Raw `<button>` beside `Button` | 566 raw in 172 files vs 1,358 `Button`. About 300 are legitimate (pill-tab items, calendar cells, list rows); ~25 re-create the blue main button (`bg-primary rounded-full`), e.g. `components/inventory/VerifiedReceivingForm.vue:396`, `components/hr/attendance/ClockPhotoNotice.vue:64`, `pages/HR/Memos.vue:737` (`min-h-[38px]`), `pages/Careers/Status.vue:678` (destructive) | ~25 primary + ~60 bordered | `Button` (default / outline / destructive) |
| U-02 | Buttons | P1 | Raw buttons without `type` (default is submit inside a form) | 61 | 61 | `type="button"`. The `Button` component sets no `type` either (`components/ui/button/Button.vue:21-30` renders a reka-ui `Primitive`), so a `Button` without `type` inside a `<form>` also submits it; giving `Button` a `type="button"` default is a central fix |
| U-03 | Buttons | P1 | Touch targets on tablet landscape | `Button size="sm"` is `h-8` (32 px) from 1024 px (`components/ui/button/index.ts`), 410 uses; raw `size-8`/`h-8`/`min-h-8` 331. The house rule is 36 px from 1024 px and 44 px below (CLEAN-LOOK-SPEC section 4), so a 1024–1366 tablet gets 32–36 px, not the 44 px the brief asks for | 410 + 331 | Owner decision: either keep the house rule or use `max-xl:h-11` so tablets in landscape get 44 px |
| U-04 | Buttons | P2 | The same action labelled differently | Close: "Cancel" 24 / "Close" 5 / "Dismiss" 2 / "Not now" / "Keep it"; Add: "Add" 7 / "+ Add" / "Add new"; Title Case "Keep Visit / Cancel Visit" (`components/patient-board/VisitCancellationDialog.vue:93`, `pages/Registration/Show.vue:813`), "View Visit" (`components/registration/QrIntakeTable.vue:367`) | ~12 | "Cancel" in dialogs, "Close" for read-only panels; sentence case |
| U-05 | Buttons | P2 | `Button variant` names: 9 in the component, plus `primary` duplicating `default` | `components/ui/button/index.ts` | 2 duplicates | Keep `default`; drop `primary` and `accent` (0 uses of either found) |
| U-06 | Buttons / a11y | PASS | Icon-only buttons named | 73 of 76; missing only `components/AppHeader.vue:91,198` (dead) and `components/ui/action-link/ActionLink.vue:19` (named by its caller, **unsure**) | 3 | — |
| U-07 | Buttons | PASS (one gap) | Double-submit on writing forms | Safety screens all disabled while busy except `components/panel/PanelStatementHelper.vue:671`; `pages/BillingApprovalLimits/Index.vue` (S-09) | 2 | `:disabled="busy"` |

### 2.5 Page header and container (check 4)

| ID | Category | Severity | Finding | Evidence | Occurrences | Canonical fix |
|---|---|---|---|---|---|---|
| H-01 | Layout / safety | P1 | 33 staff pages build their own header, so the active-branch line that `PageHeader` adds (`components/ui/page-header/PageHeader.vue:11-30`) is not guaranteed | e.g. `pages/Clinical/Show.vue` (0 branch references), `pages/Billing/Invoice.vue`, `pages/Billing/Family.vue`, `pages/Visits/History.vue`, `pages/Patient/Show.vue`, `pages/PanelClaims/Create.vue`. 62 pages lack `PageHeader` in all; 29 are fine (auth 5, public 5, prints 8, TV 1, popup pages 7, others with a hub header) | 33 | `PageHeader` with `#back` and `#actions`; or a shared `PageTitleRow` exporting the same h1 and branch line. NEEDS VISUAL CHECK: `/visits/{visit}/encounter` |
| H-02 | Layout | P2 | Hand-built modal overlays beside `Dialog`/`Sheet` | `pages/PaymentMethods/Index.vue:546` and `pages/Queue/Index.vue:1751` (old `rounded-xl border shadow-xl` look; Escape only works when focus is inside); 7 owner-approved "popup pages" with a fake backdrop (`pages/Registration/Create.vue:775`, `Edit.vue:293`, `pages/Patient/Create.vue:308`, `Edit.vue:238`, `MergeRequests.vue:352`, `pages/Billing/Invoice.vue:144`, `Family.vue:224`) | 2 + 7 | `Dialog` for the 2; the popup pages stay (approved) but should share one wrapper |
| H-03 | Layout | P2 | Sheets without the approved sticky footer | 9 form sheets: `components/compliance/FridgeSettings.vue`, `AuditsTab.vue`, `FridgeTab.vue`, `components/hr/credentials/RecordSheet.vue`, `pages/ClinicCompliance/Index.vue`, `pages/Agents/Office.vue`, `pages/HR/Credentials.vue`, `pages/HR/Sops.vue`, `components/agents/IrisPanel.vue` (chat, may be fine) | 9 of 40 | Playbook section 2 side-panel footer |
| H-04 | Layout | P2 | Card recipes | Playbook card `rounded-2xl bg-card … shadow-card` 307; old `rounded-xl border bg-card` 46 (gets a shadow from `app.css:132`) | 46 | Playbook card |

### 2.6 Forms (check 5)

| ID | Category | Severity | Finding | Evidence | Occurrences | Canonical fix |
|---|---|---|---|---|---|---|
| R-01 | Forms / a11y | P1 | Required marker done 4 ways; plain `*` read aloud as "star" | `*` typed in label text: 196 lines in 42 files (`pages/HR/Leave.vue:2819`, `components/patient/PhoneInput.vue:59`); `aria-hidden` asterisk only in `components/ui/settings-list/SettingsRow.vue:18`; "(required)" 43 lines in 17 files (`pages/Inventory/Skus.vue:715`); "(optional)" on the others 125 lines in 63 files. 15 files mix `*` and "(optional)" | 4 conventions | Mark the few optional fields "(optional)", required ones nothing visible plus `required`/`aria-required` |
| R-02 | Forms | P1 | Data fields whose only visible text is the placeholder | `components/inventory/InventoryOperationsPanel.vue:1198,1205,1612,1981,2003,2462`; `pages/PanelRemittances/Index.vue:476,561` ("0.00"); `pages/PanelClaims/Index.vue:1248,1255` ("Min"/"Max"); `pages/Pricing/Index.vue:844,1004,1169`; `pages/Registration/Show.vue:856`; `pages/Dispensary/Partials/ReturnCheckPanel.vue:523` | ~24 (plus ~45 search boxes, acceptable) | Visible label above |
| R-03 | Forms | P1 | No input help for IC and phone | 0 masks or auto-dash; no IC field has `maxlength`/`pattern`; only the QR form sets numeric `inputmode` and a format hint (`pages/PublicCheckIn/Show.vue:1001,1017`). Staff IC fields: `pages/Patient/Create.vue:465`, `pages/Patient/Show.vue:637`, `pages/RegistrationReview/Show.vue:796`, `pages/HR/StaffFile.vue:1968`. Phone: `pages/PanelSettings/Form.vue:306` has no `type="tel"` | 6 IC, ~15 phone | One `IdentityInput` (numeric for NRIC, 14 chars with dashes, hint "900101-14-5678") and the existing `PhoneInput` everywhere |
| R-04 | Forms | P2 | Error text outside `InputError` | ~160 field errors as ad-hoc `text-destructive` (`pages/PublicCheckIn/Show.vue` 19, `pages/Careers/Apply.vue` 14, `components/catalogue/LocationPicker.vue:129` no `role="alert"`) | ~160 | `InputError` |
| R-05 | Forms | P2 | Field shapes: raw inputs use `rounded-md` 94, `rounded-[10px]` 85, `rounded-full` 23, `rounded-[14px]` 9, `Input` itself is `rounded-full` | appendix A.6 | 5 shapes | `Input`/`Textarea`/`OperationalSelect` (playbook: pills; text boxes `rounded-2xl`) |
| R-06 | Forms | P2 | Native `<select>` 93 beside `OperationalSelect` 182 and shadcn `Select` 3 | — | 3 implementations | `OperationalSelect` |
| R-07 | Forms | INCONSISTENT | Enter to submit: every `<form>` has `@submit.prevent`, but 97 write handlers in 49 files are `@click` only (Clinical treatment plan Save, so `min` is never enforced, see S-02) | `pages/Dispensary/Show.vue` (12), `pages/BillingApprovalLimits/Index.vue` (4) | 97 (many legitimate) | Wrap multi-field writes in `<form>` |
| R-08 | Forms | PASS | Autofocus: 6, only where the first action is obvious (auth pages, Register visit search `pages/Registration/Create.vue:853`) | — | 6 | Keep |

### 2.7 Tables (check 6)

| ID | Category | Severity | Finding | Evidence | Occurrences | Canonical fix |
|---|---|---|---|---|---|---|
| T-01 | Tables | P1 | `OperationalTable` scrolls sideways by default | `components/ui/table/OperationalTable.vue:165`; only 3 of 29 uses pass `fit`. 24 other `overflow-x-auto` wrappers around tables, e.g. `pages/HR/Payroll.vue:765,1015`, `pages/HR/PayrollRun.vue:617,869`, `pages/PanelClaims/Create.vue:239`, `pages/PanelInvoices/Index.vue:497`, `pages/Reports/BillingDetail.vue:530`, `components/patient-board/RegistrationBoardRows.vue:309` | 26 + 24 | Make `fit` the default and keep the scroller only as a phone fallback; NEEDS VISUAL CHECK of each at 1366 px |
| T-02 | Tables | P1 | 43 files use a raw `<table>` without `OperationalTable` | 54 raw tables | 43 files | `OperationalTable` where it fits; else the same classes |
| T-03 | Tables | P2 | Money cells not right-aligned | `pages/Insights/Report.vue:831,834,837`; `pages/Billing/Print.vue:222,223` (may align through CSS, **unsure**) | 5 of 77 | `text-right tabular-nums` |
| T-04 | Tables | P2 | Sort: only 2 places, no `aria-sort` | `components/insights/RankingCard.vue:76,92`, `pages/Insights/Today.vue:564-585` | 2 | Add `aria-sort` there; no new sorting needed |
| T-05 | Tables | P2 | Empty rows: 12 hand-made `colspan` empty cells and 52 ad-hoc "No … yet" texts beside `EmptyState` (113) | `components/patient-board/PatientBoard.vue:911`, `pages/Insights/Report.vue:810,1469` | 64 | `EmptyState` |
| T-06 | Tables | P2 | Ad-hoc pagers | `pages/AuditLogs/Index.vue:330` prev/next; "Load more" in `components/billing/InvoiceActivityDrawer.vue:346`, `InvoiceNotes.vue:428`, `InvoiceBillTo.vue:426` | 4 | `CompactPagination` (load-more in drawers can stay) |
| T-07 | Tables / a11y | P2 | 23 clickable rows with their own `@click` instead of `useRowLink` and no keyboard handler | `pages/Billing/PayLaterCollections.vue:505` (expand row: **unsure** whether a chevron button covers keyboard), `components/patient-board/PatientBoard.vue:356`, `pages/PanelClaims/Index.vue:1568,1956`, `pages/HR/PayrollRun.vue:929,1052` | 23 | `openRow` + a real link or button inside |

### 2.8 Feedback and overlays (check 7)

| ID | Category | Severity | Finding | Evidence | Occurrences | Canonical fix |
|---|---|---|---|---|---|---|
| K-01 | Feedback | P0 | Destructive actions not confirmed (see S-01, S-09) | — | 19 + 2 | — |
| K-02 | Feedback | P2 | Native `confirm()` | `components/patient/PatientMergePanel.vue:176` | 1 | `OperationalConfirmDialog` |
| K-03 | Feedback | INCONSISTENT | Write confirmation: flash toast from the server for most writes; inline messages on some; 8 direct toasts. **Unsure** whether every controller sends a flash toast (server not audited) | `lib/flashToast.ts:5-16` | — | Server flash toast for every successful write; inline for errors |

### 2.9 State screens (Phase 1 list, check 8)

| ID | Category | Severity | Finding | Evidence | Occurrences | Canonical fix |
|---|---|---|---|---|---|---|
| E-01 | States | P1 | No KPOne 404, 419, 500, 503 page (Laravel defaults); 403 is "403 / Forbidden", no link back, not in the Clean Look, title "403 Forbidden — KPOne" | `bootstrap/app.php:200-220` (no Inertia error render), `resources/views/errors/403.blade.php:62-63` | 5 status codes | One Inertia `Error` page (title, one sentence, "Back to My day") rendered from `withExceptions` for 403/404/419/500/503 |
| E-02 | States | P2 | Loading: `LoadingState` 2, `Skeleton` 3, `Spinner` 8, raw `animate-spin` 30 | — | 4 implementations | `LoadingState`/`Spinner` |
| E-03 | States | PASS | Empty and error: `EmptyState` 113, `ErrorState` 89 | — | — | Keep |
| E-04 | States | INCONSISTENT | No-permission inside a page: links hidden when the server says no (playbook section 5), 1,212 `disabled` attributes, `ReadOnlyBanner.vue` exists. Hidden vs disabled looks consistent but was not checked page by page | — | — | Keep "hide when not allowed, disable when not yet possible" |

### 2.10 Navigation (check 8)

| ID | Category | Severity | Finding | Evidence | Occurrences | Canonical fix |
|---|---|---|---|---|---|---|
| N-01 | Navigation | P1 | Unsaved-changes warning only in Clinical (`components/clinical/UnsavedClinicalWorkDialog.vue`), Patient edit, settings pages and Website drafts (~10 files use `isDirty`). None on Register visit, Create patient or the ~40 side panels | `pages/Registration/Create.vue`, `pages/Patient/Create.vue` | ~45 forms | A shared `useLeaveGuard(form)` |
| N-02 | Navigation | P2 | Menu label vs page title: "Dispensary board" and "Awaiting billing" open the Registration board with a tab | `app/Domain/Access/ShellMenu.php:56,59` | 2 (others NEEDS VISUAL CHECK across the rail) | Owner choice; likely fine as tab shortcuts |
| N-03 | Navigation | PASS | Active state `aria-current` 101; `BackLink` 61 | — | — | Keep |
| N-04 | Code health | P2 | Dead shell components from the starter kit | `components/AppHeader.vue` (only used by unused `layouts/app/AppHeaderLayout.vue`), `components/workspace/WorkspaceHeader.vue`, `components/NavFooter.vue`, `components/PlaceholderPattern.vue` (0 users); `layouts/AppLayout.vue` → `AppSidebarLayout` → `AppSidebar` chain looks unused (**unsure**: some `tests/Frontend` files read these files, so deleting them changes test assertions, the owner's call) | 4–8 files | Delete in a separate PR |

### 2.11 Terminology and language (check 9)

| ID | Category | Severity | Finding | Evidence | Occurrences | Canonical fix |
|---|---|---|---|---|---|---|
| L-01 | Language | P1 | English error on the Malay QR check-in form | `lib/public-intake-form.ts:187` "Phone number is required." (every other message is Malay, e.g. `:189`) | 1 | "Nombor telefon diperlukan." |
| L-02 | Language | P2 | Title Case labels | U-04 examples; Panel claim status labels from the Title Case fallback (`lib/presentation.ts:48-49`) | ~6 + fallback | Sentence case |
| L-03 | Language | PASS | Staff screens English, patient screens Malay, prints bilingual by design | — | — | Keep |

### 2.12 Data formatting (check 10)

| ID | Category | Severity | Finding | Evidence | Occurrences | Canonical fix |
|---|---|---|---|---|---|---|
| F-01 | Formatting | P1 | No shared money formatter in `lib/`; `myr` lives in `types/billing.ts:255` and is re-implemented ~20 times | `pages/PanelInvoices/Index.vue:75` (a second `myr`), `lib/rfq.ts:59`, `lib/supplier-terms.ts:26`, `components/hr/payroll/types.ts:133`, `pages/Inventory/StockValue.vue:95` …; `toFixed(2)` display text without RM in `pages/Inventory/SupplierReturns.vue:225,1054`; `Intl` MYR in 5 Insights files gives "-RM" (hyphen) vs `myr`'s "−RM" (minus) | ~25 | Move `myr`/`myrNoBreak` to `lib/money.ts` and import everywhere |
| F-02 | Formatting | P1 | 12-hour and 24-hour clocks, both from shared helpers | `lib/presentation.ts:229` `formatDateTime` (12 h, 48 calls) vs `lib/clinic-time.ts:13,33` (24 h); `hour12: true` 9 vs `false` 9: `pages/Queue/Index.vue:321` (12 h) vs `lib/queue-display.ts:106` (24 h) | 2 helpers, 18 ad-hoc | Owner decision on one clock (the TV/queue, nurses and prints). Then one helper |
| F-03 | Formatting | P2 | Date locales mixed: en-GB 57, en-MY 30, en-CA 11, en-US 5; 23 files format dates with no `timeZone` | `toLocaleDateString` 46, `Intl.DateTimeFormat` 43 | ~90 | `formatDate`/`formatDateTime` with the branch zone |
| F-04 | Data integrity | P2 | The QR form's minor check uses the UTC date between 00:00 and 08:00 Malaysian time | `lib/guardian-contact.ts:12` default, used without `today` only at `pages/PublicCheckIn/Show.vue:1055` (other callers pass the clinic date) | 1 | Pass the branch-local date |
| F-05 | Privacy | NEEDS CHECK | Full IC/phone may be rendered where the server sends unmasked values | `components/billing/OfficialDocument.vue:194,196` (invoice/receipt, likely intended), `pages/PanelClaims/Show.vue:555` (owner-approved, PC-01), `pages/Patient/Show.vue:678,763,792`, `pages/RegistrationReview/Show.vue:666,674` | ~8 | Server decides; frontend has no masking helper (HR uses `components/hr/records/MaskedValue.vue`, 14 uses) |

### 2.13 Accessibility (check 11), responsive (check 12) and visual checks

| ID | Category | Severity | Finding | Evidence | Occurrences | Canonical fix |
|---|---|---|---|---|---|---|
| A-01 | a11y | P0 | Contrast: C-01 (`#86868b`), Y-01 (sub-12 px), `text-muted-foreground/35–80` (9 in 6 files), `text-foreground/75–80` (65, probably fine: **unsure**) | — | ~90 | Tokens only, no opacity on muted text |
| A-02 | a11y | P1 | Focus ring varies: `ring-2` 422, `ring-3`/`ring-[3px]` 67, faded `ring-ring/40`, `/50` 66 (may fall below 3:1), `ring-0` 11 | `pages/Clinical/Show.vue:2128` (`ring-ring/40` around the note) | ~145 | `focus-visible:ring-2 ring-ring ring-offset-2` |
| A-03 | a11y | NEEDS VISUAL CHECK | Inputs with `outline-none` relying on a parent ring | `pages/Triage/Show.vue:705`, `pages/Clinical/Show.vue:2135`, `components/queue/CallNextControl.vue:291` | 6 | — |
| A-04 | Responsive | NEEDS VISUAL CHECK | Tables at 1366 px (T-01), and tablet 1024 × 768 for touch size (U-03) | `/queue`, `/registration`, `/dispensary/{dispensaryCase}`, `/visits/{visit}/encounter`, `/visits/{visit}/billing`, `/panel-claims`, `/panel-claims/{claim}`, `/inventory`, `/hr/payroll`, `/insights/today` | — | — |

## Appendix A: Phase 1 inventories

### A.1 Colour

| Group | Values (count in `resources/js`) |
|---|---|
| Brand blue (fills/text) | token `primary` 661 uses; hex `#006ae0` 15, `#0062cc` 36 (gradient stop and `text-[#0062cc]` 21), `#007aff` 38 (`--accent-blue`, non-text) |
| Brand pink | token `brand` 78 (logo, focus/selection), `#be185d` 3, `#c2185b` in tokens |
| Semantic tokens | `destructive` 533, `warning` 484, `success` 209, `info` 90, `warning-wash` 118, `success-wash` 56, `info-wash` 41, `link` 103 |
| Neutrals (tokens) | `muted` 4,770, `muted-foreground` 3,831, `card` 1,334, `foreground` 951, `card-quiet` 145 |
| Neutrals (hex) | `#1c1c1e` 21, `#2c2c2e` 19 (approved dark island), `#f5f5f7` 21, `#86868b` 17 (forbidden), `#8a8a93` 12, `#3a3a3c` 11, `#f8f8fa` 8 |
| One-off colours | Apple system colours `#ff9f0a` 19, `#5ac8fa` 15, `#34c759` 14, `#af52de` 7, `#ff3b30` 6, `#30d158` 6; Tailwind slate hex `#334155`, `#0f172a`, `#64748b` etc. (charts, Iris); gradients `to-[#4f46e5]` 6, `to-[#0891b2]` 6, `to-[#e05bd8]` 4 |
| Raw palette classes | amber 79, red 45, emerald 37, neutral 34, zinc 27, pink 6, violet 5, teal 5, slate 3, blue 2 |
| Blade prints | `#18181b` 29, `#fff` 22, `#0a0a0a` 13, `#555` 9 (print and 403 only) |

### A.2 Typography

| Size | Count | Size | Count |
|---|---|---|---|
| `text-sm` (14) | 2,544 | `text-[15px]` | 196 |
| `text-xs` (12) | 1,759 | `text-[17px]` | 164 |
| `text-[13px]` | 845 | `text-[11.5px]` ⚠ | 107 |
| `text-[12.5px]` | 687 | `text-[11px]` ⚠ | 101 |
| `text-base` | 222 | `text-lg` / `text-xl` / `text-2xl` | 97 / 92 / 47 |
| `text-[12px]` | 85 | `text-[13.5px]` / `[14px]` | 67 / 54 |
| `text-[19px]` | 44 | `text-[26px]` / `[30px]` | 33 / 17 |
| below 11 px ⚠ | 15 | 22 others | ≤ 23 each |

Weights: semibold 1,866, medium 1,777, normal 185, bold 181, extrabold 26, black 4, light 1. Tracking: `-0.01em` 113,
`-0.02em` 62, `tracking-tight` 32. `uppercase` 31. Font stack: system → Geist → Inter, self-hosted (`resources/css/app.css:15-55`).
Prints use pt sizes (8–20 pt) in Blade; that is correct for paper.

### A.3 Spacing

Tailwind's 4 px scale is used throughout, including half steps (`gap-1.5` 647, `gap-0.5` 249, `px-2.5` 213). Off-scale
arbitrary values: 212, of which `p-[3px]` 94 (the pill track, playbook-specified), `px-[22px]` 38, `p-[18px]` 24,
`px-[9px]` 14, `px-[18px]` 9; outliers `mr-[346px]`, `pl-[112px]`, `pl-[76px]`.

### A.4 Radius, border, shadow

| Kind | Values |
|---|---|
| Radius | `rounded-full` 1,533, `rounded-2xl` 566, `rounded-xl` 497, `rounded-md` 278, `rounded-lg` 203; arbitrary `[14px]` 193, `[18px]` 177, `[10px]` 167, `[26px]` 139, `[20px]` 45, `[22px]` 28, `[12px]` 21, `[16px]` 13, `[9px]` 6, `[28px]` 6 ⚠ (>3 arbitrary radii) |
| Tokens | `--radius` 14 px (= `xl`, `lg`), `md` 10, `sm` 8 |
| Shadow | `shadow-card` 796, `shadow` 90, `shadow-sm` 25, `shadow-xs` 19, `shadow-lg` 10, `shadow-xl` 9, `shadow-pop` 4; 13 arbitrary shadows (`shadow-[0_8px_24px_…]` 13, `shadow-[0_24px_64px_…]` 7) ⚠ |
| Border | `border` 1,344, `border-input` 296, `border-border` 192, `border-t` 293, `border-b` 231, `border-dashed` 34, `border-2` 23 |
| Ring | `ring-1` 531 (dark-mode card edge), `ring-2` 497 |

### A.5 Buttons

| Implementation | Count | Source / example |
|---|---|---|
| `Button` (CVA) | 1,358 | `components/ui/button/index.ts`; variants used: outline 690, ghost 232, secondary 111, destructive 19, link 6, default (implicit) ~300; sizes sm 410, icon 68, lg 17 |
| `ActionLink` | 62 | `components/ui/action-link/ActionLink.vue` |
| Raw `<button>` pill-tab items (`SlidingPill` groups) | ~170 | `components/AppearanceTabs.vue:18` |
| Raw `<button>` plain (no static class, dynamic `:class`) | ~172 | `components/MyRoutine.vue:163` |
| Raw bordered pill `border rounded-full min-h-11` | ~60 | `components/inventory/ReceivingReviews.vue:185` |
| Raw blue main button `bg-primary rounded-full` | ~25 | `components/inventory/VerifiedReceivingForm.vue:396` |
| Raw icon buttons `size-11`/`size-8` | ~30 | `components/hr/attendance/ClockPhotoDialog.vue:425`, `pages/Billing/CashClosingMonth.vue:541` |
| Raw tiles (`min-h-12`/`min-h-14`) | ~20 | `components/agents/IrisPanel.vue:721`, `components/hr/claims/ClaimSheet.vue:147` |
| Raw destructive | 2 | `pages/Careers/Status.vue:678` |

⚠ More than 3 implementations of the main (blue) and the bordered button.

### A.6 Form controls

| Control | Implementations (count) |
|---|---|
| Text field | `Input` 360; raw `<input>` 366 (shapes: none/inside a wrapper 89, `rounded-md` 59, `rounded-[10px]` 49, `rounded-full` 17, `rounded-[14px]` 6) ⚠ |
| Select | `OperationalSelect` 182, native `<select>` 93, shadcn `Select` 3 |
| Text box | raw `<textarea>` 65, `Textarea` 31 |
| Date / time | `DateField`/`DateTimeField`/`MonthField` 95, native `type="time"` 18, `type="date"` 0 |
| Check / radio / switch | raw checkbox 69, `Checkbox` 18, radio 57, `Switch` 31, custom `role="switch"` 7 |
| Label | `<label>` 746, `Label` 394 |
| Error | `InputError` 792, `SettingsRow :error` 111, ad-hoc ~160 |

### A.7 Status badges

Shared: `StatusBadge` (295 uses, `components/ui/status/StatusBadge.vue:16-25`), default tables `lib/presentation.ts:4,54`,
`statusToneClasses` (`lib/presentation.ts:107`, 1 user), shadcn `Badge` (18 uses, no status meaning), `OperationalTabs` chips
(`components/ui/tabs/OperationalTabs.vue:221,234`), RFQ maps (`lib/rfq.ts:10-33`), `waitingTone` (`lib/waiting-time.ts:10`),
`queuePresentationLabel` (`lib/r1c2-presentation.ts:10`). Local maps: about 20 (B-06). Ad-hoc chips: 58+ in 37 files. ⚠

| Module | Status → tone / label (source) |
|---|---|
| Queue | waiting → warning "Waiting" (default) / neutral (boards `PatientBoard.vue:246`) / accent (`Patient/Index.vue:445`); serving → info "Serving" / "Serving Now" (boards) / warning (`Patient/Index.vue:447`); held → warning; cancelled → outline grey (board) / neutral "Cancelled" (`Registration/Show.vue:596`); urgent → danger (4 implementations); triage red/yellow/green → danger/warning/success; long wait ≥30/≥60 min → raw amber-100/red-100 |
| Visit | completed → success (`Patient/Show.vue:537`) / neutral "Completed · read only" (`Visits/History.vue:201`); cancelled → danger; registered → neutral; MC current → success "Issued" / "Current"; replaced/void → neutral/danger |
| Payment / billing | invoice finalized/void/draft → success/danger/neutral (default); "Voided" → neutral (`BillingWorkspace.vue:880`); receipt posted/reversed → success/neutral; cash closing approved/waiting/returned/not_counted/open → success/warning/danger/danger/neutral (`CashClosings.vue:128-133`); reconciliation recorded/difference/not_recorded → success/warning/danger; original/revised copy → neutral/neutral vs emerald/amber |
| Panel claim | Prepared → neutral, no dot; Submitted → neutral; Panel query → neutral "Panel Query"; Accepted / Partially accepted / Paid / Partially paid → **neutral** (fallback); Rejected / Cancelled → danger; overdue / pending → warning; statement match → success/warning/neutral, "Rejected by the Panel" neutral |
| Stock | supplier invoice waiting/matched/accepted/rejected → warning/success/success/danger; purchase request waiting/converted/rejected/withdrawn → warning/success/danger/neutral; central store approved → **neutral**; RFQ cancelled → **neutral**; hand cost waiting → accent; expiry Expired → danger, else success; batch held → neutral (`Inventory/Index.vue:859`) / warning (`BatchHolds.vue:332`); review overdue → danger; awaiting_approval → "Waiting for approval" and "Awaiting approval" on one page; recall active/lifted → danger/neutral; reorder out/covered/at level/to order → destructive/info/muted/warning |
| HR (skim) | leave rejected/cancelled → neutral; credentials expired → warning (deliberately never red); claims approved/paid → success; applications failed/auto_rejected → danger |

### A.8 Tables and lists

Raw `<table>` 54 in 44 files; `OperationalTable` 29 in 21 files (3 with `fit`); `divide-y` lists 75; `role="table"`
family 14; `CompactPagination` 38 in 34 files; sortable headers 2; `overflow-x-auto` 72 in total, 24 around tables plus
the one inside `OperationalTable`.

### A.9 Overlays

| Overlay | Count | Source |
|---|---|---|
| Dialog | `Dialog` 57, `DialogContent` 66 | `components/ui/dialog` |
| Confirm | `OperationalConfirmDialog` 102; `ClinicalSafetyConfirmDialog`; native `confirm()` 1 | `components/ui/OperationalConfirmDialog.vue` |
| Side sheet | `Sheet` 62 (40 form sheets, 31 with the sticky footer) | `components/ui/sheet` |
| Popup page (fake backdrop over a blurred page) | 7 | owner-approved, e.g. `pages/Registration/Create.vue:775` |
| Hand-built modal | 2 (+ `ClockPhotoDialog` full-screen camera, `QueueDisplay/Screen.vue:845` TV unlock) | `pages/PaymentMethods/Index.vue:546`, `pages/Queue/Index.vue:1751` |
| Dropdown | `DropdownMenu` 29, `Popover` 24 | |
| Tooltip | `Tooltip` 11, native `title=` 663 | |
| Disclosure | `<details>` 89, `SlideToggle` 15, `Disclosure`/`Collapsible` 15 ⚠ (3 ways to fold a section; the playbook names `SlideToggle`) | |
| Toast | `vue-sonner` via `lib/flashToast.ts`; 8 direct calls | |

### A.10 State screens

| State | Implementations |
|---|---|
| Loading | `LoadingState` 2, `Skeleton` 3, `Spinner` 8, raw `animate-spin` 30 |
| Empty | `EmptyState` 113, `OperationalTable` `empty` prop, ad-hoc "No … yet" 52, `colspan` rows 12 |
| Error (in page) | `ErrorState` 89, `AlertError` 0 (unused component) |
| No permission | hidden links; `ReadOnlyBanner`; server 403 → `resources/views/errors/403.blade.php` |
| 404 / 419 / 500 / 503 | Laravel defaults (no KPOne page) |

## 3. Canonical standard (Phase 3)

Derived from the most-used pattern that is not broken. Where the most-used pattern breaks a written rule, the rule wins
and that is said.

### 3.1 Tokens

| Token | Light | Dark | Use | Evidence it is the canon |
|---|---|---|---|---|
| `primary` | `#006ae0` | `#4d94ff` | Main button, selected state, count badge | 661 uses; spec |
| `accent-blue` | `#007aff` | `#4d94ff` | Non-text graphics, focus ring | spec |
| `link` | `#006ae0` | `#6ba6ff` | Text links (replaces `text-[#0062cc]`) | 103 uses |
| `foreground` / `muted-foreground` | `#1d1d1f` / `#6e6e73` | `#f5f5f7` / `#a1a1a6` | Text / secondary text (replaces `#86868b`, `#8a8a93`) | 951 / 3,831 |
| `success`, `warning`, `destructive`, `info` + `-wash` | spec section 2 | spec | Status text on its wash | 209 / 484 / 533 / 90 |
| `muted`, `card`, `card-quiet`, `background` | spec | spec | Surfaces | 4,770 / 1,334 / 145 |
| **new `--island`** | `#1c1c1e` | `#2c2c2e` | The approved dark page island | 21 + 19 hex uses |
| Radius | `full` (pills, fields, buttons), `2xl` 16 px (cards, text boxes), `[18px]` (sheet field groups, playbook), `[26px]` (island), `md` 10 px (small chips) | | | 1,533 / 566 / 177 / 139 |
| Shadow | `shadow-card` (cards), `shadow-pop` (menus, dialogs) | dark: ring-1 white/5 | | 796 |
| Type | title 26/30 600 `-0.02em`; section 17 600; card title 15 600; body 14 (`text-sm`); secondary 13 (`text-[13px]`); meta 12.5 / 12 (`text-[12.5px]`, `text-xs`); count badge 11 (playbook exception only); big figures 28+ 700 | | Floor 12 px | 2,544 / 845 / 687 / 1,759 |
| Spacing | Tailwind 4 px scale incl. half steps; `p-[3px]` pill track only | | | |

### 3.2 Button matrix

Source of truth: `components/ui/button/index.ts`. Base for every variant: `inline-flex items-center justify-center gap-2
rounded-full text-sm font-medium whitespace-nowrap outline-none focus-visible:ring-2 focus-visible:ring-ring
disabled:cursor-not-allowed disabled:opacity-50`.

| Variant | Classes | Use |
|---|---|---|
| `default` (main) | `border border-primary bg-primary text-primary-foreground hover:bg-primary/85 focus-visible:ring-offset-2` | One per view |
| `outline` (secondary) | `border border-input bg-transparent text-foreground hover:bg-muted` | Row and secondary actions (690 uses) |
| `secondary` | `border border-input bg-secondary hover:bg-muted` | Rare; candidate to merge into `outline` |
| `ghost` (quiet) | `hover:bg-accent dark:hover:bg-accent/50` | Toolbar, icon buttons |
| `destructive` | `bg-destructive text-destructive-foreground hover:bg-destructive/90 focus-visible:ring-destructive` | Only on the confirm button of a destructive dialog |
| `link` | `text-link underline-offset-4 hover:underline` | Inline |
| ~~`primary`~~, ~~`accent`~~ | duplicate / brand pink | Retire |

| Size | ≥ 1024 px | < 1024 px | Note |
|---|---|---|---|
| `default` | `h-9` (36) | `max-lg:h-11` (44) | |
| `sm` | `h-8` (32) | 44 | Below the 36 px house minimum at ≥ 1024: U-03 |
| `lg` | `h-10` (40) | 44 | |
| `icon` / `icon-sm` / `icon-lg` | 36 / 32 / 40 square, `rounded-full` | 44 | Needs `aria-label` |

States: hover (above), focus-visible ring 2 px `ring`, disabled 50 % opacity and `cursor-not-allowed`, busy = `:disabled="form.processing"`
plus a `Spinner` inside for writes longer than ~300 ms. Destructive actions outside a dialog: `variant="ghost"` with
`text-destructive`, placed away from the main action.

### 3.3 One component per element

| Element | Approved component | Source of truth |
|---|---|---|
| Button | `Button` | `components/ui/button/index.ts` |
| Link that looks like a button | `ActionLink` | `components/ui/action-link/ActionLink.vue` |
| Page header | `PageHeader` (+ `BackLink` in `#back`) | `components/ui/page-header/PageHeader.vue` |
| Page frame | `PageFrame`, `StickyActionBar` | `components/ui/page-frame/` |
| Pill tabs | `SlidingPill` + `OperationalTabs`; hub tabs copy `components/billing/CollectCloseTabs.vue` | playbook section 3 |
| Card | playbook card classes | playbook section 2 |
| Status | `StatusBadge` with one registry | `components/ui/status/StatusBadge.vue`, `lib/presentation.ts` |
| Table | `OperationalTable` (with `fit` default) | `components/ui/table/OperationalTable.vue` |
| Pagination | `CompactPagination` | `components/ui/pagination/` |
| Text field / text box | `Input` / `Textarea` | `components/ui/input`, `components/ui/textarea` |
| Select | `OperationalSelect` | `components/ui/select/OperationalSelect.vue` |
| Date | `DateField` / `DateTimeField` / `MonthField` | `components/ui/date-field/` |
| Phone | `PhoneInput` | `components/patient/PhoneInput.vue` |
| IC / passport | **new** `IdentityInput` (none exists) | — |
| Field error | `InputError` | `components/InputError.vue` |
| Confirm | `OperationalConfirmDialog` (add `destructive` prop) | `components/ui/OperationalConfirmDialog.vue` |
| Dialog / side panel | `Dialog` / `Sheet` (playbook side-panel recipe, `pages/HR/OpenShifts.vue`) | `components/ui/dialog`, `components/ui/sheet` |
| Fold a section | `SlideToggle` | `components/ui/slide/SlideToggle.vue` |
| Empty / error / loading | `EmptyState` / `ErrorState` / `LoadingState` | `components/ui/state/` |
| Toast | flash toast | `lib/flashToast.ts` |
| Row that opens a record | `openRow` | `composables/useRowLink.ts` |
| Money | `myr` (move to `lib/money.ts`) | `types/billing.ts:255` today |
| Date / time | `formatDate`, `formatDateTime` (one clock, owner decision) | `lib/presentation.ts` |

### 3.4 Migration map

| From | To |
|---|---|
| raw `<button class="… bg-primary rounded-full …">` (~25) | `<Button>` |
| raw bordered pill buttons (~60) | `<Button variant="outline">` |
| raw destructive buttons, destructive `Button` outside dialogs (19) | `ghost` + `text-destructive`, confirm with `OperationalConfirmDialog destructive` |
| `Button variant="primary"` / `"accent"` | `default` |
| `text-[#86868b]`, `text-[#8a8a93]` | `text-muted-foreground` |
| `text-[#0062cc]`, `text-[#006ae0]` | `text-link` / `text-primary` |
| `bg-[#1c1c1e] dark:bg-[#2c2c2e]` | `bg-island` (new token) |
| `bg-amber-*`, `bg-red-*`, `bg-emerald-*` chips | `StatusBadge tone=…` |
| local `statusClass` / `badgeClass` / `chipToneClass` / `TONE` maps (~20) and `statusToneClasses` | registry in `lib/presentation.ts` + `StatusBadge` |
| `text-[11px]`/`[11.5px]`/`[10px]` (except pill counts) | `text-xs` / `text-[12.5px]` |
| custom page `<h1>` (33 staff pages) | `PageHeader` |
| raw `<table>` (43 files) | `OperationalTable` or its classes |
| `overflow-x-auto` around tables | TABLE-RULE patterns |
| native `<select>` (93), shadcn `Select` (3) | `OperationalSelect` |
| raw `<input>` with own radius | `Input` |
| `*` in label text, "(required)" | nothing visible + `required`; "(optional)" on optional fields |
| ad-hoc `text-destructive` field errors (~160) | `InputError` |
| `<details>`, `Disclosure`, `Collapsible` | `SlideToggle` (`<details>` may stay for print-safe disclosures) |
| `animate-spin` (30), `Skeleton` | `Spinner` / `LoadingState` |
| hand-built modals (2), native `confirm()` (1) | `Dialog` / `OperationalConfirmDialog` |
| local money formatters (~20), `toFixed(2)` display, `Intl` MYR | `myr` from `lib/money.ts` |
| ad-hoc `toLocaleDateString` / `Intl.DateTimeFormat` dates | `formatDate` / `formatDateTime` |
| Laravel default error pages, `errors/403.blade.php` | one Inertia `Error` page |

## 4. Remediation plan (Phase 4)

Diff size: S < 50 lines, M 50–300, L > 300. Risk: what could regress. **Central** = one shared file fixes it; **per-file** =
edits in each page.

### P0: safety, data integrity, accessibility

| # | Item | Files | Size | Risk | Central? |
|---|---|---|---|---|---|
| 1 | Confirm before Void for reissue, Finalize, Approve responsibility, refund approve/reject, Approve closing, Submit claim, Panel decision, Remove file, Return to doctor, Reopen consultation, doctor's-check switch, Clear approval limit (S-01, S-09) | `BillingWorkspace.vue`, `ReceiptRefunds.vue`, `CashClosings.vue`, `PanelClaims/Show.vue`, `PanelStatementHelper.vue`, `Dispensary/Show.vue`, `TreatmentPlanPanel.vue`, `Dispensary/Settings.vue`, `BillingApprovalLimits/Index.vue` | M | Low (adds a step; frontend tests that click straight through will need an extra click: changed assertions are the owner's call) | Per-file, using the existing dialog |
| 2 | `OperationalConfirmDialog` `destructive` prop: focus Cancel, destructive confirm colour (S-05) | `components/ui/OperationalConfirmDialog.vue` + the destructive callers | S + S per caller | Low | **Central** |
| 3 | Name the item in confirm titles (S-06) | 6 files | S | None | Per-file |
| 4 | Read-only after completion: `<fieldset :disabled>` + banner (S-03) | `pages/Clinical/Show.vue`, `pages/Clinical/Partials/TreatmentPlanPanel.vue` | S–M | Medium (layout inside a fieldset; the Reopen flow must re-enable) | Per-file |
| 5 | Shared quantity/dose check with inline error (S-02) | `components/dispensary/PackQuantityField.vue`, `Dispensary/Show.vue`, `TreatmentPlanPanel.vue`, `Clinical/Show.vue` vitals, `ReceiptRefunds.vue` | M | Medium (must match server rules exactly; ask before changing what counts as valid) | Mostly central (`PackQuantityField` + one helper) |
| 6 | Move destructive buttons away from the main action (S-04) | 10 files | M | Low; visual review needed | Per-file |
| 7 | Status registry: Panel paid/accepted, spaces normalised, one tone table (B-01, B-03, B-04, B-05) | `lib/presentation.ts`, `StatusBadge.vue`, then remove local maps | M | Medium (colours change on many pages; frontend tests pin some classes) | **Central** first, then per-file removals |
| 8 | Replace `#86868b` and sub-12 px text; remove opacity on muted text (C-01, Y-01, A-01) | ~40 files, HR heaviest | M (mechanical) | Low; HR layouts may wrap | Per-file, scriptable |
| 9 | Idempotency keys on the remaining safety writes (S-08) | `Dispensary/Show.vue`, `Clinical/Show.vue`, `BillingWorkspace.vue`, `PanelClaims/Show.vue` + server | M–L | Medium; touches server contracts, so the owner's call | Per-file |

### P1: high-traffic inconsistency

| # | Item | Files | Size | Risk | Central? |
|---|---|---|---|---|---|
| 10 | `OperationalTable` `fit` by default, then check each table at 1366 px (T-01) | `OperationalTable.vue` + 26 callers to look at | S + visual | Medium (columns may squeeze) | **Central** |
| 11 | Move `myr` to `lib/money.ts`, delete ~20 copies; pick one clock (F-01, F-02) | `types/billing.ts`, ~25 files | M | Low; output should be identical (prove with a test) | **Central** + mechanical |
| 12 | One Inertia error page for 403/404/419/500/503 (E-01) | `bootstrap/app.php`, new `pages/Error.vue` | S–M | Low | **Central** |
| 13 | Queue tones on Patient directory (B-02); "Urgent" one way (B-07) | `pages/Patient/Index.vue`, board files, `Queue/Index.vue` | S | Low | Per-file |
| 14 | `PageHeader` on the 33 custom-header staff pages, or check each shows the branch (H-01) | 33 pages | L | Medium (layouts were owner-approved in the page review) | Per-file; start with `/visits/{visit}/encounter` and Billing |
| 15 | Required marker convention and placeholder-only fields (R-01, R-02) | ~60 files | M | Low | Per-file |
| 16 | `IdentityInput` for IC/passport (R-03) | new component + 6 fields | M | Low | Central component |
| 17 | Leave guard on long forms (N-01) | new composable + ~10 forms | M | Low | Central composable |
| 18 | Malay error on the QR form (L-01); QR minor check date (F-04) | `lib/public-intake-form.ts:187`, `pages/PublicCheckIn/Show.vue:1055` | S | None | Per-file |
| 19 | Raw blue/bordered buttons → `Button` (U-01, U-02) | ~60 files | M | Low | Per-file |
| 20 | Tablet landscape touch size decision (U-03) | `components/ui/button/index.ts`, `Input.vue` | S | Medium (desktop density at 1024–1279) | **Central**, owner decision |

### P2: cosmetic

Hex → tokens and the `--island` token (C-02, C-03, C-04); type scale and weights (Y-03–Y-05); field shapes and selects
(R-05, R-06); card recipe (H-04); sticky sheet footers (H-03); `SlideToggle` for folds; loading components; empty rows;
pagers; button labels and sentence case (U-04, L-02); dead shell components (N-04, separate PR, test assertions change).
Mostly per-file and mechanical; low risk; best done page by page as each comes up in the owner's panel review.

### The 3 central fixes that resolve the most findings

1. **One status registry in `lib/presentation.ts` rendered only through `StatusBadge`.** Fixes B-01, B-03, B-04, B-05,
   part of B-06/B-07 and the Panel Title Case labels (L-02): about 25 findings across 18 status values, 5 modules.
2. **`OperationalConfirmDialog` with a `destructive` mode (focus Cancel, red confirm, required item name), then used for
   every irreversible write.** Fixes S-05 centrally and gives S-01, S-06, S-07, S-09 and K-02 one pattern to adopt: about 30
   occurrences.
3. **Shared formatters: `myr` in `lib/money.ts` and one date/time helper with one clock.** Fixes F-01, F-02, F-03 and the
   `Intl` minus-sign mismatch: about 25 copies and 90 ad-hoc date calls.

Close runners-up: `OperationalTable` `fit` by default (T-01, 26 tables) and the single Inertia error page (E-01, 5 codes).

## 5. Open questions for the owner

1. **Clock:** 12-hour ("2:30 pm") or 24-hour ("14:30") everywhere? Both are in use today.
2. **Tablet touch size:** keep the house rule (36 px from 1024 px) or give tablets in landscape 44 px controls (the brief's ask)?
3. **Confirm on Finalize invoice and Submit claim:** these are frequent; a confirm adds a click. Confirm all, or only Void,
   refund, Approve closing and Panel Rejected?
4. **`DESIGN.md`:** answered 15 Dec 2026: yes. The Phase 3 standard is now `DESIGN.md` at the repository root, with
   🔜 marks on the pieces not built yet. `PAGE-REVIEW-PLAYBOOK.md` stays the owner's decision log and wins over it.

## 6. Limits and uncertainty

- Static only: nothing was rendered. Contrast of composed colours, 1366 px tables, tablet layouts and dark mode need the
  routes in A-04.
- Server code was not read, so client-side gaps in S-02, S-03 and S-08 may already be caught by the server; the user
  experience gap remains.
- Multi-line class strings and `:class` maps escape the scanners; counts are lower bounds for ad-hoc chips and buttons.
- HR, Agents and Insights pages were checked only by counts, not read.
