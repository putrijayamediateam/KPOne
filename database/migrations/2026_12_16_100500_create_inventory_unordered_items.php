<?php

// STK-73 (owner, 16 Dec 2026, "Hold for review"): an item the supplier delivered that is not on the purchase order. The
// receiver records it; the stock goes in under a batch hold. A Finance Officer or Director (never the receiver) then
// adds it to the order or returns it to the supplier. No new permission. The row is decided once; nothing is deleted.
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_unordered_items', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('organisation_id')->constrained('organisations')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('purchase_order_id')->constrained('inventory_purchase_orders')->restrictOnDelete();
            $table->foreignId('inventory_sku_id')->constrained('inventory_skus')->restrictOnDelete();
            $table->foreignId('inventory_batch_id')->constrained('inventory_batches')->restrictOnDelete();
            $table->foreignId('inventory_location_id')->constrained('inventory_locations')->restrictOnDelete();
            $table->decimal('quantity', 15, 3);
            $table->string('delivery_reference', 120);
            $table->string('status', 16)->default('waiting');
            $table->foreignId('in_movement_id')->constrained('stock_movements')->restrictOnDelete();
            $table->foreignId('hold_action_id')->nullable()->constrained('inventory_batch_hold_actions')->restrictOnDelete();
            $table->foreignId('recorded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('recorded_at');
            $table->uuid('idempotency_key');
            $table->string('request_hash', 64);
            $table->foreignId('decided_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->string('decision_reason', 32)->nullable();
            $table->foreignId('purchase_order_line_id')->nullable()->constrained('inventory_purchase_order_lines')->restrictOnDelete();
            $table->foreignId('out_movement_id')->nullable()->constrained('stock_movements')->restrictOnDelete();
            $table->string('credit_note_reference', 120)->nullable();
            $table->uuid('decision_idempotency_key')->nullable();
            $table->string('decision_hash', 64)->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->unique(['organisation_id', 'idempotency_key'], 'unordered_items_idempotency');
            $table->unique(['organisation_id', 'decision_idempotency_key'], 'unordered_items_decision_idempotency');
            $table->index(['branch_id', 'status', 'recorded_at']);
            $table->index(['purchase_order_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(<<<'SQL'
                ALTER TABLE inventory_unordered_items ADD CONSTRAINT unordered_items_shape CHECK (
                    quantity > 0 AND lock_version > 0 AND length(btrim(delivery_reference)) BETWEEN 1 AND 120
                    AND status IN ('waiting', 'added', 'returned')
                    AND (status = 'waiting') = (decided_by_user_id IS NULL)
                    AND (decided_by_user_id IS NULL) = (decided_at IS NULL)
                    AND (decided_by_user_id IS NULL) = (decision_idempotency_key IS NULL)
                    AND decided_by_user_id IS DISTINCT FROM recorded_by_user_id
                    AND ((status = 'waiting' AND decision_reason IS NULL)
                        OR (status = 'added' AND decision_reason IN ('needed', 'agreed_with_supplier') AND purchase_order_line_id IS NOT NULL AND out_movement_id IS NULL AND credit_note_reference IS NULL)
                        OR (status = 'returned' AND decision_reason IN ('not_needed', 'wrong_item', 'damaged', 'short_expiry') AND out_movement_id IS NOT NULL AND purchase_order_line_id IS NULL))
                )
            SQL);
            // Decided once: only a waiting row may change, and only its decision columns.
            DB::statement(<<<'SQL'
                CREATE OR REPLACE FUNCTION kpone_unordered_items_guard() RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    IF TG_OP <> 'UPDATE' OR OLD.status <> 'waiting' OR
                        (to_jsonb(NEW) - ARRAY['status','decided_by_user_id','decided_at','decision_reason','purchase_order_line_id','out_movement_id','credit_note_reference','decision_idempotency_key','decision_hash','lock_version'])
                        IS DISTINCT FROM
                        (to_jsonb(OLD) - ARRAY['status','decided_by_user_id','decided_at','decision_reason','purchase_order_line_id','out_movement_id','credit_note_reference','decision_idempotency_key','decision_hash','lock_version'])
                    THEN
                        RAISE EXCEPTION 'An item not on the order is decided once and never deleted.';
                    END IF;
                    RETURN NEW;
                END;
                $$
            SQL);
            DB::statement('CREATE TRIGGER unordered_items_guard BEFORE UPDATE OR DELETE ON inventory_unordered_items FOR EACH ROW EXECUTE FUNCTION kpone_unordered_items_guard()');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('inventory_unordered_items') && DB::table('inventory_unordered_items')->exists()) {
            throw new RuntimeException('Items not on the order exist; STK-73 cannot be rolled back without losing them.');
        }
        Schema::dropIfExists('inventory_unordered_items');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP FUNCTION IF EXISTS kpone_unordered_items_guard()');
        }
    }
};
