<?php

namespace Tests\Feature\Inventory;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Models\InventoryLocation;
use App\Domain\Organisation\Inventory\Services\ProcurementService;
use App\Domain\Organisation\Inventory\Services\StockRequestService;
use App\Domain\Organisation\Inventory\Services\SupplierTermsService;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Illuminate\Support\Str;
use Tests\Feature\Visit\VisitTestCase;
use Tests\Support\GovernedStockFixture;
use Tests\Support\VerifiedReceivingFixture;

/**
 * CL3 stock part B: the Inventory operations panel shows who prepared, submitted and approved an order and who requested,
 * (names under the staff-visibility rule; transfers stay without names), and the order's estimated prices only to holders
 * of the cost permission. Read-only; synthetic data.
 */
final class InventoryOperationsPeopleTest extends VisitTestCase
{
    private function as(User $actor): User
    {
        app(BranchAccessService::class)->select($actor, $this->branch);

        return $actor;
    }

    /** @return array<string, mixed>|null the row with this public id in the panel's list, as the actor receives it */
    private function row(User $actor, string $list, string $publicId): ?array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->actingAs($this->as($actor))->get(route('inventory.index'))->assertOk()->viewData('page')['props']['operations'][$list];
        foreach ($rows as $row) {
            if ($row['publicId'] === $publicId) {
                return $row;
            }
        }

        return null;
    }

    public function test_an_order_lists_its_people_and_only_a_cost_holder_sees_its_estimate(): void
    {
        $f = (new VerifiedReceivingFixture($this->branch))->build('10.000');
        $this->assertTrue($f['director']->can(SupplierTermsService::COST_PERMISSION));
        // The fixture's receiver is now a Store Admin, who holds cost view; a CA Supervisor still never sees a price.
        $supervisor = (new VerifiedReceivingFixture($this->branch))->actor('ca_supervisor');
        $this->assertFalse($supervisor->can(SupplierTermsService::COST_PERMISSION));

        $order = $this->row($f['director'], 'purchaseOrders', $f['order']->public_id);
        $this->assertSame($f['finance']->name, $order['people']['prepared']['name']);
        $this->assertSame($f['finance']->name, $order['people']['submitted']['name']);
        $this->assertSame($f['director']->name, $order['people']['approved']['name']);
        $this->assertNotNull($order['people']['approved']['on']);
        // 10 units at 125 sen each: exact integer sen per unit, per line and in total.
        $this->assertSame(125, $order['lines'][0]['estimatedUnitSen']);
        $this->assertSame(1250, $order['lines'][0]['estimatedLineSen']);
        $this->assertSame(['totalSen' => 1250, 'unpricedLines' => 0], $order['estimate']);

        // A CA Supervisor at the same branch sees the people but never a price.
        $seen = $this->row($supervisor, 'purchaseOrders', $f['order']->public_id);
        $this->assertSame($f['director']->name, $seen['people']['approved']['name']);
        $this->assertNull($seen['estimate']);
        $this->assertArrayNotHasKey('estimatedUnitSen', $seen['lines'][0]);
        $this->assertArrayNotHasKey('estimatedLineSen', $seen['lines'][0]);
    }

    public function test_a_step_not_yet_taken_is_null_and_an_unpriced_line_is_counted(): void
    {
        $f = (new VerifiedReceivingFixture($this->branch))->build('10.000');
        $draft = app(ProcurementService::class)->create($this->as($f['finance']), ['expected_branch_id' => $this->branch->id, 'supplier_public_id' => $f['supplier']->public_id,
            'destination_location_public_id' => $f['location']->public_id, 'lines' => [['sku_public_id' => $f['sku']->public_id, 'quantity' => '3.000']]]);

        $order = $this->row($f['director'], 'purchaseOrders', $draft->public_id);
        $this->assertSame($f['finance']->name, $order['people']['prepared']['name']);
        $this->assertNull($order['people']['submitted']);
        $this->assertNull($order['people']['approved']);
        $this->assertNull($order['lines'][0]['estimatedLineSen']);
        $this->assertSame(['totalSen' => 0, 'unpricedLines' => 1], $order['estimate']);
    }

    public function test_a_transfer_still_carries_no_staff_names(): void
    {
        $stock = (new GovernedStockFixture($this->branch))->build('20.000');
        $destination = new InventoryLocation;
        $destination->forceFill(['public_id' => (string) Str::uuid(), 'organisation_id' => $this->branch->organisation_id, 'branch_id' => $this->branch->id, 'code' => 'DEST-'.Str::upper(Str::random(8)), 'name' => 'Synthetic people dispensary', 'type' => 'dispensary', 'is_active' => true])->save();
        $requester = $this->as((new GovernedStockFixture($this->branch))->actor('ca'));
        $request = app(StockRequestService::class)->create($requester, ['expected_branch_id' => $this->branch->id, 'source_location_public_id' => $stock['location']->public_id,
            'destination_location_public_id' => $destination->public_id, 'lines' => [['sku_public_id' => $stock['sku']->public_id, 'quantity' => '2.000']]]);

        // STK-6: transfers stay identifiers only; the CL3 people rows are for orders.
        $row = $this->row($requester, 'stockRequests', $request->public_id);
        $this->assertNotNull($row);
        $this->assertArrayNotHasKey('people', $row);
        $this->assertStringNotContainsString($requester->name, json_encode($row, JSON_THROW_ON_ERROR));
    }

    public function test_another_branch_never_receives_an_order_or_its_names(): void
    {
        $f = (new VerifiedReceivingFixture($this->branch))->build('10.000');
        $other = Branch::query()->where('organisation_id', $this->branch->organisation_id)->whereKeyNot($this->branch->id)->firstOrFail();
        $elsewhere = (new VerifiedReceivingFixture($other))->actor('director');
        app(BranchAccessService::class)->select($elsewhere, $other);

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->actingAs($elsewhere)->get(route('inventory.index'))->assertOk()->viewData('page')['props']['operations']['purchaseOrders'];
        $this->assertSame([], array_values(array_filter($rows, fn (array $row): bool => $row['publicId'] === $f['order']->public_id)));
    }

    public function test_only_someone_who_may_print_an_order_gets_the_preview_letterhead(): void
    {
        $f = (new VerifiedReceivingFixture($this->branch))->build('10.000');
        $this->assertTrue($f['finance']->can(ProcurementService::CREATE_PERMISSION) || $f['finance']->can(ProcurementService::APPROVE_PERMISSION));
        $letterhead = $this->actingAs($this->as($f['finance']))->get(route('inventory.index'))->assertOk()->viewData('page')['props']['operations']['orderLetterhead'];
        $this->assertIsArray($letterhead);
        $this->assertSame(['clinicName', 'address', 'phone'], array_keys($letterhead));
        $this->assertNotSame('', $letterhead['clinicName']);

        $ca = (new GovernedStockFixture($this->branch))->actor('ca');
        $this->assertFalse($ca->can(ProcurementService::CREATE_PERMISSION) || $ca->can(ProcurementService::APPROVE_PERMISSION));
        $this->assertNull($this->actingAs($this->as($ca))->get(route('inventory.index'))->assertOk()->viewData('page')['props']['operations']['orderLetterhead']);
    }
}
