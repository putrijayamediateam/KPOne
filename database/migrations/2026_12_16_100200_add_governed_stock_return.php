<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * STK-61 part 1 (owner tick box, 25 Nov 2026; design note docs/teams/inventory/STK-61-DESIGN.md): an independent
 * approver may Return a write-off, reversal or count variance waiting for approval, with a fixed reason. The case closes
 * in the final state `returned` and nothing moves in stock. The returned action row carries the reason code and, for
 * "other", an encrypted note; neither reaches audit or `ai_read`. `guard_governed_stock_action` starts from the STK-45
 * body and gains only the `returned` branch (the same people as Approve are excluded); `down()` restores the STK-45 body
 * word for word and refuses while a returned case exists.
 * A returned reversal no longer blocks a new reversal of the same original: the unique key on `reverses_case_id` becomes
 * an index, and `guard_governed_stock_case` refuses a second live reversal under the original's row lock.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_governed_actions', function (Blueprint $t): void {
            $t->string('return_reason', 32)->nullable();
            $t->text('return_note_encrypted')->nullable();
        });
        DB::statement('ALTER TABLE inventory_governed_actions DROP CONSTRAINT governed_stock_action_shape');
        DB::statement("ALTER TABLE inventory_governed_actions ADD CONSTRAINT governed_stock_action_shape CHECK (lock_version > 0 AND (quantity IS NULL OR quantity >= 0) AND action IN ('created','counted','recounted','approved','returned') AND state IN ('awaiting_count','awaiting_recount','awaiting_approval','closed_zero','posted','returned') AND ((action='approved' AND movement_id IS NOT NULL) OR (action<>'approved' AND movement_id IS NULL)) AND ((action='returned' AND return_reason IN ('wrong_quantity','wrong_batch_or_location','wrong_reason','not_needed','other') AND (return_reason='other') = (return_note_encrypted IS NOT NULL)) OR (action<>'returned' AND return_reason IS NULL AND return_note_encrypted IS NULL)))");
        Schema::table('inventory_governed_cases', function (Blueprint $t): void {
            $t->dropUnique(['reverses_case_id']);
            $t->index('reverses_case_id');
        });
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION guard_governed_stock_case() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 IF TG_OP<>'INSERT' THEN RAISE EXCEPTION 'Governed stock cases are append-only' USING ERRCODE='P0001'; END IF;
 IF NOT EXISTS (SELECT 1 FROM inventory_stock_balances b JOIN inventory_locations l ON l.id=b.inventory_location_id AND l.organisation_id=b.organisation_id JOIN inventory_batches batch ON batch.id=b.inventory_batch_id AND batch.organisation_id=b.organisation_id JOIN inventory_skus s ON s.id=b.inventory_sku_id AND s.organisation_id=b.organisation_id JOIN users u ON u.id=NEW.proposer_user_id AND u.organisation_id=b.organisation_id WHERE b.id=NEW.balance_id AND b.organisation_id=NEW.organisation_id AND b.inventory_location_id=NEW.inventory_location_id AND b.inventory_batch_id=NEW.inventory_batch_id AND b.inventory_sku_id=NEW.inventory_sku_id AND batch.inventory_sku_id=s.id AND s.stock_unit=NEW.base_unit AND l.branch_id=NEW.branch_id AND b.quantity=NEW.expected_quantity AND b.lock_version=NEW.expected_balance_version) THEN RAISE EXCEPTION 'Invalid governed stock snapshot' USING ERRCODE='23514'; END IF;
 IF NEW.reverses_case_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM inventory_governed_cases c JOIN inventory_governed_actions a ON a.case_id=c.id AND a.action='approved' WHERE c.id=NEW.reverses_case_id AND c.organisation_id=NEW.organisation_id AND c.branch_id=NEW.branch_id AND c.balance_id=NEW.balance_id AND c.kind<>'reversal' AND a.quantity=NEW.quantity) THEN RAISE EXCEPTION 'Invalid reversal reference' USING ERRCODE='23514'; END IF;
 -- STK-61: one live reversal per original; a returned reversal no longer counts. The original's row lock serialises
 -- two proposals for it (the unique key this replaces did that before).
 IF NEW.reverses_case_id IS NOT NULL THEN
  PERFORM 1 FROM inventory_governed_cases WHERE id=NEW.reverses_case_id FOR UPDATE;
  IF EXISTS (SELECT 1 FROM inventory_governed_cases r WHERE r.reverses_case_id=NEW.reverses_case_id AND NOT EXISTS (SELECT 1 FROM inventory_governed_actions a WHERE a.case_id=r.id AND a.action='returned')) THEN RAISE EXCEPTION 'Only one reversal proposal may reference an approved original' USING ERRCODE='23505'; END IF;
 END IF;
 RETURN NEW;
END; $$;
SQL);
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
    }

    public function down(): void
    {
        if (DB::table('inventory_governed_actions')->where('action', 'returned')->exists()) {
            throw new RuntimeException('Returned stock cases exist; STK-61 part 1 cannot be rolled back without losing them.');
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
        DB::statement("ALTER TABLE inventory_governed_actions ADD CONSTRAINT governed_stock_action_shape CHECK (lock_version > 0 AND (quantity IS NULL OR quantity >= 0) AND action IN ('created','counted','recounted','approved') AND state IN ('awaiting_count','awaiting_recount','awaiting_approval','closed_zero','posted') AND ((action='approved' AND movement_id IS NOT NULL) OR (action<>'approved' AND movement_id IS NULL)))");
        Schema::table('inventory_governed_actions', function (Blueprint $t): void {
            $t->dropColumn(['return_reason', 'return_note_encrypted']);
        });
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION guard_governed_stock_case() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 IF TG_OP<>'INSERT' THEN RAISE EXCEPTION 'Governed stock cases are append-only' USING ERRCODE='P0001'; END IF;
 IF NOT EXISTS (SELECT 1 FROM inventory_stock_balances b JOIN inventory_locations l ON l.id=b.inventory_location_id AND l.organisation_id=b.organisation_id JOIN inventory_batches batch ON batch.id=b.inventory_batch_id AND batch.organisation_id=b.organisation_id JOIN inventory_skus s ON s.id=b.inventory_sku_id AND s.organisation_id=b.organisation_id JOIN users u ON u.id=NEW.proposer_user_id AND u.organisation_id=b.organisation_id WHERE b.id=NEW.balance_id AND b.organisation_id=NEW.organisation_id AND b.inventory_location_id=NEW.inventory_location_id AND b.inventory_batch_id=NEW.inventory_batch_id AND b.inventory_sku_id=NEW.inventory_sku_id AND batch.inventory_sku_id=s.id AND s.stock_unit=NEW.base_unit AND l.branch_id=NEW.branch_id AND b.quantity=NEW.expected_quantity AND b.lock_version=NEW.expected_balance_version) THEN RAISE EXCEPTION 'Invalid governed stock snapshot' USING ERRCODE='23514'; END IF;
 IF NEW.reverses_case_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM inventory_governed_cases c JOIN inventory_governed_actions a ON a.case_id=c.id AND a.action='approved' WHERE c.id=NEW.reverses_case_id AND c.organisation_id=NEW.organisation_id AND c.branch_id=NEW.branch_id AND c.balance_id=NEW.balance_id AND c.kind<>'reversal' AND a.quantity=NEW.quantity) THEN RAISE EXCEPTION 'Invalid reversal reference' USING ERRCODE='23514'; END IF;
 RETURN NEW;
END; $$;
SQL);
        Schema::table('inventory_governed_cases', function (Blueprint $t): void {
            $t->dropIndex(['reverses_case_id']);
            $t->unique('reverses_case_id');
        });
    }
};
