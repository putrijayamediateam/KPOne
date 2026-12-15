<?php

namespace Tests\Feature\Inventory;

use App\Domain\Access\BranchAccessService;
use App\Domain\Access\PermissionCatalogue;
use App\Domain\Organisation\Inventory\Models\InventorySupplier;
use App\Domain\Organisation\Inventory\Services\ProcurementService;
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
 * STK-49 (owner decision 23; design note STK-49-DESIGN.md revision 2): supplier payment terms, a due date frozen on each
 * supplier bill, and Finance's "paid in Bukku" record with undo. KPOne pays nothing. Synthetic data only.
 */
final class SupplierBillPaymentTest extends VisitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // CLOCK rule: travel before any fixture is built (branch assignments start "today"). 10:00 in Kuala Lumpur, so
        // "today" and the day counts never cross a branch-local midnight during the test.
        $this->travelTo(CarbonImmutable::parse('2026-12-03 10:00:00', $this->branch->timezone));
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

    /** A fully received order (2 at RM 1.25) whose supplier has the given terms. */
    private function received(?int $terms): array
    {
        $f = (new VerifiedReceivingFixture($this->branch))->build('2.000');
        app(ProcurementService::class)->receive($this->as($f['receiver']), $f['order'], $f['payload']);
        if ($terms !== null) {
            $this->setTerms($f['supplier'], $terms);
        }

        return $f;
    }

    private function setTerms(InventorySupplier $supplier, ?int $terms): void
    {
        $supplier->refresh();
        $this->actingAs($this->staff('finance_officer'))->patch(route('supplier-settings.update', $supplier), ['expected_branch_id' => $this->branch->id,
            'idempotency_key' => (string) Str::uuid(), 'lock_version' => $supplier->lock_version, 'fields' => ['payment_terms_days' => $terms]])
            ->assertSessionHasNoErrors()->assertRedirect(route('supplier-settings.index'));
    }

    private function record(array $f, string $date, string $quantity = '2', string $total = '2.50'): string
    {
        $line = $f['order']->lines()->orderBy('id')->firstOrFail();

        return app(SupplierInvoiceService::class)->record($this->staff('account_assistant'), ['expected_branch_id' => $this->branch->id, 'idempotency_key' => (string) Str::uuid(),
            'purchase_order_public_id' => $f['order']->public_id, 'invoice_number' => 'INV-'.Str::upper(Str::random(6)), 'invoice_date' => $date,
            'lines' => [['line_public_id' => $line->public_id, 'quantity' => $quantity, 'total' => $total]]]);
    }

    private function row(string $publicId): object
    {
        return DB::table('inventory_supplier_invoices')->where('public_id', $publicId)->sole();
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->branch->timezone)->startOfDay();
    }

    private function pay(User $actor, string $invoice, array $extra = []): string
    {
        return app(SupplierBillPaymentService::class)->markPaid($this->as($actor), $invoice, ['expected_branch_id' => $this->branch->id,
            'idempotency_key' => (string) Str::uuid(), 'paid_on' => $this->today()->toDateString(), 'reference' => 'BUKKU-PV-001', ...$extra]);
    }

    /** @return array<string, mixed> */
    private function props(User $actor, array $query = []): array
    {
        return $this->actingAs($this->as($actor))->get(route('inventory.supplier-invoices', $query))->assertOk()->viewData('page')['props']['invoices'];
    }

    public function test_paid_in_bukku_uses_the_finance_only_bill_permission(): void
    {
        $holders = collect(PermissionCatalogue::roles())->filter(fn (array $p): bool => in_array(SupplierBillPaymentService::PERMISSION, $p, true))->keys()->sort()->values()->all();
        $this->assertSame(['finance_officer'], $holders);
    }

    public function test_terms_are_saved_with_a_version_and_audited_by_field_name_only(): void
    {
        $f = $this->received(null);
        $supplier = $f['supplier']->refresh();
        $version = $supplier->lock_version;
        $this->setTerms($supplier, 30);
        $supplier->refresh();
        $this->assertSame([30, $version + 1], [(int) $supplier->getAttribute('payment_terms_days'), $supplier->lock_version]);
        $audit = DB::table('audit_logs')->where('event', 'inventory.supplier.updated')->orderByDesc('id')->first();
        $this->assertSame(['changed_fields' => ['payment_terms_days'], 'lock_version' => $version + 1], json_decode((string) $audit->metadata, true));
        $this->assertStringNotContainsString('30', (string) $audit->metadata);

        // Blank means not set; out-of-range and unknown fields are refused; a stale version is refused.
        $patch = fn (array $fields, ?int $lock = null) => $this->actingAs($this->staff('finance_officer'))->patch(route('supplier-settings.update', $supplier),
            ['expected_branch_id' => $this->branch->id, 'idempotency_key' => (string) Str::uuid(), 'lock_version' => $lock ?? $supplier->refresh()->lock_version, 'fields' => $fields]);
        $patch(['payment_terms_days' => 366])->assertSessionHasErrors('fields.payment_terms_days');
        $patch(['payment_terms_days' => 30, 'name' => 'Renamed'])->assertSessionHasErrors('fields');
        $patch(['payment_terms_days' => 14], 1)->assertSessionHasErrors('supplier');
        $patch(['payment_terms_days' => null])->assertSessionHasNoErrors();
        $this->assertNull($supplier->refresh()->getAttribute('payment_terms_days'));

        // The settings page alone is not enough: a Panel Officer manages catalogue settings but not suppliers.
        $this->actingAs($this->staff('panel_officer'))->patch(route('supplier-settings.update', $supplier), ['expected_branch_id' => $this->branch->id,
            'idempotency_key' => (string) Str::uuid(), 'lock_version' => $supplier->lock_version, 'fields' => ['payment_terms_days' => 7]])->assertForbidden();
        $index = $this->actingAs($this->staff('finance_officer'))->get(route('supplier-settings.index'))->assertOk()->viewData('page')['props'];
        $this->assertTrue($index['canEditTerms']);
        $this->assertArrayHasKey('paymentTermsDays', $index['suppliers'][0]);
    }

    public function test_the_due_date_is_frozen_when_the_bill_is_recorded(): void
    {
        $f = $this->received(30);
        $date = $this->today()->subDays(10)->toDateString();
        $id = $this->record($f, $date);
        $this->assertSame([30, $this->today()->subDays(10)->addDays(30)->toDateString()], [(int) $this->row($id)->payment_terms_days, substr((string) $this->row($id)->due_date, 0, 10)]);

        // A later change to the supplier's terms never moves a bill already recorded.
        $this->setTerms($f['supplier'], 60);
        $this->assertSame(30, (int) $this->row($id)->payment_terms_days);
        $row = collect($this->props($this->staff('finance_officer'), ['tab' => 'matched'])['invoices']['rows'])->firstWhere('publicId', $id);
        $this->assertSame([30, ['state' => 'due', 'days' => 20]], [$row['termsDays'], $row['due']]);

        // No terms: no due date, "Terms not set".
        $g = $this->received(null);
        $other = $this->record($g, $date);
        $this->assertNull($this->row($other)->due_date);
        $row = collect($this->props($this->staff('finance_officer'), ['tab' => 'matched'])['invoices']['rows'])->firstWhere('publicId', $other);
        $this->assertSame([null, null, 'not_set'], [$row['termsDays'], $row['dueDate'], $row['due']['state']]);
    }

    public function test_finance_marks_a_matched_bill_paid_and_undoes_a_wrong_tick_keeping_both_records(): void
    {
        $f = $this->received(7);
        $id = $this->record($f, $this->today()->subDays(3)->toDateString());
        $finance = $this->staff('finance_officer');

        // Only Finance: the Account Assistant, the Director and a CA Supervisor are refused.
        foreach (['account_assistant', 'director', 'ca_supervisor'] as $role) {
            $this->assertThrows(fn () => $this->pay($this->staff($role), $id), AuthorizationException::class);
            $this->actingAs($this->staff($role))->post(route('inventory.supplier-invoices.paid', $id), ['expected_branch_id' => $this->branch->id,
                'idempotency_key' => (string) Str::uuid(), 'paid_on' => $this->today()->toDateString()])->assertForbidden();
        }
        // Date rules: not in the future, not before the invoice date.
        $this->assertThrows(fn () => $this->pay($finance, $id, ['paid_on' => $this->today()->addDay()->toDateString()]), ValidationException::class, 'future');
        $this->assertThrows(fn () => $this->pay($finance, $id, ['paid_on' => $this->today()->subDays(4)->toDateString()]), ValidationException::class, 'before the invoice date');

        $key = (string) Str::uuid();
        $payment = $this->pay($finance, $id, ['idempotency_key' => $key]);
        // The same press again returns the same record; a second tick with another key is refused.
        $this->assertSame($payment, $this->pay($finance, $id, ['idempotency_key' => $key]));
        $this->assertThrows(fn () => $this->pay($finance, $id, ['idempotency_key' => $key, 'reference' => 'OTHER']), ValidationException::class, 'already used');
        $this->assertThrows(fn () => $this->pay($this->staff('finance_officer'), $id), ValidationException::class, 'already marked paid');
        $audit = DB::table('audit_logs')->where('event', 'inventory.supplier_invoice.paid_in_bukku')->sole();
        $this->assertStringNotContainsString('BUKKU-PV-001', (string) $audit->metadata);

        $row = collect($this->props($finance, ['pay' => 'paid'])['invoices']['rows'])->firstWhere('publicId', $id);
        $this->assertSame(['paid', 'BUKKU-PV-001'], [$row['due']['state'], $row['payment']['reference']]);
        // Owner, 3 Dec 2026: the Bukku reference is for the people who work in Bukku (Finance Officer and Account
        // Assistant); the Director's read-only view shows the date paid but not the reference.
        $assistant = collect($this->props($this->staff('account_assistant'), ['pay' => 'paid'])['invoices']['rows'])->firstWhere('publicId', $id);
        $this->assertSame('BUKKU-PV-001', $assistant['payment']['reference']);
        $director = collect($this->props($this->staff('director'), ['pay' => 'paid'])['invoices']['rows'])->firstWhere('publicId', $id);
        $this->assertSame([$row['payment']['paidOn'], null], [$director['payment']['paidOn'], $director['payment']['reference']]);

        // Undo: a reason is required, Other needs a note, and the record is kept with its encrypted note.
        $undo = fn (array $extra) => app(SupplierBillPaymentService::class)->undo($this->as($finance), $payment, ['expected_branch_id' => $this->branch->id,
            'idempotency_key' => (string) Str::uuid(), 'lock_version' => 1, ...$extra]);
        $this->assertThrows(fn () => $undo([]), ValidationException::class);
        $this->assertThrows(fn () => $undo(['reason' => 'other']), ValidationException::class, 'note');
        $undoKey = (string) Str::uuid();
        $undo(['reason' => 'other', 'note' => 'Paid the wrong supplier in Bukku', 'idempotency_key' => $undoKey]);
        // The same press again is quiet; the same form with another reason is refused.
        $undo(['reason' => 'other', 'note' => 'Paid the wrong supplier in Bukku', 'idempotency_key' => $undoKey, 'lock_version' => 1]);
        $this->assertThrows(fn () => $undo(['reason' => 'ticked_by_mistake', 'idempotency_key' => $undoKey]), ValidationException::class, 'already used');
        $record = DB::table('inventory_supplier_invoice_payments')->where('public_id', $payment)->sole();
        $this->assertSame(['other', 2, 'Paid the wrong supplier in Bukku'], [$record->undo_reason, (int) $record->lock_version, Crypt::decryptString((string) $record->undo_note)]);
        $this->assertStringNotContainsString('wrong supplier', (string) DB::table('audit_logs')->where('event', 'inventory.supplier_invoice.payment_undone')->sole()->metadata);
        $this->assertThrows(fn () => $undo(['reason' => 'ticked_by_mistake']), ValidationException::class, 'changed');

        // Unpaid again, with the history line; it can be ticked paid again and both rows stay.
        $row = collect($this->props($finance, ['pay' => 'unpaid'])['invoices']['rows'])->firstWhere('publicId', $id);
        $this->assertSame(['due', 1, 'other'], [$row['due']['state'], count($row['paymentHistory']), $row['paymentHistory'][0]['reason']]);
        $this->pay($finance, $id);
        $this->assertSame(2, DB::table('inventory_supplier_invoice_payments')->where('supplier_invoice_id', $this->row($id)->id)->count());
    }

    public function test_the_due_line_turns_overdue_at_the_branch_local_midnight(): void
    {
        $f = $this->received(5);
        $id = $this->record($f, $this->today()->subDays(5)->toDateString());
        $state = fn () => collect($this->props($this->staff('finance_officer'), ['tab' => 'matched'])['invoices']['rows'])->firstWhere('publicId', $id)['due'];
        $this->assertSame(['state' => 'due', 'days' => 0], $state());
        // 23:59 in Kuala Lumpur is still the due date; one minute later (16:00 UTC) it is overdue by one day.
        $this->travelTo($this->today()->setTime(23, 59));
        $this->assertSame(['state' => 'due', 'days' => 0], $state());
        $this->travelTo($this->today()->addDay()->setTime(0, 0, 30));
        $this->assertSame(['state' => 'overdue', 'days' => 1], $state());
    }

    public function test_only_matched_or_accepted_bills_are_paid_and_the_filters_count_them(): void
    {
        $f = $this->received(10);
        // Three units billed for two received: waiting for a decision, not payable yet.
        $waiting = $this->record($f, $this->today()->subDays(20)->toDateString(), '3', '2.50');
        $this->assertThrows(fn () => $this->pay($this->staff('finance_officer'), $waiting), ValidationException::class, 'matched or accepted');
        app(SupplierInvoiceService::class)->decide($this->staff('finance_officer'), $waiting, 'accepted', ['expected_branch_id' => $this->branch->id, 'lock_version' => 1, 'reason' => 'credit_note_expected']);

        $g = $this->received(10);
        $soon = $this->record($g, $this->today()->subDays(8)->toDateString());
        $h = $this->received(10);
        $paid = $this->record($h, $this->today()->subDays(1)->toDateString());
        $this->pay($this->staff('finance_officer'), $paid);

        $props = $this->props($this->staff('finance_officer'), ['pay' => 'unpaid']);
        $this->assertSame(['all' => 3, 'unpaid' => 2, 'overdue' => 1, 'paid' => 1], $props['payCounts']);
        // Overdue first, then due soonest.
        $this->assertSame([$waiting, $soon], array_column($props['invoices']['rows'], 'publicId'));
        $this->assertSame([['state' => 'overdue', 'days' => 10], ['state' => 'due', 'days' => 2]], array_column($props['invoices']['rows'], 'due'));
        $this->assertSame([$waiting], array_column($this->props($this->staff('finance_officer'), ['pay' => 'overdue'])['invoices']['rows'], 'publicId'));
        // Not Finance: the list shows the due line but no paid control.
        $this->assertFalse($this->props($this->staff('director'), ['pay' => 'paid'])['canPay']);
        $this->assertTrue($props['canPay']);
    }

    public function test_supplier_bills_download_as_csv_for_finance_and_the_account_assistant_only(): void
    {
        // CSV downloads, first batch (owner, 15 Dec 2026): the bills of the list on screen, for Bukku and follow-up.
        $f = $this->received(10);
        $paid = $this->record($f, $this->today()->subDays(1)->toDateString());
        $this->pay($this->staff('finance_officer'), $paid);
        $number = (string) $this->row($paid)->invoice_number;

        $finance = $this->staff('finance_officer');
        $this->assertTrue($this->props($finance)['canDownload']);
        $csv = $this->actingAs($this->as($finance))->get(route('inventory.supplier-invoices.download', ['pay' => 'paid']))->assertOk()
            ->assertHeaderContains('Cache-Control', 'no-store')->getContent();
        $this->assertStringContainsString('"Bill number","Bill date",Supplier,"PO number",Status,"Total (RM)","Terms (days)","Due date",Payment', $csv);
        $this->assertStringContainsString($number, $csv);
        $this->assertStringContainsString('2.50,10,', $csv);
        $this->assertStringContainsString('"Paid in Bukku"', $csv);
        $this->assertStringContainsString('BUKKU-PV-001', $csv);
        $audit = DB::table('audit_logs')->where('event', 'inventory.supplier_invoices.exported')->sole();
        $this->assertSame(['row_count' => 1, 'tab' => 'waiting', 'pay' => 'paid'], json_decode((string) $audit->metadata, true));

        $this->actingAs($this->staff('account_assistant'))->get(route('inventory.supplier-invoices.download', ['pay' => 'paid']))->assertOk();
        $director = $this->staff('director');
        $this->assertFalse($this->props($director)['canDownload']);
        $this->actingAs($director)->get(route('inventory.supplier-invoices.download'))->assertForbidden();
    }

    public function test_postgresql_keeps_terms_frozen_and_payment_records_append_only(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL rules.');
        }
        $f = $this->received(30);
        $id = $this->record($f, $this->today()->subDays(2)->toDateString());
        $this->pay($this->staff('finance_officer'), $id);
        $invoice = $this->row($id);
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
        $attempt(fn () => DB::table('inventory_supplier_invoices')->where('id', $invoice->id)->update(['payment_terms_days' => 60, 'due_date' => $this->today()->addDays(58)->toDateString()]), 'decided, once');
        $attempt(fn () => DB::table('inventory_supplier_invoice_payments')->where('supplier_invoice_id', $invoice->id)->delete(), 'are kept');
        $attempt(fn () => DB::table('inventory_supplier_invoice_payments')->where('supplier_invoice_id', $invoice->id)->update(['reference' => 'CHANGED']), 'only undone, once');
        $attempt(fn () => DB::table('inventory_supplier_invoice_payments')->insert(['public_id' => (string) Str::uuid(), 'organisation_id' => $invoice->organisation_id, 'branch_id' => $invoice->branch_id,
            'supplier_invoice_id' => $invoice->id, 'paid_on' => $this->today()->toDateString(), 'recorded_by_user_id' => $invoice->recorded_by_user_id, 'recorded_at' => now(),
            'idempotency_key' => (string) Str::uuid(), 'request_hash' => str_repeat('a', 64), 'lock_version' => 1]), 'supplier_invoice_payments_one_live');
        $attempt(fn () => DB::table('inventory_supplier_invoice_payments')->insert(['public_id' => (string) Str::uuid(), 'organisation_id' => $invoice->organisation_id, 'branch_id' => $invoice->branch_id,
            'supplier_invoice_id' => $invoice->id, 'paid_on' => $this->today()->subDays(5)->toDateString(), 'recorded_by_user_id' => $invoice->recorded_by_user_id, 'recorded_at' => now(),
            'idempotency_key' => (string) Str::uuid(), 'request_hash' => str_repeat('a', 64), 'lock_version' => 1]), 'on or after its invoice date');

        // A bill's frozen terms must be its supplier's terms when it is recorded.
        $copy = (array) $invoice;
        unset($copy['id']);
        $attempt(fn () => DB::table('inventory_supplier_invoices')->insert([...$copy, 'public_id' => (string) Str::uuid(), 'idempotency_key' => (string) Str::uuid(), 'status' => 'matched',
            'invoice_key' => 'X-'.Str::upper(Str::random(6)), 'invoice_number' => 'X-'.Str::upper(Str::random(6)), 'payment_terms_days' => 45, 'due_date' => $this->today()->addDays(43)->toDateString()]), 'freezes its supplier');
    }
}
