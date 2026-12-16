<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * STK-74 (owner, 16 Dec 2026, "Finance, open to settled"): a supplier claim opened by the Finance Officer from a supplier
 * bill when the delivery or the bill is wrong. Open, then Sent (outside KPOne; KPOne sends nothing), then Credit note
 * received, then Closed; Open or Sent may also close with a reason. The checks below keep each status and its fields
 * consistent. down() drops both tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_supplier_claims', function (Blueprint $t): void {
            $t->id();
            $t->uuid('public_id')->unique();
            $t->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->foreignId('supplier_invoice_id')->constrained('inventory_supplier_invoices')->restrictOnDelete();
            $t->foreignId('supplier_id')->constrained('inventory_suppliers')->restrictOnDelete();
            $t->string('reason', 20);
            $t->text('note')->nullable();
            $t->unsignedBigInteger('claimed_sen');
            $t->string('status', 25)->default('open');
            $t->date('sent_on')->nullable();
            $t->string('credit_note_reference', 60)->nullable();
            $t->unsignedBigInteger('credit_note_sen')->nullable();
            $t->string('closed_reason', 30)->nullable();
            $t->foreignId('opened_by_user_id')->constrained('users')->restrictOnDelete();
            $t->timestamp('opened_at');
            $t->foreignId('updated_by_user_id')->constrained('users')->restrictOnDelete();
            $t->timestamp('updated_at');
            $t->unsignedInteger('lock_version')->default(1);
            $t->uuid('idempotency_key');
            $t->char('request_hash', 64);
            // The key of the last status step, so the same press again returns quietly.
            $t->uuid('step_idempotency_key')->nullable();
            $t->unique(['organisation_id', 'idempotency_key'], 'supplier_claims_idempotency_unique');
            $t->unique(['organisation_id', 'step_idempotency_key'], 'supplier_claims_step_idempotency_unique');
            $t->index(['supplier_invoice_id', 'opened_at'], 'supplier_claims_invoice_index');
            $t->index(['branch_id', 'status'], 'supplier_claims_branch_status_index');
        });

        Schema::create('inventory_supplier_claim_lines', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('supplier_claim_id')->constrained('inventory_supplier_claims')->restrictOnDelete();
            $t->foreignId('supplier_invoice_line_id')->constrained('inventory_supplier_invoice_lines')->restrictOnDelete();
            $t->decimal('quantity', 15, 3)->nullable();
            $t->unsignedBigInteger('amount_sen')->nullable();
            $t->unique(['supplier_claim_id', 'supplier_invoice_line_id'], 'supplier_claim_lines_unique');
        });

        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }
        DB::unprepared(<<<'SQL'
ALTER TABLE inventory_supplier_claims ADD CONSTRAINT supplier_claims_shape CHECK (
 lock_version >= 1
 AND claimed_sen >= 0
 AND reason IN ('short_delivery', 'damaged', 'wrong_item', 'over_charged', 'other')
 AND (reason <> 'other' OR note IS NOT NULL)
 AND status IN ('open', 'sent', 'credit_note_received', 'closed')
 AND (credit_note_reference IS NULL) = (credit_note_sen IS NULL)
 AND (credit_note_sen IS NULL OR credit_note_sen >= 0)
 AND (status <> 'open' OR (sent_on IS NULL AND credit_note_reference IS NULL AND closed_reason IS NULL))
 AND (status <> 'sent' OR (sent_on IS NOT NULL AND credit_note_reference IS NULL AND closed_reason IS NULL))
 AND (status <> 'credit_note_received' OR (sent_on IS NOT NULL AND credit_note_reference IS NOT NULL AND closed_reason IS NULL))
 -- Closed after a credit note needs no reason; closed without one (from Open or Sent) always has a reason.
 AND (status <> 'closed' OR ((credit_note_reference IS NULL) = (closed_reason IS NOT NULL)))
 AND (closed_reason IS NULL OR closed_reason IN ('supplier_refused', 'settled_another_way', 'opened_by_mistake'))
);
ALTER TABLE inventory_supplier_claim_lines ADD CONSTRAINT supplier_claim_lines_shape CHECK (
 (quantity IS NOT NULL OR amount_sen IS NOT NULL) AND (quantity IS NULL OR quantity > 0) AND (amount_sen IS NULL OR amount_sen >= 0)
);
-- One claim not yet closed per bill.
CREATE UNIQUE INDEX supplier_claims_one_live ON inventory_supplier_claims (supplier_invoice_id) WHERE status <> 'closed';
SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_supplier_claim_lines');
        Schema::dropIfExists('inventory_supplier_claims');
    }
};
