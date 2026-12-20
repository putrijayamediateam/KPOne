<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Clinic operation (owner, 20 Dec 2026, from the prototype): on a Panel visit staff may change who pays one medicine
 * line. Null keeps KPJaya's answer from the Panel's medicine list; a choice always carries its reason.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dispensary_items', function (Blueprint $table): void {
            $table->string('payer', 16)->nullable();
            $table->string('payer_reason', 300)->nullable();
        });
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE dispensary_items ADD CONSTRAINT dispensary_items_payer_check CHECK (
                (payer IS NULL AND payer_reason IS NULL) OR (payer IN ('panel', 'patient') AND payer_reason IS NOT NULL AND btrim(payer_reason) <> '')
            )");
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE dispensary_items DROP CONSTRAINT IF EXISTS dispensary_items_payer_check');
        }
        Schema::table('dispensary_items', function (Blueprint $table): void {
            $table->dropColumn(['payer', 'payer_reason']);
        });
    }
};
