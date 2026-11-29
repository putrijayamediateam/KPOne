<?php

namespace Tests\Feature\Approvals;

use App\Domain\Access\BranchAccessService;
use App\Domain\Approvals\ApprovalInbox;
use App\Domain\Approvals\Sources\DispensaryReturnSource;
use App\Domain\Approvals\Sources\StockVarianceSource;
use App\Domain\Approvals\Sources\StockWriteOffSource;
use App\Domain\Clinical\Dispensary\Services\DispensaryReturnService;
use App\Domain\Clinical\Dispensary\Services\DispensaryService;
use App\Domain\Organisation\Inventory\Services\GovernedStockService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Visit\VisitTestCase;
use Tests\Support\GovernedStockFixture;
use Tests\Support\OtcDispensaryFixtures;

/**
 * Role homes A2: medicine returns, stock count variances and write-offs are Approvals sources. Each counts what its page lists as
 * waiting, minus what the person is barred from deciding (the maker never decides their own).
 */
final class StockApprovalSourcesTest extends VisitTestCase
{
    use OtcDispensaryFixtures;

    private function stockActor(string $role): User
    {
        $actor = (new GovernedStockFixture($this->branch))->actor($role);
        app(BranchAccessService::class)->select($actor, $this->branch);

        return $actor;
    }

    /** @param array<string, mixed> $f */
    private function proposal(array $f, array $overrides = []): array
    {
        return ['expected_branch_id' => $this->branch->id, 'lock_version' => 0, 'retry_key' => (string) Str::uuid(), 'balance_id' => $f['balance']->id,
            'balance_version' => DB::table('inventory_stock_balances')->where('id', $f['balance']->id)->value('lock_version'), 'unit' => 'unit', ...$overrides];
    }

    public function test_a_write_off_waits_for_everyone_but_its_proposer_and_a_variance_stays_on_its_own_source(): void
    {
        $f = (new GovernedStockFixture($this->branch))->build();
        $proposer = $f['proposer'];
        app(BranchAccessService::class)->select($proposer, $this->branch);
        $id = app(GovernedStockService::class)->propose($proposer, 'writeoff', $this->proposal($f, ['quantity' => '1.000', 'reason' => 'damaged', 'disposal_reference' => 'SYN-DISPOSAL']));
        $finance = $this->stockActor('finance_officer');

        $writeOffs = app(StockWriteOffSource::class);
        $this->assertSame(0, $writeOffs->count($proposer, $this->branch), 'the proposer does not approve their own write-off');
        $this->assertSame(1, $writeOffs->count($finance, $this->branch));
        $this->assertNotNull($writeOffs->oldest($finance, $this->branch));
        $this->assertSame(0, app(StockVarianceSource::class)->count($finance, $this->branch), 'a write-off is not a count variance');
        $this->assertSame('inventory.governed-writeoffs', $writeOffs->route());

        $page = app(GovernedStockService::class)->page($finance, 'writeoff', ['state' => 'awaiting_approval']);
        $this->assertSame(1, $page['cases']['rows'][0]['canApprove'] ? 1 : 0, 'the page agrees that this person may approve it');
        $this->assertSame(0, DB::table('inventory_governed_actions')->where('case_id', $id)->where('state', 'posted')->count());
    }

    public function test_a_recounted_variance_leaves_the_counter_and_the_recounter_out(): void
    {
        $f = (new GovernedStockFixture($this->branch))->build();
        $proposer = $f['proposer'];
        $service = app(GovernedStockService::class);
        $id = $service->propose($proposer, 'count', $this->proposal($f));
        $counter = $this->stockActor('ca_supervisor');
        $recounter = $this->stockActor('ca_supervisor');
        $approver = $this->stockActor('finance_officer');
        $command = fn (string $q) => ['expected_branch_id' => $this->branch->id, 'lock_version' => DB::table('inventory_governed_actions')->where('case_id', $id)->max('lock_version'), 'retry_key' => (string) Str::uuid(), 'quantity' => $q, 'unit' => 'unit'];
        $service->act($counter, $id, 'counted', $command('8.000'));
        $service->act($recounter, $id, 'recounted', $command('8.000'));

        $source = app(StockVarianceSource::class);
        $this->assertSame(0, $source->count($proposer, $this->branch));
        $this->assertSame(0, $source->count($counter, $this->branch));
        $this->assertSame(0, $source->count($recounter, $this->branch));
        $this->assertSame(1, $source->count($approver, $this->branch));
        $this->assertSame(0, app(StockWriteOffSource::class)->count($approver, $this->branch));
    }

    public function test_a_medicine_return_waits_for_a_supervisor_who_did_not_record_it_and_leaves_after_the_check(): void
    {
        $f = $this->fixture();
        $case = $this->open($f);
        app(DispensaryService::class)->addItem($f['ca'], $case, $this->addPayload($f, $case, '3.000'));
        $this->confirmAllergy($f, $case->refresh());
        $case = $this->complete($f, $case)->refresh();
        $item = $case->handoffs()->sole()->items()->sole()->public_id;
        $return = app(DispensaryReturnService::class)->record($f['ca'], $case, $item, ['expected_branch_id' => $f['visit']->branch_id, 'retry_key' => (string) Str::uuid(), 'expected_return_count' => 0, 'quantity' => '2.000', 'reason' => 'other', 'note' => 'Synthetic note', 'condition' => 'sealed_in_date']);
        $supervisor = $this->actor('ca_supervisor');
        $this->selectBranch($supervisor, $f['visit']->branch);
        $branch = $f['visit']->branch;

        $source = app(DispensaryReturnSource::class);
        $this->assertSame(1, app(DispensaryReturnService::class)->waitingTotal($supervisor), 'the page lists it');
        $this->assertSame(1, $source->count($supervisor, $branch));
        $this->assertSame(0, $source->count($f['ca'], $branch), 'a CA may not check returns');

        app(DispensaryReturnService::class)->check($supervisor, $case, $return->public_id, ['expected_branch_id' => $branch->id, 'retry_key' => (string) Str::uuid(), 'outcome' => 'refuse', 'refuse_reason' => 'other', 'refuse_note' => 'Synthetic refuse note', 'location_public_id' => null, 'batch_public_id' => null]);
        $this->assertSame(0, $source->count($supervisor, $branch));
        $this->assertNull($source->oldest($supervisor, $branch));
    }

    public function test_the_inbox_lists_the_new_sources_with_their_pages_for_a_finance_officer(): void
    {
        $f = (new GovernedStockFixture($this->branch))->build();
        app(BranchAccessService::class)->select($f['proposer'], $this->branch);
        app(GovernedStockService::class)->propose($f['proposer'], 'writeoff', $this->proposal($f, ['quantity' => '1.000', 'reason' => 'damaged', 'disposal_reference' => 'SYN-DISPOSAL']));
        $finance = $this->stockActor('finance_officer');

        $page = app(ApprovalInbox::class)->page($finance);
        $sources = collect($page['sections'])->firstWhere('kind', 'approval')['areas'];
        $labels = collect($sources)->pluck('sources')->flatten(1)->pluck('label')->all();
        $this->assertContains('Stock write-offs to approve', $labels);
        $this->assertNotContains('Stock count variances to approve', $labels);
    }
}
