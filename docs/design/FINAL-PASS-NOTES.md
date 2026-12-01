# Final pass notes (Daniel, Lead UI/UX Designer, 30 Nov 2026)

Daniel wrote these from his review log. They are not a fresh audit. They go into the final handover.

## 1. Dark mode not reviewed
Every verdict was given in light mode, at 1440, 1366 and 390 px.

**Never seen in dark mode:**
- Stock: SKUs, Pilot readiness, Treatment usage, Write-off, Transfers and the PO dialog.
- Panel: group 3 and the Edit panel form.
- Reports, Stock value, and Insights Today, Sales and Overview.
- The HR ports.

**Risks:**
- status chips (amber, green, red) and amber warning panels;
- grey search fields and pill tabs;
- chart bars;
- outline buttons.

Print views stay white, by owner decision.

**Proposal:**
- one dark shot per page at 1366;
- text contrast of at least 4.5:1;
- no pale surface left behind (the DARK-1 failure type).

## 2. Wording waiting for the owner
- Attendance column headings.
- Leave and Roster headings.
- Combobox words: "Searching...", "No matches.", "Clear {label}", "Inactive", "Not available".
- The Receiving and PO sentences.
- Discipline wording.
- The auto-reject sentence on job applications.
- Photo retention "(to confirm)".
- Insights Sales search placeholders (approved by B.E.R.N.I.S.S for the owner; the owner should confirm).
- "Expires soon" on Treatment usage: needs a server flag that reuses the STK-4 90-day rule.
- Merging the scan box with the stock search.

## 3. Open items for the owner (not design bugs)
- Payslip has no "My payslips" month list.
- The Credentials register shows three credential columns.
- The demo's master-detail layouts were not ported for Write-off, Transfers and Pilot readiness; KPOne's cards are kept.
- Not opened by Daniel: the Panel Claims, Create claim, Claim pack, Correct payment and Claims follow-up shots.
- Measured only by the builder: Daily summary at 1106 px, and IssuedCopies.

## 4. Rules to keep
- No table scrolls sideways at 1366 (see TABLE-RULE.md).
- One filled button per view.
- Selected tabs use a quiet outline.
- Money is never clipped, and every quantity shows its unit.
- Below 640 px, rows become label/value cards.
- Search-then-select uses the shared combobox.
- Server rules stay with the Reviewer.
