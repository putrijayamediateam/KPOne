<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Proposals\AiProposal;
use App\Domain\Agents\Proposals\ProposalService;
use App\Domain\Agents\Services\AgentRunRecorder;
use Database\Seeders\KPOneAgentSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Visit\VisitTestCase;
use Tests\Support\GovernedStockFixture;

/** Prototype parity (owner, 22 Dec 2026): Suggested order shows the agent's pending restock suggestions as one card per run. */
class SuggestedOrderRestockCardTest extends VisitTestCase
{
    private array $f;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(KPOneAgentSeeder::class);
        $this->f = (new GovernedStockFixture($this->branch))->build('3.000');
    }

    private function restock(): AiProposal
    {
        return app(ProposalService::class)->propose(app(AgentRunRecorder::class)->start('inventory_analyst', 'daily_stock_review', $this->branch), 'inventory.restock_suggestion', $this->branch, [
            'sku_public_id' => $this->f['sku']->public_id, 'location_public_id' => $this->f['location']->public_id, 'current_quantity' => '3.000',
            'reorder_level' => '10.000', 'suggested_quantity' => '7.000', 'reason_code' => 'at_or_below_reorder_level'], 'card-restock-0001');
    }

    public function test_the_card_lists_pending_restock_runs_and_says_why_a_button_is_off(): void
    {
        $this->selectBranch($this->actor('ca_supervisor'));
        $this->get(route('inventory.reorder-suggestions'))->assertInertia(fn (Assert $page) => $page->where('suggestions.agentRestock', null));

        $proposal = $this->restock();
        $this->get(route('inventory.reorder-suggestions'))->assertInertia(fn (Assert $page) => $page
            ->where('suggestions.agentRestock.0.items', [$this->f['sku']->item->generic_name])
            ->where('suggestions.agentRestock.0.proposals', [['id' => $proposal->id, 'lockVersion' => $proposal->lock_version]])
            // The prepare switch is off by default, so the store request button stays off with the reason.
            ->where('suggestions.agentRestock.0.cannotReason', 'Making a store request from a suggestion is switched off.'));

        config(['agents.prepare_enabled' => true]);
        $this->get(route('inventory.reorder-suggestions'))->assertInertia(fn (Assert $page) => $page->where('suggestions.agentRestock.0.cannotReason', null));

        // The Store Admin sees the card (owner, 22 Dec 2026) but cannot make a store request, so the button says why.
        $this->selectBranch($this->actor('store_admin'));
        $this->get(route('inventory.reorder-suggestions'))->assertInertia(fn (Assert $page) => $page->whereNot('suggestions.agentRestock.0.cannotReason', null));

        // A role without the inbox permission never receives the card.
        $this->selectBranch($this->actor('ca'));
        $this->get(route('inventory.reorder-suggestions'))->assertInertia(fn (Assert $page) => $page->where('suggestions.agentRestock', null));
    }

    public function test_dismiss_from_the_card_rejects_through_the_inbox_and_comes_back(): void
    {
        $proposal = $this->restock();
        $this->selectBranch($this->actor('ca_supervisor'));

        $this->post(route('agents.inbox.reject', ['proposal' => $proposal->id, 'from' => 'reorder']), ['lock_version' => $proposal->lock_version, 'reason' => 'Dismissed from Suggested order.'])
            ->assertRedirect(route('inventory.reorder-suggestions'));
        $this->assertSame('rejected', $proposal->fresh()->status);
        $this->get(route('inventory.reorder-suggestions'))->assertInertia(fn (Assert $page) => $page->where('suggestions.agentRestock', null));
    }
}
