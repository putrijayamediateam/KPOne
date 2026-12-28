<?php

// Owner, 28 December 2026 ("yg edit saya nak cuma director, panel, administrator and finance"): who may edit a SKU.
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const HOLDERS = ['director', 'administrator', 'finance_officer', 'panel_officer'];

    public function up(): void
    {
        $permission = Permission::firstOrCreate(['name' => 'inventory.skus.edit.organisation', 'guard_name' => 'web']);
        foreach (self::HOLDERS as $holder) {
            Role::query()->where('name', $holder)->where('guard_name', 'web')->first()?->givePermissionTo($permission);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Intentionally preserve the owner-approved additive permission grant on rollback.
        // Any future revocation requires a separately reviewed forward migration.
    }
};
