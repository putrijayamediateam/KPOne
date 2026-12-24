<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Owner, 24 Dec 2026 ("buang"): the dispensary doctor's check is gone (switch turned off on 23 Dec), so its two
 * permissions are retired. A case still waiting for the check goes back to Dispensing with the CA who prepared it, who
 * completes it as usual; no stock had moved. The check records stay as history. down() does nothing.
 */
return new class extends Migration
{
    private const RETIRED = ['dispensary.doctor_check.own', 'dispensary.doctor_check.override.branch'];

    public function up(): void
    {
        DB::table('dispensary_cases')->where('status', 'awaiting_doctor_check')
            ->update(['status' => 'dispensing', 'lock_version' => DB::raw('lock_version + 1'), 'updated_at' => now()]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        // Deleting a permission also removes its role and user grants.
        Permission::query()->whereIn('name', self::RETIRED)->where('guard_name', 'web')->get()->each->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void {}
};
