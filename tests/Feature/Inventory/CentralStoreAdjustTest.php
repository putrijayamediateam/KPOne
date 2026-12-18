<?php

namespace Tests\Feature\Inventory;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Services\GovernedStockService;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Feature\Visit\VisitTestCase;
use Tests\Support\GovernedStockFixture;

/**
 * Inventory build, slice 6 (owner decision, 17 Dec 2026): the Store Admin adjusts Central store stock only, through the
 * governed write-off, and a different person at the branch approves it.
 */
final class CentralStoreAdjustTest extends VisitTestCase
{
    private function actorAt(string $role): User
    {
        $actor = (new GovernedStockFixture($this->branch))->actor($role);
        app(BranchAccessService::class)->select($actor, $this->branch);

        return $actor;
    }

    /** A Central store balance: the synthetic location loses its branch after the opening balance. */
    private function central(): array
    {
        $f = (new GovernedStockFixture($this->branch))->build('10.000');
        DB::table('inventory_locations')->where('id', $f['location']->id)->update(['branch_id' => null]);

        return $f;
    }

    private function writeoff(array $f, array $overrides = []): array
    {
        return ['expected_branch_id' => $this->branch->id, 'lock_version' => 0, 'retry_key' => (string) Str::uuid(), 'balance_id' => $f['balance']->id, 'balance_version' => $f['balance']->lock_version,
            'unit' => 'unit', 'quantity' => '2.000', 'reason' => 'damaged', 'disposal_reference' => 'SYN-DISPOSAL-C', ...$overrides];
    }

    public function test_the_store_admin_writes_off_central_store_stock_and_another_person_approves(): void
    {
        $f = $this->central();
        $store = $this->actorAt('store_admin');
        $service = app(GovernedStockService::class);
        $id = $service->propose($store, 'writeoff', $this->writeoff($f));
        $case = DB::table('inventory_governed_cases')->find($id);
        $this->assertSame([$this->branch->id, $f['location']->id], [(int) $case->branch_id, (int) $case->inventory_location_id]);

        // The proposer never approves; a Finance Officer at the branch does, and the stock moves.
        $finance = $this->actorAt('finance_officer');
        $service->act($finance, $id, 'approved', ['expected_branch_id' => $this->branch->id, 'lock_version' => 1, 'retry_key' => (string) Str::uuid()]);
        $this->assertSame('8.000', DB::table('inventory_stock_balances')->where('id', $f['balance']->id)->value('quantity'));

        // The Store Admin's list shows Central store stock to write off, and they may propose.
        $page = $service->page($store->fresh(), 'writeoff', []);
        $this->assertTrue($page['canPropose']);
        $this->assertContains($f['balance']->id, array_map(fn ($row): int => (int) $row->id, $page['targets']['rows']));
    }

    public function test_the_store_admin_never_adjusts_stock_at_a_branch_and_a_branch_ca_never_touches_the_central_store(): void
    {
        $branchStock = (new GovernedStockFixture($this->branch))->build('10.000');
        $store = $this->actorAt('store_admin');
        try {
            app(GovernedStockService::class)->propose($store, 'writeoff', $this->writeoff($branchStock));
            $this->fail('A Store Admin adjusted branch stock.');
        } catch (AuthorizationException $e) {
            $this->assertSame('You may adjust Central store stock only.', $e->getMessage());
        }
        $this->assertSame(0, DB::table('inventory_governed_cases')->count());

        // A CA has neither the adjust nor the warehouse permission, so Central store stock is not found for a count.
        $f = $this->central();
        $ca = $this->actorAt('ca');
        $ca->givePermissionTo('inventory.stocktake.branch');
        try {
            app(GovernedStockService::class)->propose($ca, 'count', ['expected_branch_id' => $this->branch->id, 'lock_version' => 0, 'retry_key' => (string) Str::uuid(),
                'balance_id' => $f['balance']->id, 'balance_version' => $f['balance']->lock_version, 'unit' => 'unit']);
            $this->fail('A branch CA reached Central store stock.');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
    }
}
