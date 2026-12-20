<?php

namespace Tests\Feature\Inventory;

use App\Domain\Access\BranchAccessService;
use App\Domain\Clinical\Dispensary\Services\DispensaryService;
use App\Domain\Organisation\Inventory\Services\CycleCountService;
use App\Domain\Organisation\Inventory\Services\StockHealthService;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Visit\VisitTestCase;
use Tests\Support\GovernedStockFixture;
use Tests\Support\OtcDispensaryFixtures;

/**
 * Fast / Slow moving on Stock health (owner, 30 Nov 2026): one chip per SKU and location from the existing ABC ranking of
 * dispensing at the branch in the last 90 days. Read only, same permission and branch scope as the list, no cost.
 * Every dispensing here is a real completed OTC dispensing, so the movements satisfy the ledger's own rules.
 */
final class StockMovingTest extends VisitTestCase
{
    use OtcDispensaryFixtures;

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
        // Owner, 21 Dec 2026 (card A): the page now shows the prototype's Slow moving list; these rules are read from the
        // service, which the stock health CSV still uses with every filter.
        $this->actingAs($actor);

        return app(StockHealthService::class)->page($actor, $query);
    }

    /** @return array<string, string|null> sku code => movement label on the page */
    private function labels(User $actor, array $query = []): array
    {
        return collect($this->health($actor, $query)['rows'])->pluck('movement', 'skuCode')->all();
    }

    /** One real completed OTC dispensing of a small quantity from the fixture's location and batch. */
    private function dispense(array $f): void
    {
        $visit = $this->register($f['ca'], $this->patient());
        $g = [...$f, 'visit' => $visit];
        $case = $this->open($g);
        $this->confirmAllergy($g, $case);
        app(DispensaryService::class)->addItem($g['ca'], $case->refresh(), $this->addPayload($g, $case, '0.100'));
        $this->complete($g, $case);
    }

    private function dispenseTimes(array $f, int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->dispense($f);
        }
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

    public function test_classes_labels_and_filter_at_the_eighty_and_ninety_five_per_cent_boundaries(): void
    {
        $this->travelTo(CarbonImmutable::now($this->branch->timezone)->setTime(10, 0));
        // 20 real dispensings: 16 is exactly the first 80% (A), the next 3 end at 95% (B), the last 1 is C.
        $a = $this->fixture();
        $b = $this->fixture();
        $c = $this->fixture();
        $idle = $this->fixture();
        $this->dispenseTimes($a, 16);
        $this->dispenseTimes($b, 3);
        $this->dispenseTimes($c, 1);
        $viewer = $this->staff('ca_supervisor');

        $classes = app(CycleCountService::class)->movementClasses($viewer, $this->branch);
        $this->assertSame('A', $classes[$a['sku']->id]);
        $this->assertSame('B', $classes[$b['sku']->id]);
        $this->assertSame('C', $classes[$c['sku']->id]);
        $this->assertArrayNotHasKey($idle['sku']->id, $classes);

        // The page: fast, normal, slow, and an item with stock but no dispensing is slow too.
        $labels = $this->labels($viewer);
        $this->assertSame('fast', $labels[$a['sku']->sku_code]);
        $this->assertSame('normal', $labels[$b['sku']->sku_code]);
        $this->assertSame('slow', $labels[$c['sku']->sku_code]);
        $this->assertSame('slow', $labels[$idle['sku']->sku_code]);

        // The filter keeps only fast, or only slow (the dispensed-rarely one and the idle one), and refuses anything else.
        $this->assertSame([$a['sku']->sku_code], array_keys($this->labels($viewer, ['move' => 'fast'])));
        $this->assertEqualsCanonicalizing([$c['sku']->sku_code, $idle['sku']->sku_code], array_keys($this->labels($viewer, ['move' => 'slow'])));
        $this->assertSame('fast', $this->health($viewer, ['move' => 'fast'])['filters']['move']);
        $this->assertThrows(fn () => $this->health($viewer, ['move' => 'bogus']), ValidationException::class, 'move');

        // No cost or value is sent with a row.
        $row = collect($this->health($viewer)['rows'])->firstWhere('skuCode', $a['sku']->sku_code);
        foreach (array_keys($row) as $key) {
            $this->assertStringNotContainsString('cost', strtolower($key));
            $this->assertStringNotContainsString('value', strtolower($key));
        }

        // The cycle counts' controlled-medicine override (always class A) does not make an idle medicine "fast" here.
        DB::table('medicine_catalogue_items')->where('id', $idle['medicine']->id)->update(['is_controlled' => true]);
        $this->assertSame('A', app(CycleCountService::class)->classes($viewer, $this->branch)[$idle['sku']->id]);
        $this->assertSame('slow', $this->labels($viewer)[$idle['sku']->sku_code]);
    }

    public function test_dispensing_older_than_ninety_days_and_at_another_branch_does_not_count(): void
    {
        $now = CarbonImmutable::now($this->branch->timezone)->setTime(10, 0);
        $this->travelTo($now->subDays(100));
        $old = $this->fixture();
        $this->travelTo($now->subDays(95));
        $this->dispenseTimes($old, 2);
        $this->travelTo($now->subDays(2));
        $here = $this->fixture();
        $this->dispenseTimes($here, 1);
        $this->travelTo($now);
        DB::table('inventory_batches')->whereIn('id', [$old['batch']->id, $here['batch']->id])->update(['expiry_date' => $now->addMonths(6)->toDateString()]);
        $viewer = $this->staff('ca_supervisor');
        $service = app(CycleCountService::class);

        // Only the dispensing here inside the window ranks; the old dispensing is left out.
        $this->assertSame([$here['sku']->id => 'A'], $service->movementClasses($viewer, $this->branch));
        $labels = $this->labels($viewer);
        $this->assertSame('fast', $labels[$here['sku']->sku_code]);
        $this->assertSame('slow', $labels[$old['sku']->sku_code]);

        // Another branch sees none of this branch's dispensing.
        $other = Branch::query()->where('organisation_id', $this->branch->organisation_id)->whereKeyNot($this->branch->id)->orderBy('id')->firstOrFail();
        $this->assertSame([], $service->movementClasses($this->staff('ca_supervisor', $other), $other));
    }

    public function test_the_gate_is_the_stock_list_permission(): void
    {
        $f = $this->fixture();
        $this->dispense($f);

        $this->actingAs($this->staff('queue_display'))->get(route('inventory.stock-health', ['move' => 'fast']))->assertForbidden();
        $this->assertSame('fast', $this->labels($this->staff('ca_supervisor'))[$f['sku']->sku_code]);
    }
}
