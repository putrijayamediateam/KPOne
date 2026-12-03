<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * STK-51 (owner decision, 2-3 Dec 2026): only a Finance Officer, never the recorder, accepts or rejects a supplier
 * invoice mismatch, so the Director role loses `inventory.supplier_invoices.approve.branch`. Purchase order approval is
 * unchanged (Director and Finance Officer). Only this one grant is touched; nothing is deleted and decisions already
 * recorded keep their decider. A missing role or permission is logged and skipped (never created on the way up).
 * down() gives the grant back.
 */
return new class extends Migration
{
    private const PERMISSION = 'inventory.supplier_invoices.approve.branch';

    private const ROLE = 'director';

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $role = $this->role();
        if ($role === null) {
            return;
        }
        $permission = Permission::query()->where('name', self::PERMISSION)->where('guard_name', 'web')->first();
        if ($permission === null) {
            Log::warning('STK-51 approver narrowing skipped a missing permission (never auto-created).', ['permission' => self::PERMISSION]);

            return;
        }
        if ($role->hasPermissionTo($permission)) {
            $role->revokePermissionTo($permission);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $role = $this->role();
        if ($role === null) {
            return;
        }
        $permission = Permission::query()->firstOrCreate(['name' => self::PERMISSION, 'guard_name' => 'web']);
        if (! $role->hasPermissionTo($permission)) {
            $role->givePermissionTo($permission);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function role(): ?Role
    {
        $role = Role::query()->where('name', self::ROLE)->where('guard_name', 'web')->first();
        if ($role === null) {
            Log::warning('STK-51 approver narrowing skipped a missing role (never auto-created).', ['role' => self::ROLE]);
        }

        return $role;
    }
};
