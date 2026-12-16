<?php

namespace Tests\Feature\Inventory;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Services\GovernedStockService as Service;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Feature\Visit\VisitTestCase;
use Tests\Support\GovernedStockFixture;

/**
 * STK-61 part 1 (owner tick box, 25 Nov 2026): an independent approver returns a case waiting for approval with a fixed
 * reason. Nothing moves in stock, the case closes as `returned` and a new case for the same stock can start straight away.
 */
class GovernedStockReturnTest extends VisitTestCase
{
    private function f(): array
    {
        return (new GovernedStockFixture($this->branch))->build('10.000');
    }

    private function actorAt(string $role): User
    {
        $actor = (new GovernedStockFixture($this->branch))->actor($role);
        app(BranchAccessService::class)->select($actor, $this->branch);

        return $actor;
    }

    private function writeoff(array $f): int
    {
        app(BranchAccessService::class)->select($f['proposer'], $this->branch);

        return app(Service::class)->propose($f['proposer'], 'writeoff', ['expected_branch_id' => $this->branch->id, 'lock_version' => 0, 'retry_key' => (string) Str::uuid(), 'balance_id' => $f['balance']->id,
            'balance_version' => DB::table('inventory_stock_balances')->where('id', $f['balance']->id)->value('lock_version'), 'unit' => 'unit', 'quantity' => '2', 'reason' => 'damaged', 'disposal_reference' => 'SYN-LOG-1']);
    }

    /** @param array<string, mixed> $extra */
    private function returnCase(User $actor, int $id, array $extra = ['return_reason' => 'wrong_quantity']): int
    {
        app(BranchAccessService::class)->select($actor, $this->branch);
        $version = DB::table('inventory_governed_actions')->where('case_id', $id)->max('lock_version');

        return app(Service::class)->act($actor, $id, 'returned', ['expected_branch_id' => $this->branch->id, 'lock_version' => $version, 'retry_key' => (string) Str::uuid(), ...$extra]);
    }

    public function test_an_approver_returns_a_writeoff_nothing_moves_and_a_new_one_can_start(): void
    {
        $f = $this->f();
        $id = $this->writeoff($f);
        $movements = DB::table('stock_movements')->count();
        $balance = DB::table('inventory_stock_balances')->where('id', $f['balance']->id)->first();

        $this->returnCase($this->actorAt('finance_officer'), $id, ['return_reason' => 'other', 'return_note' => 'SYN wrong shelf']);

        $action = DB::table('inventory_governed_actions')->where('case_id', $id)->orderByDesc('lock_version')->first();
        $this->assertSame(['returned', 'returned', 'other', null, null], [$action->action, $action->state, $action->return_reason, $action->quantity, $action->movement_id]);
        $this->assertNotSame('SYN wrong shelf', $action->return_note_encrypted);
        $this->assertSame($movements, DB::table('stock_movements')->count());
        $this->assertEquals($balance, DB::table('inventory_stock_balances')->where('id', $f['balance']->id)->first());
        $audit = DB::table('audit_logs')->where('event', 'inventory.governed_stock.returned')->sole();
        $this->assertStringContainsString('"return_reason":"other"', (string) $audit->metadata);
        $this->assertStringNotContainsString('SYN wrong shelf', json_encode((array) $audit));
        // Closed, so the same stock can be proposed again at once.
        $this->assertNotSame($id, $this->writeoff($f));
    }

    public function test_only_an_independent_approver_may_return_and_only_while_it_waits(): void
    {
        $f = $this->f();
        $id = $this->writeoff($f);
        try {
            $this->returnCase($f['proposer'], $id);
            $this->fail('Proposer returned');
        } catch (HttpException $e) {
            $this->assertSame([403, 'You proposed or reported this case, so someone else decides.'], [$e->getStatusCode(), $e->getMessage()]);
        }
        try {
            $this->returnCase($this->actorAt('ca'), $id);
            $this->fail('A CA returned');
        } catch (AuthorizationException) {
            $this->assertSame(0, DB::table('inventory_governed_actions')->where('action', 'returned')->count());
        }
        $approver = $this->actorAt('finance_officer');
        foreach ([[], ['return_reason' => 'free_text'], ['return_reason' => 'other'], ['return_reason' => 'other', 'return_note' => '<b>x</b>'], ['return_reason' => 'other', 'return_note' => str_repeat('x', 201)], ['return_reason' => 'not_needed', 'return_note' => 'SYN']] as $bad) {
            try {
                $this->returnCase($approver, $id, $bad);
                $this->fail('Invalid return');
            } catch (ValidationException) {
                $this->assertSame(0, DB::table('inventory_governed_actions')->where('action', 'returned')->count());
            }
        }
        $this->returnCase($approver, $id);
        try {
            $this->returnCase($this->actorAt('director'), $id);
            $this->fail('Second return');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('state', $e->errors());
        }
    }

    public function test_a_counter_cannot_return_a_count_variance_and_the_database_refuses_it_too(): void
    {
        $f = $this->f();
        app(BranchAccessService::class)->select($f['proposer'], $this->branch);
        $s = app(Service::class);
        $command = fn (int $v, ?string $q = null): array => ['expected_branch_id' => $this->branch->id, 'lock_version' => $v, 'retry_key' => (string) Str::uuid(), ...($q === null ? [] : ['quantity' => $q, 'unit' => 'unit'])];
        $id = $s->propose($f['proposer'], 'count', ['expected_branch_id' => $this->branch->id, 'lock_version' => 0, 'retry_key' => (string) Str::uuid(), 'balance_id' => $f['balance']->id, 'balance_version' => $f['balance']->lock_version, 'unit' => 'unit']);
        $s->act($f['proposer'], $id, 'counted', $command(1, '8'));
        $recounter = $this->actorAt('ca_supervisor');
        $s->act($recounter, $id, 'recounted', $command(2, '8'));
        try {
            $this->returnCase($recounter, $id);
            $this->fail('Recounter returned');
        } catch (HttpException $e) {
            $this->assertSame('You counted this case, so someone else decides.', $e->getMessage());
        }
        try {
            DB::transaction(fn () => DB::table('inventory_governed_actions')->insert(['organisation_id' => $this->branch->organisation_id, 'case_id' => $id, 'actor_user_id' => $f['proposer']->id, 'action' => 'returned', 'state' => 'returned',
                'lock_version' => 4, 'retry_key' => (string) Str::uuid(), 'payload_hash' => str_repeat('a', 64), 'return_reason' => 'not_needed', 'created_at' => now()]));
            $this->fail('Proposer return by direct insert');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Independent approver required to return', $e->getMessage());
        }
        $this->returnCase($this->actorAt('finance_officer'), $id);
        $this->assertSame('returned', DB::table('inventory_governed_actions')->where('case_id', $id)->orderByDesc('lock_version')->value('state'));
    }

    public function test_a_returned_reversal_lets_a_new_reversal_be_proposed(): void
    {
        $f = $this->f();
        $original = $this->writeoff($f);
        app(BranchAccessService::class)->select($this->actorAt('finance_officer'), $this->branch);
        app(Service::class)->act($this->actorAt('finance_officer'), $original, 'approved', ['expected_branch_id' => $this->branch->id, 'lock_version' => 1, 'retry_key' => (string) Str::uuid()]);
        $reversal = fn (): int => app(Service::class)->propose($f['proposer'], 'reversal', ['expected_branch_id' => $this->branch->id, 'lock_version' => 0, 'retry_key' => (string) Str::uuid(), 'balance_id' => $f['balance']->id,
            'balance_version' => DB::table('inventory_stock_balances')->where('id', $f['balance']->id)->value('lock_version'), 'unit' => 'unit', 'reverses_case_id' => $original]);
        app(BranchAccessService::class)->select($f['proposer'], $this->branch);
        $first = $reversal();
        $this->returnCase($this->actorAt('director'), $first, ['return_reason' => 'wrong_reason']);
        app(BranchAccessService::class)->select($f['proposer'], $this->branch);
        $second = $reversal();
        $this->assertNotSame($first, $second);
        try {
            $reversal();
            $this->fail('Two live reversals');
        } catch (ValidationException) {
            $this->assertSame(2, DB::table('inventory_governed_cases')->where('reverses_case_id', $original)->count());
        }
    }

    public function test_the_page_shows_the_return_its_note_only_to_the_proposer_and_approvers_and_why_some_cannot_decide(): void
    {
        $f = $this->f();
        $waiting = $this->writeoff($f);
        $returned = $this->writeoff($f);
        $this->returnCase($this->actorAt('finance_officer'), $returned, ['return_reason' => 'other', 'return_note' => 'SYN see shelf B']);
        $row = fn (User $viewer, int $id): array => collect(app(Service::class)->page($viewer, 'writeoff', [])['cases']['rows'])->firstWhere('id', $id);

        app(BranchAccessService::class)->select($f['proposer'], $this->branch);
        $this->assertSame('SYN see shelf B', $row($f['proposer'], $returned)['returned']['note']);
        $this->assertSame('other', $row($f['proposer'], $returned)['returned']['reason']);
        $this->assertSame([false, 'You proposed or reported this case, so someone else decides.'], [$row($f['proposer'], $waiting)['canReturn'], $row($f['proposer'], $waiting)['decideHint']]);
        $approver = $this->actorAt('director');
        $this->assertSame([true, null], [$row($approver, $waiting)['canReturn'], $row($approver, $waiting)['decideHint']]);
        $this->assertSame('SYN see shelf B', $row($approver, $returned)['returned']['note']);
        $this->assertArrayNotHasKey('note', $row($this->actorAt('ca'), $returned)['returned']);
    }

    public function test_the_migration_replays_and_rolls_back(): void
    {
        $migration = require database_path('migrations/2026_12_16_100200_add_governed_stock_return.php');
        $migration->down();
        $this->assertFalse(DB::getSchemaBuilder()->hasColumn('inventory_governed_actions', 'return_reason'));
        $this->assertStringNotContainsString("'returned'", (string) DB::selectOne("SELECT prosrc FROM pg_proc WHERE proname='guard_governed_stock_action'")->prosrc);
        $migration->up();
        $this->assertTrue(DB::getSchemaBuilder()->hasColumn('inventory_governed_actions', 'return_note_encrypted'));
    }
}
