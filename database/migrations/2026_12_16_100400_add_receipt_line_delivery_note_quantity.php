<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * STK-72 (owner, 16 Dec 2026): the quantity printed on the supplier's delivery order for each received line, so the
 * supplier bill matching table can show ordered, DO, received and invoiced side by side. Optional: older receipts and a
 * delivery order without quantities leave it empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_receipt_line_evidence', function (Blueprint $table): void {
            $table->decimal('delivery_note_quantity', 15, 3)->nullable();
        });
        DB::statement('ALTER TABLE inventory_receipt_line_evidence ADD CONSTRAINT receipt_line_delivery_note_quantity_check CHECK (delivery_note_quantity IS NULL OR delivery_note_quantity >= 0)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE inventory_receipt_line_evidence DROP CONSTRAINT IF EXISTS receipt_line_delivery_note_quantity_check');
        Schema::table('inventory_receipt_line_evidence', function (Blueprint $table): void {
            $table->dropColumn('delivery_note_quantity');
        });
    }
};
