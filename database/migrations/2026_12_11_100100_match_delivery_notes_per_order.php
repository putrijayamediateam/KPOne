<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * STK-62a (owner, 11 Dec 2026): a delivery note number is matched ignoring case, spaces and punctuation, and the
 * same number may be used once per purchase order of that supplier at that branch (one supplier note can cover two
 * orders). The typed reference is kept exactly as entered; only the matching key changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE inventory_receipt_delivery_evidence ADD COLUMN purchase_order_id bigint NULL REFERENCES inventory_purchase_orders(id) ON DELETE RESTRICT;
ALTER TABLE inventory_receipt_delivery_evidence DROP CONSTRAINT receiving_delivery_reference_unique;
ALTER TABLE inventory_receipt_delivery_evidence DISABLE TRIGGER receipt_delivery_evidence_immutable;
UPDATE inventory_receipt_delivery_evidence e SET purchase_order_id = r.purchase_order_id,
 reference_key = upper(regexp_replace(e.delivery_reference, '[^[:alnum:]]', '', 'g'))
 FROM inventory_goods_receipts r WHERE r.id = e.goods_receipt_id;
ALTER TABLE inventory_receipt_delivery_evidence ENABLE TRIGGER receipt_delivery_evidence_immutable;
SQL);

        $clashes = DB::query()->fromSub(DB::table('inventory_receipt_delivery_evidence')
            ->select('organisation_id', 'supplier_id', 'branch_id', 'purchase_order_id', 'reference_key')
            ->groupBy('organisation_id', 'supplier_id', 'branch_id', 'purchase_order_id', 'reference_key')
            ->havingRaw('count(*) > 1 OR reference_key = \'\''), 'clashes')->count();
        if ($clashes > 0) {
            throw new RuntimeException("STK-62a: {$clashes} recorded delivery note(s) clash or become empty under the new matching. Nothing was changed; resolve them before migrating.");
        }

        DB::unprepared(<<<'SQL'
ALTER TABLE inventory_receipt_delivery_evidence ALTER COLUMN purchase_order_id SET NOT NULL;
ALTER TABLE inventory_receipt_delivery_evidence ADD CONSTRAINT receiving_delivery_reference_unique
 UNIQUE (organisation_id, supplier_id, branch_id, purchase_order_id, reference_key);
CREATE OR REPLACE FUNCTION guard_receipt_delivery_evidence() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 IF TG_OP <> 'INSERT' THEN RAISE EXCEPTION 'Receipt delivery evidence is append-only' USING ERRCODE='P0001'; END IF;
 IF NEW.lock_version <> 1 OR length(trim(NEW.delivery_reference))=0 OR length(NEW.reference_key)=0
  OR NEW.reference_key<>upper(regexp_replace(NEW.delivery_reference, '[^[:alnum:]]', '', 'g')) OR NOT EXISTS (
  SELECT 1 FROM inventory_goods_receipts r JOIN inventory_purchase_orders p ON p.id=r.purchase_order_id JOIN inventory_locations l ON l.id=p.destination_location_id JOIN branches b ON b.id=l.branch_id
  WHERE r.id=NEW.goods_receipt_id AND r.organisation_id=NEW.organisation_id AND p.organisation_id=NEW.organisation_id AND b.organisation_id=NEW.organisation_id AND b.id=NEW.branch_id AND p.supplier_id=NEW.supplier_id AND p.id=NEW.purchase_order_id AND r.received_by_user_id=NEW.received_by_user_id AND r.received_at=NEW.received_at
 ) THEN RAISE EXCEPTION 'Invalid receipt delivery scope' USING ERRCODE='23514'; END IF;
 RETURN NEW;
END; $$;
SQL);
    }

    public function down(): void
    {
        // Retain all delivery evidence and its matching keys; no rollback of recorded receipts.
    }
};
