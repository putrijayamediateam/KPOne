<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Clinic operation (owner, 20 Dec 2026, from the prototype): the CA asks every patient "any allergy?" before completing
 * dispensing, not only on an OTC case. A per-branch switch: every branch that exists now starts on; a branch created
 * later has no row and starts off until its Dispensary settings turn it on (a missing row counts as off, as for DSP-23).
 * The answer reuses the handoff's allergy statement columns, which already allow 'none' and 'has_allergy'.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branch_dispensary_settings', function (Blueprint $table): void {
            $table->boolean('allergy_question_required')->default(false);
        });
        DB::table('branch_dispensary_settings')->update(['allergy_question_required' => true]);
        DB::statement('INSERT INTO branch_dispensary_settings (organisation_id, branch_id, doctor_check_required, allergy_question_required, lock_version, created_at, updated_at)
            SELECT organisation_id, id, false, true, 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP FROM branches ON CONFLICT (branch_id) DO NOTHING');
    }

    public function down(): void
    {
        Schema::table('branch_dispensary_settings', function (Blueprint $table): void {
            $table->dropColumn('allergy_question_required');
        });
    }
};
