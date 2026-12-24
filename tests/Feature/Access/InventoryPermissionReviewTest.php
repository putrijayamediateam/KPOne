<?php

namespace Tests\Feature\Access;

use App\Domain\Access\PermissionCatalogue;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Billing\BillingTestCase;

/**
 * Inventory permission review (owner, 17 Dec 2026, "okay nice"): who holds each changed permission afterwards, and the
 * migration that applies it to an existing database. Synthetic data only.
 */
class InventoryPermissionReviewTest extends BillingTestCase
{
    private const MIGRATION = 'migrations/2026_12_18_100100_apply_inventory_permission_review_2026_12_17.php';

    /** @return list<string> */
    private function holders(string $permission): array
    {
        return collect(PermissionCatalogue::roles())->filter(fn (array $p): bool => in_array($permission, $p, true))->keys()->sort()->values()->all();
    }

    public function test_every_changed_permission_has_the_approved_holders(): void
    {
        // Branches never buy (owner, 17 Dec 2026): they ask the Central store with a store request.
        $this->assertSame([], $this->holders('inventory.purchase_requests.create.branch'));
        // Suppliers deliver only to the Central store, where the Store Admin receives.
        $this->assertSame(['store_admin'], $this->holders('inventory.receiving.branch'));
        $this->assertSame(['store_admin'], $this->holders('inventory.deliveries.record.branch'));
        // Owner, 22 Dec 2026: the Director sets reorder levels too, as in the prototype.
        $this->assertSame(['ca_supervisor', 'director', 'store_admin'], $this->holders('inventory.reorder.manage.branch'));
        $this->assertSame(['ca_supervisor', 'store_admin'], $this->holders('inventory.supplier_returns.request.branch'));
        $this->assertSame(['branch_manager', 'ca_supervisor', 'director', 'finance_officer', 'store_admin'], $this->holders('inventory.batch_holds.place.branch'));
        $this->assertSame(['branch_manager', 'ca_supervisor', 'director', 'finance_officer'], $this->holders('inventory.controlled_register.check.branch'));
        // Kept: a branch's store request from the Central store and the opening import still need these (owner, 1 Dec 2026).
        foreach (['inventory.warehouse.organisation', 'inventory.transfer.organisation', 'inventory.references.manage.organisation'] as $kept) {
            $this->assertContains($kept, PermissionCatalogue::roles()['ca_supervisor'], $kept);
        }
    }

    public function test_the_migration_applies_the_review_to_an_existing_database_and_down_restores_it(): void
    {
        $migration = require database_path(self::MIGRATION);
        $roles = ['store_admin', 'administrator', 'ca_supervisor', 'ca', 'medical_assistant', 'branch_manager'];
        $catalogue = fn (string $role): array => collect(PermissionCatalogue::roles()[$role])->unique()->sort()->values()->all();
        $database = fn (string $role): array => Role::findByName($role)->permissions()->pluck('name')->sort()->values()->all();
        $others = collect(array_keys(PermissionCatalogue::roles()))->diff($roles)->mapWithKeys(fn (string $r): array => [$r => $database($r)])->all();

        // An existing database still holds the old grants.
        $migration->down();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->assertTrue(Role::findByName('ca')->hasPermissionTo('inventory.purchase_requests.create.branch'));
        $this->assertTrue(Role::findByName('ca_supervisor')->hasPermissionTo('inventory.receiving.branch'));
        $this->assertTrue(Role::findByName('administrator')->hasPermissionTo('inventory.reorder.manage.branch'));
        $this->assertFalse(Role::findByName('store_admin')->hasPermissionTo('inventory.reorder.manage.branch'));
        $this->assertFalse(Role::findByName('branch_manager')->hasPermissionTo('inventory.batch_holds.place.branch'));

        $migration->up();
        $migration->up();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach ($roles as $role) {
            $this->assertSame($catalogue($role), $database($role), $role);
        }
        foreach ($others as $role => $permissions) {
            $this->assertSame($permissions, $database($role), "{$role} changed");
        }
    }

    public function test_the_migration_never_creates_a_missing_role(): void
    {
        Role::query()->where('name', 'store_admin')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Log::spy();

        (require database_path(self::MIGRATION))->up();

        $this->assertTrue(Role::query()->where('name', 'store_admin')->doesntExist());
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context): bool => ($context['role'] ?? null) === 'store_admin')->twice(); // once for its grants, once for its removal
    }
}
