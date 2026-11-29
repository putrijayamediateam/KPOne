<?php

namespace Tests\Feature\Visit;

use App\Domain\Organisation\Models\Branch;
use App\Domain\Patient\Services\PatientTodayListService;
use App\Domain\Queue\Services\OtcQueueService;
use App\Domain\Visit\Services\VisitRegistrationService;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

class PatientTodayListTest extends VisitTestCase
{
    public function test_the_directory_lists_at_most_eight_of_todays_patients_newest_first_with_no_identity_or_contact(): void
    {
        $ca = $this->actor('ca');
        $numbers = [];
        // 10:00 in Kuala Lumpur (02:00 UTC): the whole test stays on one local and one UTC day, whenever CI runs.
        $start = Carbon::now('Asia/Kuala_Lumpur')->setTime(10, 0)->utc();
        for ($i = 1; $i <= 9; $i++) {
            Carbon::setTestNow($start->copy()->addMinutes($i));
            $patient = $this->patient($ca, ['full_name' => "Synthetic Today Patient $i"]);
            $visit = $this->register($ca, $patient);
            app(OtcQueueService::class)->enter($ca, $visit, ['expected_branch_id' => $visit->branch_id]);
            $numbers[] = $patient->patient_number;
        }

        Carbon::setTestNow($start->copy()->addMinutes(30));
        $this->selectBranch($ca);
        $this->get(route('patients.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Patient/Index')
                ->missing('patients')
                ->has('today', 8)
                ->where('today.0.patientName', 'Synthetic Today Patient 9')
                ->where('today.0.patientNumber', $numbers[8])
                ->where('today.0.queueNumber', 'B-009')
                ->where('today.0.status', 'waiting')
                ->where('today.7.patientName', 'Synthetic Today Patient 2')
                ->where('today.7.queueNumber', 'B-002')
                ->missing('today.0.identifiers')
                ->missing('today.0.mobilePhone')
                ->missing('today.0.email'));

        $this->assertSame(
            ['patientNumber', 'patientName', 'queueNumber', 'status'],
            array_keys(app(PatientTodayListService::class)->forActor($ca)[0]),
        );
        Carbon::setTestNow();
    }

    public function test_another_branchs_patients_are_not_listed_and_a_role_without_the_visit_permission_gets_none(): void
    {
        $ca = $this->actor('ca');
        $mine = $this->register($ca, $this->patient($ca, ['full_name' => 'Synthetic Mine Patient']));
        app(OtcQueueService::class)->enter($ca, $mine, ['expected_branch_id' => $mine->branch_id]);

        $otherBranch = Branch::query()->where('organisation_id', $this->organisation->id)->where('id', '<>', $this->branch->id)->firstOrFail();
        $other = $this->actor('ca', $otherBranch);
        $this->selectBranch($other, $otherBranch);
        $theirs = app(VisitRegistrationService::class)->register($other, $this->visitAttributes(
            $this->patient($other, ['full_name' => 'Synthetic Other Branch Patient']),
            ['expected_branch_id' => $otherBranch->id],
        ));
        app(OtcQueueService::class)->enter($other, $theirs, ['expected_branch_id' => $otherBranch->id]);

        $this->selectBranch($ca);
        $names = array_column(app(PatientTodayListService::class)->forActor($ca), 'patientName');
        $this->assertSame(['Synthetic Mine Patient'], $names);

        $panelOfficer = $this->actor('panel_officer');
        $this->selectBranch($panelOfficer);
        $this->assertNull(app(PatientTodayListService::class)->forActor($panelOfficer));
    }
}
