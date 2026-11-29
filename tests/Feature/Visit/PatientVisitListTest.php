<?php

namespace Tests\Feature\Visit;

use App\Domain\Organisation\Models\Branch;
use App\Domain\Visit\Services\VisitRegistrationService;
use Inertia\Testing\AssertableInertia as Assert;

class PatientVisitListTest extends VisitTestCase
{
    public function test_the_patient_page_lists_this_branchs_visits_newest_first_with_no_money_or_reason_text(): void
    {
        $ca = $this->actor('ca');
        $patient = $this->patient($ca);
        $first = $this->register($ca, $patient, ['confirm_repeat' => true]);
        $second = $this->register($ca, $patient, ['confirm_repeat' => true]);
        $first->forceFill(['registered_at' => now()->subDays(2)])->save();

        $this->selectBranch($ca);
        $this->get(route('patients.show', $patient))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Patient/Show')
                ->has('visits', 2)
                ->where('visits.0.visitNumber', $second->visit_number)
                ->where('visits.1.visitNumber', $first->visit_number)
                ->where('visits.0.visitType', 'otc')
                ->where('visits.0.status', 'registered')
                ->where('visits.0.coverage', 'self_pay')
                ->missing('visits.0.visitReason')
                ->missing('visits.0.id'));
    }

    public function test_a_visit_at_another_branch_is_not_listed_and_a_role_without_the_visit_permission_gets_none(): void
    {
        $ca = $this->actor('ca');
        $patient = $this->patient($ca);
        $mine = $this->register($ca, $patient, ['confirm_repeat' => true]);

        $otherBranch = Branch::query()->where('organisation_id', $this->organisation->id)->where('id', '<>', $this->branch->id)->firstOrFail();
        $other = $this->actor('ca', $otherBranch);
        $this->selectBranch($other, $otherBranch);
        app(VisitRegistrationService::class)->register($other, $this->visitAttributes($patient, [
            'expected_branch_id' => $otherBranch->id,
            'confirm_repeat' => true,
        ]));

        $this->selectBranch($ca);
        $this->get(route('patients.show', $patient))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('visits', 1)
                ->where('visits.0.visitNumber', $mine->visit_number));

        $panelOfficer = $this->actor('panel_officer');
        $this->selectBranch($panelOfficer);
        $response = $this->get(route('patients.show', $patient));
        if ($response->status() === 200) {
            $response->assertInertia(fn (Assert $page) => $page->where('visits', null));
        } else {
            $response->assertForbidden();
        }
    }
}
