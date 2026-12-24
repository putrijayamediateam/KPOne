<?php

namespace Tests\Feature\Queue;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

class QueuePerformanceTest extends QueueTestCase
{
    public function test_queue_poll_omits_stable_metadata_and_reduces_the_representative_query_graph(): void
    {
        try {
            Date::setTestNow('2026-08-25 01:00:00 UTC');
            $ca = $this->actor('ca');
            $doctor = $this->doctor();

            $this->send($ca, $this->consultationVisit($ca, $doctor));

            Date::setTestNow('2026-08-27 01:00:00 UTC');
            $this->send($ca, $this->consultationVisit($ca, $doctor));
            $servingVisit = $this->consultationVisit($ca, $doctor);
            $servingEntry = $this->send($ca, $servingVisit);
            $servingEntry->forceFill([
                'status' => 'serving',
                'called_at' => now()->utc(),
                'called_by_user_id' => $doctor->id,
            ])->save();
            $this->selectBranch($ca);

            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->actingAs($ca)->get(route('queue.index'))
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->component('Queue/Index')
                    ->has('snapshot.branch')
                    ->has('snapshot.doctors', 1)
                    ->has('snapshot.waiting.data', 1)
                    ->has('snapshot.carryOver.data', 1)
                    ->has('snapshot.serving', 1));
            $getCount = count(DB::getQueryLog());

            DB::flushQueryLog();
            $this->actingAs($ca)->postJson(route('queue.search'))
                ->assertOk()
                ->assertJsonMissingPath('branch')
                ->assertJsonMissingPath('doctors')
                ->assertJsonPath('scope', 'branch')
                ->assertJsonPath('waiting.data.0.doctorEligible', true)
                ->assertJsonCount(1, 'waiting.data')
                ->assertJsonCount(1, 'carryOver.data')
                ->assertJsonCount(1, 'serving');
            $pollCount = count(DB::getQueryLog());

            DB::flushQueryLog();
            $this->actingAs($ca)->postJson(route('queue.search'), [
                'query' => 'Synthetic Visit Patient',
                'doctor_id' => $doctor->id,
                'priority' => 'normal',
            ])->assertOk();
            $filteredPollCount = count(DB::getQueryLog());

            // Before the split/batched hydration this same fixture used 26 GET
            // queries and 25 poll queries. Keep generous ceilings so framework
            // bookkeeping can vary while redundant per-section hydration cannot
            // silently return.
            // 21: one read of the person's Version 2 preference, needed on every full page render now that the switch
            // is offered to every staff account (it was 20 when only the Director was offered it).
            // 24 and 22: rebuild page 8 (owner, 23 Dec 2026) adds the "Doctor and room" column, three batched reads per page
            // (today's chosen rooms, the roster table check and today's shifts), the same for any number of rows.
            $this->assertLessThanOrEqual(24, $getCount);
            $this->assertLessThanOrEqual(22, $pollCount);
            $this->assertLessThan(29, $getCount);
            $this->assertLessThan(28, $pollCount);
            $this->assertLessThanOrEqual(22, $filteredPollCount);
            $this->assertLessThan(28, $filteredPollCount);
            $this->assertContains('queue/search', config('inertia.devtools.except'));
        } finally {
            Date::setTestNow();
        }
    }
}
