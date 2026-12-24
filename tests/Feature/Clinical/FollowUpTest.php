<?php

namespace Tests\Feature\Clinical;

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Visit\FollowUps\FollowUpService;
use App\Domain\Visit\FollowUps\VisitFollowUp;
use Database\Factories\VisitFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/** Clinic operation (owner, 21 Dec 2026): the doctor's follow-up and the front desk's Follow-ups due list. */
class FollowUpTest extends ClinicalTestCase
{
    public function test_attending_doctor_sets_changes_and_removes_a_follow_up(): void
    {
        [$doctor, , $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $service = app(FollowUpService::class);

        $followUp = $service->set($doctor, $visit, ['days' => 7, 'expected_branch_id' => $visit->branch_id]);
        $this->assertNotNull($followUp);
        $this->assertSame(7, $followUp->days);
        $this->assertSame(now()->setTimezone($visit->branch->timezone)->addDays(7)->toDateString(), $followUp->due_on->toDateString());

        // The same choice again changes nothing (a retried click).
        $same = $service->set($doctor, $visit, ['days' => 7, 'lock_version' => 1, 'expected_branch_id' => $visit->branch_id]);
        $this->assertSame(1, $same?->lock_version);

        $changed = $service->set($doctor, $visit, ['days' => 30, 'lock_version' => 1, 'expected_branch_id' => $visit->branch_id]);
        $this->assertSame(2, $changed?->lock_version);

        $this->expectStaleRefusal(fn () => $service->set($doctor, $visit, ['days' => 3, 'lock_version' => 1, 'expected_branch_id' => $visit->branch_id]));

        $this->assertNull($service->set($doctor, $visit, ['days' => null, 'lock_version' => 2, 'expected_branch_id' => $visit->branch_id]));
        $this->assertDatabaseCount('visit_follow_ups', 0);
        $this->assertSame(2, AuditLog::query()->where('event', 'visit.follow_up.set')->count());
        $this->assertSame(1, AuditLog::query()->where('event', 'visit.follow_up.removed')->count());
    }

    public function test_only_the_attending_doctor_sets_it_and_only_the_offered_days(): void
    {
        [$doctor, $ca, $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $service = app(FollowUpService::class);

        $this->expectException(ValidationException::class);
        try {
            $service->set($doctor, $visit, ['days' => 5, 'expected_branch_id' => $visit->branch_id]);
        } finally {
            $this->selectBranch($ca, $visit->branch);
            try {
                $service->set($ca, $visit, ['days' => 7, 'expected_branch_id' => $visit->branch_id]);
                $this->fail('A CA may not set a follow-up.');
            } catch (AuthorizationException) {
            }
            $this->assertDatabaseCount('visit_follow_ups', 0);
        }
    }

    public function test_front_desk_contacts_and_the_patient_moves_to_came_on_a_later_visit(): void
    {
        [$doctor, $ca, $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $service = app(FollowUpService::class);
        $followUp = $service->set($doctor, $visit, ['days' => 3, 'expected_branch_id' => $visit->branch_id]);
        $this->selectBranch($ca, $visit->branch);

        $board = $service->board($ca);
        $this->assertSame(['todo' => 1, 'wait' => 0, 'came' => 0, 'no' => 0], $board['counts']);
        $this->assertSame('In 3 days', $board['rows'][0]['dueLabel']);

        $contacted = $service->mark($ca, $followUp, ['action' => 'contacted', 'lock_version' => 1, 'expected_branch_id' => $visit->branch_id]);
        $this->assertSame(VisitFollowUp::STATUS_CONTACTED, $contacted->status);
        // Pressing it twice is harmless.
        $this->assertSame(2, $service->mark($ca, $followUp, ['action' => 'contacted', 'lock_version' => 1, 'expected_branch_id' => $visit->branch_id])->lock_version);
        $this->assertSame(1, $service->board($ca)['counts']['wait']);

        $this->travel(2)->days();
        VisitFactory::new()->create([
            'organisation_id' => $visit->organisation_id, 'branch_id' => $visit->branch_id, 'patient_id' => $visit->patient_id,
            'registered_by_user_id' => $ca->id, 'updated_by_user_id' => $ca->id, 'registered_at' => now(),
        ]);
        $board = $service->board($ca);
        $this->assertSame(['todo' => 0, 'wait' => 0, 'came' => 1, 'no' => 0], $board['counts']);
        $this->assertNotNull($board['rows'][0]['cameVisit']);

        $this->expectException(ValidationException::class);
        $service->mark($ca, $followUp, ['action' => 'no_show', 'lock_version' => 2, 'expected_branch_id' => $visit->branch_id]);
    }

    public function test_didnt_come_and_contact_again_and_the_page_needs_register_permission(): void
    {
        [$doctor, $ca, $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $service = app(FollowUpService::class);
        $followUp = $service->set($doctor, $visit, ['days' => 7, 'expected_branch_id' => $visit->branch_id]);
        $this->selectBranch($ca, $visit->branch);

        $service->mark($ca, $followUp, ['action' => 'no_show', 'lock_version' => 1, 'expected_branch_id' => $visit->branch_id]);
        $this->assertSame(1, $service->board($ca)['counts']['no']);
        $service->mark($ca, $followUp, ['action' => 'reopen', 'lock_version' => 2, 'expected_branch_id' => $visit->branch_id]);
        $this->assertSame(1, $service->board($ca)['counts']['todo']);

        $this->actingAs($ca)->get(route('follow-ups.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('FollowUps/Index')->where('followUps.counts.todo', 1));
        $this->selectBranch($doctor, $visit->branch);
        $this->actingAs($doctor)->get(route('follow-ups.index'))->assertForbidden();
    }

    // Rebuild page 6 (owner, 22 Dec 2026): the prototype's follow-up pop-up, read only and recorded with ids only.
    public function test_the_follow_up_pop_up_shows_the_patient_and_names_the_doctor(): void
    {
        [$doctor, $ca, $visit, $queue] = $this->servingFixture();
        $this->startEncounter($doctor, $visit, $queue);
        $followUp = app(FollowUpService::class)->set($doctor, $visit, ['days' => 3, 'expected_branch_id' => $visit->branch_id]);
        $this->selectBranch($ca, $visit->branch);
        $this->assertStringContainsString('(Dr. ', (string) app(FollowUpService::class)->board($ca)['rows'][0]['reason']);

        $before = AuditLog::query()->where('event', 'visit.follow_up.details_viewed')->count();
        $this->actingAs($ca)->getJson(route('follow-ups.details', $followUp))->assertOk()
            ->assertJsonPath('patientNumber', $visit->patient->patient_number)
            ->assertJsonStructure(['ageYears', 'sex', 'phone', 'allergies', 'today', 'previousVisits']);
        $log = AuditLog::query()->where('event', 'visit.follow_up.details_viewed')->latest('id')->firstOrFail();
        $this->assertSame($before + 1, AuditLog::query()->where('event', 'visit.follow_up.details_viewed')->count());
        $this->assertSame(['follow_up', 'patient'], array_keys($log->metadata['ids'] ?? []));

        $this->selectBranch($doctor, $visit->branch);
        $this->actingAs($doctor)->getJson(route('follow-ups.details', $followUp))->assertForbidden();
    }

    private function expectStaleRefusal(callable $call): void
    {
        try {
            $call();
            $this->fail('A stale follow-up change must be refused.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('follow_up', $exception->errors());
        }
    }
}
