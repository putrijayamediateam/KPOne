<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Chat\ChatTools;
use App\Domain\Visit\Billing\Models\PanelClaim;
use App\Domain\Visit\Billing\Services\PanelClaimService;
use App\Domain\Visit\Models\Panel;
use Illuminate\Support\Str;
use Tests\Feature\Billing\ApprovedPanelAllocations;
use Tests\Feature\Billing\BillingTestCase;
use Tests\Support\AsksTheConnector;

/** IRIS-PNL-1 (owner, 15 Dec 2026): Iris and the connector answer "which Panel rejects or cuts our claims", totals only. */
class IrisPanelClaimsRejectedTest extends BillingTestCase
{
    use ApprovedPanelAllocations;
    use AsksTheConnector;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connectorSetUp();
    }

    private function claim(Panel $panel): PanelClaim
    {
        [$allocation, $invoice] = $this->approvedAllocation($panel);
        $this->selectBranch($this->officer(), $this->branch);
        $this->post(route('panel-claims.store', $allocation), [
            'expected_branch_id' => $allocation->branch_id, 'allocation_lock_version' => $allocation->lock_version, 'invoice_lock_version' => $invoice->lock_version,
            'idempotency_key' => (string) Str::uuid(), 'submitted_date' => now()->setTimezone($this->branch->timezone)->toDateString(), 'remarks' => 'Synthetic',
        ])->assertRedirect();

        return PanelClaim::query()->where('panel_id', $panel->id)->sole();
    }

    private function decide(PanelClaim $claim, string $decision, int $accepted): void
    {
        app(PanelClaimService::class)->recordDecision($this->officer(), $claim, [
            'expected_branch_id' => $claim->branch_id, 'lock_version' => $claim->fresh()->lock_version, 'decision' => $decision,
            'accepted_amount_sen' => $accepted, 'note' => 'Synthetic reason SECRET-NOTE',
        ]);
    }

    public function test_decisions_and_the_amount_cut_per_panel_without_the_notes(): void
    {
        $strict = Panel::factory()->create(['organisation_id' => $this->organisation->id, 'name' => 'Synthetic Strict Panel']);
        $kind = Panel::factory()->create(['organisation_id' => $this->organisation->id, 'name' => 'Synthetic Kind Panel']);
        $rejected = $this->claim($strict);
        $partly = $this->claim($kind);
        $this->decide($rejected, 'rejected', 0);
        $this->decide($partly, 'partially_accepted', $partly->claim_amount_sen - 100);

        $answer = $this->connectorAnswer($this->actor('director'), 'panel_claims_rejected');
        $entry = $answer['branches'][0];
        $this->assertSame([2, 0, 1, 1], [$entry['decided'], $entry['accepted'], $entry['partlyAccepted'], $entry['rejected']]);
        $this->assertSame($rejected->claim_amount_sen + 100, $entry['cutSen']);
        $this->assertSame($rejected->claim_amount_sen + $partly->claim_amount_sen, $entry['claimedSen']);
        // The Panel that cut the most comes first.
        $this->assertSame('Synthetic Strict Panel', $entry['panels'][0]['panel']);
        $this->assertSame($rejected->claim_amount_sen, $entry['panels'][0]['cutSen']);
        $this->assertStringNotContainsString('SECRET-NOTE', (string) json_encode($answer));

        $long = now()->setTimezone($this->branch->timezone)->subDays(40)->toDateString();
        $this->assertSame(0, $this->connectorAnswer($this->actor('director'), 'panel_claims_rejected', ['from' => $long, 'to' => $long])['branches'][0]['decided']);
    }

    public function test_the_panel_officer_can_ask_iris(): void
    {
        $this->assertContains('panel_claims_rejected', app(ChatTools::class)->askable($this->officer()));
    }
}
