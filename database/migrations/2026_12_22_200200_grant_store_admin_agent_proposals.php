<?php

// Inventory page 4 (owner, 22 December 2026, "dua2 saya okay dan approve"): the Store Admin sees the agent's restock card.
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const GRANTS = [
        'ai_proposals.view.branch' => ['store_admin'],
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
        // Any future revocation requires a separately reviewed forward migration.
    }
};
