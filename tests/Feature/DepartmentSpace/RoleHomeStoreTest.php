<?php

namespace Tests\Feature\DepartmentSpace;

use App\Domain\DepartmentSpace\RoleHomeStore;
use App\Domain\Organisation\Inventory\Models\InventoryLocation;
use App\Domain\Organisation\Inventory\Models\PurchaseOrder;
use App\Domain\Organisation\Inventory\Models\StockRequest;
use App\Domain\Organisation\Inventory\Services\InventoryReferenceAdministrationService;
use App\Domain\Organisation\Inventory\Services\SupplierAdministrationService;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Visit\VisitTestCase;

/**
 * Clean Look Store home: two counts (stock requests to prepare at this branch, purchase orders waiting for the Director), each behind its own
 * existing permission, and never another branch's requests. Fixtures are synthetic rows written directly.
 */
class RoleHomeStoreTest extends VisitTestCase
{
    private function location(User $actor, Branch $branch, string $code): InventoryLocation
    {
        return app(InventoryReferenceAdministrationService::class)->createLocation($actor, $branch, null, ['code' => $code, 'name' => 'Synthetic '.$code, 'type' => InventoryLocation::TYPE_BRANCH_STORE]);
    }

    private function request(User $by, InventoryLocation $source, InventoryLocation $destination, string $status, Branch $requesting): void
    {
        DB::table('inventory_stock_requests')->insert([
            'public_id' => (string) Str::uuid(), 'organisation_id' => $this->organisation->id, 'requesting_branch_id' => $requesting->id,
            'source_location_id' => $source->id, 'destination_location_id' => $destination->id, 'request_number' => 'SR-TEST-'.Str::upper(Str::random(8)),
            'requested_by_user_id' => $by->id, 'requested_at' => now()->utc(), 'status' => $status, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_requests_count_only_approved_ones_whose_source_is_this_branch_and_orders_count_submitted(): void
    {
        $supervisor = $this->actor('ca_supervisor');
        $this->selectBranch($supervisor);
        $other = Branch::query()->where('organisation_id', $this->organisation->id)->where('code', '!=', 'CHERAS')->firstOrFail();
        $here = $this->location($supervisor, $this->branch, 'STORE-HERE');
        $dest = $this->location($supervisor, $this->branch, 'DEST-HERE');
        $otherSupervisor = $this->actor('ca_supervisor', $other);
        $this->selectBranch($otherSupervisor, $other);
        $away = $this->location($otherSupervisor, $other, 'STORE-AWAY');

        $this->request($supervisor, $here, $dest, StockRequest::STATUS_APPROVED, $this->branch);
        $this->request($supervisor, $here, $dest, StockRequest::STATUS_APPROVED, $this->branch);
        $this->request($supervisor, $here, $dest, StockRequest::STATUS_REQUESTED, $this->branch);
        $this->request($otherSupervisor, $away, $dest, StockRequest::STATUS_APPROVED, $other);

        $finance = $this->actor('finance_officer');
        $this->selectBranch($finance);
        $supplier = app(SupplierAdministrationService::class)->create($finance, ['code' => 'SYN-STORE', 'name' => 'Synthetic Store Supplier', 'contact_name' => 'Synthetic Contact', 'business_email' => 'store@supplier.test', 'business_phone' => '+60 3 5555 0101']);
        foreach ([PurchaseOrder::STATUS_SUBMITTED, PurchaseOrder::STATUS_DRAFT] as $i => $status) {
            DB::table('inventory_purchase_orders')->insert([
                'public_id' => (string) Str::uuid(), 'organisation_id' => $this->organisation->id, 'supplier_id' => $supplier->id,
                'destination_location_id' => $here->id, 'order_number' => 'PO-TEST-'.$i, 'created_by_user_id' => $finance->id, 'status' => $status,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $store = $this->actor('store_admin');
        $this->selectBranch($store);
        $home = app(RoleHomeStore::class)->for($store);
        $this->assertSame($this->branch->name, $home['branchName']);
        $this->assertSame(2, $home['requests']['count'], 'only approved requests whose source is this branch');
        $this->assertSame(1, $home['orders']['count'], 'only submitted orders');
    }

    public function test_each_count_stands_behind_its_own_permission_and_others_get_nothing(): void
    {
        foreach (['marketing', 'panel_officer', 'queue_display', 'resident_doctor'] as $role) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);
            $this->assertNull(app(RoleHomeStore::class)->for($actor), $role.' has no store counts');
        }
        $branchManager = $this->actor('branch_manager');
        $this->selectBranch($branchManager);
        $this->assertNull(app(RoleHomeStore::class)->for($branchManager), 'inventory view alone is not store work');
    }

    public function test_my_day_carries_the_store_card_for_the_store_admin_only(): void
    {
        $this->selectBranch($this->actor('store_admin'));
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p->has('storeHome.requests.count')->has('storeHome.orders.count'));
        $this->selectBranch($this->actor('ca'));
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p->where('storeHome', null));
    }
}
