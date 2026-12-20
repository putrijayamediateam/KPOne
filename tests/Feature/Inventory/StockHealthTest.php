<?php

namespace Tests\Feature\Inventory;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Models\InventoryBatch;
use App\Domain\Organisation\Inventory\Models\InventoryLocation;
use App\Domain\Organisation\Inventory\Services\GovernedStockService;
use App\Domain\Organisation\Inventory\Services\InventoryBatchHoldService;
use App\Domain\Organisation\Inventory\Services\InventoryMovementService;
use App\Domain\Organisation\Inventory\Services\StockHealthService;
use App\Domain\Organisation\Inventory\Services\TreatmentUsageService;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Visit\VisitTestCase;
use Tests\Support\GovernedStockFixture;

/** STK-33 (approved by B.E.R.N.I.S.S for the owner, 2026-11-12): read-only stock health, quantities only. */
final class StockHealthTest extends VisitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now($this->branch->timezone)->setTime(10, 0));
    }

    private function staff(string $role, ?Branch $branch = null): User
    {
        $branch ??= $this->branch;
        $actor = (new GovernedStockFixture($branch))->actor($role);
        app(BranchAccessService::class)->select($actor, $branch);

        return $actor;
    }

    /** @return array<string, mixed> */
    private function page(User $actor, array $query = []): array
    {
        // Owner, 21 Dec 2026 (card A): the page now shows the prototype's Slow moving list; these rules are read from the
        // service, which the stock health CSV still uses with every filter.
        $this->actingAs($actor);

        return app(StockHealthService::class)->page($actor, $query);
    }

    /** @param array<string, mixed> $f */
    private function approvedCase(string $kind, array $data): int
    {
        $governed = app(GovernedStockService::class);
        $id = $governed->propose($this->staff('ca_supervisor'), $kind, ['expected_branch_id' => $this->branch->id, 'lock_version' => 0, 'retry_key' => (string) Str::uuid(), ...$data]);
        $governed->act($this->staff('finance_officer'), $id, 'approved', ['expected_branch_id' => $this->branch->id, 'lock_version' => 1, 'retry_key' => (string) Str::uuid()]);

        return $id;
    }

    private function balance(InventoryLocation $location, int $batchId): \stdClass
    {
        return DB::table('inventory_stock_balances')->where('inventory_location_id', $location->id)->where('inventory_batch_id', $batchId)->sole();
    }

    public function test_days_on_hand_turnover_and_expiry_loss_follow_the_ledger(): void
    {
        $now = now();
        // 200 days ago: 100 of batch A, and 6 of batch B that expired 100 days ago.
        $this->travelTo($now->copy()->subDays(200));
        $f = (new GovernedStockFixture($this->branch))->build('100.000');
        // Batch A is still in date today (the fixture sets 90 days after it was built).
        DB::table('inventory_batches')->where('id', $f['batch']->id)->update(['expiry_date' => $now->copy()->setTimezone($this->branch->timezone)->addDays(365)->toDateString()]);
        $old = new InventoryBatch;
        $old->forceFill(['public_id' => (string) Str::uuid(), 'organisation_id' => $this->branch->organisation_id, 'inventory_sku_id' => $f['sku']->id, 'batch_number' => 'SYN-OLD-'.Str::upper(Str::random(6)),
            'expiry_date' => $now->copy()->setTimezone($this->branch->timezone)->subDays(100)->toDateString(), 'received_at' => now()->subDay(), 'status' => 'available'])->save();
        app(InventoryMovementService::class)->openingBalance($f['proposer'], ['expected_branch_id' => $this->branch->id, 'sku_public_id' => $f['sku']->public_id,
            'location_public_id' => $f['location']->public_id, 'batch_public_id' => $old->public_id, 'quantity' => '6.000']);
        $this->travelTo($now);

        // In the last 90 days: 9 used in a treatment room, the 6 expired written off, and 1 damaged written off and
        // then reversed (so it is left out of the losses and comes back into stock).
        app(TreatmentUsageService::class)->record($this->staff('ca'), ['expected_branch_id' => $this->branch->id, 'retry_key' => (string) Str::uuid(), 'location_id' => $f['location']->id,
            'batch_id' => $f['batch']->id, 'unit' => 'unit', 'quantity' => '9.000', 'kind' => 'usage', 'reason' => 'wound_care']);
        $oldBalance = $this->balance($f['location'], $old->id);
        $this->approvedCase('writeoff', ['balance_id' => $oldBalance->id, 'balance_version' => $oldBalance->lock_version, 'unit' => 'unit', 'quantity' => '6.000', 'reason' => 'expired', 'disposal_reference' => 'SYN-DISPOSAL-1']);
        $balance = $this->balance($f['location'], $f['batch']->id);
        $damaged = $this->approvedCase('writeoff', ['balance_id' => $balance->id, 'balance_version' => $balance->lock_version, 'unit' => 'unit', 'quantity' => '1.000', 'reason' => 'damaged', 'disposal_reference' => 'SYN-DISPOSAL-2']);
        $balance = $this->balance($f['location'], $f['batch']->id);
        $this->approvedCase('reversal', ['balance_id' => $balance->id, 'balance_version' => $balance->lock_version, 'unit' => 'unit', 'reverses_case_id' => $damaged]);

        $health = $this->page($this->staff('ca'));
        $this->assertSame(1, $health['total']);
        $row = $health['rows'][0];
        // Opening 106 (100 + 6), closing 91: average 98.5. Used 9. Usable 91 at 9 per 90 days is 910 days.
        $this->assertSame([
            'onHand' => '91.000', 'usable' => '91.000', 'used' => '9.000', 'averageOnHand' => '98.500', 'daysOnHand' => 910, 'noUse' => false,
            'turnover' => '0.09', 'expired' => '6.000', 'expiryLossPercent' => '40.0',
        ], array_intersect_key($row, array_flip(['onHand', 'usable', 'used', 'averageOnHand', 'daysOnHand', 'noUse', 'turnover', 'expired', 'expiryLossPercent'])));
        $this->assertSame(['slow' => 1, 'noUse' => 0, 'expiryLoss' => 1], $health['summary']);
        $this->assertSame(90, $health['filters']['days']);
        // No cost ever leaves the server.
        $this->assertStringNotContainsString('cost', strtolower(json_encode($health, JSON_THROW_ON_ERROR)));
    }

    public function test_the_period_returns_locations_other_branches_and_unused_stock(): void
    {
        $now = now();
        $this->travelTo($now->copy()->subDays(60));
        $f = (new GovernedStockFixture($this->branch))->build('50.000');
        app(TreatmentUsageService::class)->record($this->staff('ca'), ['expected_branch_id' => $this->branch->id, 'retry_key' => (string) Str::uuid(), 'location_id' => $f['location']->id,
            'batch_id' => $f['batch']->id, 'unit' => 'unit', 'quantity' => '5.000', 'kind' => 'usage', 'reason' => 'wound_care']);
        $this->travelTo($now);
        // Stock in a patient returns location and at another branch never shows here.
        $returns = new InventoryLocation;
        $returns->forceFill(['public_id' => (string) Str::uuid(), 'organisation_id' => $this->branch->organisation_id, 'branch_id' => $this->branch->id,
            'code' => 'SH-RET-'.Str::upper(Str::random(6)), 'name' => 'Synthetic returns', 'type' => InventoryLocation::TYPE_DISPENSARY_RETURNS, 'is_active' => true])->save();
        DB::table('inventory_stock_balances')->insert(['organisation_id' => $this->branch->organisation_id, 'inventory_location_id' => $returns->id, 'inventory_sku_id' => $f['sku']->id,
            'inventory_batch_id' => $f['batch']->id, 'quantity' => '3.000', 'lock_version' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $other = Branch::query()->where('organisation_id', $this->branch->organisation_id)->whereKeyNot($this->branch->id)->orderBy('id')->firstOrFail();
        (new GovernedStockFixture($other))->build('7.000');

        $ca = $this->staff('ca');
        // 90 days: the use 60 days ago counts.
        $row = $this->page($ca)['rows'];
        $this->assertCount(1, $row);
        $this->assertSame(['45.000', '5.000', 810, false], [$row[0]['onHand'], $row[0]['used'], $row[0]['daysOnHand'], $row[0]['noUse']]);
        // 30 days: nothing was used, so the stock shows as unused, first, with no days on hand.
        $health = $this->page($ca, ['days' => 30]);
        $this->assertSame([null, true, '0.000', null], [$health['rows'][0]['daysOnHand'], $health['rows'][0]['noUse'], $health['rows'][0]['used'], $health['rows'][0]['expiryLossPercent']]);
        // STK-63 (owner, 11 Dec 2026): "too much on hand" always uses the 90-day pace (810 days), whichever period is shown.
        $this->assertSame(['slow' => 1, 'noUse' => 1, 'expiryLoss' => 0], $health['summary']);
        // A period outside the list is refused; search narrows the list.
        $this->assertThrows(fn () => $this->page($ca, ['days' => 45]), ValidationException::class, 'days');
        $this->assertSame(0, $this->page($ca, ['q' => 'NOTHING-MATCHES'])['total']);
    }

    public function test_cl3_the_summary_groups_filter_the_whole_list_by_the_same_rule_as_their_counts(): void
    {
        $now = now();
        $this->travelTo($now->copy()->subDays(60));
        $used = (new GovernedStockFixture($this->branch))->build('50.000');
        app(TreatmentUsageService::class)->record($this->staff('ca'), ['expected_branch_id' => $this->branch->id, 'retry_key' => (string) Str::uuid(), 'location_id' => $used['location']->id,
            'batch_id' => $used['batch']->id, 'unit' => 'unit', 'quantity' => '5.000', 'kind' => 'usage', 'reason' => 'wound_care']);
        $this->travelTo($now);
        $unused = (new GovernedStockFixture($this->branch))->build('20.000');
        $ca = $this->staff('ca');

        // Hand check over 90 days: 45 left after 5 used gives 45 x 90 / 5 = 810 days on hand (slow, over the 90-day limit); the second
        // SKU was never used (no use). Nothing was written off as expired.
        $all = $this->page($ca);
        $this->assertSame(['slow' => 1, 'noUse' => 1, 'expiryLoss' => 0], $all['summary']);
        $this->assertNull($all['filters']['show']);
        $slow = $this->page($ca, ['show' => 'slow']);
        $this->assertSame([$used['sku']->sku_code], array_column($slow['rows'], 'skuCode'));
        $this->assertSame(['slow', 1, $all['summary']], [$slow['filters']['show'], $slow['total'], $slow['summary']]);
        $this->assertSame([$unused['sku']->sku_code], array_column($this->page($ca, ['show' => 'no_use'])['rows'], 'skuCode'));
        $this->assertSame(0, $this->page($ca, ['show' => 'expiry_loss'])['total']);
        $this->assertSame([true, false, false], [$slow['rows'][0]['slow'], $slow['rows'][0]['noUse'], $slow['rows'][0]['expiryLoss']]);
        $this->assertThrows(fn () => $this->page($ca, ['show' => 'everything']), ValidationException::class, 'show');
    }

    public function test_stk63_too_much_on_hand_is_more_than_90_days_at_the_90_day_pace_in_every_period(): void
    {
        $now = now();
        $this->travelTo($now->copy()->subDays(60));
        $f = (new GovernedStockFixture($this->branch))->build('70.000');
        app(TreatmentUsageService::class)->record($this->staff('ca'), ['expected_branch_id' => $this->branch->id, 'retry_key' => (string) Str::uuid(), 'location_id' => $f['location']->id,
            'batch_id' => $f['batch']->id, 'unit' => 'unit', 'quantity' => '30.000', 'kind' => 'usage', 'reason' => 'wound_care']);
        $this->travelTo($now);
        $ca = $this->staff('ca');

        // Hand check: 40 left × 90 ÷ 30 used = 120 days: over the 90-day limit (under the old 180-day mark it was not).
        $ninety = $this->page($ca);
        $row = collect($ninety['rows'])->firstWhere('skuCode', $f['sku']->sku_code);
        $this->assertSame([120, true, 90, 90], [$row['daysOnHand'], $row['slow'], $ninety['holdingDays'], $ninety['holdingLookBackDays']]);
        $this->assertSame(1, $ninety['summary']['slow']);

        // The 30-day view saw no use, yet the holding answer still uses the 90-day pace.
        $thirty = collect($this->page($ca, ['days' => 30])['rows'])->firstWhere('skuCode', $f['sku']->sku_code);
        $this->assertSame([null, true, true], [$thirty['daysOnHand'], $thirty['noUse'], $thirty['slow']]);
    }

    public function test_reversals_transfers_held_stock_inactive_skus_and_search(): void
    {
        $now = now();
        $this->travelTo($now->copy()->subDays(100));
        $f = (new GovernedStockFixture($this->branch))->build('40.000');
        DB::table('inventory_batches')->where('id', $f['batch']->id)->update(['expiry_date' => $now->copy()->setTimezone($this->branch->timezone)->addDays(365)->toDateString()]);
        $hidden = (new GovernedStockFixture($this->branch))->build('5.000');
        $this->travelTo($now);
        $ca = $this->staff('ca');
        $usage = app(TreatmentUsageService::class);
        // 4 used and kept; 3 used and then reversed (left out of "used", back in stock).
        $usage->record($ca, ['expected_branch_id' => $this->branch->id, 'retry_key' => (string) Str::uuid(), 'location_id' => $f['location']->id,
            'batch_id' => $f['batch']->id, 'unit' => 'unit', 'quantity' => '4.000', 'kind' => 'usage', 'reason' => 'wound_care']);
        $reversed = $usage->record($ca, ['expected_branch_id' => $this->branch->id, 'retry_key' => (string) Str::uuid(), 'location_id' => $f['location']->id,
            'batch_id' => $f['batch']->id, 'unit' => 'unit', 'quantity' => '3.000', 'kind' => 'usage', 'reason' => 'wound_care']);
        $usage->reverse($this->staff('ca_supervisor'), $reversed, ['expected_branch_id' => $this->branch->id, 'retry_key' => (string) Str::uuid(), 'reason' => 'recorded_in_error']);
        // 6 moved to a store shelf at the branch: out of the dispensary's figures, into the shelf's.
        $shelf = new InventoryLocation;
        $shelf->forceFill(['public_id' => (string) Str::uuid(), 'organisation_id' => $this->branch->organisation_id, 'branch_id' => $this->branch->id,
            'code' => 'SH-SHELF-'.Str::upper(Str::random(5)), 'name' => 'Synthetic shelf', 'type' => InventoryLocation::TYPE_BRANCH_STORE, 'is_active' => true])->save();
        app(InventoryMovementService::class)->transfer($this->staff('ca_supervisor'), ['expected_branch_id' => $this->branch->id, 'sku_public_id' => $f['sku']->public_id,
            'batch_public_id' => $f['batch']->public_id, 'source_location_public_id' => $f['location']->public_id,
            'destination_location_public_id' => $shelf->public_id, 'quantity' => '6.000']);
        // An inactive SKU never shows.
        DB::table('inventory_skus')->where('id', $hidden['sku']->id)->update(['is_active' => false]);

        $health = $this->page($ca);
        $rows = collect($health['rows'])->keyBy('location');
        $this->assertSame(2, $health['total']);
        // Dispensary: opening 40, out 4 + 3 + 6, in 3 (the reversal): closing 30, average 35. Used 4.
        $this->assertSame(['30.000', '4.000', '35.000', '0.11'], [$rows['Synthetic governed dispensary']['onHand'], $rows['Synthetic governed dispensary']['used'],
            $rows['Synthetic governed dispensary']['averageOnHand'], $rows['Synthetic governed dispensary']['turnover']]);
        // Shelf: opening 0, closing 6, nothing used.
        $this->assertSame(['6.000', '3.000', true], [$rows['Synthetic shelf']['onHand'], $rows['Synthetic shelf']['averageOnHand'], $rows['Synthetic shelf']['noUse']]);

        // Held stock with use: days on hand reads no usable stock.
        app(InventoryBatchHoldService::class)->act($this->staff('ca_supervisor'), $f['batch']->public_id, 'place',
            ['expected_branch_id' => $this->branch->id, 'lock_version' => 0, 'retry_key' => (string) Str::uuid(), 'reason' => 'damaged']);
        $dispensary = collect($this->page($ca)['rows'])->firstWhere('location', 'Synthetic governed dispensary');
        $this->assertSame(['0.000', 0, false], [$dispensary['usable'], $dispensary['daysOnHand'], $dispensary['noUse']]);

        // A search narrows the list but never the summary; it matches item names and locations too.
        $all = $this->page($ca)['summary'];
        $searched = $this->page($ca, ['q' => 'synthetic SHELF']);
        $this->assertSame([1, $all], [$searched['total'], $searched['summary']]);
        $this->assertSame(2, $this->page($ca, ['q' => 'governed item'])['total']);
    }

    public function test_only_inventory_viewers_at_the_active_branch_open_it(): void
    {
        $this->actingAs($this->staff('resident_doctor'))->get(route('inventory.stock-health'))->assertForbidden();
        $this->assertSame(0, $this->page($this->staff('finance_officer'))['total']);
        $this->actingAs($this->staff('ca'))->get(route('inventory.stock-health'))->assertHeader('Cache-Control')
            ->assertInertia(fn ($page) => $page->component('Inventory/StockHealth'));
    }
}
