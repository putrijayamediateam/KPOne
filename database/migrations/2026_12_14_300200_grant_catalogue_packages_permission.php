<?php

// PKG-1: owner-approved 14 Dec 2026 (PACKAGE-DESIGN.md): the Director and the Administrator set up packages.
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        $permission = Permission::firstOrCreate(['name' => 'catalogue.packages.manage.organisation', 'guard_name' => 'web']);
        foreach (['director', 'administrator'] as $holder) {
            Role::query()->where('name', $holder)->where('guard_name', 'web')->first()?->givePermissionTo($permission);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Intentionally preserve the owner-approved additive permission grant on rollback.
    }
};
