<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Inventory planning settings (owner, 18 Dec 2026): the weekly purchase budget (RM 2,500 to start, set by the Finance Officer)
 * and the stock target for each branch in days of use (21). One row per organisation; with no row the defaults apply.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_planning_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organisation_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('weekly_budget_sen');
            $table->unsignedSmallInteger('branch_target_days');
            $table->unsignedInteger('lock_version');
            $table->foreignId('updated_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
        });
        DB::statement('ALTER TABLE inventory_planning_settings ADD CONSTRAINT inventory_planning_settings_ranges CHECK (
            weekly_budget_sen BETWEEN 0 AND 100000000 AND branch_target_days BETWEEN 1 AND 90 AND lock_version >= 1)');
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_planning_settings');
    }
};
