<?php

namespace Tests\Feature\Inventory;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Models\InventorySupplier;
use App\Domain\Organisation\Inventory\Services\ProcurementService;
use App\Domain\Organisation\Inventory\Services\SupplierBillHoldService;
use App\Domain\Organisation\Inventory\Services\SupplierBillPaymentService;
use App\Domain\Organisation\Inventory\Services\SupplierInvoiceService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Visit\VisitTestCase;
use Tests\Support\VerifiedReceivingFixture;

/**
 * STK-64 (owner, 11 Dec 2026, inventory prototype review answer 8): Finance holds a supplier bill while a claim is open.
 * A held bill is off the unpaid and overdue lists and cannot be marked paid until released. Synthetic data only.
 */
final class SupplierBillHoldTest extends VisitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // CLOCK rule: travel before any fixture is built, to 10:00 in Kuala Lumpur.
        $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00:00', $this->branch->timezone));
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

    /** A matched bill (2 at RM 1.25, 10-day terms) dated the given days ago. */
    private function bill(int $daysAgo): string
    {
        $f = (new VerifiedReceivingFixture($this->branch))->build('2.000');
        app(ProcurementService::class)->receive($this->as($f['receiver']), $f['order'], $f['payload']);
        $supplier = $f['supplier'];
        assert($supplier instanceof InventorySupplier);
        $supplier->refresh();
        $this->actingAs($this->staff('finance_officer'))->patch(route('supplier-settings.update', $supplier), ['expected_branch_id' => $this->branch->id,
            'idempotency_key' => (string) Str::uuid(), 'lock_version' => $supplier->lock_version, 'fields' => ['payment_terms_days' => 10]])->assertSessionHasNoErrors();
        $line = $f['order']->lines()->orderBy('id')->firstOrFail();

        return app(SupplierInvoiceService::class)->record($this->staff('account_assistant'), ['expected_branch_id' => $this->branch->id, 'idempotency_key' => (string) Str::uuid(),
            'purchase_order_public_id' => $f['order']->public_id, 'invoice_number' => 'INV-'.Str::upper(Str::random(6)),
            'invoice_date' => CarbonImmutable::now($this->branch->timezone)->subDays($daysAgo)->toDateString(),
            'lines' => [['line_public_id' => $line->public_id, 'quantity' => '2', 'total' => '2.50']]]);
    }

    private function hold(User $actor, string $invoice, array $extra = []): string
    {
        return app(SupplierBillHoldService::class)->hold($this->as($actor), $invoice, ['expected_branch_id' => $this->branch->id,
            'idempotency_key' => (string) Str::uuid(), 'reason' => 'short_delivery', 'note' => '30 tablets short on DO-88231', ...$extra]);
    }

    private function release(User $actor, string $hold, array $extra = []): void
    {
        app(SupplierBillHoldService::class)->release($this->as($actor), $hold, ['expected_branch_id' => $this->branch->id,
            'idempotency_key' => (string) Str::uuid(), 'lock_version' => 1, ...$extra]);
    }

    /** @return array<string, mixed> */
    private function props(User $actor, array $query = []): array
    {
        return $this->actingAs($this->as($actor))->get(route('inventory.supplier-invoices', $query))->assertOk()->viewData('page')['props']['invoices'];
    }

    public function test_finance_holds_an_overdue_bill_off_the_unpaid_list_and_releases_it(): void
    {
        $id = $this->bill(20);
        $finance = $this->staff('finance_officer');
        $this->assertSame(['all' => 1, 'unpaid' => 1, 'overdue' => 1, 'paid' => 0], $this->props($finance)['payCounts']);

        // Only Finance: the Account Assistant, the Director and a CA Supervisor are refused, in the service and the route.
        foreach (['account_assistant', 'director', 'ca_supervisor'] as $role) {
            $this->assertThrows(fn () => $this->hold($this->staff($role), $id), AuthorizationException::class);
            $this->actingAs($this->staff($role))->post(route('inventory.supplier-invoices.hold', $id), ['expected_branch_id' => $this->branch->id,
                'idempotency_key' => (string) Str::uuid(), 'reason' => 'damaged'])->assertForbidden();
        }
        // A reason is required, and Other needs a note.
        $this->assertThrows(fn () => $this->hold($finance, $id, ['reason' => null]), ValidationException::class);
        $this->assertThrows(fn () => $this->hold($finance, $id, ['reason' => 'other', 'note' => ' ']), ValidationException::class, 'note');

        $key = (string) Str::uuid();
        $hold = $this->hold($finance, $id, ['idempotency_key' => $key]);
        // The same press again returns the same hold; the same form with other details, or a second hold, is refused.
        $this->assertSame($hold, $this->hold($finance, $id, ['idempotency_key' => $key]));
        $this->assertThrows(fn () => $this->hold($finance, $id, ['idempotency_key' => $key, 'reason' => 'damaged']), ValidationException::class, 'already used');
        $this->assertThrows(fn () => $this->hold($finance, $id), ValidationException::class, 'already on hold');
        $record = DB::table('inventory_supplier_invoice_holds')->where('public_id', $hold)->sole();
        $this->assertSame('30 tablets short on DO-88231', Crypt::decryptString((string) $record->note));
        $audit = DB::table('audit_logs')->where('event', 'inventory.supplier_invoice.held')->sole();
        $this->assertSame('short_delivery', json_decode((string) $audit->metadata, true)['reason']);
        $this->assertStringNotContainsString('DO-88231', (string) $audit->metadata);

        // Off the unpaid and overdue lists, still under All; it cannot be marked paid while held.
        $props = $this->props($finance, ['tab' => 'matched']);
        $this->assertSame(['all' => 1, 'unpaid' => 0, 'overdue' => 0, 'paid' => 0], $props['payCounts']);
        $this->assertSame([], $this->props($finance, ['pay' => 'unpaid'])['invoices']['rows']);
        $row = collect($props['invoices']['rows'])->firstWhere('publicId', $id);
        $this->assertSame(['short_delivery', '30 tablets short on DO-88231', $hold], [$row['hold']['reason'], $row['hold']['note'], $row['hold']['publicId']]);
        $this->assertTrue($props['canHold']);
        // The Director's read-only view sees the reason, not the note, and no hold control.
        $director = $this->props($this->staff('director'), ['tab' => 'matched']);
        $this->assertSame([null, false], [collect($director['invoices']['rows'])->firstWhere('publicId', $id)['hold']['note'], $director['canHold']]);
        $this->assertThrows(fn () => app(SupplierBillPaymentService::class)->markPaid($this->as($finance), $id, ['expected_branch_id' => $this->branch->id,
            'idempotency_key' => (string) Str::uuid(), 'paid_on' => CarbonImmutable::now($this->branch->timezone)->toDateString()]), ValidationException::class, 'on hold');

        // Release: a stale version is refused; the same press again is quiet; the bill is back on the overdue list.
        $this->assertThrows(fn () => $this->release($finance, $hold, ['lock_version' => 2]), ValidationException::class, 'changed');
        $releaseKey = (string) Str::uuid();
        $this->release($finance, $hold, ['idempotency_key' => $releaseKey]);
        $this->release($finance, $hold, ['idempotency_key' => $releaseKey]);
        $this->assertThrows(fn () => $this->release($finance, $hold), ValidationException::class, 'changed');
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'inventory.supplier_invoice.hold_released')->count());
        $props = $this->props($finance, ['pay' => 'overdue']);
        $this->assertSame([$id], array_column($props['invoices']['rows'], 'publicId'));
        $this->assertSame([null, 1], [$props['invoices']['rows'][0]['hold'], count($props['invoices']['rows'][0]['holdHistory'])]);

        // It can be held again, and both records stay.
        $this->hold($finance, $id, ['reason' => 'credit_note_awaited', 'note' => null]);
        $this->assertSame(2, DB::table('inventory_supplier_invoice_holds')->where('supplier_invoice_id', $record->supplier_invoice_id)->count());
    }

    public function test_only_an_unpaid_matched_or_accepted_bill_is_held(): void
    {
        $finance = $this->staff('finance_officer');
        $id = $this->bill(2);
        app(SupplierBillPaymentService::class)->markPaid($this->as($finance), $id, ['expected_branch_id' => $this->branch->id,
            'idempotency_key' => (string) Str::uuid(), 'paid_on' => CarbonImmutable::now($this->branch->timezone)->toDateString()]);
        $this->assertThrows(fn () => $this->hold($finance, $id), ValidationException::class, 'Undo paid first');
    }

    public function test_postgresql_keeps_holds_append_only_and_blocks_paying_a_held_bill(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL rules.');
        }
        $finance = $this->staff('finance_officer');
        $id = $this->bill(2);
        $hold = $this->hold($finance, $id);
        $invoice = DB::table('inventory_supplier_invoices')->where('public_id', $id)->sole();
        $attempt = function (callable $write, string $message): void {
            DB::beginTransaction();
            try {
                $write();
                $this->fail('PostgreSQL accepted: '.$message);
            } catch (QueryException $e) {
                $this->assertStringContainsString($message, $e->getMessage());
            } finally {
                DB::rollBack();
            }
        };
        $attempt(fn () => DB::table('inventory_supplier_invoice_holds')->where('public_id', $hold)->delete(), 'are kept');
        $attempt(fn () => DB::table('inventory_supplier_invoice_holds')->where('public_id', $hold)->update(['reason' => 'damaged']), 'only released, once');
        $attempt(fn () => DB::table('inventory_supplier_invoice_payments')->insert(['public_id' => (string) Str::uuid(), 'organisation_id' => $invoice->organisation_id, 'branch_id' => $invoice->branch_id,
            'supplier_invoice_id' => $invoice->id, 'paid_on' => CarbonImmutable::now($this->branch->timezone)->toDateString(), 'recorded_by_user_id' => $finance->id, 'recorded_at' => now(),
            'idempotency_key' => (string) Str::uuid(), 'request_hash' => str_repeat('a', 64), 'lock_version' => 1]), 'released before it is marked paid');
        $attempt(fn () => DB::table('inventory_supplier_invoice_holds')->insert(['public_id' => (string) Str::uuid(), 'organisation_id' => $invoice->organisation_id, 'branch_id' => $invoice->branch_id,
            'supplier_invoice_id' => $invoice->id, 'reason' => 'damaged', 'held_by_user_id' => $finance->id, 'held_at' => now(),
            'idempotency_key' => (string) Str::uuid(), 'request_hash' => str_repeat('a', 64), 'lock_version' => 1]), 'supplier_invoice_holds_one_live');
    }
}
