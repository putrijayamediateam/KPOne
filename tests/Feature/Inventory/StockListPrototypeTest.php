<?php

namespace Tests\Feature\Inventory;

use App\Domain\Access\BranchAccessService;
use App\Domain\Clinical\Models\MedicineCatalogueItem;
use App\Domain\Organisation\Inventory\Models\InventoryBatch;
use App\Domain\Organisation\Inventory\Models\InventoryLocation;
use App\Domain\Organisation\Inventory\Services\InventoryBatchHoldService;
use App\Domain\Organisation\Inventory\Services\InventoryRecallService;
use App\Domain\Organisation\Inventory\Services\TreatmentUsageService;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Visit\VisitTestCase;
use Tests\Support\GovernedStockFixture;

/**
 * Owner, 18 Dec 2026 (3:39pm): the Stock list and Reorder levels tabs look like the prototype. One row per medicine with
 * its batches, use a day, days left and first expiry; value at cost only for cost holders; branch staff locked to their
 * branch; reorder levels per place, changed only where this person may save.
 */
final class StockListPrototypeTest extends VisitTestCase
{
    private Branch $other;

    /** @var array<string, mixed> */
    private array $f;

    private InventoryLocation $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-25 10:00:00', $this->branch->timezone));
        $this->other = Branch::query()->where('organisation_id', $this->branch->organisation_id)->whereKeyNot($this->branch->id)->where('is_active', true)->orderBy('id')->firstOrFail();
        $this->f = (new GovernedStockFixture($this->branch))->build('20.000');
        $this->store = $this->location(null, 'Synthetic central store');
    }

    private function location(?Branch $branch, string $name): InventoryLocation
    {
        $location = new InventoryLocation;
        $location->forceFill(['public_id' => (string) Str::uuid(), 'organisation_id' => $this->branch->organisation_id, 'branch_id' => $branch?->id,
            'code' => 'SL-'.Str::upper(Str::random(8)), 'name' => $name, 'type' => InventoryLocation::TYPE_BRANCH_STORE, 'is_active' => true])->save();

        return $location;
    }

    private function batch(string $expiry, string $status = 'available'): InventoryBatch
    {
        $batch = new InventoryBatch;
        $batch->forceFill(['public_id' => (string) Str::uuid(), 'organisation_id' => $this->branch->organisation_id, 'inventory_sku_id' => $this->f['sku']->id,
            'batch_number' => 'SL-'.Str::upper(Str::random(6)), 'expiry_date' => $expiry, 'received_at' => now()->subDays(3), 'status' => $status])->save();

        return $batch;
    }

    private function balance(InventoryLocation $location, InventoryBatch $batch, string $quantity): void
    {
        DB::table('inventory_stock_balances')->insert(['organisation_id' => $this->branch->organisation_id, 'inventory_location_id' => $location->id, 'inventory_sku_id' => $this->f['sku']->id,
            'inventory_batch_id' => $batch->id, 'quantity' => $quantity, 'lock_version' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function staff(string $role): User
    {
        $actor = (new GovernedStockFixture($this->branch))->actor($role);
        app(BranchAccessService::class)->select($actor, $this->branch);

        return $actor;
    }

    /** @return array<string, mixed> */
    private function list(User $actor, array $query = []): array
    {
        return $this->actingAs($actor)->get(route('inventory.index', $query))->assertOk()->viewData('page')['props']['stockList'];
    }

    public function test_one_row_per_medicine_with_batches_use_days_left_and_first_expiry(): void
    {
        // 20 at our branch (fixture batch), 70 in the Central store from an earlier batch, a held batch at the other branch.
        $early = $this->batch(now($this->branch->timezone)->addMonths(2)->toDateString());
        $this->balance($this->store, $early, '70.000');
        $theirs = $this->location($this->other, 'Synthetic other store');
        $this->balance($theirs, $this->batch(now($this->branch->timezone)->addYear()->toDateString(), 'quarantined'), '5.000');
        // 9 used over the last 90 days at our branch = 0.1 a day.
        $this->travelTo(now()->subDays(3));
        app(TreatmentUsageService::class)->record($this->staff('ca'), ['expected_branch_id' => $this->branch->id, 'retry_key' => (string) Str::uuid(),
            'location_id' => $this->f['location']->id, 'batch_id' => $this->f['batch']->id, 'unit' => $this->f['sku']->stock_unit, 'quantity' => '9.000', 'kind' => 'usage', 'reason' => 'wound_care']);
        $this->travelBack();
        $this->travelTo(CarbonImmutable::parse('2026-11-25 10:00:00', $this->branch->timezone));

        $list = $this->list($this->staff('director'));
        $this->assertSame('all', $list['branch']);
        $this->assertFalse($list['locked']);
        $this->assertSame(['all', 'central'], array_slice(array_column($list['places'], 'value'), 0, 2));
        $this->assertTrue($list['canCost']);
        $this->assertArrayHasKey('valueSen', $list['tiles']);
        $row = $list['products'][0];
        $this->assertSame($this->f['sku']->sku_code, $row['code']);
        // 11 left at our branch after the use, 70 in the store, 5 held elsewhere.
        $this->assertEqualsWithDelta(86.0, $row['onHand'], 0.001);
        $this->assertSame(0.1, $row['perDay']);
        $this->assertSame(860, $row['daysLeft']);
        $this->assertSame($early->expiry_date->toDateString(), $row['firstExpiry']);
        $this->assertCount(3, $row['batches']);
        $this->assertTrue($row['batches'][0]['dispenseFirst']);
        $this->assertNull($row['batches'][0]['supplier'], 'A batch not received on a purchase order names no supplier.');
        $this->assertTrue(collect($row['batches'])->firstWhere('held', true) !== null);
        $this->assertSame([['place' => 'Central store', 'quantity' => 70.0]], $row['batches'][0]['split']);
        // The early store batch and the fixture's own (90 days) are both within 3 months.
        $this->assertSame(2, $list['tiles']['expiringBatches']);

        // One place at a time: the Central store only.
        $central = $this->list($this->staff('director'), ['branch' => 'central']);
        $this->assertEqualsWithDelta(70.0, $central['products'][0]['onHand'], 0.001);
    }

    public function test_items_with_nothing_in_the_place_are_listed_apart_and_controlled_items_are_marked(): void
    {
        $director = $this->staff('director');
        $medicine = MedicineCatalogueItem::factory()->create(['organisation_id' => $this->branch->organisation_id, 'is_controlled' => true]);
        DB::table('medicine_catalogue_inventory_skus')->insert(['organisation_id' => $this->branch->organisation_id, 'medicine_catalogue_item_id' => $medicine->id,
            'inventory_sku_id' => $this->f['sku']->id, 'is_active' => true,
            'approved_by_user_id' => $director->id, 'approved_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $code = $this->f['sku']->sku_code;

        $here = $this->list($director, ['branch' => 'b'.$this->branch->id]);
        $this->assertTrue(collect($here['products'])->firstWhere('code', $code)['controlled']);
        $this->assertNotContains($code, array_column($here['noStock'], 'code'));

        $there = $this->list($director, ['branch' => 'b'.$this->other->id]);
        $this->assertSame([], $there['products']);
        $row = collect($there['noStock'])->firstWhere('code', $code);
        $this->assertSame([true, 0, []], [$row['controlled'], $row['onHand'], $row['batches']]);

        DB::table('inventory_skus')->where('id', $this->f['sku']->id)->update(['is_active' => false]);
        $this->assertNotContains($code, array_column($this->list($director, ['branch' => 'b'.$this->other->id])['noStock'], 'code'));
        $this->assertArrayNotHasKey('valueSen', $this->list($this->staff('ca'))['noStock'][0] ?? []);
    }

    public function test_a_branch_hold_and_a_recall_mark_the_batch_held_and_never_dispense_first(): void
    {
        $director = $this->staff('director');
        $held = $this->f['batch'];
        $later = $this->batch($held->expiry_date->addYear()->toDateString());
        $this->balance($this->f['location'], $later, '5.000');
        $this->balance($this->store, $held, '5.000');
        $batches = fn (string $place): array => collect($this->list($director, ['branch' => $place])['products'][0]['batches'])
            ->mapWithKeys(fn (array $row): array => [$row['batch'] => [$row['held'], $row['dispenseFirst']]])->all();
        $here = 'b'.$this->branch->id;
        $this->assertSame([false, true], $batches($here)[$held->batch_number]);

        app(InventoryBatchHoldService::class)->act($director, $held->public_id, 'place', ['expected_branch_id' => $this->branch->id, 'lock_version' => 0,
            'reason' => 'damaged', 'retry_key' => (string) Str::uuid()]);
        $this->assertSame([[true, false], [false, true]], [$batches($here)[$held->batch_number], $batches($here)[$later->batch_number]]);
        $this->assertFalse($batches('central')[$held->batch_number][0], 'A branch hold does not reach the Central store.');

        app(InventoryRecallService::class)->start($director, ['expected_branch_id' => $this->branch->id, 'idempotency_key' => (string) Str::uuid(),
            'sku_public_id' => $this->f['sku']->public_id, 'batch_public_ids' => [$held->public_id], 'reason' => 'supplier_recall']);
        $this->assertTrue($batches('central')[$held->batch_number][0], 'A recall reaches every place.');
    }

    public function test_branch_staff_are_locked_to_their_branch_and_never_get_cost(): void
    {
        $this->balance($this->store, $this->batch(now($this->branch->timezone)->addYear()->toDateString()), '70.000');

        $list = $this->list($this->staff('ca'), ['branch' => 'central']);
        $this->assertTrue($list['locked']);
        $this->assertSame('b'.$this->branch->id, $list['branch']);
        $this->assertSame([['value' => 'b'.$this->branch->id, 'label' => $this->branch->name]], $list['places']);
        $this->assertFalse($list['canCost']);
        $this->assertArrayNotHasKey('valueSen', $list['tiles']);
        $this->assertArrayNotHasKey('valueSen', $list['products'][0]);
        $this->assertEqualsWithDelta(20.0, $list['products'][0]['onHand'], 0.001);
    }

    public function test_reorder_levels_show_each_place_and_offer_only_savable_locations(): void
    {
        DB::table('inventory_reorder_levels')->insert(['organisation_id' => $this->branch->organisation_id, 'inventory_location_id' => $this->f['location']->id, 'inventory_sku_id' => $this->f['sku']->id,
            'reorder_level' => '25.000', 'max_level' => null, 'updated_by_user_id' => $this->f['proposer']->id, 'created_at' => now(), 'updated_at' => now()]);
        // 9 used over the last 90 days = 0.1 a day (stock 20 → 11).
        app(TreatmentUsageService::class)->record($this->staff('ca'), ['expected_branch_id' => $this->branch->id, 'retry_key' => (string) Str::uuid(),
            'location_id' => $this->f['location']->id, 'batch_id' => $this->f['batch']->id, 'unit' => $this->f['sku']->stock_unit, 'quantity' => '9.000', 'kind' => 'usage', 'reason' => 'wound_care']);

        $levels = $this->actingAs($this->staff('ca_supervisor'))->get(route('inventory.reorder-levels'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Inventory/ReorderLevels'))->viewData('page')['props']['levels'];
        $row = $levels['rows'][0];
        $ours = collect($row['cells'])->firstWhere('place', 'b'.$this->branch->id);
        $this->assertSame(['level' => 25.0, 'has' => 11.0, 'state' => 'below'], ['level' => $ours['level'], 'has' => $ours['has'], 'state' => $ours['state']]);
        $this->assertSame(1, $levels['below']);
        $this->assertTrue($levels['canEdit']);
        $this->assertContains($this->f['location']->public_id, array_column($row['editable'], 'locationPublicId'));
        // 4:19pm: "Keep at least N days" = level ÷ use a day (25 ÷ 0.1), and each savable location carries its use a day.
        $this->assertSame(250, $row['days']);
        $this->assertSame(0.1, collect($row['editable'])->firstWhere('locationPublicId', $this->f['location']->public_id)['perDay']);
        $this->assertSame(7, $levels['centralDays']);

        // A CA may look but not change.
        $ca = $this->actingAs($this->staff('ca'))->get(route('inventory.reorder-levels'))->assertOk()->viewData('page')['props']['levels'];
        $this->assertFalse($ca['canEdit']);
        $this->assertSame([], $ca['rows'][0]['editable']);
    }

    public function test_movement_pop_up_lists_one_medicine_with_tiles_and_balance_after_each_line(): void
    {
        $ca = $this->staff('ca');
        app(TreatmentUsageService::class)->record($ca, ['expected_branch_id' => $this->branch->id, 'retry_key' => (string) Str::uuid(),
            'location_id' => $this->f['location']->id, 'batch_id' => $this->f['batch']->id, 'unit' => $this->f['sku']->stock_unit, 'quantity' => '9.000', 'kind' => 'usage', 'reason' => 'wound_care']);
        // Stock in the Central store is outside a CA's branch and never counts here.
        $this->balance($this->store, $this->batch(now($this->branch->timezone)->addYear()->toDateString()), '70.000');

        $ledger = $this->actingAs($ca)->getJson(route('inventory.movement', ['code' => $this->f['sku']->sku_code, 'branch' => 'central']))->assertOk()->json();
        $this->assertSame('b'.$this->branch->id, $ledger['branch']);
        $this->assertSame('11', $ledger['tiles']['now']);
        $this->assertSame('9', $ledger['tiles']['out']);
        $usage = $ledger['rows'][0];
        $this->assertSame(['Treatment Room Use', '−9', '11', $ca->name], [$usage['what'], $usage['quantity'], $usage['balance'], $usage['by']]);
        $this->assertSame($this->branch->name, $usage['place']);

        // One batch only, and an unknown medicine is not found.
        $batch = $this->actingAs($ca)->getJson(route('inventory.movement', ['code' => $this->f['sku']->sku_code, 'batch' => $this->f['batch']->batch_number]))->assertOk()->json();
        $this->assertSame($this->f['batch']->batch_number, $batch['batch']);
        $this->actingAs($ca)->getJson(route('inventory.movement', ['code' => 'NOPE-404']))->assertNotFound();
    }

    public function test_movement_csv_needs_the_activity_download_permission_and_is_audited(): void
    {
        $query = ['code' => $this->f['sku']->sku_code];
        $director = $this->staff('director');
        $this->assertTrue($director->can('inventory.activity.export.branch'));
        $this->actingAs($director)->get(route('inventory.movement.download', $query))->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertDatabaseHas('audit_logs', ['event' => 'inventory.movement.exported', 'actor_user_id' => $director->id]);

        $ca = $this->staff('ca');
        if (! $ca->can('inventory.activity.export.branch')) {
            $this->actingAs($ca)->get(route('inventory.movement.download', $query))->assertForbidden();
        }
    }
}
