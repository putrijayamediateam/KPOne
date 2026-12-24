<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Inventory page 15 (owner, 24 Dec 2026): the prototype's "Withdraw" on a branch's own waiting store request. A withdrawn
 * request moves no stock and is kept for the record.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE inventory_stock_requests DROP CONSTRAINT IF EXISTS stock_requests_status_check');
        DB::statement("ALTER TABLE inventory_stock_requests ADD CONSTRAINT stock_requests_status_check CHECK (status IN ('requested', 'approved', 'rejected', 'dispatched', 'received', 'withdrawn') AND lock_version > 0 AND source_location_id <> destination_location_id)");
    }

    public function down(): void
    {
        DB::statement("UPDATE inventory_stock_requests SET status = 'rejected', rejection_reason = COALESCE(rejection_reason, 'Withdrawn by the requester.') WHERE status = 'withdrawn'");
        DB::statement('ALTER TABLE inventory_stock_requests DROP CONSTRAINT IF EXISTS stock_requests_status_check');
        DB::statement("ALTER TABLE inventory_stock_requests ADD CONSTRAINT stock_requests_status_check CHECK (status IN ('requested', 'approved', 'rejected', 'dispatched', 'received') AND lock_version > 0 AND source_location_id <> destination_location_id)");
    }
};
