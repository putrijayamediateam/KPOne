<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Send back (owner, 18 Dec 2026, from the inventory prototype): a Finance Officer or Director who did not raise a submitted
 * purchase order may return it to draft with a reason, so the Store Admin fixes it and submits again. The latest reason, who
 * sent it back and when stay on the order until it is submitted again; the audit keeps every round.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_purchase_orders', function (Blueprint $table): void {
            $table->string('sent_back_reason', 500)->nullable();
            $table->unsignedBigInteger('sent_back_by_user_id')->nullable();
            $table->timestampTz('sent_back_at')->nullable();
            $table->foreign('sent_back_by_user_id')->references('id')->on('users')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE inventory_purchase_orders ADD CONSTRAINT inventory_purchase_orders_sent_back_shape CHECK (
            (sent_back_reason IS NULL AND sent_back_by_user_id IS NULL AND sent_back_at IS NULL)
            OR (length(btrim(sent_back_reason)) > 0 AND sent_back_by_user_id IS NOT NULL AND sent_back_at IS NOT NULL
                AND sent_back_by_user_id <> created_by_user_id))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE inventory_purchase_orders DROP CONSTRAINT IF EXISTS inventory_purchase_orders_sent_back_shape');
        Schema::table('inventory_purchase_orders', function (Blueprint $table): void {
            $table->dropForeign(['sent_back_by_user_id']);
            $table->dropColumn(['sent_back_reason', 'sent_back_by_user_id', 'sent_back_at']);
        });
    }
};
