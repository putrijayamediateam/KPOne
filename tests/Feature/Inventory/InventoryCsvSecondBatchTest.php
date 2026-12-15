<?php

namespace Tests\Feature\Inventory;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Services\GovernedStockService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Visit\VisitTestCase;
use Tests\Support\GovernedStockFixture;

/** CSV downloads, second batch (owner, 15 Dec 2026, "Reuse, CSV only"). */
class InventoryCsvSecondBatchTest extends VisitTestCase
{
    private function at(string $role): User
    {
        $actor = (new GovernedStockFixture($this->branch))->actor($role);
        app(BranchAccessService::class)->select($actor, $this->branch);
        $this->actingAs($actor);

        return $actor;
    }

    /** @param array<string, mixed> $f */
    private function openCount(array $f): int
    {
        $balance = DB::table('inventory_stock_balances')->where('id', $f['balance']->id)->sole();

        return app(GovernedStockService::class)->propose($f['proposer'], 'count', ['expected_branch_id' => $this->branch->id, 'lock_version' => 0, 'retry_key' => (string) Str::uuid(), 'balance_id' => $balance->id, 'balance_version' => $balance->lock_version, 'unit' => 'unit']);
    }

    public function test_each_page_downloads_its_csv_for_the_director_with_one_audit_row_and_no_data_in_it(): void
    {
        $this->at('director');
        $files = [
            'stock-value' => 'Medicine,SKU,Group,Quantity,Unit,"Quantity without cost","Average cost (RM)","Value (RM)","Includes an estimate","Self-pay price (RM)","Margin (%)"',
            'medicine-sales' => 'Medicine,Code,"Quantity sold","Sales (RM)","Cost (RM)","Profit (RM)","Margin (%)",Cost,"Lines below cost","Free lines"',
            'stock-health' => 'Medicine,SKU,Place,"On hand",Usable,Unit,"Used in the period","Days on hand","Not used","Over the holding limit",Moving,Expired,"Expiry loss (%)"',
            'purchase-orders' => '"PO number",Status,Supplier,"Deliver to","Created on",Medicine,SKU,Ordered,Received,"Still to come",Unit',
            'count-results' => 'Opened,Finished,Medicine,SKU,Batch,Place,Expected,Counted,Difference,Unit,Result',
        ];
        foreach ($files as $kind => $headings) {
            $response = $this->get(route('inventory.download', $kind))->assertOk()->assertHeaderContains('Cache-Control', 'no-store');
            $this->assertStringStartsWith('text/csv', (string) $response->headers->get('Content-Type'), $kind);
            $this->assertStringContainsString($headings, $response->getContent(), $kind);
            $this->assertSame(1, DB::table('audit_logs')->where('event', 'inventory.'.str_replace('-', '_', $kind).'.exported')->count(), $kind);
        }
    }

    public function test_count_results_list_finished_counts_only_so_a_waiting_count_stays_blind(): void
    {
        $finished = (new GovernedStockFixture($this->branch))->build('10.000');
        $id = $this->openCount($finished);
        app(GovernedStockService::class)->act($finished['proposer'], $id, 'counted', ['expected_branch_id' => $this->branch->id, 'lock_version' => 1, 'retry_key' => (string) Str::uuid(), 'quantity' => '10.000', 'unit' => 'unit']);
        $waiting = (new GovernedStockFixture($this->branch))->build('7.000');
        $this->openCount($waiting);

        $this->at('director');
        $csv = $this->get(route('inventory.download', 'count-results'))->assertOk()->getContent();
        $this->assertStringContainsString($finished['batch']->batch_number.',"Synthetic governed dispensary",10.000,10.000,0.000,unit,"No difference"', $csv);
        $this->assertStringNotContainsString($waiting['batch']->batch_number, $csv);
    }

    public function test_each_download_needs_the_export_permission_and_its_page_permission(): void
    {
        // A Store Admin may download Not moving but not Stock value or Medicine sales, whose pages they cannot open.
        $this->at('store_admin');
        $this->get(route('inventory.download', 'stock-health'))->assertOk();
        $this->get(route('inventory.download', 'stock-value'))->assertForbidden();
        $this->get(route('inventory.download', 'medicine-sales'))->assertForbidden();
        $this->get(route('inventory.stock-health'))->assertInertia(fn ($page) => $page->where('canDownload', true));

        foreach (['ca', 'ca_supervisor', 'account_assistant'] as $role) {
            $this->at($role);
            foreach (['stock-health', 'purchase-orders', 'count-results'] as $kind) {
                $this->get(route('inventory.download', $kind))->assertForbidden();
            }
        }
        $this->get(route('inventory.stock-health'))->assertInertia(fn ($page) => $page->where('canDownload', false));
        $this->assertSame(0, DB::table('audit_logs')->where('event', 'like', 'inventory.%.exported')->whereNotIn('event', ['inventory.stock_health.exported'])->count());
    }
}
