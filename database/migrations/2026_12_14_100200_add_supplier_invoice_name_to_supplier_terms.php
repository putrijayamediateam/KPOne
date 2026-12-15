<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * STK-65a (owner, 11 Dec 2026, inventory prototype review answer 4): the name this supplier prints for the item on its
 * invoices, saved on the supplier price list row and kept in the row's history. Optional; nothing is backfilled. Within
 * one supplier a name points to one active row, compared ignoring case and repeated spaces.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_supplier_sku_terms', function (Blueprint $t): void {
            $t->string('supplier_invoice_name', 120)->nullable();
        });
        Schema::table('inventory_supplier_sku_term_revisions', function (Blueprint $t): void {
            $t->string('supplier_invoice_name', 120)->nullable();
        });

        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }
        DB::unprepared(<<<'SQL'
ALTER TABLE inventory_supplier_sku_terms ADD CONSTRAINT supplier_sku_terms_invoice_name_shape
 CHECK (supplier_invoice_name IS NULL OR (length(btrim(supplier_invoice_name)) BETWEEN 1 AND 120 AND supplier_invoice_name = btrim(supplier_invoice_name)));
CREATE UNIQUE INDEX supplier_sku_terms_invoice_name_unique ON inventory_supplier_sku_terms
 (organisation_id, inventory_supplier_id, upper(regexp_replace(supplier_invoice_name, '\s+', ' ', 'g')))
 WHERE supplier_invoice_name IS NOT NULL AND is_active;
SQL);
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::unprepared('DROP INDEX IF EXISTS supplier_sku_terms_invoice_name_unique; ALTER TABLE inventory_supplier_sku_terms DROP CONSTRAINT IF EXISTS supplier_sku_terms_invoice_name_shape;');
        }
        Schema::table('inventory_supplier_sku_term_revisions', function (Blueprint $t): void {
            $t->dropColumn('supplier_invoice_name');
        });
        Schema::table('inventory_supplier_sku_terms', function (Blueprint $t): void {
            $t->dropColumn('supplier_invoice_name');
        });
    }
};
