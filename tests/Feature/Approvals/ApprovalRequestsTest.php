<?php

namespace Tests\Feature\Approvals;

use App\Domain\Access\BranchAccessService;
use App\Domain\Approvals\ApprovalInbox;
use App\Domain\Approvals\ApprovalSource;
use App\Domain\Approvals\ApprovalSources;
use App\Domain\Approvals\ListsRequests;
use App\Domain\Organisation\Inventory\Models\InventoryLocation;
use App\Domain\Organisation\Inventory\Models\PurchaseOrder;
use App\Domain\Organisation\Inventory\Models\StockMovement;
use App\Domain\Organisation\Inventory\Models\StockRequest;
use App\Domain\Organisation\Inventory\Services\GovernedStockService;
use App\Domain\Organisation\Inventory\Services\ProcurementService;
use App\Domain\Organisation\Inventory\Services\StockRequestService;
use App\Domain\Organisation\Inventory\Services\SupplierInvoiceService;
use App\Domain\Visit\Billing\PanelMedicines\PanelMedicineListService;
use App\Domain\Visit\Models\Panel;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Visit\VisitTestCase;
use Tests\Support\GovernedStockFixture;
use Tests\Support\TransferShortageFixture;
use Tests\Support\VerifiedReceivingFixture;

/** The Approvals page, design A (owner, 31 Dec 2026): the list is the number, and each row carries what its own route needs. */
final class ApprovalRequestsTest extends VisitTestCase
{
    private function stockActor(string $role): User
    {
        $actor = (new GovernedStockFixture($this->branch))->actor($role);
        app(BranchAccessService::class)->select($actor, $this->branch);

        return $actor;
    }

    private function writeOff(): User
    {
        $f = (new GovernedStockFixture($this->branch))->build();
        app(BranchAccessService::class)->select($f['proposer'], $this->branch);
        app(GovernedStockService::class)->propose($f['proposer'], 'writeoff', ['expected_branch_id' => $this->branch->id, 'lock_version' => 0, 'retry_key' => (string) Str::uuid(),
            'balance_id' => $f['balance']->id, 'balance_version' => DB::table('inventory_stock_balances')->where('id', $f['balance']->id)->value('lock_version'),
            'unit' => 'unit', 'quantity' => '1.000', 'reason' => 'damaged', 'disposal_reference' => 'SYN-DISPOSAL']);

        return $f['proposer'];
    }

    /** @return list<array<string, mixed>> what the page sends this person */
    private function listed(User $actor): array
    {
        return $this->actingAs($actor)->get(route('approvals.index'))->assertOk()->viewData('page')['props']['requests'];
    }

    /**
     * @param  array<string, mixed>  $act
     * @param  array<string, mixed>  $answers
     * @return array<string, mixed>
     */
    private function body(array $act, array $answers = []): array
    {
        return [...$act['body'], ...$answers, ...($act['key'] === null ? [] : [$act['key'] => (string) Str::uuid()])];
    }

    /** @param array<string, mixed> $answers */
    private function decide(User $actor, string $type, string $side, array $answers = []): void
    {
        app(BranchAccessService::class)->select($actor, $this->branch);
        $row = collect($this->listed($actor))->firstWhere('type', $type);
        $this->assertNotNull($row, $type.' is not listed');
        $this->withHeader('X-Return-To', 'approvals')->post($row[$side]['url'], $this->body($row[$side], $answers))
            ->assertRedirect(route('approvals.index'))->assertSessionHasNoErrors();
        $this->assertNotContains($row['id'], array_column($this->listed($actor), 'id'));
    }

    public function test_every_approval_source_lists_its_requests(): void
    {
        foreach (app(ApprovalSources::class)->all() as $source) {
            if ($source->kind() === ApprovalSource::APPROVAL) {
                $this->assertInstanceOf(ListsRequests::class, $source, $source->key());
            }
        }
    }

    public function test_a_write_off_is_approved_from_the_page_and_the_person_comes_back_to_it(): void
    {
        $proposer = $this->writeOff();
        $finance = $this->stockActor('finance_officer');
        $this->assertNotContains('Write-off', array_column(app(ApprovalInbox::class)->requests($proposer), 'type'), 'nobody approves their own');

        $rows = $this->listed($finance);
        $this->assertCount(app(ApprovalInbox::class)->summary($finance)['total'], $rows);
        $row = collect($rows)->firstWhere('area', 'Stock');
        $this->assertNotNull($row);

        $this->withHeader('X-Return-To', 'approvals')->post($row['approve']['url'], $this->body($row['approve']))
            ->assertRedirect(route('approvals.index'))->assertSessionHasNoErrors();
        $this->assertNotContains($row['id'], array_column($this->listed($finance), 'id'));
        $this->assertDatabaseHas('inventory_governed_actions', ['actor_user_id' => $finance->id, 'action' => 'approved']);
    }

    public function test_a_refusal_comes_back_with_its_reason_and_without_the_header_nothing_changes(): void
    {
        $this->writeOff();
        $finance = $this->stockActor('finance_officer');
        $row = collect($this->listed($finance))->firstWhere('area', 'Stock');
        $stale = $this->body($row['approve']);
        $stale['lock_version'] = 99;
        $this->withHeader('X-Return-To', 'approvals')->post($row['approve']['url'], $stale)->assertRedirect(route('approvals.index'))->assertSessionHasErrors();
        $this->flushHeaders();
        $response = $this->post($row['approve']['url'], $this->body($row['approve']))->assertSessionHasNoErrors();
        $this->assertNotSame(route('approvals.index'), $response->headers->get('Location'));
    }

    public function test_a_purchase_order_is_sent_back_and_then_approved(): void
    {
        $f = (new VerifiedReceivingFixture($this->branch))->build('10.000');
        $service = app(ProcurementService::class);
        app(BranchAccessService::class)->select($f['finance'], $this->branch);
        $order = $service->create($f['finance'], ['expected_branch_id' => $this->branch->id, 'supplier_public_id' => $f['supplier']->public_id, 'destination_location_public_id' => $f['location']->public_id,
            'lines' => [['sku_public_id' => $f['sku']->public_id, 'quantity' => '5.000', 'unit_cost_sen' => 125]]]);
        $submit = fn () => $service->submit($f['finance'], $order, ['expected_branch_id' => $this->branch->id, 'lock_version' => $order->refresh()->lock_version]);
        $submit();
        $this->decide($f['director'], 'Purchase order', 'reject', ['reason' => 'Order 3 boxes']);
        $this->assertSame([PurchaseOrder::STATUS_DRAFT, 'Order 3 boxes'], [$order->refresh()->status, $order->sent_back_reason]);
        $submit();
        $this->decide($f['director'], 'Purchase order', 'approve');
        $this->assertSame(PurchaseOrder::STATUS_APPROVED, $order->refresh()->status);
    }

    public function test_a_store_request_is_approved_or_rejected(): void
    {
        $a = (new GovernedStockFixture($this->branch))->build('20.000');
        $destination = new InventoryLocation;
        $destination->forceFill(['public_id' => (string) Str::uuid(), 'organisation_id' => $this->branch->organisation_id, 'branch_id' => $this->branch->id, 'code' => 'DEST-1', 'name' => 'Synthetic receiving dispensary', 'type' => 'dispensary', 'is_active' => true])->save();
        $requester = (new TransferShortageFixture($this->branch))->actor('ca');
        $ask = fn () => app(StockRequestService::class)->create($requester, ['expected_branch_id' => $this->branch->id, 'source_location_public_id' => $a['location']->public_id, 'destination_location_public_id' => $destination->public_id,
            'lines' => [['sku_public_id' => $a['sku']->public_id, 'quantity' => '5.000']]]);
        $first = $ask();
        $this->decide($a['proposer'], 'Store request', 'reject', ['reason' => 'Not needed']);
        $this->assertSame(StockRequest::STATUS_REJECTED, $first->refresh()->status);
        $second = $ask();
        $this->decide($a['proposer'], 'Store request', 'approve');
        $this->assertSame(StockRequest::STATUS_APPROVED, $second->refresh()->status);
    }

    public function test_an_item_cost_is_accepted(): void
    {
        $f = (new GovernedStockFixture($this->branch))->build();
        $movement = StockMovement::query()->where('inventory_batch_id', $f['batch']->id)->sole();
        $finance = $this->stockActor('finance_officer');
        $this->actingAs($finance)->post(route('inventory.hand-costs.store'), ['expected_branch_id' => $this->branch->id, 'movement_public_id' => $movement->public_id, 'lock_version' => 0,
            'idempotency_key' => (string) Str::uuid(), 'cost_total_sen' => 500, 'reason_code' => 'supplier_invoice_found', 'reference' => 'SYN-HAND'])->assertSessionHasNoErrors();
        $this->decide($this->stockActor('director'), 'Item cost', 'approve');
        $this->assertSame('accepted', DB::table('inventory_hand_costs')->value('status'));
    }

    public function test_a_supplier_bill_that_differs_is_accepted_with_a_reason(): void
    {
        $f = (new VerifiedReceivingFixture($this->branch))->build('2.000');
        app(BranchAccessService::class)->select($f['receiver'], $this->branch);
        app(ProcurementService::class)->receive($f['receiver'], $f['order'], $f['payload']);
        $line = $f['order']->lines()->orderBy('id')->firstOrFail();
        $id = app(SupplierInvoiceService::class)->record($this->stockActor('account_assistant'), ['expected_branch_id' => $this->branch->id, 'idempotency_key' => (string) Str::uuid(), 'purchase_order_public_id' => $f['order']->public_id,
            'invoice_number' => 'INV-SYN-1', 'invoice_date' => now()->setTimezone($this->branch->timezone)->toDateString(), 'lines' => [['line_public_id' => $line->public_id, 'quantity' => '2', 'total' => '9.00']]]);
        $this->decide($f['finance'], 'Supplier bill', 'approve', ['reason' => 'rounding']);
        $this->assertSame('accepted', DB::table('inventory_supplier_invoices')->where('public_id', $id)->value('status'));
    }

    public function test_a_panel_medicine_list_is_approved_with_its_date(): void
    {
        $officer = $this->actor('panel_officer');
        $this->selectBranch($officer);
        $panel = Panel::factory()->create(['organisation_id' => $this->organisation->id, 'code' => 'SYN-MED', 'name' => 'Synthetic Panel']);
        $service = app(PanelMedicineListService::class);
        $list = $service->create($officer, ['expected_branch_id' => $this->branch->id, 'panel' => $panel->id, 'month' => '2026-11', 'idempotency_key' => (string) Str::uuid()]);
        $with = fn (array $extra = []): array => ['expected_branch_id' => $this->branch->id, 'lock_version' => $list->fresh()->lock_version, ...$extra];
        $service->upload($officer, $list, $with(['sheet' => 'pmcare_limits']), UploadedFile::fake()->createWithContent('limits.csv',
            "Code,Product name,Generic name,Unit,Max cost per unit (RM),Qty limit ordinary chronic,Qty limit ordinary non-chronic,Qty limit VIP chronic,Qty limit VIP non-chronic,Supplement,Status\nSYN-001,Synthetic Paracetamol,,TAB,0.15,,,,,No,\n"));
        $service->submit($officer, $list, $with());
        $finance = $this->actor('finance_officer');
        $this->selectBranch($finance);
        $this->decide($finance, 'Panel list', 'approve', ['effective_from' => '2026-11-01']);
        $this->assertSame('approved', $list->fresh()->status);
    }

    public function test_a_doctor_sees_only_the_clinical_text_they_may_already_approve(): void
    {
        $doctor = $this->actor('resident_doctor');
        $this->selectBranch($doctor);
        $this->assertSame([], array_diff(array_column($this->listed($doctor), 'type'), ['Clinical text']));
        $assistant = $this->actor('ca');
        $this->selectBranch($assistant);
        $this->actingAs($assistant)->get(route('approvals.index'))->assertForbidden();
    }
}
