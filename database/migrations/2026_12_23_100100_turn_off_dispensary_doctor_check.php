<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Owner, 23 Dec 2026: the dispensary doctor's check is removed. Every branch's switch goes off and can no longer be
 * turned on. The column, the check records and cases already waiting stay, so those cases can still be verified or
 * sent back and the history is kept. down() does nothing: the old switch values are not restored.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('branch_dispensary_settings')->where('doctor_check_required', true)
            ->update(['doctor_check_required' => false, 'lock_version' => DB::raw('lock_version + 1'), 'updated_at' => now()]);
    }

    public function down(): void {}
};
