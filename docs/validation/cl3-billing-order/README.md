# CL3 Billing phone order shots (evidence only)

PR on `feature/cl3-billing-order` (head after merging `feature/cl3-billing-manage` so it does not conflict with #1375). The visit Billing page, the completed Invoice page and the visit history (Invoices) page at 1440 light, 1440 dark and 390 light, no sideways scroll (measured).

**These are real Inertia pages of a synthetic finalized visit, captured from a task-owned PostgreSQL 18 test database and replayed in the browser** (the demo database has no billable visit): a throwaway PHPUnit test (not committed) built the visit with the Billing team's own `finalizedFixture()` and wrote the three pages' props, and Playwright rendered them on the real build. The server was not asked for these pages, and the numbers and names are synthetic. The synthetic visit has no payment methods, so the Payment method radio buttons (and the new selected look) do not show here.

What the shots show at 390: Billing: patient name, then Due now and Payment method with the financial summary, then Bill to, the notes and the visit details, then the invoice items. Invoice: the financial summary and the muted "Visitation completed" bar first, then the patient, the tiles and the document rows with the one Print invoice beside the document. Visit history: the visit number stays in one piece in the title, and Medical certificates, Consultation notes and Open billing are outline pills.

## Manage payments (`/billing/{visit}/payments`) in money states

Real Manage payments pages of one synthetic finalized visit (RM 40.00 invoice, fictional `.test` data). The page props were captured from a throwaway test database and replayed in the browser; nothing is stored. Sizes: 1440 light, 1440 dark, 390 light.

- `manage/manage-unpaid-*`: nothing paid, Due Now RM 40.00.
- `manage/manage-part-*`: part paid, one posted payment, Due Now RM 25.00.
- `manage/manage-paid-*`: fully paid, two posted payments, Due Now RM 0.00.
- `manage/manage-reversed-*`: one reversed and one posted payment, Due Now RM 15.00.
- `manage/manage-cash-selected-*`: "Record new payment" dialog with Cash selected and 25.00 typed (client-side form state only; nothing submitted).

No sideways scroll at 390 in any state.
