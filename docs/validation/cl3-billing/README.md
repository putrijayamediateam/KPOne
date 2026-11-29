# CL3 Billing screenshots

Visit Billing page (`feature/cl3-billing-visit` @ `d8f512f3`), laid out like the demo page PatientBilling. Real app on a
task-owned PostgreSQL 18 database with synthetic `.test` data; 1440 light, 1440 dark and 390 light; HTTP 200, no sideways
scroll. The demo itself cannot be rendered in this environment, so there is no side-by-side image; compare with
`project/PatientBilling.dc.html` in the demo artifact.

Completed Invoice page (`feature/cl3-billing-invoice` @ `0eb3095b`), laid out like the demo page InvoiceView: `invoice-*.png`.

Invoices (visit history) page (`feature/cl3-billing-history`), laid out like the demo page VisitHistory: `history-*.png`.
- Bills to collect (`/pay-later-collections`, feature/cl3-billing-collect @ 3766c71a): collect-1440-light.png, collect-1440-dark.png, collect-390-light.png. Synthetic data; the list is empty in this database, no sideways scroll at 390.

Daily cash closing (`/cash-closings`, `feature/cl3-billing-cashclose` @ `19c93e6b`), laid out like the demo page CashClosing: `cashclose-*.png`. Synthetic data; no count recorded in this database.

Family bill (`/visits/{visit}/billing/family`, `feature/cl3-billing-family` @ `9e97913c`), laid out like the demo page FamilyBill: `family-*.png`. Synthetic data, two Self-pay members.

Manage payments (`/visits/{visit}/billing/payments`, `feature/cl3-billing-manage` @ `181dd82a`, stacked on `feature/cl3-billing-visit`), laid out like the demo page ManagePayments: `manage-*.png`. Synthetic data, one Cash receipt on a completed visit.

Populated states (synthetic `.test` data, 28 Nov 2026):

- Bills to collect: `collect-populated-*.png`. Four bills, one 4 days past due.
- Daily cash closing:
  - `cashclose-waiting-*.png`: 27 Nov, a count waiting for a second person.
  - `cashclose-approve-step-*.png`: 26 Nov as the CA Supervisor, with Approve closing and Return for recount.
  - `cashclose-difference-*.png`: 26 Nov as the CA, RM 5.00 short with a reason.
  - `cashclose-changed-after-approval-*.png`: 25 Nov, approved, then a RM 10.00 refund paid out on that day.
- Family bill: `family-cash-selected-*.png`. Cash selected (check, border, focus ring), family total entered, Take family payment enabled.
- Manage payments:
  - `manage-open-reversed-*.png`: an open visit with RM 30.00 due, one reversed receipt and one posted receipt.
  - `manage-add-disabled-*.png`: Record new payment opened, with no method chosen; Add Payment is disabled and its hint shown.
  - `manage-add-enabled-*.png`: Cash chosen and RM 30.00 entered; Add Payment is enabled.
  - `manage-pay-later-*.png`: a completed visit with an approved pay later row (RM 90.00, due 12 Dec 2026).

Terminal Reconciliation (`/payment-reconciliations`, `feature/cl3-billing-terminal` @ `7f2d3e7c2`), laid out like the demo page TerminalCheck:

- `terminal-empty-*.png`: a day with no close.
- `terminal-history-*.png`: two card close revisions, with a difference and its explanation.
- `terminal-difference-*.png`: card figures typed in, showing the estimated sales difference.

Synthetic data.

Monthly cash closing (`/cash-closings/month`, `feature/cl3-billing-cashmonth` @ `063b0ac0d`): `cashmonth-*.png`. Synthetic November with one approved day (changed after approval), two days waiting (one RM 5.00 short) and today open.

Cash closing day list (`feature/cl3-billing-cashclose-data` @ `c274d97c1`, stacked on #1355): `cashclose-days-*.png` (as the CA) and `cashclose-days-approver-*.png` (as the CA Supervisor). Synthetic data.

Bills to collect details (`feature/cl3-billing-collect-data` @ `d3c9a88a3`, stacked on #1347): `collect-details-*.png`, showing the doctor, who approved the pay later and the money paid so far. Synthetic data.

Terminal Reconciliation day list, strip and per-method table (`feature/cl3-billing-terminal-data` @ `465ec0537`, stacked on #1395): `terminal-days-*.png`. Synthetic data.

Bills to collect updated with the "Pay later received this week" card (`feature/cl3-billing-collect-data` @ `f005603e8`): `collect-details-*.png` refreshed.

Manage payments strip and inline activity (`feature/cl3-billing-manage-data` @ `80244a55c`): `manage-strip-activity-*.png` (CA, open visit with a reversal) and `manage-refunded-*.png` (Finance Officer, completed visit with an approved refund). Synthetic data.

Cash count reason and note (`feature/cl3-billing-cashclose-reason` @ `085aabce6`): `cashclose-reason-form-*.png` (the CA filling the count) and `cashclose-reason-recorded-*.png` (the CA Supervisor seeing the recorded reason and note). Synthetic data.

Family bill data (`feature/cl3-billing-family-data` @ `b20964b17`): `family-data-*.png`. One member on a synthetic Panel above its RM 50.00 limit, the family roles, Family pays for, and Helpful info open. Synthetic data.

Visit timeline and Helpful info (`feature/cl3-billing-visit-info` @ `9caa02444`, stacked on #1470): `visit-billing-info-*.png` and `invoice-info-*.png`. Synthetic data.

#1453 Daniel fixes (`3b65c4cec`): `cashclose-days-counter-*.png` (the CA who counted: no Approve) and `cashclose-days-approver-*.png` refreshed.
