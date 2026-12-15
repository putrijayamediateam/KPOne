<?php

// CSV downloads, first batch: exact grants approved by the owner on 15 December 2026 ("Yes, first batch").
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const GRANTS = [
        'inventory.activity.export.branch' => ['director', 'finance_officer', 'branch_manager', 'store_admin'],
        'inventory.stock.export.branch' => ['director', 'finance_officer', 'branch_manager', 'store_admin'],
        'inventory.supplier_invoices.export.branch' => ['finance_officer', 'account_assistant'],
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
        // Intentionally preserve the owner-approved additive permission grants on rollback.
        // Any future revocation requires a separately reviewed forward migration.
    }
};
