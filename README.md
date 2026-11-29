# CL3 stock part B: screenshots (synthetic data only)

Task-owned PostgreSQL 18 database `kpone_cl3_stock_shots`, seeded with the reference, presentation, demo-setup and
inventory-walk seeders, plus synthetic purchase requests and stock requests made through the domain services as
`.test` demo accounts. Signed in as the demo CA Supervisor.

## Purchasing (branch feature/cl3-stock-purchasing)

| Shot | KPOne page | Demo page |
|---|---|---|
| purchasing/purchase-requests-* | /inventory/purchase-requests | project/PurchaseOrders.dc.html (Requests tab), project/InvPurchaseRequest.dc.html |
| purchasing/purchase-requests-converted-* | /inventory/purchase-requests?tab=converted | project/PurchaseOrders.dc.html |
| purchasing/inventory-po-* | /inventory, Purchase Orders & Receiving | project/PurchaseOrders.dc.html (Orders tab), project/Receiving.dc.html |
| purchasing/inventory-transfers-* | /inventory, Stock Requests & Transfers | project/Transfers.dc.html |

Each at 1440 light, 1440 dark and 390 light. The demo pages render only inside the demo artifact
(https://claude.ai/artifact/KUkn7hc8xW9k2REtRUCFbG), so they are named here, not screenshotted.

## Receiving and suppliers (branch feature/cl3-stock-receiving-suppliers)

Signed in as the demo Finance Officer (deciders) or CA Supervisor (requester). One received delivery, one supplier invoice
with a difference and one supplier return were added through the domain services.

| Shot | KPOne page | Demo page |
|---|---|---|
| suppliers/supplier-invoices-* | /inventory/supplier-invoices | project/SupplierInvoices.dc.html |
| suppliers/supplier-returns-* (Finance Officer) and supplier-returns-requester-* (CA Supervisor) | /inventory/supplier-returns | project/SupplierReturns.dc.html |
| suppliers/branch-replenishment-* | /inventory/branch-replenishment (empty state: no cross-branch need in the demo data) | project/StockOtherBranches.dc.html |

Receiving (VerifiedReceivingForm) is a class-only restyle inside the PO card; no open order was left to receive, so it
has no shot here.

## Stage 3 rule change: data the demo shows (branches feature/cl3-stock-po-data and feature/cl3-stock-replen-data)

| Shot | What it shows |
|---|---|
| data/po-data-director-* | Order status strip, Approval card (prepared / submitted / approved), estimated price per unit and line and the estimated total: Director, a cost holder |
| data/po-data-supervisor-* | The same order for a CA Supervisor: people shown, no prices |
| data/transfers-data-* | Transfer lines table (requested / sent / received); differences side column (empty here) |
| data/receiving-form-* | Receiving rules as a ticked list, quiet line cards, lot cells, dashed add-lot row |

data/replenishment-* : Stock other branches need with 3 synthetic rows (Sungai Besi below its reorder level), 2 ticked, a stepper used, Clear ticks, Related.
