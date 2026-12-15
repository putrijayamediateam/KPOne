<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * STK-64 (owner, 11 Dec 2026, inventory prototype review answer 8): Finance may hold a supplier bill while a claim with
 * the supplier is open, which keeps it off the unpaid and overdue lists, and release it later. An append-only record
 * beside the bill, like "paid in Bukku": the bill row itself never changes. A held bill cannot be marked paid until it is
 * released. down() removes the table and restores the STK-49 payment guard exactly.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_supplier_invoice_holds', function (Blueprint $t): void {
            $t->id();
            $t->uuid('public_id')->unique();
            $t->foreignId('organisation_id')->constrained()->restrictOnDelete();
            $t->foreignId('branch_id')->constrained()->restrictOnDelete();
            $t->foreignId('supplier_invoice_id')->constrained('inventory_supplier_invoices')->restrictOnDelete();
            $t->string('reason', 30);
            $t->text('note')->nullable();
            $t->foreignId('held_by_user_id')->constrained('users')->restrictOnDelete();
            $t->timestamp('held_at');
            $t->uuid('idempotency_key');
            $t->char('request_hash', 64);
            $t->foreignId('released_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('released_at')->nullable();
            $t->uuid('release_idempotency_key')->nullable();
            $t->unsignedInteger('lock_version')->default(1);
            $t->unique(['organisation_id', 'idempotency_key'], 'supplier_invoice_holds_idempotency_unique');
            $t->unique(['organisation_id', 'release_idempotency_key'], 'supplier_invoice_holds_release_idempotency_unique');
            $t->index(['supplier_invoice_id', 'held_at'], 'supplier_invoice_holds_invoice_index');
        });

        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }
        DB::unprepared(<<<'SQL'
ALTER TABLE inventory_supplier_invoice_holds ADD CONSTRAINT supplier_invoice_holds_shape CHECK (
 lock_version BETWEEN 1 AND 2
 AND reason IN ('short_delivery', 'wrong_price', 'damaged', 'credit_note_awaited', 'other')
 AND (reason <> 'other' OR note IS NOT NULL)
 AND ((released_by_user_id IS NULL) = (released_at IS NULL) AND (released_at IS NULL) = (release_idempotency_key IS NULL))
 AND ((released_at IS NULL) = (lock_version = 1))
);
-- One live (not released) hold per bill.
CREATE UNIQUE INDEX supplier_invoice_holds_one_live ON inventory_supplier_invoice_holds (supplier_invoice_id) WHERE released_at IS NULL;

CREATE OR REPLACE FUNCTION guard_supplier_invoice_hold() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE bill inventory_supplier_invoices%ROWTYPE;
BEGIN
 IF TG_OP IN ('DELETE', 'TRUNCATE') THEN RAISE EXCEPTION 'Bill holds are kept' USING ERRCODE='23514'; END IF;
 IF TG_OP = 'INSERT' THEN
  SELECT * INTO bill FROM inventory_supplier_invoices WHERE id = NEW.supplier_invoice_id;
  IF bill.id IS NULL OR bill.organisation_id <> NEW.organisation_id OR bill.branch_id <> NEW.branch_id OR bill.status NOT IN ('matched', 'accepted')
    OR NEW.released_at IS NOT NULL OR NEW.lock_version <> 1
    OR EXISTS (SELECT 1 FROM inventory_supplier_invoice_payments p WHERE p.supplier_invoice_id = bill.id AND p.undone_at IS NULL)
    OR NOT EXISTS (SELECT 1 FROM users u WHERE u.id = NEW.held_by_user_id AND u.organisation_id = NEW.organisation_id) THEN
   RAISE EXCEPTION 'Only an unpaid matched or accepted bill is held' USING ERRCODE='23514';
  END IF;
  RETURN NEW;
 END IF;
 -- The only change: a live hold is released once; nothing else moves.
 IF OLD.released_at IS NOT NULL OR NEW.released_at IS NULL OR NEW.lock_version <> OLD.lock_version + 1
  OR (NEW.id, NEW.public_id, NEW.organisation_id, NEW.branch_id, NEW.supplier_invoice_id, NEW.reason, NEW.note, NEW.held_by_user_id, NEW.held_at,
      NEW.idempotency_key, NEW.request_hash)
   IS DISTINCT FROM (OLD.id, OLD.public_id, OLD.organisation_id, OLD.branch_id, OLD.supplier_invoice_id, OLD.reason, OLD.note, OLD.held_by_user_id, OLD.held_at,
      OLD.idempotency_key, OLD.request_hash)
  OR NOT EXISTS (SELECT 1 FROM users u WHERE u.id = NEW.released_by_user_id AND u.organisation_id = NEW.organisation_id) THEN
  RAISE EXCEPTION 'A bill hold is only released, once' USING ERRCODE='23514';
 END IF;
 RETURN NEW;
END; $$;
CREATE TRIGGER supplier_invoice_holds_guard BEFORE INSERT OR UPDATE OR DELETE ON inventory_supplier_invoice_holds FOR EACH ROW EXECUTE FUNCTION guard_supplier_invoice_hold();
CREATE TRIGGER supplier_invoice_holds_no_truncate BEFORE TRUNCATE ON inventory_supplier_invoice_holds FOR EACH STATEMENT EXECUTE FUNCTION guard_supplier_invoice_hold();

-- STK-49's payment guard, plus: a held bill is released before it is marked paid.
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
  IF EXISTS (SELECT 1 FROM inventory_supplier_invoice_holds h WHERE h.supplier_invoice_id = bill.id AND h.released_at IS NULL) THEN
   RAISE EXCEPTION 'A held bill is released before it is marked paid' USING ERRCODE='23514';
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
SQL);
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
DROP TRIGGER IF EXISTS supplier_invoice_holds_no_truncate ON inventory_supplier_invoice_holds;
DROP TRIGGER IF EXISTS supplier_invoice_holds_guard ON inventory_supplier_invoice_holds;
DROP FUNCTION IF EXISTS guard_supplier_invoice_hold();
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
SQL);
        }
        Schema::dropIfExists('inventory_supplier_invoice_holds');
    }
};
