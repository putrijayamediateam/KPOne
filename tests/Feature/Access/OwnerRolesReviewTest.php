<?php

namespace Tests\Feature\Access;

use App\Domain\Access\PermissionCatalogue;
use App\Domain\Organisation\Inventory\Models\InventoryItem;
use App\Domain\Organisation\Inventory\Models\InventorySku;
use App\Domain\Organisation\Inventory\Services\InventoryReadinessService;
use App\Domain\Organisation\Inventory\Services\PackConversionService;
use App\Domain\Visit\Billing\Services\BillingBuilderService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Billing\BillingTestCase;

/**
 * Roles review (owner decision, 30 Nov 2026): the approved grants and removals, who holds each permission afterwards,
 * the refusal of every old holder for a representative action, and the migration that applies it to an existing database.
 * Synthetic data only.
 */
class OwnerRolesReviewTest extends BillingTestCase
{
    private const MIGRATION = 'migrations/2026_12_01_100100_apply_owner_roles_review_2026_11_30.php';

    /** @return list<string> */
    private function holders(string $permission): array
    {
        return collect(PermissionCatalogue::roles())->filter(fn (array $p): bool => in_array($permission, $p, true))->keys()->sort()->values()->all();
    }

    public function test_every_changed_permission_keeps_the_approved_holders(): void
    {
        $this->assertSame(['branch_manager', 'ca_supervisor', 'director', 'finance_officer'], $this->holders('inventory.variances.approve.branch'));
        $this->assertSame(['branch_manager', 'ca_supervisor', 'director', 'finance_officer'], $this->holders('inventory.controlled_register.view.branch'));
        // Inventory permission review (owner, 17 Dec 2026): the Branch Manager does the weekly shelf check too.
        $this->assertSame(['branch_manager', 'ca_supervisor', 'director', 'finance_officer'], $this->holders('inventory.controlled_register.check.branch'));

        $this->assertSame(['administrator', 'director', 'finance_officer'], $this->holders('prices.publish.organisation'));
        $this->assertSame(['administrator', 'director', 'finance_officer'], $this->holders('pricing.references.manage.organisation'));
        $this->assertSame(['administrator', 'director'], $this->holders('medicines.manage.organisation'));
        $this->assertSame(['administrator', 'director'], $this->holders('clinical_services.manage.organisation'));
        // Owner decision 1 Dec 2026: the Finance Officer is a second checker.
        $this->assertSame(['director', 'finance_officer'], $this->holders('inventory.pack_conversions.verify.organisation'));
        $this->assertSame(['finance_officer', 'store_admin'], $this->holders('inventory.purchase_orders.create.organisation'));
        $this->assertSame(['account_assistant', 'finance_officer'], $this->holders('inventory.supplier_invoices.record.branch'));
        $this->assertSame(['ca', 'ca_supervisor', 'finance_officer'], $this->holders('payments.add.branch'));
        $this->assertSame(['ca', 'ca_supervisor', 'director', 'finance_officer'], $this->holders('payments.reconcile.branch'));
        $this->assertSame(['ca', 'ca_supervisor'], $this->holders('billing.finalize.branch'));

        // Kept by owner decision 1 Dec 2026: without these holders a workflow would have no possible actor (see the migration).
        $this->assertSame(['ca_supervisor', 'store_admin'], $this->holders('inventory.stocktake.branch'));
        $this->assertSame(['administrator', 'ca_supervisor', 'director'], $this->holders('inventory.references.manage.organisation'));
        $this->assertSame(['ca_supervisor', 'store_admin'], $this->holders('inventory.transfer.organisation'));
        $this->assertSame(['ca_supervisor', 'store_admin'], $this->holders('inventory.warehouse.organisation'));
    }

    public function test_the_ca_supervisor_is_refused_catalogue_pricing_and_purchasing_actions(): void
    {
        [, , , , $charge, $book] = $this->billingFixture();
        $supervisor = $this->actor('ca_supervisor');
        $this->selectBranch($supervisor);

        $this->get(route('pricing.index'))->assertForbidden();
        $this->post(route('pricing.charges.publish', $charge), ['price_book_public_id' => $book->public_id, 'amount_sen' => 8000, 'expected_version' => 1, 'expected_branch_id' => $this->branch->id])->assertForbidden();
        $this->get(route('medicines.index'))->assertForbidden();
        $this->post(route('medicines.store'), [])->assertForbidden();
        $this->post(route('clinical-services.store'), [])->assertForbidden();
        $this->post(route('inventory.purchase-orders.store'), [])->assertForbidden();
        $this->post(route('inventory.supplier-invoices.store'), [])->assertForbidden();
        $this->post(route('inventory.pack-conversions.check', (string) Str::uuid()), ['idempotency_key' => (string) Str::uuid(), 'checked_base_per_pack' => 60])->assertForbidden();
        $this->assertDatabaseMissing('price_entries', ['charge_definition_id' => $charge->id, 'unit_price_sen' => 8000]);
    }

    public function test_the_medical_assistant_is_refused_finalising_taking_payment_and_reconciling(): void
    {
        [, $ca, $visit] = $this->billingFixture();
        $builder = app(BillingBuilderService::class);
        $draft = $builder->build($ca, $visit, ['expected_branch_id' => $visit->branch_id, 'lock_version' => null]);
        $assistant = $this->actor(PermissionCatalogue::MEDICAL_ASSISTANT_ROLE);
        $this->selectBranch($assistant);

        $this->post(route('billing.finalize', [$visit, $draft]), ['expected_branch_id' => $visit->branch_id, 'lock_version' => $draft->lock_version])->assertForbidden();
        $this->assertSame('draft', $draft->refresh()->status);

        $invoice = $builder->finalize($ca, $visit, $draft, ['expected_branch_id' => $visit->branch_id, 'lock_version' => $draft->lock_version]);
        $this->selectBranch($assistant);
        $this->post(route('billing.payment', [$visit, $invoice]), ['expected_branch_id' => $visit->branch_id, 'lock_version' => $invoice->lock_version, 'amount_sen' => '4000', 'method' => 'cash', 'idempotency_key' => (string) Str::uuid()])->assertForbidden();
        $this->assertDatabaseCount('payments', 0);
        $this->get(route('payment-reconciliations.index'))->assertForbidden();
        $this->post(route('cash-closings.store'), [])->assertForbidden();
    }

    public function test_the_branch_manager_opens_the_controlled_register_and_may_check_it(): void
    {
        $manager = $this->actor(PermissionCatalogue::BRANCH_MANAGER_ROLE);
        $this->assertTrue($manager->can('inventory.variances.approve.branch'));
        $this->selectBranch($manager);

        $this->get(route('inventory.controlled-register'))->assertOk();
        // Inventory permission review (owner, 17 Dec 2026): the check now reaches validation instead of a 403.
        $this->post(route('inventory.controlled-register.check', (string) Str::uuid()), [])->assertSessionHasErrors('idempotency_key');
    }

    public function test_a_finance_officer_checks_a_conversion_the_director_proposed_but_never_their_own(): void
    {
        $director = $this->actor('director');
        $finance = $this->actor('finance_officer');
        $first = $this->syrup($director, 'SYN-RR-ONE');
        $id = $this->proposeConversion($director, $first, 60);
        $this->selectBranch($finance);
        $this->assertSame('checked', app(PackConversionService::class)->check($finance, $id, ['idempotency_key' => (string) Str::uuid(), 'checked_base_per_pack' => 60]));

        // A Finance Officer cannot propose with catalogue roles; given the reference permission directly, their own change is
        // still never theirs to check (the two-person rule).
        $this->grantPermissions($finance, PackConversionService::PROPOSE);
        $own = $this->proposeConversion($finance->fresh(), $this->syrup($director, 'SYN-RR-TWO'), 30);
        try {
            app(PackConversionService::class)->check($finance->fresh(), $own, ['idempotency_key' => (string) Str::uuid(), 'checked_base_per_pack' => 30]);
            $this->fail('A Finance Officer checked their own pack conversion.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('pack_conversion', $e->errors());
        }
        $this->assertSame(0, DB::table('inventory_pack_conversion_outcomes')->where('recorded_by_user_id', $finance->id)->where('checked_base_per_pack', 30)->count());
    }

    private function syrup(User $verifier, string $code): InventorySku
    {
        $item = new InventoryItem;
        $item->forceFill(['public_id' => (string) Str::uuid(), 'organisation_id' => $this->organisation->id, 'code' => $code, 'generic_name' => 'Synthetic syrup', 'is_active' => true])->save();
        $sku = new InventorySku;
        $sku->forceFill(['public_id' => (string) Str::uuid(), 'organisation_id' => $this->organisation->id, 'inventory_item_id' => $item->id, 'sku_code' => $code, 'pack_size' => '60.000', 'purchase_unit' => 'bottle', 'stock_unit' => 'ml', 'dispensing_unit' => 'ml', 'unit_conversion' => '1.000', 'is_active' => true])->save();
        $this->selectBranch($verifier);
        app(InventoryReadinessService::class)->verify($verifier, 'unit', $sku->public_id, ['expected_branch_id' => $this->branch->id, 'lock_version' => 0, 'retry_key' => (string) Str::uuid(), 'base_unit' => 'ml']);

        return $sku->refresh();
    }

    private function proposeConversion(User $proposer, InventorySku $sku, int $basePerPack): string
    {
        $this->selectBranch($proposer);

        return app(PackConversionService::class)->propose($proposer, $sku->public_id, ['expected_version' => 0, 'idempotency_key' => (string) Str::uuid(), 'pack_unit' => 'bottle', 'base_per_pack' => $basePerPack]);
    }

    public function test_the_migration_applies_the_review_to_an_existing_database_and_down_restores_it(): void
    {
        $migration = require database_path(self::MIGRATION);
        $roles = ['branch_manager', 'ca_supervisor', 'finance_officer', 'medical_assistant'];
        $catalogue = fn (string $role): array => collect(PermissionCatalogue::roles()[$role])->unique()->sort()->values()->all();
        $database = fn (string $role): array => Role::findByName($role)->permissions()->pluck('name')->sort()->values()->all();
        $others = collect(array_keys(PermissionCatalogue::roles()))->diff($roles)->mapWithKeys(fn (string $r): array => [$r => $database($r)])->all();

        // An existing database still holds the old grants.
        $migration->down();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->assertTrue(Role::findByName('ca_supervisor')->hasPermissionTo('prices.publish.organisation'));
        $this->assertTrue(Role::findByName('medical_assistant')->hasPermissionTo('payments.add.branch'));
        $this->assertFalse(Role::findByName('branch_manager')->hasPermissionTo('inventory.variances.approve.branch'));
        $this->assertFalse(Role::findByName('finance_officer')->hasPermissionTo('inventory.pack_conversions.verify.organisation'));

        $migration->up();
        $migration->up();
        foreach ($roles as $role) {
            $this->assertSame($catalogue($role), $database($role), $role);
        }
        foreach ($others as $role => $permissions) {
            $this->assertSame($permissions, $database($role), "{$role} changed");
        }
    }

    public function test_the_migration_never_creates_a_missing_role(): void
    {
        Role::query()->where('name', 'medical_assistant')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Log::spy();

        (require database_path(self::MIGRATION))->up();

        $this->assertTrue(Role::query()->where('name', 'medical_assistant')->doesntExist());
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context): bool => ($context['role'] ?? null) === 'medical_assistant')->once();
    }
}
