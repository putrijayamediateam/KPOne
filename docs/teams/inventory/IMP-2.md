# IMP-2: supplier and service import (one-off, console only)

Owner request, 10 Dec 2026 ("buat import untuk supplier dan services sekali"), for setting up kpjaya.com after the
reset. It follows IMP-1 (`IMP-1.md`): console only, all or nothing, through the existing services as one named
actor, `--dry-run` first. Patients stay fictional on kpjaya.com; suppliers, prices and services are the clinic's own
(owner exception, BASELINE section 6, item 34).

## Order

1. `inventory:import-catalogue` (IMP-1): medicines, SKUs and Self-pay prices.
2. `inventory:import-suppliers-services` (this one): the supplier price list names SKUs from step 1.
3. Opening stock per branch on Inventory → Opening import, on count day.

## Command

```bash
php artisan inventory:import-suppliers-services \
    --services=services.csv \
    --suppliers=suppliers.csv \
    --actor=<named director email> \
    --branch=PUCHONG \
    --dry-run
```

Either file may be left out. Drop `--dry-run` to import. A file with any problem is refused whole, with every problem
listed; nothing is saved. A service code or supplier name already in KPOne is refused, so a second run changes nothing.

**Actor:** services need `clinical_services.manage.organisation`, `prices.publish.organisation` and
`pricing.references.manage.organisation`; suppliers need `catalogue.settings.manage.organisation` and
`inventory.suppliers.manage.organisation`; a `pack_price_rm` needs `inventory.cost.view.organisation`. A Director holds
all of them. An Administrator may import both files but not supplier prices (owner decision 2026-11-11: only cost
holders see or set them).

## services.csv

UTF-8, first row exactly:

```
code,display_name,category,order_unit,self_pay_rm
```

- `code`, `display_name` and `order_unit` (for example `session` or `test`) are required.
- `category` is blank or one of `Procedure(s)`, `Investigation(s)`, `Consultation-related`, `Other service` (CAT-11).
- `self_pay_rm` is optional, ringgit with up to 2 decimals; it is published at HQ like the catalogue import's prices.

## suppliers.csv

UTF-8, first row exactly:

```
supplier_name,payment_terms_days,contact_name,business_phone,sku_code,pack_description,pack_quantity,pack_price_rm,lead_time_days,is_preferred
```

- One row per supplier and SKU. A supplier with no price list yet has one row with `sku_code` blank.
- The same supplier name (case and extra spaces ignored) on several rows is one supplier. Its `payment_terms_days`
  (0 to 365, 0 = cash on delivery), `contact_name` and `business_phone` may be on any of its rows but must not
  disagree.
- With a `sku_code`: the SKU must already be in KPOne; `lead_time_days` (0 to 365) is required; `pack_description` and
  `pack_quantity` default to the SKU's purchase unit and pack size (for example "Box of 100"); `pack_price_rm` is
  optional; `is_preferred` is `yes`, `no` or blank, at most one `yes` per SKU.
- The SSM number and business email from the inventory data template have no place in KPOne yet and are not imported.

One audit row `inventory.supplier_service_import.recorded` holds the counts; each supplier, term and service keeps its
usual audit rows. Tests: `tests/Feature/Inventory/SupplierServiceImportTest.php`.
