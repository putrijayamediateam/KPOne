<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * STK-65b (owner, 11 Dec 2026, inventory prototype review answer 4): a name printed on a supplier invoice that is not
 * saved for that supplier waits here for the supplier manager, who saves it on a price list row or marks it not needed.
 * One waiting check per supplier and name, compared ignoring case and repeated spaces.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_invoice_name_checks', function (Blueprint $t): void {
            $t->id();
            $t->uuid('public_id')->unique();
            $t->foreignId('organisation_id')->constrained('organisations')->restrictOnDelete();
            $t->foreignId('supplier_id')->constrained('inventory_suppliers')->restrictOnDelete();
            $t->foreignId('supplier_invoice_id')->constrained('inventory_supplier_invoices')->restrictOnDelete();
            $t->foreignId('suggested_sku_id')->constrained('inventory_skus')->restrictOnDelete();
            $t->string('name', 120);
            $t->string('status', 12)->default('waiting');
            $t->foreignId('recorded_by_user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('resolved_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            // No foreign key: price list rows are never deleted, and STK-13's own rollback test drops that table alone.
            $t->unsignedBigInteger('resolved_term_id')->nullable()->index();
            $t->timestampTz('resolved_at')->nullable();
            $t->unsignedInteger('lock_version')->default(1);
            $t->timestampsTz();
            $t->index(['organisation_id', 'status', 'created_at']);
        });

        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }
        DB::unprepared(<<<'SQL'
ALTER TABLE inventory_invoice_name_checks ADD CONSTRAINT invoice_name_checks_shape CHECK (
 length(btrim(name)) BETWEEN 1 AND 120 AND name = btrim(name)
 AND status IN ('waiting', 'saved', 'dismissed')
 AND (status = 'waiting') = (resolved_by_user_id IS NULL AND resolved_at IS NULL)
 AND (status = 'saved') = (resolved_term_id IS NOT NULL)
 AND lock_version >= 1);
CREATE UNIQUE INDEX invoice_name_checks_waiting_unique ON inventory_invoice_name_checks
 (organisation_id, supplier_id, upper(regexp_replace(name, '\s+', ' ', 'g'))) WHERE status = 'waiting';
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_invoice_name_checks');
    }
};
