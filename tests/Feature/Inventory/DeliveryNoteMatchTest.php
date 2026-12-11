<?php

namespace Tests\Feature\Inventory;

use App\Domain\Organisation\Inventory\Services\ProcurementService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Visit\VisitTestCase;
use Tests\Support\VerifiedReceivingFixture;

/** STK-62a (owner, 11 Dec 2026): delivery note numbers match ignoring case, spaces and punctuation, once per order. */
class DeliveryNoteMatchTest extends VisitTestCase
{
    /**
     * @param  array<string, mixed>  $f
     * @return array<string, mixed>
     */
    private function again(array $f, string $reference): array
    {
        return [...$f['payload'], 'lock_version' => $f['order']->refresh()->lock_version, 'idempotency_key' => (string) Str::uuid(), 'delivery_reference' => $reference];
    }

    private function refused(callable $action): string
    {
        try {
            $action();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('delivery_reference', $e->errors());

            return $e->errors()['delivery_reference'][0];
        }
        $this->fail('Delivery note accepted');
    }

    public function test_spelling_variants_of_one_note_are_refused_on_the_same_order_and_the_typed_text_is_kept(): void
    {
        $f = (new VerifiedReceivingFixture($this->branch))->build();
        $this->selectBranch($f['receiver']);
        $service = app(ProcurementService::class);
        $receipt = $service->receive($f['receiver'], $f['order'], $this->again($f, 'DN-0042/a'));

        $evidence = DB::table('inventory_receipt_delivery_evidence')->where('goods_receipt_id', $receipt->id)->sole();
        $this->assertSame('DN-0042/a', $evidence->delivery_reference);
        $this->assertSame('DN0042A', $evidence->reference_key);
        $this->assertSame($f['order']->id, (int) $evidence->purchase_order_id);

        foreach (['dn 0042 a', 'DN0042A', ' d.n-0042-A '] as $variant) {
            $message = $this->refused(fn () => $service->receive($f['receiver'], $f['order'], $this->again($f, $variant)));
            $this->assertSame('This delivery note is already recorded on this purchase order.', $message);
        }
        $this->assertSame(1, DB::table('inventory_goods_receipts')->where('purchase_order_id', $f['order']->id)->count());
    }

    public function test_one_note_may_cover_two_orders_of_the_same_supplier(): void
    {
        $f = (new VerifiedReceivingFixture($this->branch))->build();
        $this->selectBranch($f['receiver']);
        $service = app(ProcurementService::class);
        $service->receive($f['receiver'], $f['order'], $this->again($f, 'SYN-DN-77'));

        $other = $service->create($f['finance'], ['expected_branch_id' => $f['visit']->branch_id, 'supplier_public_id' => $f['supplier']->public_id, 'destination_location_public_id' => $f['location']->public_id, 'lines' => [['sku_public_id' => $f['sku']->public_id, 'quantity' => '10.000']]]);
        $other = $service->submit($f['finance'], $other, ['expected_branch_id' => $f['visit']->branch_id, 'lock_version' => $other->lock_version]);
        $other = $service->approve($f['director'], $other, ['expected_branch_id' => $f['visit']->branch_id, 'lock_version' => $other->lock_version]);
        $payload = [...$f['payload'], 'lock_version' => $other->lock_version, 'idempotency_key' => (string) Str::uuid(), 'delivery_reference' => 'syn dn 77'];
        $payload['lines'][0]['line_public_id'] = $other->lines()->sole()->public_id;

        $second = $service->receive($f['receiver'], $other, $payload);

        $this->assertSame($other->id, $second->purchase_order_id);
        $this->assertSame(2, DB::table('inventory_receipt_delivery_evidence')->where('reference_key', 'SYNDN77')->count());
    }

    public function test_a_note_without_any_letter_or_digit_is_refused_without_a_receipt(): void
    {
        $f = (new VerifiedReceivingFixture($this->branch))->build();
        $this->selectBranch($f['receiver']);

        $message = $this->refused(fn () => app(ProcurementService::class)->receive($f['receiver'], $f['order'], $this->again($f, '-- / --')));

        $this->assertSame('The delivery note number needs at least one letter or digit.', $message);
        $this->assertSame(0, DB::table('inventory_goods_receipts')->count());
    }

    public function test_delivery_evidence_stays_append_only_after_the_migration(): void
    {
        $f = (new VerifiedReceivingFixture($this->branch))->build();
        $this->selectBranch($f['receiver']);
        $receipt = app(ProcurementService::class)->receive($f['receiver'], $f['order'], $this->again($f, 'SYN-DN-9'));
        $row = (array) DB::table('inventory_receipt_delivery_evidence')->where('goods_receipt_id', $receipt->id)->sole();

        $this->expectException(QueryException::class);
        DB::transaction(function () use ($row): void {
            DB::table('inventory_receipt_delivery_evidence')->where('id', $row['id'])->delete();
        });
    }
}
