<?php

namespace Tests\Feature\Inventory;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Models\InventoryLocation;
use App\Domain\Organisation\Inventory\Models\StockMovement;
use App\Domain\Organisation\Inventory\Models\StockRequest;
use App\Domain\Organisation\Inventory\Services\InventoryOperationsDirectoryService;
use App\Domain\Organisation\Inventory\Services\StockRequestService as Service;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Visit\VisitTestCase;
use Tests\Support\GovernedStockFixture;
use Tests\Support\TransferShortageFixture;

/**
 * STK-61 part 2 (owner tick box, 25 Nov 2026): a stock request line goes in full, in part or not at all, never more, with a
 * reason for anything less. The rest is not kept open, a not-sent line gets no receipt line, and "sent 6 of 10" received
 * in full is not a shortage.
 */
class PartialDispatchTest extends VisitTestCase
{
    /** @return array<string, mixed> Two items in one store, a request for 10 of each, approved. */
    private function approved(): array
    {
        $fixture = new GovernedStockFixture($this->branch);
        $a = $fixture->build('20.000');
        $b = $fixture->build('20.000', $a['location']);
        $destination = new InventoryLocation;
        $destination->forceFill(['public_id' => (string) Str::uuid(), 'organisation_id' => $this->branch->organisation_id, 'branch_id' => $this->branch->id, 'code' => 'DEST-'.Str::upper(Str::random(8)), 'name' => 'Synthetic receiving dispensary', 'type' => 'dispensary', 'is_active' => true])->save();
        $requester = (new TransferShortageFixture($this->branch))->actor('ca');
        $service = app(Service::class);
        $request = $service->create($requester, ['expected_branch_id' => $this->branch->id, 'source_location_public_id' => $a['location']->public_id, 'destination_location_public_id' => $destination->public_id,
            'lines' => [['sku_public_id' => $a['sku']->public_id, 'quantity' => '10.000'], ['sku_public_id' => $b['sku']->public_id, 'quantity' => '10.000']]]);
        app(BranchAccessService::class)->select($a['proposer'], $this->branch);
        $request = $service->approve($a['proposer'], $request, ['expected_branch_id' => $this->branch->id, 'lock_version' => $request->lock_version]);
        $lines = $request->lines()->get()->keyBy('inventory_sku_id');

        return ['a' => $a, 'b' => $b, 'request' => $request, 'lineA' => $lines[$a['sku']->id], 'lineB' => $lines[$b['sku']->id], 'destination' => $destination, 'requester' => $requester, 'supervisor' => $a['proposer']];
    }

    /** @param list<array<string, mixed>> $lines */
    private function dispatch(array $f, array $lines): StockRequest
    {
        return app(Service::class)->dispatch($f['supervisor'], $f['request'], ['expected_branch_id' => $this->branch->id, 'lock_version' => $f['request']->lock_version, 'dispatch_idempotency_key' => (string) Str::uuid(), 'lines' => $lines]);
    }

    private function balance(int $locationId, int $batchId): string
    {
        return (string) (DB::table('inventory_stock_balances')->where('inventory_location_id', $locationId)->where('inventory_batch_id', $batchId)->value('quantity') ?? '0.000');
    }

    public function test_six_of_ten_and_not_sent_go_with_reasons_and_six_received_in_full_is_no_shortage(): void
    {
        $f = $this->approved();
        $request = $this->dispatch($f, [
            ['line_public_id' => $f['lineA']->public_id, 'batch_public_id' => $f['a']['batch']->public_id, 'quantity' => '6', 'reason' => 'not_enough_stock'],
            ['line_public_id' => $f['lineB']->public_id, 'quantity' => '0', 'reason' => 'other', 'note' => 'SYN batch on recall check'],
        ]);
        $this->assertSame(StockRequest::STATUS_DISPATCHED, $request->status);
        $this->assertSame(['6.000', 'not_enough_stock', null], [$f['lineA']->refresh()->dispatched_quantity, $f['lineA']->dispatch_reason, $f['lineA']->dispatch_note]);
        $this->assertSame(['0.000', 'other', 'SYN batch on recall check', null], [$f['lineB']->refresh()->dispatched_quantity, $f['lineB']->dispatch_reason, $f['lineB']->dispatch_note, $f['lineB']->inventory_batch_id]);
        $this->assertSame('14.000', $this->balance($f['a']['location']->id, $f['a']['batch']->id));
        $this->assertSame('20.000', $this->balance($f['b']['location']->id, $f['b']['batch']->id));
        $this->assertSame(1, DB::table('stock_movements')->where('movement_type', StockMovement::TYPE_TRANSFER_DISPATCH)->where('reference_public_id', $request->public_id)->count());
        $audit = DB::table('audit_logs')->where('event', 'inventory.stock_request.dispatched')->latest('id')->first();
        $this->assertStringContainsString('"not_sent_count":1', (string) $audit->metadata);
        $this->assertStringNotContainsString('SYN batch', json_encode((array) $audit));

        // The receiving branch records the sent line only; 6 of 6 arrived is not a shortage.
        $receiver = (new TransferShortageFixture($this->branch))->actor('ca');
        $request = app(Service::class)->receive($receiver, $request, ['expected_branch_id' => $this->branch->id, 'lock_version' => $request->lock_version, 'receive_idempotency_key' => (string) Str::uuid(),
            'lines' => [['line_public_id' => $f['lineA']->public_id, 'accepted_quantity' => '6', 'short_quantity' => '0', 'damaged_quantity' => '0', 'extra_quantity' => '0']]]);
        $this->assertSame(StockRequest::STATUS_RECEIVED, $request->status);
        $this->assertSame('6.000', $this->balance($f['destination']->id, $f['a']['batch']->id));
        $this->assertSame(1, DB::table('inventory_transfer_receipt_lines')->where('stock_request_id', $request->id)->count());
        $this->assertSame(0, DB::table('inventory_transfer_differences')->where('stock_request_id', $request->id)->count());

        // The page carries each line's reason so the receiver sees "Sent 6 of 10 (not enough stock)".
        $row = collect(app(InventoryOperationsDirectoryService::class)->directory($f['supervisor'])['stockRequests'])->firstWhere('publicId', $request->public_id);
        $lines = $row['lines'];
        // On the way (prototype parity): the day it was sent, in the branch's time.
        $this->assertSame(CarbonImmutable::parse($request->dispatched_at)->setTimezone($this->branch->timezone)->format('j M'), $row['sentOn']);
        $this->assertSame(['not_enough_stock', 'other'], collect($lines)->sortBy('sku')->pluck('dispatchReason')->sort()->values()->all());
    }

    public function test_never_more_never_without_a_reason_and_never_an_empty_dispatch(): void
    {
        $f = $this->approved();
        $full = fn (string $line, string $batch): array => ['line_public_id' => $line, 'batch_public_id' => $batch, 'quantity' => '10'];
        $a = fn (array $change): array => [...$full($f['lineA']->public_id, $f['a']['batch']->public_id), ...$change];
        $b = $full($f['lineB']->public_id, $f['b']['batch']->public_id);
        foreach ([
            [$a(['quantity' => '11']), $b], [$a(['quantity' => '6']), $b], [$a(['reason' => 'not_enough_stock']), $b],
            [$a(['quantity' => '6', 'reason' => 'other']), $b], [$a(['quantity' => '6', 'reason' => 'not_enough_stock', 'note' => 'SYN']), $b],
            [$a(['quantity' => '6', 'reason' => 'free_text']), $b], [$a(['quantity' => '6', 'reason' => 'other', 'note' => '<i>x</i>']), $b],
            [$a(['quantity' => '6', 'reason' => 'not_enough_stock', 'batch_public_id' => null]), $b],
            [$a(['quantity' => '0', 'reason' => 'not_enough_stock']), ['line_public_id' => $f['lineB']->public_id, 'quantity' => '0', 'reason' => 'batch_expires_soon']],
        ] as $lines) {
            try {
                $this->dispatch($f, $lines);
                $this->fail('Invalid dispatch accepted');
            } catch (ValidationException) {
                $this->assertSame(StockRequest::STATUS_APPROVED, $f['request']->refresh()->status);
                $this->assertSame(0, DB::table('stock_movements')->where('movement_type', StockMovement::TYPE_TRANSFER_DISPATCH)->count());
            }
        }
        // In full, as before, needs no reason.
        $this->assertSame(StockRequest::STATUS_DISPATCHED, $this->dispatch($f, [$a([]), $b])->status);
    }

    public function test_the_database_keeps_a_sent_quantity_within_the_request_with_its_reason(): void
    {
        $f = $this->approved();
        foreach ([['dispatched_quantity' => '11.000', 'dispatch_reason' => null], ['dispatched_quantity' => '6.000', 'dispatch_reason' => null], ['dispatched_quantity' => '10.000', 'dispatch_reason' => 'not_enough_stock'],
            ['dispatched_quantity' => '0.000', 'dispatch_reason' => 'other'], ['dispatched_quantity' => '6.000', 'dispatch_reason' => 'not_enough_stock', 'inventory_batch_id' => null]] as $values) {
            try {
                DB::transaction(fn () => DB::table('inventory_stock_request_lines')->where('id', $f['lineA']->id)->update($values));
                $this->fail('Line shape accepted: '.json_encode($values));
            } catch (QueryException $e) {
                $this->assertSame('23514', $e->errorInfo[0]);
            }
        }
    }

    public function test_the_migration_replays_and_rolls_back(): void
    {
        $migration = require database_path('migrations/2026_12_16_100300_add_stock_request_partial_dispatch.php');
        $migration->down();
        $this->assertFalse(DB::getSchemaBuilder()->hasColumn('inventory_stock_request_lines', 'dispatch_reason'));
        $migration->up();
        $this->assertTrue(DB::getSchemaBuilder()->hasColumn('inventory_stock_request_lines', 'dispatch_note'));
    }
}
