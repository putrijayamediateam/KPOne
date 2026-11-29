<?php

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Dispensary\Services\DispensaryDirectoryService;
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
        $f = $this->prepared();
        $branch = $f['visit']->branch;
        // Hand-checked example: born 38 years and one day before the branch's today, so 38 whole years.
        $born = CarbonImmutable::now($branch->timezone)->startOfDay()->subYears(38)->subDay()->toDateString();
        DB::table('patients')->where('id', $f['visit']->patient_id)->update(['date_of_birth' => $born]);
        $queueNumber = QueueNumberFormat::format((int) $f['visit']->queueEntry()->value('queue_number'));

        $this->selectBranch($f['ca'], $branch);
        $this->actingAs($f['ca'])->get(route('dispensary.show', $f['case']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Dispensary/Show')
            ->where('dispensary.facts.ageYears', 38)
            ->where('dispensary.facts.coverage', 'Self-pay')
            ->where('dispensary.facts.queueNumber', $queueNumber)
            ->where('dispensary.facts.lastCall', null));

        // A call to the dispensary on the TV (no rooms set up: the call has no room).
        $this->travelTo(CarbonImmutable::parse('2026-11-30 02:41:00', 'UTC'));
        app(RoomCallService::class)->callToDispensary($f['ca'], $f['case']->refresh(), null, ['expected_branch_id' => $branch->id]);
        $expectedAt = CarbonImmutable::parse('2026-11-30 02:41:00', 'UTC')->setTimezone($branch->timezone)->format('g:i A');

        $this->actingAs($f['ca'])->get(route('dispensary.show', $f['case']))->assertInertia(fn (Assert $page) => $page
            ->where('dispensary.facts.lastCall.at', $expectedAt)
            ->where('dispensary.facts.lastCall.number', $queueNumber)
            ->where('dispensary.facts.lastCall.room', null));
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
