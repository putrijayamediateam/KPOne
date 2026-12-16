<?php

namespace Tests\Feature\Inventory;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Services\ProcurementService;
use App\Domain\Organisation\Inventory\Services\SupplierInvoiceService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Visit\VisitTestCase;
use Tests\Support\VerifiedReceivingFixture;

/** STK-72 (owner, 16 Dec 2026): the quantity on the delivery order, kept with the receipt and shown when matching the bill. */
final class DeliveryNoteQuantityTest extends VisitTestCase
{
    private function as(User $actor): User
    {
        app(BranchAccessService::class)->select($actor, $this->branch);

        return $actor;
    }

    /** @return array<string, mixed> */
    private function page(User $actor, string $tab = 'waiting'): array
    {
        return $this->actingAs($this->as($actor))->get(route('inventory.supplier-invoices', ['tab' => $tab]))->assertOk()->viewData('page')['props']['invoices'];
    }

    private function record(array $f): void
    {
        $line = $f['order']->lines()->orderBy('id')->firstOrFail();
        app(SupplierInvoiceService::class)->record($this->as($f['finance']), ['expected_branch_id' => $this->branch->id, 'idempotency_key' => (string) Str::uuid(),
            'purchase_order_public_id' => $f['order']->public_id, 'invoice_number' => 'INV-'.Str::upper(Str::random(6)),
            'invoice_date' => now()->setTimezone($this->branch->timezone)->toDateString(), 'lines' => [['line_public_id' => $line->public_id, 'quantity' => '2', 'total' => '2.50']]]);
    }

    public function test_the_delivery_order_quantity_is_kept_and_shown_beside_ordered_received_and_invoiced(): void
    {
        $f = (new VerifiedReceivingFixture($this->branch))->build('2.000');
        $payload = $f['payload'];
        // The delivery order says 3; 2 were counted.
        $payload['lines'][0]['delivery_note_quantity'] = '3';
        app(ProcurementService::class)->receive($this->as($f['receiver']), $f['order'], $payload);
        $this->assertSame('3.000', (string) DB::table('inventory_receipt_line_evidence')->where('goods_receipt_id', DB::table('inventory_goods_receipts')->max('id'))->value('delivery_note_quantity'));

        $this->assertSame('3.000', collect($this->page($f['finance'])['orders'])->firstWhere('publicId', $f['order']->public_id)['lines'][0]['deliveryNoteQuantity']);
        $this->record($f);
        // It matches the order, so it sits on the Matched tab.
        $line = $this->page($f['finance'], 'matched')['invoices']['rows'][0]['lines'][0];
        $this->assertSame(['2.000', '3.000', '2.000', '2.000'], [$line['orderedQuantity'], $line['deliveryNoteQuantity'], $line['receivedQuantity'], $line['invoicedQuantity']]);
    }

    public function test_a_receipt_without_it_shows_not_recorded_and_a_bad_value_is_refused(): void
    {
        $f = (new VerifiedReceivingFixture($this->branch))->build('2.000');
        $bad = $f['payload'];
        $bad['lines'][0]['delivery_note_quantity'] = '-1';
        try {
            app(ProcurementService::class)->receive($this->as($f['receiver']), $f['order'], $bad);
            $this->fail('A negative delivery order quantity was accepted.');
        } catch (ValidationException) {
            $this->assertSame(0, DB::table('inventory_goods_receipts')->where('purchase_order_id', $f['order']->id)->count());
        }

        app(ProcurementService::class)->receive($this->as($f['receiver']), $f['order'], $f['payload']);
        $this->assertNull(collect($this->page($f['finance'])['orders'])->firstWhere('publicId', $f['order']->public_id)['lines'][0]['deliveryNoteQuantity']);
    }
}
