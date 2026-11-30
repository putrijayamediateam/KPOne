<?php

namespace Tests\Feature\Inventory;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Models\StockMovement;
use App\Domain\Organisation\Inventory\Services\CycleCountService;
use App\Domain\Organisation\Inventory\Services\StockHealthService;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Visit\VisitTestCase;
use Tests\Support\GovernedStockFixture;

/**
 * Fast / Slow moving on Stock health (owner, 30 Nov 2026): one chip per SKU and location from the existing ABC ranking of
 * dispensing at the branch in the last 90 days. Read only, same permission and branch scope as the list, no cost.
 */
final class StockMovingTest extends VisitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Synthetic ledger rows only: a real dispense needs a whole visit and allocation. The shape check is dropped for this
        // test's transaction, before any fixture writes (PostgreSQL DDL is transactional, so the test rollback restores it).
        DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT IF EXISTS stock_movements_shape_check');
    }

    private function staff(string $role, ?Branch $branch = null): User
    {
        $branch ??= $this->branch;
        $actor = (new GovernedStockFixture($branch))->actor($role);
        app(BranchAccessService::class)->select($actor, $branch);

        return $actor;
    }

    /** @return array<string, mixed> */
    private function health(User $actor, array $query = []): array
    {
        return $this->actingAs($actor)->get(route('inventory.stock-health', $query))->assertOk()->viewData('page')['props']['health'];
    }

    /** @param array<string, mixed> $f */
    private function dispense(array $f, int $times, ?\DateTimeInterface $at = null): void
    {
        for ($i = 0; $i < $times; $i++) {
            $movement = new StockMovement;
            $movement->forceFill(['public_id' => (string) Str::uuid(), 'organisation_id' => $f['branch']->organisation_id, 'inventory_sku_id' => $f['sku']->id, 'inventory_batch_id' => $f['batch']->id,
                'source_location_id' => $f['location']->id, 'destination_location_id' => null, 'quantity' => '1.000',
                'unit_snapshot' => ['base_unit' => 'unit', 'input_unit' => 'unit', 'direction' => 'input_to_base', 'factor' => '1.000', 'precision' => 3],
                'movement_type' => StockMovement::TYPE_DISPENSE, 'reference_type' => 'synthetic_dispense', 'reference_public_id' => (string) Str::uuid(),
                'actor_user_id' => $f['proposer']->id, 'occurred_at' => ($at ?? now())->format('Y-m-d H:i:sP')])->save();
        }
    }

    /** @return array<string, string|null> sku code => movement label on the page */
    private function labels(User $actor, array $query = []): array
    {
        return collect($this->health($actor, $query)['rows'])->pluck('movement', 'skuCode')->all();
    }

    public function test_the_label_follows_the_abc_class_and_stock_on_hand(): void
    {
        $this->assertSame('fast', StockHealthService::movement('A', 0));
        $this->assertSame('normal', StockHealthService::movement('B', 0));
        $this->assertSame('slow', StockHealthService::movement('C', 0));
        // Stock on hand and no dispensing in 90 days is slow; nothing on hand and nothing dispensed has no label.
        $this->assertSame('slow', StockHealthService::movement(null, 1000));
        $this->assertNull(StockHealthService::movement(null, 0));
    }

    public function test_classes_at_the_eighty_and_ninety_five_per_cent_boundaries(): void
    {
        // 100 dispensing movements: 80 is exactly the first 80% (A), the next 15 end at 95% (B), the last 5 are C.
        $a = (new GovernedStockFixture($this->branch))->build('200.000');
        $b = (new GovernedStockFixture($this->branch))->build('200.000');
        $c = (new GovernedStockFixture($this->branch))->build('200.000');
        $this->dispense($a, 80);
        $this->dispense($b, 15);
        $this->dispense($c, 5);

        $classes = app(CycleCountService::class)->movementClasses($this->staff('ca_supervisor'), $this->branch);

        $this->assertSame('A', $classes[$a['sku']->id]);
        $this->assertSame('B', $classes[$b['sku']->id]);
        $this->assertSame('C', $classes[$c['sku']->id]);
    }

    public function test_the_page_shows_fast_normal_and_slow_and_a_never_dispensed_item_is_slow(): void
    {
        $fast = (new GovernedStockFixture($this->branch))->build('200.000');
        $normal = (new GovernedStockFixture($this->branch))->build('200.000');
        $slow = (new GovernedStockFixture($this->branch))->build('200.000');
        $idle = (new GovernedStockFixture($this->branch))->build('50.000');
        $this->dispense($fast, 80);
        $this->dispense($normal, 15);
        $this->dispense($slow, 5);
        $viewer = $this->staff('ca_supervisor');

        $labels = $this->labels($viewer);

        $this->assertSame('fast', $labels[$fast['sku']->sku_code]);
        $this->assertSame('normal', $labels[$normal['sku']->sku_code]);
        $this->assertSame('slow', $labels[$slow['sku']->sku_code]);
        $this->assertSame('slow', $labels[$idle['sku']->sku_code]);
    }

    public function test_the_filter_keeps_only_fast_or_only_slow(): void
    {
        $fast = (new GovernedStockFixture($this->branch))->build('200.000');
        $slow = (new GovernedStockFixture($this->branch))->build('200.000');
        $normal = (new GovernedStockFixture($this->branch))->build('200.000');
        $this->dispense($fast, 80);
        $this->dispense($normal, 15);
        $this->dispense($slow, 5);
        $viewer = $this->staff('ca_supervisor');

        $this->assertSame([$fast['sku']->sku_code], array_keys($this->labels($viewer, ['move' => 'fast'])));
        $this->assertSame([$slow['sku']->sku_code], array_keys($this->labels($viewer, ['move' => 'slow'])));
        $this->assertCount(3, $this->labels($viewer));
        $this->assertSame('fast', $this->health($viewer, ['move' => 'fast'])['filters']['move']);
        $this->actingAs($viewer)->get(route('inventory.stock-health', ['move' => 'bogus']))->assertSessionHasErrors('move');
    }

    public function test_dispensing_older_than_ninety_days_and_at_another_branch_does_not_count(): void
    {
        $old = (new GovernedStockFixture($this->branch))->build('50.000');
        $here = (new GovernedStockFixture($this->branch))->build('50.000');
        $other = Branch::query()->where('organisation_id', $this->branch->organisation_id)->whereKeyNot($this->branch->id)->orderBy('id')->firstOrFail();
        $elsewhere = (new GovernedStockFixture($other))->build('50.000');
        $this->dispense($old, 30, now()->subDays(91));
        $this->dispense($elsewhere, 30);
        $this->dispense($here, 1);
        $classes = app(CycleCountService::class)->movementClasses($this->staff('ca_supervisor'), $this->branch);

        // Only the one dispensing here in the window ranks; the old and the other branch's movements are left out.
        $this->assertSame([$here['sku']->id => 'A'], $classes);
        $labels = $this->labels($this->staff('ca_supervisor'));
        $this->assertSame('fast', $labels[$here['sku']->sku_code]);
        $this->assertSame('slow', $labels[$old['sku']->sku_code]);
        $this->assertArrayNotHasKey($elsewhere['sku']->sku_code, $labels);
    }

    public function test_the_gate_is_the_stock_list_permission_and_no_cost_is_sent(): void
    {
        $f = (new GovernedStockFixture($this->branch))->build('10.000');
        $this->dispense($f, 1);
        $viewer = $this->staff('ca_supervisor');
        $row = collect($this->health($viewer)['rows'])->firstWhere('skuCode', $f['sku']->sku_code);

        $this->assertSame('fast', $row['movement']);
        foreach (array_keys($row) as $key) {
            $this->assertStringNotContainsString('cost', strtolower($key));
            $this->assertStringNotContainsString('value', strtolower($key));
        }

        // A role without inventory.view.branch is refused, as for the rest of Stock health.
        $this->actingAs($this->staff('queue_display'))->get(route('inventory.stock-health', ['move' => 'fast']))->assertForbidden();
    }
}
