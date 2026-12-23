<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Run test fix (owner, 21 Dec 2026): an open count whose snapshot no longer matches the stock (stock moved after the
 * snapshot) could never be counted and blocked a new count of that batch. A counter may now close it with the reason
 * `stock_changed`; nothing moves in stock. `guard_governed_stock_action` starts from the STK-61 body and gains only that
 * branch; `down()` restores the STK-61 body word for word and refuses while such a closed count exists.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE inventory_governed_actions DROP CONSTRAINT governed_stock_action_shape');
        DB::statement("ALTER TABLE inventory_governed_actions ADD CONSTRAINT governed_stock_action_shape CHECK (lock_version > 0 AND (quantity IS NULL OR quantity >= 0) AND action IN ('created','counted','recounted','approved','returned') AND state IN ('awaiting_count','awaiting_recount','awaiting_approval','closed_zero','posted','returned') AND ((action='approved' AND movement_id IS NOT NULL) OR (action<>'approved' AND movement_id IS NULL)) AND ((action='returned' AND return_reason IN ('wrong_quantity','wrong_batch_or_location','wrong_reason','not_needed','other','stock_changed') AND (return_reason='other') = (return_note_encrypted IS NOT NULL)) OR (action<>'returned' AND return_reason IS NULL AND return_note_encrypted IS NULL)))");
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION guard_governed_stock_action() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE c inventory_governed_cases%ROWTYPE; previous inventory_governed_actions%ROWTYPE; expected_state text;
BEGIN
 IF TG_OP<>'INSERT' THEN RAISE EXCEPTION 'Governed stock actions are append-only' USING ERRCODE='P0001'; END IF;
 SELECT * INTO c FROM inventory_governed_cases WHERE id=NEW.case_id FOR UPDATE;
 IF c.id IS NULL OR c.organisation_id<>NEW.organisation_id OR NOT EXISTS(SELECT 1 FROM users WHERE id=NEW.actor_user_id AND organisation_id=c.organisation_id) THEN RAISE EXCEPTION 'Invalid action scope' USING ERRCODE='23514'; END IF;
 SELECT * INTO previous FROM inventory_governed_actions WHERE case_id=c.id ORDER BY lock_version DESC LIMIT 1;
 IF NEW.lock_version<>COALESCE(previous.lock_version,0)+1 THEN RAISE EXCEPTION 'Invalid action version' USING ERRCODE='23514'; END IF;
 IF NEW.action='created' THEN
  IF previous.id IS NOT NULL OR NEW.actor_user_id<>c.proposer_user_id OR NEW.quantity IS NOT NULL THEN RAISE EXCEPTION 'Invalid creation evidence' USING ERRCODE='23514'; END IF;
  expected_state:=CASE WHEN c.kind='count' THEN 'awaiting_count' ELSE 'awaiting_approval' END;
 ELSIF NEW.action IN ('counted','recounted') THEN
  IF previous.id IS NULL OR c.kind<>'count' OR NEW.quantity IS NULL OR (NEW.action='counted' AND previous.state<>'awaiting_count') OR (NEW.action='recounted' AND (previous.state<>'awaiting_recount' OR previous.actor_user_id=NEW.actor_user_id)) OR EXISTS (SELECT 1 FROM inventory_difference_reports r WHERE r.case_id=c.id AND r.reporter_user_id=NEW.actor_user_id) THEN RAISE EXCEPTION 'Invalid independent count' USING ERRCODE='23514'; END IF;
  expected_state:=CASE WHEN NEW.quantity=c.expected_quantity THEN 'closed_zero' WHEN NEW.action='counted' THEN 'awaiting_recount' ELSE 'awaiting_approval' END;
 ELSIF NEW.action='returned' AND NEW.return_reason='stock_changed' THEN
  IF c.kind<>'count' OR previous.state NOT IN ('awaiting_count','awaiting_recount') OR NEW.quantity IS NOT NULL OR NEW.movement_id IS NOT NULL OR EXISTS (SELECT 1 FROM inventory_stock_balances b WHERE b.id=c.balance_id AND b.quantity=c.expected_quantity AND b.lock_version=c.expected_balance_version) THEN RAISE EXCEPTION 'Only a count whose snapshot no longer matches the stock may close as stock changed' USING ERRCODE='23514'; END IF;
  expected_state:='returned';
 ELSIF NEW.action='returned' THEN
  IF previous.state IS DISTINCT FROM 'awaiting_approval' OR NEW.quantity IS NOT NULL OR NEW.movement_id IS NOT NULL OR NEW.actor_user_id=c.proposer_user_id OR EXISTS (SELECT 1 FROM inventory_governed_actions a WHERE a.case_id IN (c.id,c.reverses_case_id) AND a.action IN ('counted','recounted') AND a.actor_user_id=NEW.actor_user_id) OR EXISTS(SELECT 1 FROM inventory_governed_cases original WHERE original.id=c.reverses_case_id AND original.proposer_user_id=NEW.actor_user_id) OR EXISTS (SELECT 1 FROM inventory_difference_reports r WHERE r.case_id=c.id AND r.reporter_user_id=NEW.actor_user_id) THEN RAISE EXCEPTION 'Independent approver required to return' USING ERRCODE='23514'; END IF;
  expected_state:='returned';
 ELSE
  IF previous.state IS DISTINCT FROM 'awaiting_approval' OR NEW.quantity IS NULL OR NEW.quantity<=0 OR NEW.actor_user_id=c.proposer_user_id OR EXISTS (SELECT 1 FROM inventory_governed_actions a WHERE a.case_id IN (c.id,c.reverses_case_id) AND a.action IN ('counted','recounted') AND a.actor_user_id=NEW.actor_user_id) OR EXISTS(SELECT 1 FROM inventory_governed_cases original WHERE original.id=c.reverses_case_id AND original.proposer_user_id=NEW.actor_user_id) OR EXISTS (SELECT 1 FROM inventory_difference_reports r WHERE r.case_id=c.id AND r.reporter_user_id=NEW.actor_user_id) THEN RAISE EXCEPTION 'Independent approver required' USING ERRCODE='23514'; END IF;
  IF NOT EXISTS (SELECT 1 FROM stock_movements m WHERE m.id=NEW.movement_id AND m.organisation_id=c.organisation_id AND m.inventory_sku_id=c.inventory_sku_id AND m.inventory_batch_id=c.inventory_batch_id AND m.reference_type='inventory_governed_case' AND m.reference_public_id=c.public_id AND m.actor_user_id=NEW.actor_user_id AND m.quantity=NEW.quantity AND (m.source_location_id=c.inventory_location_id OR m.destination_location_id=c.inventory_location_id)) THEN RAISE EXCEPTION 'Approval requires linked movement' USING ERRCODE='23514'; END IF;
  IF NEW.quantity IS DISTINCT FROM (CASE WHEN c.kind='count' THEN abs(previous.quantity-c.expected_quantity) ELSE c.quantity END) THEN RAISE EXCEPTION 'Approval quantity does not match evidence' USING ERRCODE='23514'; END IF;
  expected_state:='posted';
 END IF;
 IF NEW.state<>expected_state THEN RAISE EXCEPTION 'Invalid action state' USING ERRCODE='23514'; END IF;
 RETURN NEW;
END; $$;
SQL);
    }

    public function down(): void
    {
        if (DB::table('inventory_governed_actions')->where('return_reason', 'stock_changed')->exists()) {
            throw new RuntimeException('Counts closed as stock changed exist; this fix cannot be rolled back without losing them.');
        }
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION guard_governed_stock_action() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE c inventory_governed_cases%ROWTYPE; previous inventory_governed_actions%ROWTYPE; expected_state text;
BEGIN
 IF TG_OP<>'INSERT' THEN RAISE EXCEPTION 'Governed stock actions are append-only' USING ERRCODE='P0001'; END IF;
 SELECT * INTO c FROM inventory_governed_cases WHERE id=NEW.case_id FOR UPDATE;
 IF c.id IS NULL OR c.organisation_id<>NEW.organisation_id OR NOT EXISTS(SELECT 1 FROM users WHERE id=NEW.actor_user_id AND organisation_id=c.organisation_id) THEN RAISE EXCEPTION 'Invalid action scope' USING ERRCODE='23514'; END IF;
 SELECT * INTO previous FROM inventory_governed_actions WHERE case_id=c.id ORDER BY lock_version DESC LIMIT 1;
 IF NEW.lock_version<>COALESCE(previous.lock_version,0)+1 THEN RAISE EXCEPTION 'Invalid action version' USING ERRCODE='23514'; END IF;
 IF NEW.action='created' THEN
  IF previous.id IS NOT NULL OR NEW.actor_user_id<>c.proposer_user_id OR NEW.quantity IS NOT NULL THEN RAISE EXCEPTION 'Invalid creation evidence' USING ERRCODE='23514'; END IF;
  expected_state:=CASE WHEN c.kind='count' THEN 'awaiting_count' ELSE 'awaiting_approval' END;
 ELSIF NEW.action IN ('counted','recounted') THEN
  IF previous.id IS NULL OR c.kind<>'count' OR NEW.quantity IS NULL OR (NEW.action='counted' AND previous.state<>'awaiting_count') OR (NEW.action='recounted' AND (previous.state<>'awaiting_recount' OR previous.actor_user_id=NEW.actor_user_id)) OR EXISTS (SELECT 1 FROM inventory_difference_reports r WHERE r.case_id=c.id AND r.reporter_user_id=NEW.actor_user_id) THEN RAISE EXCEPTION 'Invalid independent count' USING ERRCODE='23514'; END IF;
  expected_state:=CASE WHEN NEW.quantity=c.expected_quantity THEN 'closed_zero' WHEN NEW.action='counted' THEN 'awaiting_recount' ELSE 'awaiting_approval' END;
 ELSIF NEW.action='returned' THEN
  IF previous.state IS DISTINCT FROM 'awaiting_approval' OR NEW.quantity IS NOT NULL OR NEW.movement_id IS NOT NULL OR NEW.actor_user_id=c.proposer_user_id OR EXISTS (SELECT 1 FROM inventory_governed_actions a WHERE a.case_id IN (c.id,c.reverses_case_id) AND a.action IN ('counted','recounted') AND a.actor_user_id=NEW.actor_user_id) OR EXISTS(SELECT 1 FROM inventory_governed_cases original WHERE original.id=c.reverses_case_id AND original.proposer_user_id=NEW.actor_user_id) OR EXISTS (SELECT 1 FROM inventory_difference_reports r WHERE r.case_id=c.id AND r.reporter_user_id=NEW.actor_user_id) THEN RAISE EXCEPTION 'Independent approver required to return' USING ERRCODE='23514'; END IF;
  expected_state:='returned';
 ELSE
  IF previous.state IS DISTINCT FROM 'awaiting_approval' OR NEW.quantity IS NULL OR NEW.quantity<=0 OR NEW.actor_user_id=c.proposer_user_id OR EXISTS (SELECT 1 FROM inventory_governed_actions a WHERE a.case_id IN (c.id,c.reverses_case_id) AND a.action IN ('counted','recounted') AND a.actor_user_id=NEW.actor_user_id) OR EXISTS(SELECT 1 FROM inventory_governed_cases original WHERE original.id=c.reverses_case_id AND original.proposer_user_id=NEW.actor_user_id) OR EXISTS (SELECT 1 FROM inventory_difference_reports r WHERE r.case_id=c.id AND r.reporter_user_id=NEW.actor_user_id) THEN RAISE EXCEPTION 'Independent approver required' USING ERRCODE='23514'; END IF;
  IF NOT EXISTS (SELECT 1 FROM stock_movements m WHERE m.id=NEW.movement_id AND m.organisation_id=c.organisation_id AND m.inventory_sku_id=c.inventory_sku_id AND m.inventory_batch_id=c.inventory_batch_id AND m.reference_type='inventory_governed_case' AND m.reference_public_id=c.public_id AND m.actor_user_id=NEW.actor_user_id AND m.quantity=NEW.quantity AND (m.source_location_id=c.inventory_location_id OR m.destination_location_id=c.inventory_location_id)) THEN RAISE EXCEPTION 'Approval requires linked movement' USING ERRCODE='23514'; END IF;
  IF NEW.quantity IS DISTINCT FROM (CASE WHEN c.kind='count' THEN abs(previous.quantity-c.expected_quantity) ELSE c.quantity END) THEN RAISE EXCEPTION 'Approval quantity does not match evidence' USING ERRCODE='23514'; END IF;
  expected_state:='posted';
 END IF;
 IF NEW.state<>expected_state THEN RAISE EXCEPTION 'Invalid action state' USING ERRCODE='23514'; END IF;
 RETURN NEW;
END; $$;
SQL);
        DB::statement('ALTER TABLE inventory_governed_actions DROP CONSTRAINT governed_stock_action_shape');
        DB::statement("ALTER TABLE inventory_governed_actions ADD CONSTRAINT governed_stock_action_shape CHECK (lock_version > 0 AND (quantity IS NULL OR quantity >= 0) AND action IN ('created','counted','recounted','approved','returned') AND state IN ('awaiting_count','awaiting_recount','awaiting_approval','closed_zero','posted','returned') AND ((action='approved' AND movement_id IS NOT NULL) OR (action<>'approved' AND movement_id IS NULL)) AND ((action='returned' AND return_reason IN ('wrong_quantity','wrong_batch_or_location','wrong_reason','not_needed','other') AND (return_reason='other') = (return_note_encrypted IS NOT NULL)) OR (action<>'returned' AND return_reason IS NULL AND return_note_encrypted IS NULL)))");
    }
};
