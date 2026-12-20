<?php

namespace Tests\Feature\Inventory;

use App\Domain\Access\BranchAccessService;
use App\Domain\Clinical\Dispensary\Services\DispensaryService;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Visit\VisitTestCase;
use Tests\Support\GovernedStockFixture;
use Tests\Support\OtcDispensaryFixtures;

/** Inventory build, slice 4 (owner, 18 Dec 2026): the Reports dashboard, read only. */
final class InventoryDashboardTest extends VisitTestCase
{
    use OtcDispensaryFixtures;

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
        return $this->actingAs($actor)->get(route('inventory.dashboard', $query))->assertOk()->viewData('page')['props']['dashboard'];
    }

    /** One real completed OTC dispensing, so the movement satisfies the ledger's own rules. */
    private function dispense(array $f, string $quantity): void
    {
        $visit = $this->register($f['ca'], $this->patient());
        $g = [...$f, 'visit' => $visit];
        $case = $this->open($g);
        $this->confirmAllergy($g, $case);
        app(DispensaryService::class)->addItem($g['ca'], $case->refresh(), $this->addPayload($g, $case, $quantity));
        $this->complete($g, $case);
    }

    public function test_units_per_day_and_product_follow_the_period_and_never_show_money_without_the_sales_permission(): void
    {
        $now = now();
        $this->travelTo($now->copy()->subDays(20));
        $f = $this->fixture();
        $this->dispense($f, '3.000');
        $this->travelTo($now->copy()->subDays(3));
        $this->dispense($f, '2.000');
        $this->travelTo($now);
        $this->dispense($f, '1.000');

        // Owner, 21 Dec 2026 (card A): the shared report period (This month, Last month, Last 30 days, Choose dates).
        $dashboard = $this->page($this->staff('ca'), ['period' => '30']);
        $this->assertSame(['branch' => 'all', 'metric' => 'units'], $dashboard['filters']);
        $this->assertSame('30', $dashboard['period']['key']);
        $this->assertFalse($dashboard['canSales']);
        $this->assertNull($dashboard['bills']);
        $this->assertCount(30, $dashboard['days']);
        $this->assertSame(1.0, end($dashboard['days'])['units']);
        $row = $dashboard['products'][0];
        $this->assertSame([$f['sku']->sku_code, 6.0, 4.0], [$row['code'], $row['units'], $row['onHand']]);
        // 6 used in the last 90 days: 4 on hand lasts 60 days.
        $this->assertSame(60, $row['daysLeft']);
        $this->assertSame([(string) $this->branch->id => 6.0], $row['unitsByBranch']);
        $this->assertNotNull($row['nextExpiry']);
        $this->assertSame(0, $row['sen']);

        // The last 7 days leave out the use 20 days ago; a CA cannot ask for sales.
        $today = now($this->branch->timezone);
        $week = $this->page($this->staff('ca'), ['period' => 'pick', 'from' => $today->copy()->subDays(6)->toDateString(), 'to' => $today->toDateString(), 'metric' => 'sales']);
        $this->assertCount(7, $week['days']);
        $this->assertSame([3.0, 'units'], [$week['products'][0]['units'], $week['filters']['metric']]);
        $this->assertSame(6, count($dashboard['expiry']));
    }

    public function test_sales_holders_see_sales_and_each_opening_is_audited(): void
    {
        (new GovernedStockFixture($this->branch))->build('10.000');
        $before = DB::table('audit_logs')->where('event', 'inventory.dashboard.viewed')->count();
        $dashboard = $this->page($this->staff('finance_officer'), ['metric' => 'sales']);
        $this->assertTrue($dashboard['canSales']);
        $this->assertSame('sales', $dashboard['filters']['metric']);
        $this->assertSame(0, $dashboard['bills']);
        $this->assertSame($before + 1, DB::table('audit_logs')->where('event', 'inventory.dashboard.viewed')->count());
    }

    public function test_only_inventory_viewers_open_it_and_a_bad_period_is_refused(): void
    {
        $this->actingAs($this->staff('resident_doctor'))->get(route('inventory.dashboard'))->assertForbidden();
        $this->actingAs($this->staff('ca'))->get(route('inventory.dashboard', ['period' => '45']))->assertSessionHasErrors('period');
        $this->actingAs($this->staff('ca'))->get(route('inventory.dashboard'))->assertInertia(fn ($page) => $page->component('Inventory/Dashboard'));
    }
}
