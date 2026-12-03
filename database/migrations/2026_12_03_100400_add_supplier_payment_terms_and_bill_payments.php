<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * STK-49 (owner decision 23; design note STK-49-DESIGN.md revision 2 with Daniel's conditions): a supplier's payment
 * terms in days, frozen on each supplier bill as its terms and due date when recorded, and an append-only record that
 * Finance paid the bill in Bukku (KPOne pays nothing and sends nothing). Bills recorded before this have no terms and
 * nothing is backfilled. down() removes the payment records table, the two frozen columns and the supplier column, and
 * restores the STK-22 invoice guard exactly.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_suppliers', function (Blueprint $t): void {
            $t->smallInteger('payment_terms_days')->nullable();
        });
        Schema::table('inventory_supplier_invoices', function (Blueprint $t): void {
            $t->smallInteger('payment_terms_days')->nullable();
            $t->date('due_date')->nullable();
        });
        Schema::create('inventory_supplier_invoice_payments', function (Blueprint $t): void {
            $t->id();
            $t->uuid('public_id')->unique();
            $t->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->foreignId('supplier_invoice_id')->constrained('inventory_supplier_invoices')->restrictOnDelete();
            $t->date('paid_on');
            $t->string('reference', 60)->nullable();
            $t->foreignId('recorded_by_user_id')->constrained('users')->restrictOnDelete();
            $t->timestamp('recorded_at');
            $t->uuid('idempotency_key');
            $t->char('request_hash', 64);
            $t->foreignId('undone_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('undone_at')->nullable();
            $t->string('undo_reason', 30)->nullable();
            $t->text('undo_note')->nullable();
            $t->uuid('undo_idempotency_key')->nullable();
            $t->unsignedInteger('lock_version')->default(1);
            $t->unique(['organisation_id', 'idempotency_key'], 'supplier_invoice_payments_idempotency_unique');
            $t->unique(['organisation_id', 'undo_idempotency_key'], 'supplier_invoice_payments_undo_idempotency_unique');
            $t->index(['supplier_invoice_id', 'recorded_at'], 'supplier_invoice_payments_invoice_index');
        });

        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }
        DB::unprepared(<<<'SQL'
ALTER TABLE inventory_suppliers ADD CONSTRAINT inventory_suppliers_payment_terms CHECK (payment_terms_days IS NULL OR payment_terms_days BETWEEN 0 AND 365);
ALTER TABLE inventory_supplier_invoices ADD CONSTRAINT supplier_invoices_due_shape CHECK (
 (payment_terms_days IS NULL) = (due_date IS NULL)
 AND (payment_terms_days IS NULL OR (payment_terms_days BETWEEN 0 AND 365 AND due_date = invoice_date + payment_terms_days))
);
ALTER TABLE inventory_supplier_invoice_payments ADD CONSTRAINT supplier_invoice_payments_shape CHECK (
 lock_version BETWEEN 1 AND 2
 AND (reference IS NULL OR length(btrim(reference)) BETWEEN 1 AND 60)
 AND ((undone_by_user_id IS NULL) = (undone_at IS NULL) AND (undone_at IS NULL) = (undo_reason IS NULL) AND (undone_at IS NULL) = (undo_idempotency_key IS NULL))
 AND ((undone_at IS NULL) = (lock_version = 1))
 AND (undo_reason IS NULL OR undo_reason IN ('ticked_by_mistake', 'payment_bounced', 'other'))
 AND (undo_note IS NULL OR undo_reason IS NOT NULL)
 AND (undo_reason IS DISTINCT FROM 'other' OR undo_note IS NOT NULL)
);
-- One live (not undone) payment record per bill.
CREATE UNIQUE INDEX supplier_invoice_payments_one_live ON inventory_supplier_invoice_payments (supplier_invoice_id) WHERE undone_at IS NULL;

-- STK-49: the STK-22 guard, with the frozen terms and due date. On insert they must equal the supplier's terms at that
-- moment; afterwards they never change, like the other recorded fields.
CREATE OR REPLACE FUNCTION guard_supplier_invoice() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 IF TG_OP = 'DELETE' THEN RAISE EXCEPTION 'Supplier invoices are kept' USING ERRCODE='23514'; END IF;
 IF TG_OP = 'INSERT' THEN
  IF NEW.status NOT IN ('matched', 'waiting') OR NEW.decided_by_user_id IS NOT NULL OR NEW.lock_version <> 1 THEN
   RAISE EXCEPTION 'A supplier invoice starts matched or waiting' USING ERRCODE='23514';
  END IF;
  IF NOT EXISTS (SELECT 1 FROM inventory_purchase_orders po JOIN inventory_locations l ON l.id = po.destination_location_id
    WHERE po.id = NEW.purchase_order_id AND po.organisation_id = NEW.organisation_id AND po.supplier_id = NEW.supplier_id AND l.branch_id = NEW.branch_id) THEN
   RAISE EXCEPTION 'A supplier invoice belongs to its purchase order and supplier' USING ERRCODE='23514';
  END IF;
  IF NEW.payment_terms_days IS DISTINCT FROM (SELECT s.payment_terms_days FROM inventory_suppliers s WHERE s.id = NEW.supplier_id) THEN
   RAISE EXCEPTION 'A supplier invoice freezes its supplier''s payment terms when recorded' USING ERRCODE='23514';
  END IF;
  RETURN NEW;
 END IF;
 -- The only change: a waiting invoice is accepted or rejected once, by someone who did not record it.
 IF OLD.status <> 'waiting' OR NEW.status NOT IN ('accepted', 'rejected') OR NEW.lock_version <> OLD.lock_version + 1
  OR (NEW.id, NEW.public_id, NEW.organisation_id, NEW.branch_id, NEW.purchase_order_id, NEW.supplier_id, NEW.invoice_number, NEW.invoice_key, NEW.invoice_date,
      NEW.lines_total_sen, NEW.stated_total_sen, NEW.recorded_by_user_id, NEW.recorded_at, NEW.idempotency_key, NEW.request_hash, NEW.payment_terms_days, NEW.due_date)
   IS DISTINCT FROM (OLD.id, OLD.public_id, OLD.organisation_id, OLD.branch_id, OLD.purchase_order_id, OLD.supplier_id, OLD.invoice_number, OLD.invoice_key, OLD.invoice_date,
      OLD.lines_total_sen, OLD.stated_total_sen, OLD.recorded_by_user_id, OLD.recorded_at, OLD.idempotency_key, OLD.request_hash, OLD.payment_terms_days, OLD.due_date) THEN
  RAISE EXCEPTION 'Only a waiting supplier invoice is decided, once' USING ERRCODE='23514';
 END IF;
 -- A bill with a live "paid in Bukku" record is never decided (today only matched or accepted bills are paid, so this
 -- guards any later change).
 IF EXISTS (SELECT 1 FROM inventory_supplier_invoice_payments p WHERE p.supplier_invoice_id = OLD.id AND p.undone_at IS NULL) THEN
  RAISE EXCEPTION 'A bill marked paid in Bukku is undone first' USING ERRCODE='23514';
 END IF;
 RETURN NEW;
END; $$;

CREATE OR REPLACE FUNCTION guard_supplier_invoice_payment() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE bill inventory_supplier_invoices%ROWTYPE;
BEGIN
 IF TG_OP IN ('DELETE', 'TRUNCATE') THEN RAISE EXCEPTION 'Paid in Bukku records are kept' USING ERRCODE='23514'; END IF;
 IF TG_OP = 'INSERT' THEN
  SELECT * INTO bill FROM inventory_supplier_invoices WHERE id = NEW.supplier_invoice_id;
  IF bill.id IS NULL OR bill.organisation_id <> NEW.organisation_id OR bill.branch_id <> NEW.branch_id OR bill.status NOT IN ('matched', 'accepted')
    OR NEW.paid_on < bill.invoice_date OR NEW.undone_at IS NOT NULL OR NEW.lock_version <> 1
    OR NOT EXISTS (SELECT 1 FROM users u WHERE u.id = NEW.recorded_by_user_id AND u.organisation_id = NEW.organisation_id) THEN
   RAISE EXCEPTION 'Only a matched or accepted bill is marked paid, on or after its invoice date' USING ERRCODE='23514';
  END IF;
  RETURN NEW;
 END IF;
 -- The only change: a live record is undone once; nothing else moves.
 IF OLD.undone_at IS NOT NULL OR NEW.undone_at IS NULL OR NEW.lock_version <> OLD.lock_version + 1
  OR (NEW.id, NEW.public_id, NEW.organisation_id, NEW.branch_id, NEW.supplier_invoice_id, NEW.paid_on, NEW.reference, NEW.recorded_by_user_id, NEW.recorded_at,
      NEW.idempotency_key, NEW.request_hash)
   IS DISTINCT FROM (OLD.id, OLD.public_id, OLD.organisation_id, OLD.branch_id, OLD.supplier_invoice_id, OLD.paid_on, OLD.reference, OLD.recorded_by_user_id, OLD.recorded_at,
      OLD.idempotency_key, OLD.request_hash)
  OR NOT EXISTS (SELECT 1 FROM users u WHERE u.id = NEW.undone_by_user_id AND u.organisation_id = NEW.organisation_id) THEN
  RAISE EXCEPTION 'A paid in Bukku record is only undone, once' USING ERRCODE='23514';
 END IF;
 RETURN NEW;
END; $$;
CREATE TRIGGER supplier_invoice_payments_guard BEFORE INSERT OR UPDATE OR DELETE ON inventory_supplier_invoice_payments FOR EACH ROW EXECUTE FUNCTION guard_supplier_invoice_payment();
CREATE TRIGGER supplier_invoice_payments_no_truncate BEFORE TRUNCATE ON inventory_supplier_invoice_payments FOR EACH STATEMENT EXECUTE FUNCTION guard_supplier_invoice_payment();
SQL);
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS supplier_invoice_payments_no_truncate ON inventory_supplier_invoice_payments; DROP TRIGGER IF EXISTS supplier_invoice_payments_guard ON inventory_supplier_invoice_payments;');
        }
        Schema::dropIfExists('inventory_supplier_invoice_payments');
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
DROP FUNCTION IF EXISTS guard_supplier_invoice_payment();
ALTER TABLE inventory_supplier_invoices DROP CONSTRAINT IF EXISTS supplier_invoices_due_shape;
ALTER TABLE inventory_suppliers DROP CONSTRAINT IF EXISTS inventory_suppliers_payment_terms;
CREATE OR REPLACE FUNCTION guard_supplier_invoice() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 IF TG_OP = 'DELETE' THEN RAISE EXCEPTION 'Supplier invoices are kept' USING ERRCODE='23514'; END IF;
 IF TG_OP = 'INSERT' THEN
  IF NEW.status NOT IN ('matched', 'waiting') OR NEW.decided_by_user_id IS NOT NULL OR NEW.lock_version <> 1 THEN
   RAISE EXCEPTION 'A supplier invoice starts matched or waiting' USING ERRCODE='23514';
  END IF;
  IF NOT EXISTS (SELECT 1 FROM inventory_purchase_orders po JOIN inventory_locations l ON l.id = po.destination_location_id
    WHERE po.id = NEW.purchase_order_id AND po.organisation_id = NEW.organisation_id AND po.supplier_id = NEW.supplier_id AND l.branch_id = NEW.branch_id) THEN
   RAISE EXCEPTION 'A supplier invoice belongs to its purchase order and supplier' USING ERRCODE='23514';
  END IF;
  RETURN NEW;
 END IF;
 -- The only change: a waiting invoice is accepted or rejected once, by someone who did not record it.
 IF OLD.status <> 'waiting' OR NEW.status NOT IN ('accepted', 'rejected') OR NEW.lock_version <> OLD.lock_version + 1
  OR (NEW.id, NEW.public_id, NEW.organisation_id, NEW.branch_id, NEW.purchase_order_id, NEW.supplier_id, NEW.invoice_number, NEW.invoice_key, NEW.invoice_date,
      NEW.lines_total_sen, NEW.stated_total_sen, NEW.recorded_by_user_id, NEW.recorded_at, NEW.idempotency_key, NEW.request_hash)
   IS DISTINCT FROM (OLD.id, OLD.public_id, OLD.organisation_id, OLD.branch_id, OLD.purchase_order_id, OLD.supplier_id, OLD.invoice_number, OLD.invoice_key, OLD.invoice_date,
      OLD.lines_total_sen, OLD.stated_total_sen, OLD.recorded_by_user_id, OLD.recorded_at, OLD.idempotency_key, OLD.request_hash) THEN
  RAISE EXCEPTION 'Only a waiting supplier invoice is decided, once' USING ERRCODE='23514';
 END IF;
 RETURN NEW;
END; $$;
SQL);
        }
        Schema::table('inventory_supplier_invoices', function (Blueprint $t): void {
            $t->dropColumn(['payment_terms_days', 'due_date']);
        });
        Schema::table('inventory_suppliers', function (Blueprint $t): void {
            $t->dropColumn('payment_terms_days');
        });
    }
};
