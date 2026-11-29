<?php

namespace Tests\Feature\DepartmentSpace;

use App\Domain\DepartmentSpace\RoleHomeHr;
use App\Domain\DepartmentSpace\RoleHomeSupplierBills;
use App\Domain\DepartmentSpace\RoleHomeTotals;
use App\Domain\Organisation\Inventory\Models\InventoryLocation;
use App\Domain\Organisation\Inventory\Services\InventoryReferenceAdministrationService;
use App\Domain\Organisation\Inventory\Services\SupplierAdministrationService;
use App\Domain\Organisation\Models\Branch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Visit\VisitTestCase;

/**
 * Clean Look homes for HR, the Administrator and the Account Assistant: each card stands behind the existing permission of its own page,
 * counts only, for the active branch (HR, supplier bills) or every active branch (clinic sales totals, behind the organisation Sales summary).
 */
class RoleHomeMoreTest extends VisitTestCase
{
    public function test_the_hr_manager_gets_roster_credentials_and_away_and_others_get_nothing(): void
    {
        $hr = $this->actor('hr_manager');
        $this->selectBranch($hr);
        $home = app(RoleHomeHr::class)->for($hr);
        $this->assertNotNull($home);
        $this->assertSame($this->branch->name, $home['branchName']);
        $this->assertSame(0, $home['credentialsDue']['count']);
        $this->assertSame(0, $home['awayToday']['count']);

        foreach (['ca', 'marketing', 'panel_officer', 'queue_display', 'resident_doctor'] as $role) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);
            $this->assertNull(app(RoleHomeHr::class)->for($actor), $role.' has no HR figures');
        }
    }

    public function test_clinic_totals_cover_every_active_branch_behind_the_sales_summary_permission(): void
    {
        $admin = $this->actor('administrator');
        $this->selectBranch($admin);
        $home = app(RoleHomeTotals::class)->for($admin);
        $this->assertNotNull($home);
        $this->assertSame(Branch::query()->where('organisation_id', $this->organisation->id)->where('is_active', true)->count(), count($home['branches']));
        $this->assertSame('RM 0.00', $home['total']);

        foreach (['ca', 'ca_supervisor', 'marketing', 'panel_officer', 'queue_display', 'resident_doctor', 'hr_manager'] as $role) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);
            $this->assertNull(app(RoleHomeTotals::class)->for($actor), $role.' has no organisation sales totals');
        }
    }

    public function test_supplier_bills_count_only_waiting_bills_of_this_branch(): void
    {
        $supervisor = $this->actor('ca_supervisor');
        $this->selectBranch($supervisor);
        $other = Branch::query()->where('organisation_id', $this->organisation->id)->where('code', '!=', 'CHERAS')->firstOrFail();
        $here = app(InventoryReferenceAdministrationService::class)->createLocation($supervisor, $this->branch, null, ['code' => 'BILL-HERE', 'name' => 'Synthetic BILL-HERE', 'type' => InventoryLocation::TYPE_BRANCH_STORE]);
        $otherSupervisor = $this->actor('ca_supervisor', $other);
        $this->selectBranch($otherSupervisor, $other);
        $away = app(InventoryReferenceAdministrationService::class)->createLocation($otherSupervisor, $other, null, ['code' => 'BILL-AWAY', 'name' => 'Synthetic BILL-AWAY', 'type' => InventoryLocation::TYPE_BRANCH_STORE]);
        $finance = $this->actor('finance_officer');
        $this->selectBranch($finance);
        $supplier = app(SupplierAdministrationService::class)->create($finance, ['code' => 'SYN-BILL', 'name' => 'Synthetic Bill Supplier', 'contact_name' => 'Synthetic Contact', 'business_email' => 'bill@supplier.test', 'business_phone' => '+60 3 5555 0101']);
        $order = fn (string $no, int $locationId): int => DB::table('inventory_purchase_orders')->insertGetId([
            'public_id' => (string) Str::uuid(), 'organisation_id' => $this->organisation->id, 'supplier_id' => $supplier->id, 'destination_location_id' => $locationId,
            'order_number' => 'PO-'.$no, 'created_by_user_id' => $finance->id, 'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $insert = fn (int $branchId, string $status, string $no) => DB::table('inventory_supplier_invoices')->insert([
            'public_id' => (string) Str::uuid(), 'organisation_id' => $this->organisation->id, 'branch_id' => $branchId, 'purchase_order_id' => $order($no, $branchId === $this->branch->id ? $here->id : $away->id), 'supplier_id' => $supplier->id,
            'invoice_number' => $no, 'invoice_key' => $no, 'invoice_date' => now()->toDateString(), 'lines_total_sen' => 1000, 'status' => $status,
            'recorded_by_user_id' => $finance->id, 'recorded_at' => now(), 'idempotency_key' => (string) Str::uuid(), 'request_hash' => hash('sha256', $no),
        ]);
        $insert($this->branch->id, 'waiting', 'INV-1');
        $insert($this->branch->id, 'waiting', 'INV-2');
        $insert($this->branch->id, 'matched', 'INV-3');
        $insert($other->id, 'waiting', 'INV-4');

        $assistant = $this->actor('account_assistant');
        $this->selectBranch($assistant);
        $home = app(RoleHomeSupplierBills::class)->for($assistant);
        $this->assertSame(2, $home['waiting'], 'only waiting bills of this branch');

        foreach (['marketing', 'panel_officer', 'queue_display', 'resident_doctor'] as $role) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);
            $this->assertNull(app(RoleHomeSupplierBills::class)->for($actor), $role.' records no supplier bills');
        }
    }

    public function test_my_day_carries_each_card_for_its_role(): void
    {
        $this->selectBranch($this->actor('hr_manager'));
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p->has('hrHome.roster')->where('totalsHome', null)->where('billsHome', null));
        $this->selectBranch($this->actor('administrator'));
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p->has('totalsHome.total')->where('hrHome', null));
        $this->selectBranch($this->actor('account_assistant'));
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p->has('billsHome.waiting'));
    }
}
