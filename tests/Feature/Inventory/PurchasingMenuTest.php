<?php

namespace Tests\Feature\Inventory;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Models\InventorySupplier;
use App\Domain\Organisation\Inventory\Services\ProcurementService;
use App\Domain\Organisation\Inventory\Services\SupplierBillPaymentService;
use App\Domain\Organisation\Inventory\Services\SupplierInvoiceService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Visit\VisitTestCase;
use Tests\Support\VerifiedReceivingFixture;

/**
 * Inventory rebuild, Menu 3 (owner pick C, 15 Dec 2026): Purchasing's Suppliers list with credit limit, spend and
 * amount owed; the activity strip; the Purchase orders page; and ticked reorder rows handed to the quote, purchase
 * order and transfer request forms. Synthetic data only.
 */
final class PurchasingMenuTest extends VisitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // CLOCK rule: travel before any fixture is built; 10:00 branch-local keeps "today" and "this month" stable.
        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00', $this->branch->timezone));
    }

    private function as(User $actor): User
    {
        app(BranchAccessService::class)->select($actor, $this->branch);

        return $actor;
    }

    private function staff(string $role): User
    {
        return $this->as((new VerifiedReceivingFixture($this->branch))->actor($role));
    }

    /** A fully received order (2 at RM 1.25) and a matched bill of RM 2.50 dated today, with 30-day terms. */
    private function billed(): array
    {
        $f = (new VerifiedReceivingFixture($this->branch))->build('2.000');
        app(ProcurementService::class)->receive($this->as($f['receiver']), $f['order'], $f['payload']);
        $this->patchSupplier($f['supplier'], ['payment_terms_days' => 30])->assertSessionHasNoErrors();
        $line = $f['order']->lines()->orderBy('id')->firstOrFail();
        $f['bill'] = app(SupplierInvoiceService::class)->record($this->staff('account_assistant'), ['expected_branch_id' => $this->branch->id,
            'idempotency_key' => (string) Str::uuid(), 'purchase_order_public_id' => $f['order']->public_id, 'invoice_number' => 'INV-'.Str::upper(Str::random(6)),
            'invoice_date' => CarbonImmutable::now($this->branch->timezone)->toDateString(), 'lines' => [['line_public_id' => $line->public_id, 'quantity' => '2', 'total' => '2.50']]]);

        return $f;
    }

    private function patchSupplier(InventorySupplier $supplier, array $fields, string $role = 'finance_officer', array $extra = [])
    {
        $supplier->refresh();

        return $this->actingAs($this->staff($role))->patch(route('supplier-settings.update', $supplier), ['expected_branch_id' => $this->branch->id,
            'idempotency_key' => (string) Str::uuid(), 'lock_version' => $supplier->lock_version, 'fields' => $fields, ...$extra]);
    }

    /** @return array<string, mixed> */
    private function suppliers(User $actor, array $query = []): array
    {
        return $this->actingAs($actor)->get(route('inventory.suppliers', $query))->assertOk()->viewData('page')['props']['suppliers'];
    }

    public function test_the_credit_limit_is_saved_from_purchasing_audited_by_field_name_and_needs_cost_view(): void
    {
        $f = $this->billed();
        $supplier = $f['supplier'];
        $version = $supplier->refresh()->lock_version;

        $this->patchSupplier($supplier, ['credit_limit_sen' => 500000], extra: ['from' => 'purchasing'])
            ->assertSessionHasNoErrors()->assertRedirect(route('inventory.suppliers'));
        $this->assertSame([500000, $version + 1], [(int) $supplier->refresh()->getAttribute('credit_limit_sen'), $supplier->lock_version]);
        $audit = DB::table('audit_logs')->where('event', 'inventory.supplier.updated')->orderByDesc('id')->first();
        $this->assertSame(['changed_fields' => ['credit_limit_sen'], 'lock_version' => $version + 1], json_decode((string) $audit->metadata, true));
        $this->assertStringNotContainsString('500000', (string) $audit->metadata);

        // Out of range and a stale version are refused; the same value again writes nothing new.
        $this->patchSupplier($supplier, ['credit_limit_sen' => 100000000001])->assertSessionHasErrors('fields.credit_limit_sen');
        $count = DB::table('audit_logs')->where('event', 'inventory.supplier.updated')->count();
        $this->patchSupplier($supplier, ['credit_limit_sen' => 500000])->assertSessionHasNoErrors();
        $this->assertSame($count, DB::table('audit_logs')->where('event', 'inventory.supplier.updated')->count());

        // The Administrator manages suppliers but may not see cost, so may not set a credit limit; payment terms still work.
        $this->patchSupplier($supplier, ['credit_limit_sen' => 1000], 'administrator')->assertForbidden();
        $this->patchSupplier($supplier, ['payment_terms_days' => 14], 'administrator')->assertSessionHasNoErrors();
        $this->assertSame([500000, 14], [(int) $supplier->refresh()->getAttribute('credit_limit_sen'), (int) $supplier->getAttribute('payment_terms_days')]);

        // Blank clears it.
        $this->patchSupplier($supplier, ['credit_limit_sen' => null])->assertSessionHasNoErrors();
        $this->assertNull($supplier->refresh()->getAttribute('credit_limit_sen'));
    }

    public function test_suppliers_show_spend_and_owed_only_to_cost_viewers(): void
    {
        $f = $this->billed();
        $this->patchSupplier($f['supplier'], ['credit_limit_sen' => 200])->assertSessionHasNoErrors();
        $finance = $this->staff('finance_officer');

        $row = collect($this->suppliers($finance)['rows'])->firstWhere('publicId', $f['supplier']->public_id);
        $this->assertSame([30, 250, 250, 0, 200, true], [$row['paymentTermsDays'], $row['spendThisMonthSen'], $row['owedSen'], $row['overdueSen'], $row['creditLimitSen'], $row['overLimit']]);
        $this->assertTrue($this->suppliers($finance)['canEditLimit']);
        // UI parity (20 Dec 2026): the supplier code, and the lead time from its active price list rows (or none).
        $this->assertSame($f['supplier']->code, $row['code']);
        $leads = DB::table('inventory_supplier_sku_terms')->where('inventory_supplier_id', $f['supplier']->id)->where('is_active', true)->pluck('lead_time_days');
        $this->assertSame($leads->isEmpty() ? null : ($leads->min() === $leads->max() ? $leads->min().' days' : $leads->min().' to '.$leads->max().' days'), $row['leadTime']);

        // A CA sees the supplier and terms, never the money.
        $ca = $this->suppliers($this->staff('ca'));
        $caRow = collect($ca['rows'])->firstWhere('publicId', $f['supplier']->public_id);
        $this->assertFalse($ca['canSeeMoney']);
        $this->assertSame([], array_intersect(array_keys($caRow), ['creditLimitSen', 'spendThisMonthSen', 'owedSen', 'overdueSen', 'overLimit']));

        // Marked paid in Bukku: no longer owed, still this month's spend. Past the due date an unpaid bill is overdue.
        app(SupplierBillPaymentService::class)->markPaid($finance, $f['bill'], ['expected_branch_id' => $this->branch->id, 'idempotency_key' => (string) Str::uuid(),
            'paid_on' => CarbonImmutable::now($this->branch->timezone)->toDateString(), 'reference' => 'BUKKU-PV-001']);
        $row = collect($this->suppliers($finance)['rows'])->firstWhere('publicId', $f['supplier']->public_id);
        $this->assertSame([250, 0, false], [$row['spendThisMonthSen'], $row['owedSen'], $row['overLimit']]);

        // The list reads only; nothing is audited.
        $this->assertSame(0, DB::table('audit_logs')->where('event', 'like', 'inventory.supplier_account%')->count());
    }

    public function test_supplier_pills_count_and_filter_active_terms_not_set_and_inactive(): void
    {
        $f = $this->billed();
        $actor = $this->staff('finance_officer');
        $before = $this->suppliers($actor)['counts'];
        $make = fn (string $name, bool $active): InventorySupplier => tap($f['supplier']->replicate(['public_id'])->forceFill(['public_id' => (string) Str::uuid(),
            'code' => 'S'.Str::upper(Str::random(8)), 'name' => $name, 'payment_terms_days' => null, 'is_active' => $active]))->save();
        $make('Pill Unset', true);
        $make('Pill Inactive', false);

        $this->assertSame(['active' => $before['active'] + 1, 'unset' => $before['unset'] + 1, 'inactive' => $before['inactive'] + 1], $this->suppliers($actor)['counts']);
        $this->assertSame(['Pill Unset'], array_column($this->suppliers($actor, ['show' => 'unset', 'q' => 'pill'])['rows'], 'name'));
        $this->assertSame(['Pill Inactive'], array_column($this->suppliers($actor, ['show' => 'inactive', 'q' => 'pill'])['rows'], 'name'));
    }

    public function test_the_activity_strip_counts_bills_transfers_and_orders_for_this_branch(): void
    {
        $this->billed();

        $finance = $this->actingAs($this->staff('finance_officer'))->getJson(route('inventory.purchasing.activity'))->assertOk()->json();
        // The bill is due in 30 days: not yet due. The order was approved and fully received this month.
        $this->assertSame(['notDue' => 1, 'dueSoon' => 0, 'overdue' => 0, 'paidThisMonth' => 0], $finance['bills']);
        $this->assertSame(['received' => 1, 'total' => 1], $finance['orders']);
        $this->assertSame(0, $finance['transfersWaiting']);

        // Eight days before the due date it is due soon; after it, overdue.
        $this->travel(23)->days();
        $this->assertSame(1, $this->actingAs($this->staff('finance_officer'))->getJson(route('inventory.purchasing.activity'))->json('bills.dueSoon'));
        $this->travel(8)->days();
        $this->assertSame(1, $this->actingAs($this->staff('finance_officer'))->getJson(route('inventory.purchasing.activity'))->json('bills.overdue'));

        // Someone who may not see supplier bills gets no bill counts.
        $this->assertNull($this->actingAs($this->staff('ca'))->getJson(route('inventory.purchasing.activity'))->assertOk()->json('bills'));
    }

    public function test_ticked_reorder_lines_open_the_quote_purchase_order_and_transfer_forms_filled_in(): void
    {
        $f = (new VerifiedReceivingFixture($this->branch))->build('2.000');
        $query = ['location' => $f['location']->public_id, 'lines' => [$f['sku']->public_id.':30', '00000000-0000-0000-0000-000000000000:5']];
        $finance = $this->staff('finance_officer');

        $orders = $this->actingAs($finance)->get(route('inventory.purchase-orders', $query))->assertOk()->viewData('page')['props'];
        $this->assertSame('Inventory/PurchaseOrders', $this->actingAs($finance)->get(route('inventory.purchase-orders'))->viewData('page')['component']);
        $this->assertSame([$f['location']->public_id, [$f['sku']->public_id], ['30']], [$orders['prefill']['location']['publicId'],
            array_column($orders['prefill']['lines'], 'skuPublicId'), array_column($orders['prefill']['lines'], 'quantity')]);

        $rfqs = $this->actingAs($finance)->get(route('inventory.rfqs', $query))->assertOk()->viewData('page')['props']['rfqs'];
        $this->assertSame([$f['sku']->public_id], array_column($rfqs['prefill']['lines'], 'skuPublicId'));

        $ca = $this->staff('ca');
        $transfer = $this->actingAs($ca)->get(route('inventory.transfers', $query))->assertOk()->viewData('page')['props'];
        $this->assertSame($f['location']->public_id, $transfer['prefill']['location']['publicId']);

        // Without the matching permission nothing is handed over; a CA may not make purchase orders.
        $this->assertNull($this->actingAs($ca)->get(route('inventory.purchase-orders', $query))->assertOk()->viewData('page')['props']['prefill']);
        // The pages write nothing.
        $this->assertSame(0, DB::table('inventory_rfq_rounds')->count());
    }

    public function test_a_purchase_order_action_from_the_purchase_orders_page_returns_there(): void
    {
        $f = (new VerifiedReceivingFixture($this->branch))->build('2.000');
        $this->actingAs($this->staff('finance_officer'))->post(route('inventory.purchase-orders.store'), [
            'expected_branch_id' => $this->branch->id, 'supplier_public_id' => $f['supplier']->public_id,
            'destination_location_public_id' => $f['location']->public_id, 'from' => 'purchase-orders',
            'lines' => [['sku_public_id' => $f['sku']->public_id, 'quantity' => '0']],
        ])->assertRedirect(route('inventory.purchase-orders'));
    }
}
