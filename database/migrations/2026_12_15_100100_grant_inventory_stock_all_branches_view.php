<?php

// Inventory rebuild, Menu 1: owner decision 15 December 2026 (stock by location; a CA, CA Supervisor and Branch
// Manager see only their own branch). Additive grant with a no-op rollback, as earlier inventory grants.
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const GRANTS = [
        'inventory.stock.all_branches.view.organisation' => ['director', 'finance_officer', 'store_admin', 'account_assistant', 'administrator'],
    ];

    public function up(): void
    {
        foreach (self::GRANTS as $name => $holders) {
            $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            foreach ($holders as $holder) {
                $role = Role::query()->where('name', $holder)->where('guard_name', 'web')->first();
                $role?->givePermissionTo($permission);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Intentionally preserve the owner-approved additive permission grant on rollback.
    }
};
