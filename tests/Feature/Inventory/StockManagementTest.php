<?php

namespace Tests\Feature\Inventory;

use App\Domain\Access\BranchAccessService;
use App\Domain\Access\PermissionCatalogue;
use App\Domain\Organisation\Inventory\Services\GovernedStockService as Service;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Visit\VisitTestCase;
use Tests\Support\GovernedStockFixture;

/** Inventory rebuild, Menu 5 (owner, 15 Dec 2026): the read-only Stock management tab. Synthetic data only. */
final class StockManagementTest extends VisitTestCase
{
    private function actorAt(string $role): User
    {
        $actor = (new GovernedStockFixture($this->branch))->actor($role);
        app(BranchAccessService::class)->select($actor, $this->branch);

        return $actor;
    }

    private function command(int $version, ?string $quantity = null): array
    {
        return ['expected_branch_id' => $this->branch->id, 'lock_version' => $version, 'retry_key' => (string) Str::uuid(), ...($quantity !== null ? ['quantity' => $quantity, 'unit' => 'unit'] : [])];
    }

    private function propose(string $kind, array $extra = []): array
    {
        $f = (new GovernedStockFixture($this->branch))->build('10.000');
        app(BranchAccessService::class)->select($f['proposer'], $this->branch);
        $id = app(Service::class)->propose($f['proposer'], $kind, ['expected_branch_id' => $this->branch->id, 'lock_version' => 0, 'retry_key' => (string) Str::uuid(), 'balance_id' => $f['balance']->id, 'balance_version' => $f['balance']->lock_version, 'unit' => 'unit', ...$extra]);

        return [$f, $id];
    }

    private function approve(int $id): void
    {
        app(Service::class)->act($this->actorAt('finance_officer'), $id, 'approved', $this->command((int) DB::table('inventory_governed_actions')->where('case_id', $id)->max('lock_version')));
    }

    public function test_only_people_who_approve_differences_open_it(): void
    {
        foreach (array_keys(PermissionCatalogue::roles()) as $role) {
            $allowed = in_array(Service::APPROVE, PermissionCatalogue::roles()[$role], true);
            $this->actingAs($this->actorAt($role))->get(route('inventory.stock-control'))->assertStatus($allowed ? 200 : 403);
        }
    }

    public function test_accuracy_losses_and_history_come_from_finished_and_posted_cases_only(): void
    {
        // Matched on the first count: finished, accurate, nothing posted.
        [$f, $matched] = $this->propose('count');
        app(Service::class)->act($f['proposer'], $matched, 'counted', $this->command(1, '10.000'));
        // Counted 8 against 10, recounted 8 by someone else, approved: a posted difference of 2 out.
        [$f, $differs] = $this->propose('count');
        app(Service::class)->act($f['proposer'], $differs, 'counted', $this->command(1, '8.000'));
        app(Service::class)->act($this->actorAt('ca_supervisor'), $differs, 'recounted', $this->command(2, '8.000'));
        $this->approve($differs);
        // A write-off of 1, approved; another still waiting; a count still waiting. The waiting ones add nothing.
        [, $writeoff] = $this->propose('writeoff', ['quantity' => '1.000', 'reason' => 'damaged', 'disposal_reference' => 'SYN-LOG-001']);
        $this->approve($writeoff);
        $this->propose('writeoff', ['quantity' => '1.000', 'reason' => 'damaged', 'disposal_reference' => 'SYN-LOG-002']);
        $this->propose('count');

        $summary = $this->actingAs($this->actorAt('branch_manager'))->get(route('inventory.stock-control'))->assertOk()->viewData('page')['props']['summary'];

        $row = collect($summary['branches'])->firstWhere('branchId', $this->branch->id);
        $this->assertSame(['finished' => 2, 'matched' => 1, 'accuracy' => 50.0, 'differences' => 1, 'writeoffs' => 1, 'reversals' => 0], array_intersect_key($row, array_flip(['finished', 'matched', 'accuracy', 'differences', 'writeoffs', 'reversals'])));
        $this->assertSame([98, 90], [$summary['target'], $summary['days']]);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T/', $summary['history'][0]['on'], 'An ISO time the page can format.');
        $this->assertSame([['writeoff', '1.000', 'out'], ['count', '2.000', 'out']], collect($summary['history'])->map(fn (array $h): array => [$h['kind'], $h['quantity'], $h['direction']])->all());
        $this->assertSame(0, DB::table('audit_logs')->where('event', 'like', '%stock_control%')->count(), 'Reading the summary writes nothing.');
    }

    public function test_a_branch_with_no_finished_counts_has_no_accuracy_yet(): void
    {
        $summary = $this->actingAs($this->actorAt('ca_supervisor'))->get(route('inventory.stock-control'))->assertOk()->viewData('page')['props']['summary'];

        $this->assertNull(collect($summary['branches'])->firstWhere('branchId', $this->branch->id)['accuracy']);
        $this->assertSame([], $summary['history']);
    }
}
