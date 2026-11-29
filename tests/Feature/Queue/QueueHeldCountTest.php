<?php

namespace Tests\Feature\Queue;

use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Tests\Feature\Clinical\ClinicalTestCase;

/**
 * CL3-QUEUE: the "On hold" tab count. One aggregate count of serving entries whose consultation is on hold, a top-level
 * payload key (tabCounts keeps its shape). Same board scope as the other counts. Synthetic data only.
 */
class QueueHeldCountTest extends ClinicalTestCase
{
    private function heldCount(User $actor): int
    {
        $this->selectBranch($actor);

        return $this->actingAs($actor)->postJson(route('queue.search'), ['status' => 'serving'])->assertOk()->json('heldCount');
    }

    public function test_it_counts_only_serving_consultations_that_are_on_hold_and_leaves_tab_counts_as_it_was(): void
    {
        [$doctor, $ca, $visit, $queue] = $this->servingFixture();
        $this->assertSame(0, $this->heldCount($ca), 'Serving, not on hold: nothing on hold yet.');

        $encounter = $this->startEncounter($doctor, $visit, $queue);
        $this->holdEncounter($doctor, $visit, $queue, $encounter);

        $this->selectBranch($ca);
        $response = $this->actingAs($ca)->postJson(route('queue.search'), ['status' => 'serving'])->assertOk();
        $this->assertSame(1, $response->json('heldCount'));
        $this->assertSame(['all', 'waiting', 'serving', 'removed'], array_keys($response->json('tabCounts')));
        $this->assertSame(1, $response->json('tabCounts.serving'), 'A held consultation is still counted as serving, as before.');
    }

    public function test_a_second_serving_consultation_that_is_not_held_is_not_counted(): void
    {
        [$doctor, $ca, $visit, $queue] = $this->servingFixture();
        $this->holdEncounter($doctor, $visit, $queue, $this->startEncounter($doctor, $visit, $queue));
        // A different doctor's patient is being seen right now (not held).
        $this->servingFixture($this->doctor(), $ca);

        $this->assertSame(1, $this->heldCount($ca));
    }

    public function test_the_doctors_own_queue_counts_only_their_own_held_consultations(): void
    {
        [$doctor, $ca, $visit, $queue] = $this->servingFixture();
        $this->holdEncounter($doctor, $visit, $queue, $this->startEncounter($doctor, $visit, $queue));

        $this->assertSame(1, $this->heldCount($doctor));
        $this->assertSame(0, $this->heldCount($this->doctor()), 'Another doctor never sees this one on their count.');
    }

    public function test_another_branchs_held_consultation_is_never_counted(): void
    {
        [$doctor, $ca, $visit, $queue] = $this->servingFixture();
        $this->holdEncounter($doctor, $visit, $queue, $this->startEncounter($doctor, $visit, $queue));
        $other = Branch::query()
            ->where('organisation_id', $this->organisation->id)->whereKeyNot($this->branch->id)->firstOrFail();
        $otherCa = $this->actor('ca', $other);

        $this->selectBranch($otherCa, $other);

        $this->assertSame(0, $this->actingAs($otherCa)->postJson(route('queue.search'), ['status' => 'serving'])->assertOk()->json('heldCount'));
    }
}
