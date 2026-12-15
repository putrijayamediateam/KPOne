<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * STK-61 part 2 (owner tick box, 25 Nov 2026; design note docs/teams/inventory/STK-61-DESIGN.md): a stock request line may
 * be sent in full, in part or not at all (0). Anything less than requested carries a fixed reason, and "other" a note of up
 * to 200 characters. The rest is not kept open: the branch asks again. A not-sent line moves nothing and gets no receipt
 * line, so the STK-6 receipt rules are unchanged.
 */
return new class extends Migration
{
    private const OLD = 'requested_quantity > 0 AND (dispatched_quantity IS NULL OR dispatched_quantity > 0) AND (received_quantity IS NULL OR received_quantity > 0)';

    private const NEW = 'requested_quantity > 0 AND (dispatched_quantity IS NULL OR (dispatched_quantity >= 0 AND dispatched_quantity <= requested_quantity)) AND (received_quantity IS NULL OR received_quantity > 0)'
        .' AND ((dispatched_quantity IS NOT NULL AND dispatched_quantity < requested_quantity) = (dispatch_reason IS NOT NULL))'
        ." AND (dispatch_reason IS NULL OR dispatch_reason IN ('not_enough_stock','batch_expires_soon','keeping_for_branch','other'))"
        ." AND (COALESCE(dispatch_reason = 'other', false) = (dispatch_note IS NOT NULL))"
        .' AND (dispatched_quantity IS NULL OR dispatched_quantity = 0 OR inventory_batch_id IS NOT NULL)';

    public function up(): void
    {
        Schema::table('inventory_stock_request_lines', function (Blueprint $t): void {
            $t->string('dispatch_reason', 32)->nullable();
            $t->string('dispatch_note', 200)->nullable();
        });
        DB::statement('ALTER TABLE inventory_stock_request_lines DROP CONSTRAINT stock_request_lines_quantity_check');
        DB::statement('ALTER TABLE inventory_stock_request_lines ADD CONSTRAINT stock_request_lines_quantity_check CHECK ('.self::NEW.')');
    }

    public function down(): void
    {
        if (DB::table('inventory_stock_request_lines')->whereNotNull('dispatch_reason')->exists()) {
            throw new RuntimeException('Partly sent stock request lines exist; STK-61 part 2 cannot be rolled back without losing them.');
        }
        DB::statement('ALTER TABLE inventory_stock_request_lines DROP CONSTRAINT stock_request_lines_quantity_check');
        DB::statement('ALTER TABLE inventory_stock_request_lines ADD CONSTRAINT stock_request_lines_quantity_check CHECK ('.self::OLD.')');
        Schema::table('inventory_stock_request_lines', function (Blueprint $t): void {
            $t->dropColumn(['dispatch_reason', 'dispatch_note']);
        });
    }
};
