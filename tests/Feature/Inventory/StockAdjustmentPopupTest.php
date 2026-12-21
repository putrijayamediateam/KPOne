<?php

namespace Tests\Feature\Inventory;

use App\Domain\Access\BranchAccessService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Visit\VisitTestCase;
use Tests\Support\GovernedStockFixture;

/**
 * Run test (owner, 21 Dec 2026, "yes buat 1,2,3,4"): the prototype's Stock adjustment pop-up reads the batches one may
 * write off, a write-off saved from it gets the prototype's WO number, and the Write-offs list shows it.
 */
final class StockAdjustmentPopupTest extends VisitTestCase
{
    private function actorAt(string $role): User
    {
        $actor = (new GovernedStockFixture($this->branch))->actor($role);
        app(BranchAccessService::class)->select($actor, $this->branch);

        return $actor;
    }

    public function test_the_pop_up_lists_batches_by_place_and_a_write_off_gets_its_wo_number(): void
    {
        $here = (new GovernedStockFixture($this->branch))->build('10.000');
        $central = (new GovernedStockFixture($this->branch))->build('5.000');
        DB::table('inventory_locations')->where('id', $central['location']->id)->update(['branch_id' => null]);
        $supervisor = $this->actorAt('ca_supervisor');

        $json = $this->actingAs($supervisor)->getJson(route('inventory.stock-adjustment', ['sku' => $here['sku']->public_id]))->assertOk()->json();
        $this->assertTrue($json['can']['writeOff']);
        $this->assertTrue($json['can']['recordReturn']);
        $this->assertSame([[$here['balance']->id, $this->branch->name, '10.000']], array_map(fn (array $b): array => [$b['balanceId'], $b['place'], $b['quantity']], $json['batches']));
        // A branch CA without write-off rights gets no batches; the Store Admin sees only the central store's.
        $this->assertSame([], $this->actingAs($this->actorAt('ca'))->getJson(route('inventory.stock-adjustment', ['sku' => $here['sku']->public_id]))->json('batches'));
        $store = $this->actorAt('store_admin');
        $this->assertSame([], $this->actingAs($store)->getJson(route('inventory.stock-adjustment', ['sku' => $here['sku']->public_id]))->json('batches'));
        $this->assertSame(['Central store (HQ)'], array_column($this->actingAs($store)->getJson(route('inventory.stock-adjustment', ['sku' => $central['sku']->public_id]))->json('batches'), 'place'));

        $post = fn (array $f): array => ['expected_branch_id' => $this->branch->id, 'lock_version' => 0, 'retry_key' => (string) Str::uuid(), 'balance_id' => $f['balance']->id,
            'balance_version' => $f['balance']->lock_version, 'unit' => 'unit', 'quantity' => '2', 'reason' => 'damaged', 'disposal_reference' => 'SYN-DISP-1'];
        $this->actingAs($supervisor)->post(route('inventory.governed.store', 'writeoff'), $post($here))->assertRedirect(route('inventory.governed-writeoffs'));
        $this->actingAs($store)->post(route('inventory.governed.store', 'writeoff'), $post($central))
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Write-off WO-'.now('Asia/Kuala_Lumpur')->format('ym').'-002 waits for another person to approve. Stock leaves only after approval.']);

        $rows = $this->actingAs($supervisor)->get(route('inventory.governed-writeoffs'))->assertOk()->viewData('page')['props']['stock']['cases']['rows'];
        $this->assertSame(['Central store (HQ)', $this->branch->name], array_column($rows, 'place'));
        $this->assertMatchesRegularExpression('/^WO-\d{4}-002$/', $rows[0]['number']);
        $this->assertMatchesRegularExpression('/^WO-\d{4}-001$/', $rows[1]['number']);
    }
}
