<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Inventory permission review (owner, 17 Dec 2026, "okay nice", and 18 Dec 2026, "masukkan code semua yg kita buat ni dalam
 * kpjaya.com"): the approved grants and removals, applied to an existing database to match PermissionCatalogue. A missing
 * role is logged and skipped (never created); a grant is given only when missing; a removal touches only the named role
 * and permission. down() swaps them back, again only for roles that exist.
 *
 * Branches never buy and suppliers deliver only to the Central store (owner, 17 Dec 2026), so purchase requests, supplier
 * receiving at a branch and delivery notes leave the branch roles (the Medical Assistant follows the CA). Kept for now for
 * the CA Supervisor: inventory references and the organisation transfer and warehouse grants, because a branch's store
 * request from the Central store and the opening stock import still need them (owner decision 1 Dec 2026).
 */
return new class extends Migration
{
    /** @var array<string, list<string>> */
    private const GRANT = [
        'store_admin' => [
            'inventory.supplier_returns.request.branch',
            'inventory.reorder.manage.branch',
            'inventory.batch_holds.place.branch',
        ],
        'branch_manager' => [
            'inventory.batch_holds.place.branch',
            'inventory.controlled_register.check.branch',
        ],
    ];

    /** @var array<string, list<string>> */
    private const REVOKE = [
        'store_admin' => [
            'inventory.purchase_requests.create.branch',
        ],
        'administrator' => [
            'inventory.reorder.manage.branch',
        ],
        'ca_supervisor' => [
            'inventory.purchase_requests.create.branch',
            'inventory.receiving.branch',
            'inventory.deliveries.record.branch',
        ],
        'ca' => [
            'inventory.purchase_requests.create.branch',
            'inventory.deliveries.record.branch',
        ],
        'medical_assistant' => [
            'inventory.purchase_requests.create.branch',
            'inventory.deliveries.record.branch',
        ],
    ];

    public function up(): void
    {
        $this->apply(self::GRANT, self::REVOKE);
    }

    public function down(): void
    {
        $this->apply(self::REVOKE, self::GRANT);
    }

    /**
     * @param  array<string, list<string>>  $give
     * @param  array<string, list<string>>  $take
     */
    private function apply(array $give, array $take): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ($give as $roleName => $permissions) {
            $role = $this->role($roleName);
            if ($role === null) {
                continue;
            }
            foreach ($permissions as $name) {
                Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            }
            $missing = array_values(array_diff($permissions, $role->permissions()->pluck('name')->all()));
            if ($missing !== []) {
                $role->givePermissionTo($missing);
            }
        }

        foreach ($take as $roleName => $permissions) {
            $role = $this->role($roleName);
            if ($role === null) {
                continue;
            }
            $held = array_values(array_intersect($permissions, $role->permissions()->pluck('name')->all()));
            if ($held !== []) {
                $role->revokePermissionTo($held);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function role(string $name): ?Role
    {
        $role = Role::query()->where('name', $name)->where('guard_name', 'web')->first();
        if ($role === null) {
            Log::warning('Inventory permission review migration skipped a missing role (never auto-created).', ['role' => $name]);
        }

        return $role;
    }
};
