<?php

namespace Tests\Feature\Inventory;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Models\PurchaseOrder;
use App\Domain\Organisation\Inventory\Services\ProcurementService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Visit\VisitTestCase;
use Tests\Support\VerifiedReceivingFixture;

/**
 * Inventory rebuild, Menu 4 (owner pick C, 15 Dec 2026): PO receiving, the staff delivery check, the receiving log and
 * its counts. Synthetic data only.
 */
final class ReceivingMenuTest extends VisitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // CLOCK rule: travel before any fixture is built.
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

    private function note(User $actor, PurchaseOrder $order, array $overrides = [])
    {
        $order->refresh();

        return $this->actingAs($actor)->post(route('inventory.purchase-orders.arrivals.store', $order), [
            'expected_branch_id' => $this->branch->id, 'lock_version' => $order->lock_version, 'idempotency_key' => (string) Str::uuid(),
            'boxes' => 3, 'note' => 'One box is wet', 'from' => 'receiving', ...$overrides,
        ]);
    }

    /** @return array<string, mixed> */
    private function receivingPage(User $actor): array
    {
        return $this->actingAs($actor)->get(route('inventory.receiving'))->assertOk()->viewData('page')['props'];
    }

    public function test_the_store_admin_notes_that_a_delivery_arrived_once_and_the_receiver_sees_it(): void
    {
        $f = (new VerifiedReceivingFixture($this->branch))->build('2.000');
        // Inventory permission review (owner, 17 Dec 2026): suppliers deliver only to the Central store, so the Store Admin notes it.
        $ca = $this->staff('store_admin');
        $key = (string) Str::uuid();

        $this->note($ca, $f['order'], ['idempotency_key' => $key])->assertSessionHasNoErrors()->assertRedirect(route('inventory.receiving'));
        // A retry with the same key keeps one note; the same key with other data is refused.
        $this->note($ca, $f['order'], ['idempotency_key' => $key])->assertSessionHasNoErrors();
        $this->note($ca, $f['order'], ['idempotency_key' => $key, 'boxes' => 4])->assertSessionHasErrors('idempotency_key');
        $this->assertSame(1, DB::table('inventory_delivery_arrivals')->count());
        // A second note waits until the first delivery is received.
        $this->note($ca, $f['order'])->assertSessionHasErrors('purchase_order');

        $audit = DB::table('audit_logs')->where('event', 'inventory.delivery_arrival.recorded')->sole();
        $this->assertStringNotContainsString('wet', (string) $audit->metadata);
        $this->assertSame($f['order']->lock_version, $f['order']->refresh()->lock_version, 'Noting a delivery never changes the order.');

        $props = $this->receivingPage($this->as($f['receiver']));
        $row = collect($props['arrivals']['orders'])->firstWhere('publicId', $f['order']->public_id);
        $this->assertSame([3, 'One box is wet'], [$row['arrival']['boxes'], $row['arrival']['note']]);
        $this->assertSame(['toReceive' => 1, 'partReceived' => 0, 'problemsOpen' => 0], $props['counts']);

        // Once received, the note is no longer waiting, and the next delivery may be noted.
        app(ProcurementService::class)->receive($this->as($f['receiver']), $f['order'], $f['payload']);
        $this->assertSame([], collect($this->receivingPage($this->as($f['receiver']))['arrivals']['orders'])->where('publicId', $f['order']->public_id)->whereNotNull('arrival')->all());

        if (DB::getDriverName() === 'pgsql') {
            $this->expectException(QueryException::class);
            DB::table('inventory_delivery_arrivals')->update(['boxes' => 9]);
        }
    }

    public function test_noting_a_delivery_needs_the_permission_the_current_version_and_an_order_still_to_receive(): void
    {
        $f = (new VerifiedReceivingFixture($this->branch))->build('2.000');

        $this->note($this->staff('finance_officer'), $f['order'])->assertForbidden();
        foreach (['ca', 'ca_supervisor', 'medical_assistant'] as $branchRole) {
            $this->note($this->staff($branchRole), $f['order'])->assertForbidden();
        }
        $this->note($this->staff('store_admin'), $f['order'], ['lock_version' => $f['order']->lock_version + 5])->assertSessionHasErrors('lock_version');
        $this->note($this->staff('store_admin'), $f['order'], ['boxes' => 0])->assertSessionHasErrors('boxes');
        $this->assertFalse($this->receivingPage($this->staff('finance_officer'))['arrivals']['canRecord']);

        app(ProcurementService::class)->receive($this->as($f['receiver']), $f['order'], $f['payload']);
        $this->note($this->staff('store_admin'), $f['order'])->assertSessionHasErrors('purchase_order');
        $this->assertSame(0, DB::table('inventory_delivery_arrivals')->count());
    }

    public function test_the_receiving_log_lists_receipts_with_lines_and_filters_by_supplier_and_date(): void
    {
        $f = (new VerifiedReceivingFixture($this->branch))->build('2.000');
        app(ProcurementService::class)->receive($this->as($f['receiver']), $f['order'], $f['payload']);
        $viewer = $this->staff('ca');

        $log = $this->actingAs($viewer)->get(route('inventory.receiving-log'))->assertOk()->viewData('page')['props']['log'];
        $this->assertSame(1, $log['total']);
        $this->assertSame([$f['order']->order_number, $f['supplier']->name], [$log['rows'][0]['orderNumber'], $log['rows'][0]['supplier']]);
        $this->assertNotSame([], $log['rows'][0]['lines']);
        $this->assertSame('2', $log['rows'][0]['lines'][0]['quantity']);
        $this->assertMatchesRegularExpression('/^(Complete|Part received, \d+ lines? to come)$/', (string) $log['rows'][0]['orderNote']);

        $today = CarbonImmutable::now($this->branch->timezone)->toDateString();
        $tomorrow = CarbonImmutable::now($this->branch->timezone)->addDay()->toDateString();
        $this->assertSame(1, $this->actingAs($viewer)->get(route('inventory.receiving-log', ['from' => $today, 'to' => $today, 'supplier' => $f['supplier']->public_id]))->viewData('page')['props']['log']['total']);
        $this->assertSame(0, $this->actingAs($viewer)->get(route('inventory.receiving-log', ['from' => $tomorrow]))->viewData('page')['props']['log']['total']);
        $this->actingAs($viewer)->get(route('inventory.receiving-log', ['from' => $tomorrow, 'to' => $today]))->assertSessionHasErrors('to');
    }

    public function test_a_receipt_posted_from_po_receiving_returns_there(): void
    {
        $f = (new VerifiedReceivingFixture($this->branch))->build('2.000');
        $f['order']->refresh();

        $this->actingAs($this->as($f['director']))->post(route('inventory.purchase-orders.cancel', $f['order']), [
            'expected_branch_id' => $this->branch->id, 'lock_version' => $f['order']->lock_version, 'reason' => 'Synthetic test', 'from' => 'receiving',
        ])->assertRedirect(route('inventory.receiving'));
    }
}
