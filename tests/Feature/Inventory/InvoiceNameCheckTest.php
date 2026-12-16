<?php

namespace Tests\Feature\Inventory;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Services\InvoiceNameCheckService;
use App\Domain\Organisation\Inventory\Services\ProcurementService;
use App\Domain\Organisation\Inventory\Services\SupplierInvoiceService;
use App\Domain\Organisation\Inventory\Services\SupplierTermsService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Visit\VisitTestCase;
use Tests\Support\SupplierReturnFixture;
use Tests\Support\VerifiedReceivingFixture;

/** STK-65b (owner, 11 Dec 2026, answer 4): a name on a supplier invoice that is not saved waits for the supplier manager. */
final class InvoiceNameCheckTest extends VisitTestCase
{
    private function staff(string $role): User
    {
        $actor = (new SupplierReturnFixture($this->branch))->actor($role);
        app(BranchAccessService::class)->select($actor, $this->branch);

        return $actor;
    }

    /** A fully received order and its price list row, then an invoice recorded with the given typed name. */
    private function recorded(?string $typed, ?string $saved = null): array
    {
        $f = (new VerifiedReceivingFixture($this->branch))->build('2.000');
        app(BranchAccessService::class)->select($f['receiver'], $this->branch);
        app(ProcurementService::class)->receive($f['receiver'], $f['order'], $f['payload']);
        $f['term'] = app(SupplierTermsService::class)->create($this->staff('finance_officer'), ['expected_branch_id' => $this->branch->id, 'idempotency_key' => (string) Str::uuid(),
            'supplier_public_id' => $f['supplier']->public_id, 'sku_public_id' => $f['sku']->public_id, 'pack_description' => 'Box of 100', 'pack_quantity' => '100',
            'lead_time_days' => 7, 'is_preferred' => false, ...($saved === null ? [] : ['supplier_invoice_name' => $saved])]);
        $line = $f['order']->lines()->orderBy('id')->firstOrFail();
        $f['bill'] = app(SupplierInvoiceService::class)->record($this->staff('account_assistant'), ['expected_branch_id' => $this->branch->id,
            'idempotency_key' => (string) Str::uuid(), 'purchase_order_public_id' => $f['order']->public_id, 'invoice_number' => 'INV-'.Str::upper(Str::random(6)),
            'invoice_date' => CarbonImmutable::now($this->branch->timezone)->toDateString(),
            'lines' => [['line_public_id' => $line->public_id, 'quantity' => '2', 'total' => '2.50', ...($typed === null ? [] : ['invoice_name' => $typed])]]]);

        return $f;
    }

    private function resolve(User $actor, object $check, string $decision, array $extra = []): void
    {
        app(InvoiceNameCheckService::class)->resolve($actor, $check->public_id, $decision, ['expected_branch_id' => $this->branch->id,
            'lock_version' => $check->lock_version, 'idempotency_key' => (string) Str::uuid(), ...$extra]);
    }

    public function test_an_unknown_name_waits_once_and_a_known_or_blank_name_opens_nothing(): void
    {
        $f = $this->recorded('  PCM   500 TAB ');
        $check = DB::table('inventory_invoice_name_checks')->sole();
        $this->assertSame(['PCM 500 TAB', 'waiting', (int) $f['sku']->id], [$check->name, $check->status, (int) $check->suggested_sku_id]);
        $audit = (string) DB::table('audit_logs')->where('event', 'inventory.supplier_invoice.recorded')->latest('id')->value('metadata');
        $this->assertSame(1, json_decode($audit, true)['names_to_check']);
        $this->assertStringNotContainsString('PCM', $audit);

        $this->recorded(null);
        $this->recorded('Paracetamol', 'paracetamol');
        $this->assertSame(1, DB::table('inventory_invoice_name_checks')->count());
    }

    public function test_the_supplier_manager_saves_the_name_on_a_row_through_the_price_list_rules(): void
    {
        $f = $this->recorded('PCM 500 TAB');
        $check = DB::table('inventory_invoice_name_checks')->sole();
        $page = $this->actingAs($this->staff('finance_officer'))->get(route('inventory.supplier-terms'))->assertOk()->viewData('page')['props'];
        $this->assertSame('PCM 500 TAB', $page['nameChecks'][0]['name']);
        $this->assertTrue($page['nameChecks'][0]['rows'][0]['suggested']);
        $this->assertSame([], $this->actingAs($this->staff('account_assistant'))->get(route('inventory.supplier-terms'))->viewData('page')['props']['nameChecks']);

        $this->assertThrows(fn () => $this->resolve($this->staff('account_assistant'), $check, 'saved', ['term_public_id' => $f['term']->public_id]), \Throwable::class);
        $manager = $this->staff('finance_officer');
        $this->resolve($manager, $check, 'saved', ['term_public_id' => $f['term']->public_id]);
        $this->assertSame(['PCM 500 TAB', 2], [$f['term']->refresh()->supplier_invoice_name, $f['term']->lock_version]);
        $done = DB::table('inventory_invoice_name_checks')->sole();
        $this->assertSame(['saved', $manager->id, (int) $f['term']->id], [$done->status, (int) $done->resolved_by_user_id, (int) $done->resolved_term_id]);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'inventory.invoice_name_check.saved')->count());

        // A repeat of the same decision changes nothing; a different one is refused.
        $this->resolve($manager, $check, 'saved', ['term_public_id' => $f['term']->public_id]);
        $this->assertThrows(fn () => $this->resolve($manager, $check, 'dismissed'), ValidationException::class, 'already dealt with');
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'inventory.invoice_name_check.saved')->count());
    }

    public function test_a_row_of_another_supplier_is_refused_and_not_needed_closes_the_check(): void
    {
        $this->recorded('PCM 500 TAB');
        $other = $this->recorded(null);
        $check = DB::table('inventory_invoice_name_checks')->sole();
        $manager = $this->staff('finance_officer');
        $this->assertThrows(fn () => $this->resolve($manager, $check, 'saved', ['term_public_id' => $other['term']->public_id]), ValidationException::class, 'this supplier');
        $this->assertThrows(fn () => $this->resolve($manager, (object) [...(array) $check, 'lock_version' => 9], 'dismissed'), ValidationException::class, 'changed');

        $this->resolve($manager, $check, 'dismissed');
        $this->assertSame('dismissed', DB::table('inventory_invoice_name_checks')->value('status'));
        $this->assertNull($other['term']->refresh()->supplier_invoice_name);
    }
}
