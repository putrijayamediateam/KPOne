<?php

namespace Tests\Feature\Inventory;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Models\PurchaseOrder;
use App\Domain\Organisation\Inventory\Services\InventoryOperationsDirectoryService;
use App\Domain\Organisation\Inventory\Services\ProcurementService;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Visit\VisitTestCase;
use Tests\Support\VerifiedReceivingFixture;

/** Send back (owner, 18 Dec 2026, from the inventory prototype): an approver returns a submitted order to draft with a reason. */
final class PurchaseOrderSendBackTest extends VisitTestCase
{
    private function as(User $actor): User
    {
        app(BranchAccessService::class)->select($actor, $this->branch);

        return $actor;
    }

    private function cmd(PurchaseOrder $order, array $extra = []): array
    {
        return ['expected_branch_id' => $this->branch->id, 'lock_version' => $order->refresh()->lock_version, ...$extra];
    }

    public function test_a_different_approver_sends_it_back_with_a_reason_and_the_preparer_submits_again(): void
    {
        $f = (new VerifiedReceivingFixture($this->branch))->build('10.000');
        $service = app(ProcurementService::class);
        $finance = $this->as($f['finance']);
        $order = $service->create($finance, ['expected_branch_id' => $this->branch->id, 'supplier_public_id' => $f['supplier']->public_id, 'destination_location_public_id' => $f['location']->public_id,
            'lines' => [['sku_public_id' => $f['sku']->public_id, 'quantity' => '5.000', 'unit_cost_sen' => 125]]]);
        $order = $service->submit($finance, $order, $this->cmd($order));
        $director = $this->as($f['director']);

        // The person who raised it, a role without approval and an empty reason are refused; nothing changes.
        $this->assertThrows(fn () => $service->sendBack($this->as($f['finance']), $order, $this->cmd($order, ['reason' => 'Wrong supplier'])), AuthorizationException::class);
        $this->assertThrows(fn () => $service->sendBack($this->as((new VerifiedReceivingFixture($this->branch))->actor('ca_supervisor')), $order, $this->cmd($order, ['reason' => 'Wrong supplier'])), AuthorizationException::class);
        $this->assertThrows(fn () => $service->sendBack($director, $order, $this->cmd($order, ['reason' => '   '])), ValidationException::class);
        $this->assertSame(PurchaseOrder::STATUS_SUBMITTED, $order->refresh()->status);

        $back = $service->sendBack($this->as($f['director']), $order, $this->cmd($order, ['reason' => '  Order 3 boxes, not 5  ']));
        $this->assertSame([PurchaseOrder::STATUS_DRAFT, 'Order 3 boxes, not 5', $f['director']->id, null],
            [$back->status, $back->sent_back_reason, (int) $back->sent_back_by_user_id, $back->submitted_by_user_id]);
        $audit = DB::table('audit_logs')->where('event', 'inventory.purchase_order.sent_back')->sole();
        $this->assertStringNotContainsString('3 boxes', (string) $audit->metadata);

        // The preparer sees why on the order.
        $directory = app(InventoryOperationsDirectoryService::class)->directory($this->as($f['finance']));
        $row = collect($directory['purchaseOrders'])->firstWhere('publicId', $order->public_id);
        $this->assertSame('Order 3 boxes, not 5', $row['sentBack']['reason']);

        // Submitting again clears the reason; a stale version is refused.
        $this->assertThrows(fn () => $service->sendBack($this->as($f['director']), $order, ['expected_branch_id' => $this->branch->id, 'lock_version' => 0, 'reason' => 'x']), ValidationException::class);
        $again = $service->submit($this->as($f['finance']), $order, $this->cmd($order));
        $this->assertSame([PurchaseOrder::STATUS_SUBMITTED, null, null], [$again->status, $again->sent_back_reason, $again->sent_back_by_user_id]);
    }
}
