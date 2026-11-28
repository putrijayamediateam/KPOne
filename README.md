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
