<?php

namespace Tests\Feature\Inventory;

use App\Domain\Access\PermissionCatalogue;
use App\Domain\Organisation\Inventory\Services\SupplierInvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * STK-51 (owner decision, 2-3 Dec 2026): the migration takes the supplier invoice decision from the Director role on an
 * existing database, touches nothing else, gives it back on rollback and never creates a missing role.
 */
final class SupplierInvoiceApproverMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_03_100100_narrow_supplier_invoice_approvers_to_finance.php';

    /** @return array<string, list<string>> */
    private function grants(): array
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return Role::query()->with('permissions')->orderBy('name')->get()
            ->mapWithKeys(fn (Role $role): array => [$role->name => $role->permissions->pluck('name')->sort()->values()->all()])->all();
    }

    public function test_the_migration_takes_only_the_directors_decision_and_down_gives_it_back(): void
    {
        $migration = require database_path(self::MIGRATION);
        $after = $this->grants();
        $this->assertNotContains(SupplierInvoiceService::APPROVE, $after['director']);
        $this->assertContains(SupplierInvoiceService::APPROVE, $after['finance_officer']);
        // Purchase order approval stays with the Director and Finance Officer.
        $this->assertContains('inventory.purchase_orders.approve.organisation', $after['director']);
        $this->assertContains('inventory.purchase_orders.approve.organisation', $after['finance_officer']);
        $this->assertSame(collect(PermissionCatalogue::roles()['director'])->unique()->sort()->values()->all(), $after['director']);

        // An existing database still holds the old grant.
        $migration->down();
        $before = $this->grants();
        $this->assertContains(SupplierInvoiceService::APPROVE, $before['director']);
        $this->assertSame(array_diff_key($after, ['director' => true]), array_diff_key($before, ['director' => true]));

        $migration->up();
        $this->assertSame($after, $this->grants());
        // Running it again changes nothing.
        $migration->up();
        $this->assertSame($after, $this->grants());
    }

    public function test_the_migration_never_creates_a_missing_role(): void
    {
        Role::query()->where('name', 'director')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Log::spy();

        (require database_path(self::MIGRATION))->up();

        $this->assertTrue(Role::query()->where('name', 'director')->doesntExist());
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context): bool => ($context['role'] ?? null) === 'director')->once();
    }
}
