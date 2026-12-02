<?php

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Dispensary\Services\DispensaryDirectoryService;
use App\Domain\Clinical\Dispensary\Services\DispensaryService;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Queue\Display\RoomCallService;
use App\Domain\Queue\QueueNumberFormat;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Support\DoctorCheckFixtures;

/**
 * CL3 (demo PharmacyCase): the open case page's read-only facts (age, how the visit pays, queue number, latest TV call).
 */
class DispensaryCaseFactsTest extends ClinicalTestCase
{
    use DoctorCheckFixtures;

    public function test_the_case_page_shows_age_coverage_queue_number_and_the_latest_tv_call(): void
    {
        // Hand-checked example, at 02:41 UTC = 10:41 AM in Kuala Lumpur on 30 Nov 2026: today is the patient's 38th
        // birthday (born 30 Nov 1988), so the age is 38, not 37. CLOCK-5: travel before the fixture is built, so the
        // staff assignments it creates are already effective then.
        $this->travelTo(CarbonImmutable::parse('2026-11-30 02:41:00', 'UTC'));
        $f = $this->prepared();
        $branch = $f['visit']->branch;
        $this->assertSame('Asia/Kuala_Lumpur', $branch->timezone);
        $born = '1988-11-30';
        DB::table('patients')->where('id', $f['visit']->patient_id)->update(['date_of_birth' => $born]);
        $queueNumber = QueueNumberFormat::format((int) $f['visit']->queueEntry()->value('queue_number'));

        $this->selectBranch($f['ca'], $branch);
        $this->actingAs($f['ca'])->get(route('dispensary.show', $f['case']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Dispensary/Show')
            ->where('dispensary.facts.ageYears', 38)
            ->where('dispensary.facts.coverage', 'Self-pay')
            ->where('dispensary.facts.queueNumber', $queueNumber)
            ->where('dispensary.facts.lastCall', null));

        // A call of this patient to the dispensary on the TV at 10:41 AM (no rooms set up: the call has no room).
        app(RoomCallService::class)->callToDispensary($f['ca'], $f['case']->refresh(), null, ['expected_branch_id' => $branch->id]);
        // A later call (10:50 AM) of ANOTHER patient at the same branch must not show on this case: the time tells them apart.
        $other = $this->prepared();
        $this->assertSame($branch->id, $other['visit']->branch_id);
        $this->travelTo(CarbonImmutable::parse('2026-11-30 02:50:00', 'UTC'));
        $this->selectBranch($other['ca'], $branch);
        app(RoomCallService::class)->callToDispensary($other['ca'], $other['case']->refresh(), null, ['expected_branch_id' => $branch->id]);

        $this->selectBranch($f['ca'], $branch);
        $this->actingAs($f['ca'])->get(route('dispensary.show', $f['case']))->assertInertia(fn (Assert $page) => $page
            ->where('dispensary.facts.ageYears', 38)
            ->where('dispensary.facts.lastCall.at', '10:41 AM')
            ->where('dispensary.facts.lastCall.number', $queueNumber)
            ->where('dispensary.facts.lastCall.room', null));
        $this->selectBranch($other['ca'], $branch);
        $this->actingAs($other['ca'])->get(route('dispensary.show', $other['case']))->assertInertia(fn (Assert $page) => $page
            ->where('dispensary.facts.lastCall.at', '10:50 AM'));
    }

    public function test_the_completed_page_gets_only_the_queue_number_and_how_the_visit_paid(): void
    {
        $f = $this->prepared();
        $queueNumber = QueueNumberFormat::format((int) $f['visit']->queueEntry()->value('queue_number'));
        $this->selectBranch($f['ca'], $f['visit']->branch);
        app(DispensaryService::class)->complete($f['ca'], $f['case']->refresh(), ['expected_branch_id' => $f['visit']->branch_id, 'case_lock_version' => $f['case']->refresh()->lock_version]);

        $this->actingAs($f['ca'])->get(route('dispensary.show', $f['case']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Dispensary/Completed')
            ->where('facts', ['queueNumber' => $queueNumber, 'coverage' => 'Self-pay'])
            ->missing('dispensary.facts'));

        // The doctor's view-only page gets the same two facts (the side cards are hidden in the page for viewOnly).
        $this->selectBranch($f['doctor'], $f['visit']->branch);
        $this->actingAs($f['doctor'])->get(route('dispensary.show', $f['case']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Dispensary/Completed')->where('dispensary.viewOnly', true)
            ->where('facts', ['queueNumber' => $queueNumber, 'coverage' => 'Self-pay']));

        // A CA at another branch still gets 404 before any fact is read.
        $other = Branch::query()->where('organisation_id', $f['visit']->organisation_id)->whereKeyNot($f['visit']->branch_id)->firstOrFail();
        $elsewhere = $this->actor('ca', $other);
        $this->selectBranch($elsewhere, $other);
        $this->actingAs($elsewhere)->get(route('dispensary.show', $f['case']))->assertNotFound();
    }

    public function test_a_panel_visit_reads_panel_and_its_name_and_an_unknown_birth_date_gives_no_age(): void
    {
        $f = $this->prepared();
        DB::table('patients')->where('id', $f['visit']->patient_id)->update(['date_of_birth' => null]);
        $panelId = DB::table('panels')->insertGetId(['organisation_id' => $f['visit']->organisation_id, 'code' => 'SYN-PANEL-FACTS', 'name' => 'Synthetic Panel', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('visits')->where('id', $f['visit']->id)->update(['coverage_type' => 'panel', 'panel_id' => $panelId, 'coverage_panel_name_snapshot' => 'Synthetic Panel']);

        $this->selectBranch($f['ca'], $f['visit']->branch);
        $facts = app(DispensaryDirectoryService::class)->caseFacts($f['ca'], $f['case']->refresh());
        $this->assertNull($facts['ageYears']);
        $this->assertSame('Panel · Synthetic Panel', $facts['coverage']);
    }

    public function test_a_ca_at_another_branch_gets_not_found_on_the_case_page(): void
    {
        $f = $this->prepared();
        $other = Branch::query()->where('organisation_id', $f['visit']->organisation_id)->whereKeyNot($f['visit']->branch_id)->firstOrFail();
        // A CA working at another branch of the same organisation cannot open this case (or its facts).
        $elsewhere = $this->actor('ca', $other);
        $this->selectBranch($elsewhere, $other);

        $this->actingAs($elsewhere)->get(route('dispensary.show', $f['case']))->assertNotFound();
    }

    public function test_the_facts_are_refused_from_another_branch(): void
    {
        // The CA's active branch stays their own; a case recorded at another branch is refused (404), as detail() does.
        $f = $this->prepared();
        $other = Branch::query()->where('organisation_id', $f['visit']->organisation_id)->whereKeyNot($f['visit']->branch_id)->firstOrFail();
        $this->selectBranch($f['ca'], $f['visit']->branch);
        $f['case']->setAttribute('branch_id', $other->id);

        $this->expectException(NotFoundHttpException::class);
        app(DispensaryDirectoryService::class)->caseFacts($f['ca'], $f['case']);
    }
}
