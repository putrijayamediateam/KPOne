<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Roles review (owner decision, 30 Nov 2026): the approved grants and removals, applied to an existing database to match
 * PermissionCatalogue. A missing role is logged and skipped (never created); a grant is given only when missing; a removal
 * touches only the named role and permission. down() restores exactly the previous grants, again only for roles that exist.
 *
 * Kept by owner decision 1 Dec 2026 (not removed) for `ca_supervisor`, because a workflow would otherwise have no possible actor:
 * `inventory.references.manage.organisation` (only a CA Supervisor records opening stock, and the opening stock import
 * creates new batches, which needs inventory references), and `inventory.transfer.organisation` and
 * `inventory.warehouse.organisation` (a direct central-store transfer, a central-store stock request and a central-store
 * reorder level). Also kept: `inventory.stocktake.branch` for `store_admin`, because besides the closed legacy stocktake
 * it gates the governed stock count (GovernedStockService) and cycle counts (CycleCountService).
 */
return new class extends Migration
{
    /** @var array<string, list<string>> */
    private const GRANT = [
        'branch_manager' => [
            'inventory.variances.approve.branch',
            'inventory.controlled_register.view.branch',
        ],
        // Owner decision 1 Dec 2026: a second pack conversion checker besides the Director (never the proposer).
        'finance_officer' => [
            'inventory.pack_conversions.verify.organisation',
        ],
    ];

    /** @var array<string, list<string>> */
    private const REVOKE = [
        'ca_supervisor' => [
            'prices.publish.organisation',
            'pricing.references.manage.organisation',
            'medicines.manage.organisation',
            'clinical_services.manage.organisation',
            'inventory.pack_conversions.verify.organisation',
            'inventory.purchase_orders.create.organisation',
            'inventory.supplier_invoices.record.branch',
        ],
        'medical_assistant' => [
            'payments.add.branch',
            'payments.reconcile.branch',
            'billing.finalize.branch',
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
            Log::warning('Roles review migration skipped a missing role (never auto-created).', ['role' => $name]);
        }

        return $role;
    }
};
