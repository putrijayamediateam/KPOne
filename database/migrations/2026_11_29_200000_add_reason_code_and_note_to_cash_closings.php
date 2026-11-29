<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CL3 (owner approval 29 Nov 2026, "Ya, tambah"): a cash count may carry a reason picked from a fixed list for a
 * difference, and an optional note for the approver. Additive and nullable: earlier counts keep both empty and are
 * never backfilled. Counts stay append-only (guard_cash_closing), so both are written once with the count. The list
 * itself is CashClosingService::REASONS; this check only keeps the stored codes to that list.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_closings', function (Blueprint $t): void {
            $t->string('variance_reason_code', 40)->nullable();
            $t->string('note', 500)->nullable();
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement("ALTER TABLE cash_closings ADD CONSTRAINT cash_closings_reason_code CHECK (variance_reason_code IS NULL OR variance_reason_code IN ('change_given_wrongly', 'payment_not_recorded', 'recorded_not_taken', 'counting_error', 'other'))");
        DB::statement('ALTER TABLE cash_closings ADD CONSTRAINT cash_closings_note_shape CHECK (note IS NULL OR (length(trim(note)) > 0 AND char_length(note) <= 500))');
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE cash_closings DROP CONSTRAINT IF EXISTS cash_closings_reason_code');
            DB::statement('ALTER TABLE cash_closings DROP CONSTRAINT IF EXISTS cash_closings_note_shape');
        }
        Schema::table('cash_closings', function (Blueprint $t): void {
            $t->dropColumn(['variance_reason_code', 'note']);
        });
    }
};
