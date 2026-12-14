<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PKG-4a (owner, 14 Dec 2026): a package's medicines carry their own default directions, agreed with a doctor before
 * the package is set up (the same fields as the medicine catalogue's defaults), and a treatment-plan order remembers the
 * package it was added with. The mark is set when the order is created and never changes; billing reads it in PKG-4b.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalogue_package_items', function (Blueprint $table): void {
            $table->decimal('dosage_amount', 12, 3)->nullable();
            $table->string('dosage_unit', 100)->nullable();
            $table->string('frequency', 200)->nullable();
            $table->string('duration', 100)->nullable();
            $table->string('instruction', 200)->nullable();
        });
        // Directions belong to medicines only; a dose needs both its amount and its unit.
        DB::statement('ALTER TABLE catalogue_package_items ADD CONSTRAINT catalogue_package_items_directions_check CHECK (
            (medicine_catalogue_item_id IS NOT NULL OR (dosage_amount IS NULL AND dosage_unit IS NULL AND frequency IS NULL AND duration IS NULL AND instruction IS NULL))
            AND ((dosage_amount IS NULL) = (dosage_unit IS NULL))
            AND (dosage_amount IS NULL OR dosage_amount > 0))');

        foreach (['treatment_plan_medicine_orders', 'treatment_plan_service_orders'] as $orders) {
            Schema::table($orders, function (Blueprint $table): void {
                $table->foreignId('catalogue_package_id')->nullable()->constrained()->restrictOnDelete();
                $table->index('catalogue_package_id');
            });
        }
    }

    public function down(): void
    {
        foreach (['treatment_plan_medicine_orders', 'treatment_plan_service_orders'] as $orders) {
            if (DB::table($orders)->whereNotNull('catalogue_package_id')->exists()) {
                throw new RuntimeException("Orders were added as part of a package ({$orders}); rolling back would lose that record.");
            }
        }
        foreach (['treatment_plan_medicine_orders', 'treatment_plan_service_orders'] as $orders) {
            Schema::table($orders, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('catalogue_package_id');
            });
        }
        DB::statement('ALTER TABLE catalogue_package_items DROP CONSTRAINT catalogue_package_items_directions_check');
        Schema::table('catalogue_package_items', function (Blueprint $table): void {
            $table->dropColumn(['dosage_amount', 'dosage_unit', 'frequency', 'duration', 'instruction']);
        });
    }
};
