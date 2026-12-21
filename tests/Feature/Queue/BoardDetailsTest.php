<?php

namespace Tests\Feature\Queue;

use App\Domain\Visit\Services\VisitDirectoryService;
use Illuminate\Support\Facades\Date;

/**
 * Registration board = demo, expanded row: a read-only `details` block on each row. The phone is masked on the server,
 * the member reference exists only for a Panel visit, and the timeline is built from stored timestamps in branch time.
 */
class BoardDetailsTest extends QueueTestCase
{
    public function test_the_expanded_row_carries_a_masked_phone_and_a_timeline_in_branch_time(): void
    {
        try {
            // 03:00 UTC is 11:00 in Kuala Lumpur.
            Date::setTestNow('2026-11-05 03:00:00 UTC');
            $ca = $this->actor('ca');
            $doctor = $this->doctor();
            $visit = $this->consultationVisit($ca, $doctor);
            $entry = $this->send($ca, $visit);
            $entry->forceFill(['queued_at' => now()->addMinutes(7)])->save();

            $this->selectBranch($ca);
            $row = app(VisitDirectoryService::class)->search($ca, [])['data']->firstWhere('visitNumber', $visit->visit_number);
            $details = $row['details'];

            $this->assertSame(['phone', 'memberReference', 'timeline', 'journey'], array_keys($details));
            // Rebuild page 3: the prototype's "Journey today" steps, in order; only those reached carry a time.
            $this->assertSame(['Registered', 'Triage done', 'Called by doctor', 'Dispensing', 'Bill ready', 'Paid, completed'], array_column($details['journey'], 'what'));
            $this->assertSame('11:00 AM', $details['journey'][0]['at']);
            $this->assertNull($details['journey'][1]['at']);
            // Rebuild page 3 (owner, 22 Dec 2026): the whole number in the national form for someone who may open the patient.
            $this->assertSame('012-345 6789', $details['phone']);
            $this->assertNull($details['memberReference']); // self-pay
            $this->assertSame([
                ['at' => '11:00', 'what' => 'Registered'],
                ['at' => '11:07', 'what' => 'Sent to waiting'],
            ], $details['timeline']);
            // No triage was recorded, so no Triaged step; and the full number never reaches the payload.
            $this->assertStringNotContainsString('+60123456789', json_encode($row));
            $this->assertStringNotContainsString('60123456789', json_encode($details));
        } finally {
            Date::setTestNow();
        }
    }

    public function test_a_registered_visit_not_yet_waiting_has_only_the_registered_step(): void
    {
        $ca = $this->actor('ca');
        $visit = $this->consultationVisit($ca, $this->doctor());

        $this->selectBranch($ca);
        $row = app(VisitDirectoryService::class)->search($ca, [])['data']->firstWhere('visitNumber', $visit->visit_number);

        $this->assertCount(1, $row['details']['timeline']);
        $this->assertSame('Registered', $row['details']['timeline'][0]['what']);
    }
}
