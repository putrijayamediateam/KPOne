<?php

namespace Tests\Feature\Inventory;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Services\ProcurementService;
use App\Domain\Organisation\Inventory\Services\SupplierTermsService;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Visit\VisitTestCase;
use Tests\Support\SupplierReturnFixture;
use Tests\Support\VerifiedReceivingFixture;

/**
 * STK-65a (owner, 11 Dec 2026, inventory prototype review answer 4): each supplier's own invoice name saved on its price
 * list row, kept in the row's history, unique per supplier among active rows, and shown when recording that supplier's
 * invoice. Synthetic data only.
 */
final class SupplierInvoiceNameTest extends VisitTestCase
{
    private function as(User $actor): User
    {
        app(BranchAccessService::class)->select($actor, $this->branch);

        return $actor;
    }

    private function staff(string $role): User
    {
        return $this->as((new SupplierReturnFixture($this->branch))->actor($role));
    }

    /** @return array<string, mixed> */
    private function input(array $f, array $overrides = []): array
    {
        return ['expected_branch_id' => $this->branch->id, 'idempotency_key' => (string) Str::uuid(),
            'supplier_public_id' => $f['supplier']->public_id, 'sku_public_id' => $f['sku']->public_id,
            'pack_description' => 'Box of 100', 'pack_quantity' => '100', 'lead_time_days' => 7, 'is_preferred' => false, ...$overrides];
    }

    public function test_the_name_is_saved_kept_in_history_and_unique_per_supplier(): void
    {
        $f = (new VerifiedReceivingFixture($this->branch))->build('10.000');
        $g = (new VerifiedReceivingFixture($this->branch))->build('10.000');
        $finance = $this->staff('finance_officer');
        $service = app(SupplierTermsService::class);

        // Trimmed, with repeated spaces made single; the audit names the field, never the value.
        $term = $service->create($finance, $this->input($f, ['supplier_invoice_name' => '  PCM   500MG TAB ']));
        $this->assertSame('PCM 500MG TAB', $term->refresh()->supplier_invoice_name);
        $this->assertSame('PCM 500MG TAB', DB::table('inventory_supplier_sku_term_revisions')->where('inventory_supplier_sku_term_id', $term->id)->value('supplier_invoice_name'));
        $audit = (string) DB::table('audit_logs')->where('event', 'inventory.supplier_terms.created')->latest('id')->value('metadata');
        $this->assertStringContainsString('supplier_invoice_name', $audit);
        $this->assertStringNotContainsString('PCM', $audit);

        // The same supplier cannot use the name for another SKU, whatever the case or spacing.
        $this->assertThrows(fn () => $service->create($finance, $this->input(['supplier' => $f['supplier'], 'sku' => $g['sku']], ['supplier_invoice_name' => 'pcm 500mg  tab'])),
            ValidationException::class, 'already uses that invoice name');
        // Another supplier may.
        $other = $service->create($finance, $this->input($g, ['supplier_invoice_name' => 'PCM 500MG TAB']));
        $this->assertSame('PCM 500MG TAB', $other->refresh()->supplier_invoice_name);

        // An edit that leaves the field out keeps the name; blank clears it; plain text only.
        $edited = $service->update($finance, $term->public_id, [...$this->input($f, ['lead_time_days' => 9]), 'lock_version' => 1, 'is_active' => true]);
        $this->assertSame(['PCM 500MG TAB', 2], [$edited->refresh()->supplier_invoice_name, $edited->lock_version]);
        $this->assertThrows(fn () => $service->update($finance, $term->public_id, [...$this->input($f, ['supplier_invoice_name' => '<b>PCM</b>']), 'lock_version' => 2, 'is_active' => true]),
            ValidationException::class, 'plain text');
        $cleared = $service->update($finance, $term->public_id, [...$this->input($f, ['lead_time_days' => 9, 'supplier_invoice_name' => ' ']), 'lock_version' => 2, 'is_active' => true]);
        $this->assertNull($cleared->refresh()->supplier_invoice_name);
        $this->assertSame([3, 3], [$cleared->lock_version, DB::table('inventory_supplier_sku_term_revisions')->where('inventory_supplier_sku_term_id', $term->id)->count()]);

        // The page shows the name and finds the row by it.
        $rows = $this->actingAs($this->as($finance))->get(route('inventory.supplier-terms', ['q' => 'pcm 500']))->assertOk()->viewData('page')['props']['terms']['rows'];
        $this->assertSame([[$g['sku']->sku_code, 'PCM 500MG TAB']], array_map(fn (array $row): array => [$row['skuCode'], $row['supplierInvoiceName']], $rows));
    }

    public function test_the_name_shows_when_recording_that_suppliers_invoice(): void
    {
        $f = (new VerifiedReceivingFixture($this->branch))->build('2.000');
        app(ProcurementService::class)->receive($this->as($f['receiver']), $f['order'], $f['payload']);
        app(SupplierTermsService::class)->create($this->staff('finance_officer'), $this->input($f, ['supplier_invoice_name' => 'PCM 500MG TAB']));

        $orders = $this->actingAs($this->staff('account_assistant'))->get(route('inventory.supplier-invoices'))->assertOk()->viewData('page')['props']['invoices']['orders'];
        $order = collect($orders)->firstWhere('publicId', $f['order']->public_id);
        $this->assertSame('PCM 500MG TAB', $order['lines'][0]['supplierInvoiceName']);
    }

    public function test_postgresql_keeps_one_active_row_per_supplier_invoice_name(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL rules.');
        }
        $f = (new VerifiedReceivingFixture($this->branch))->build('10.000');
        $g = (new VerifiedReceivingFixture($this->branch))->build('10.000');
        $service = app(SupplierTermsService::class);
        $service->create($this->staff('finance_officer'), $this->input($f, ['supplier_invoice_name' => 'PCM 500MG TAB']));
        $second = $service->create($this->staff('finance_officer'), $this->input(['supplier' => $f['supplier'], 'sku' => $g['sku']]));

        foreach (['pcm  500mg tab' => 'supplier_sku_terms_invoice_name_unique', ' PCM ' => 'supplier_sku_terms_invoice_name_shape'] as $value => $guard) {
            DB::beginTransaction();
            try {
                DB::table('inventory_supplier_sku_terms')->where('id', $second->id)->update(['supplier_invoice_name' => $value, 'lock_version' => $second->lock_version + 1]);
                $this->fail('PostgreSQL accepted: '.$value);
            } catch (QueryException $e) {
                $this->assertStringContainsString($guard, $e->getMessage());
            } finally {
                DB::rollBack();
            }
        }
    }
}
