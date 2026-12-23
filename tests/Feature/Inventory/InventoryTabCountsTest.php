<?php

namespace Tests\Feature\Inventory;

use App\Domain\Organisation\Inventory\Models\InventoryLocation;
use App\Domain\Organisation\Inventory\Models\PurchaseOrder;
use App\Domain\Organisation\Inventory\Models\StockRequest;
use App\Domain\Organisation\Inventory\Services\InventoryNumbers;
use App\Domain\Organisation\Inventory\Services\InventoryReferenceAdministrationService;
use App\Domain\Organisation\Inventory\Services\InventoryTabCounts;
use App\Domain\Organisation\Inventory\Services\SupplierAdministrationService;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Visit\VisitTestCase;

/**
 * Run-test fixes (owner, 21 Dec 2026): the prototype's blue work numbers on Inventory tabs. A number only counts work this
 * person may do at the active branch: never an order they raised, never another branch's requests. Synthetic rows only.
 */
class InventoryTabCountsTest extends VisitTestCase
{
    private function location(User $actor, Branch $branch, string $code): InventoryLocation
    {
        return app(InventoryReferenceAdministrationService::class)->createLocation($actor, $branch, null, ['code' => $code, 'name' => 'Synthetic '.$code, 'type' => InventoryLocation::TYPE_BRANCH_STORE]);
    }

    private function order(User $by, InventoryLocation $to, int $supplierId, string $status, int $i): void
    {
        DB::table('inventory_purchase_orders')->insert([
            'public_id' => (string) Str::uuid(), 'organisation_id' => $this->organisation->id, 'supplier_id' => $supplierId,
            'destination_location_id' => $to->id, 'order_number' => 'PO-TAB-'.$i, 'created_by_user_id' => $by->id,
            'submitted_by_user_id' => $status === PurchaseOrder::STATUS_DRAFT ? null : $by->id, 'status' => $status, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function request(User $by, InventoryLocation $source, InventoryLocation $destination, string $status): void
    {
        DB::table('inventory_stock_requests')->insert([
            'public_id' => (string) Str::uuid(), 'organisation_id' => $this->organisation->id, 'requesting_branch_id' => $this->branch->id,
            'source_location_id' => $source->id, 'destination_location_id' => $destination->id, 'request_number' => 'SR-TAB-'.Str::upper(Str::random(8)),
            'requested_by_user_id' => $by->id, 'requested_at' => now()->utc(), 'status' => $status, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_orders_count_for_the_approver_only_when_someone_else_raised_them(): void
    {
        $supervisor = $this->actor('ca_supervisor');
        $this->selectBranch($supervisor);
        $here = $this->location($supervisor, $this->branch, 'TAB-HERE');
        $finance = $this->actor('finance_officer');
        $other = Branch::query()->where('organisation_id', $this->organisation->id)->where('code', '!=', $this->branch->code)->firstOrFail();
        $otherSupervisor = $this->actor('ca_supervisor', $other);
        $this->selectBranch($otherSupervisor, $other);
        $away = $this->location($otherSupervisor, $other, 'TAB-AWAY');
        $this->selectBranch($finance);
        $supplier = app(SupplierAdministrationService::class)->create($finance, ['code' => 'SYN-TAB', 'name' => 'Synthetic Tab Supplier', 'contact_name' => 'Synthetic Contact', 'business_email' => 'tab@supplier.test', 'business_phone' => '+60 3 5555 0102']);

        $this->order($finance, $here, $supplier->id, PurchaseOrder::STATUS_SUBMITTED, 1);
        $director = $this->actor('director');
        $this->selectBranch($director);
        $this->order($director, $here, $supplier->id, PurchaseOrder::STATUS_SUBMITTED, 2);
        $this->order($finance, $away, $supplier->id, PurchaseOrder::STATUS_SUBMITTED, 3);

        $counts = app(InventoryTabCounts::class)->for($director);
        $this->assertSame(1, $counts['orders'] ?? 0, 'the order the Director raised and the other branch order do not count');
        $this->assertSame(1, app(InventoryTabCounts::class)->for($finance)['orders'] ?? 0, 'the Finance Officer sees the Director\'s order, not their own');
    }

    public function test_running_numbers_follow_the_month_series_and_skip_old_random_numbers(): void
    {
        $supervisor = $this->actor('ca_supervisor');
        $this->selectBranch($supervisor);
        $here = $this->location($supervisor, $this->branch, 'TAB-NUM');
        $finance = $this->actor('finance_officer');
        $this->selectBranch($finance);
        $supplier = app(SupplierAdministrationService::class)->create($finance, ['code' => 'SYN-NUM', 'name' => 'Synthetic Number Supplier', 'contact_name' => 'Synthetic Contact', 'business_email' => 'num@supplier.test', 'business_phone' => '+60 3 5555 0103']);
        $stem = 'PO-'.now('Asia/Kuala_Lumpur')->format('ym').'-';
        $this->order($finance, $here, $supplier->id, PurchaseOrder::STATUS_DRAFT, 1);
        DB::table('inventory_purchase_orders')->where('order_number', 'PO-TAB-1')->update(['order_number' => 'PO-202612-8QCECULB']);
        $this->assertSame($stem.'001', DB::transaction(fn (): string => InventoryNumbers::next('PO', $this->organisation->id)));
        $this->order($finance, $here, $supplier->id, PurchaseOrder::STATUS_DRAFT, 2);
        DB::table('inventory_purchase_orders')->where('order_number', 'PO-TAB-2')->update(['order_number' => $stem.'009']);
        $this->assertSame($stem.'010', DB::transaction(fn (): string => InventoryNumbers::next('PO', $this->organisation->id)));
        $this->assertSame('SUP-001', DB::transaction(fn (): string => InventoryNumbers::nextSupplierCode($this->organisation->id)));
    }

    public function test_stock_requests_count_at_the_right_end_and_the_page_carries_the_numbers(): void
    {
        $supervisor = $this->actor('ca_supervisor');
        $this->selectBranch($supervisor);
        $source = $this->location($supervisor, $this->branch, 'TAB-SRC');
        $destination = $this->location($supervisor, $this->branch, 'TAB-DST');
        $this->request($supervisor, $source, $destination, StockRequest::STATUS_DISPATCHED);
        $this->request($supervisor, $source, $destination, StockRequest::STATUS_DISPATCHED);

        $counts = app(InventoryTabCounts::class)->for($supervisor);
        $this->assertSame(2, $counts['transfer'] ?? 0);
        $this->assertArrayNotHasKey('orders', $counts, 'nothing waiting is left out');

        $this->get('/inventory/reorder-levels')->assertOk()->assertInertia(fn ($page) => $page->where('inventoryCounts.transfer', 2));
    }

    public function test_people_without_inventory_get_nothing_and_other_pages_carry_no_numbers(): void
    {
        $marketing = $this->actor('marketing');
        $this->selectBranch($marketing);
        $this->assertSame([], app(InventoryTabCounts::class)->for($marketing));

        $this->selectBranch($this->actor('ca_supervisor'));
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($page) => $page->where('inventoryCounts', null));
    }
}
