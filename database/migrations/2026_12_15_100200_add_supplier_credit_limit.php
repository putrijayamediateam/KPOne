<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Inventory rebuild, Menu 3 (owner pick C, 15 Dec 2026): a supplier's credit limit in sen, set by a person who manages
 * suppliers and may see cost. Null means not set. The month's spend and the amount owed are worked out from supplier
 * bills and are not stored. down() drops the column and its check.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_suppliers', function (Blueprint $t): void {
            $t->unsignedBigInteger('credit_limit_sen')->nullable();
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE inventory_suppliers ADD CONSTRAINT inventory_suppliers_credit_limit CHECK (credit_limit_sen IS NULL OR credit_limit_sen BETWEEN 0 AND 100000000000)');
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE inventory_suppliers DROP CONSTRAINT IF EXISTS inventory_suppliers_credit_limit');
        }
        Schema::table('inventory_suppliers', function (Blueprint $t): void {
            $t->dropColumn('credit_limit_sen');
        });
    }
};
