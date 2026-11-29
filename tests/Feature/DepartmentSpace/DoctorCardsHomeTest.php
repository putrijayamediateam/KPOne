<?php

namespace Tests\Feature\DepartmentSpace;

use App\Domain\DepartmentSpace\RoleHomeDoctor;
use Tests\Feature\Visit\VisitTestCase;

/** Clean Look Resident doctor home: present for a resident doctor only, empty cards until the own-queue read exists. */
class DoctorCardsHomeTest extends VisitTestCase
{
    public function test_a_resident_doctor_gets_the_empty_cards_for_their_own_branch(): void
    {
        $doctor = $this->actor('resident_doctor');
        $this->selectBranch($doctor);
        $home = app(RoleHomeDoctor::class)->for($doctor);

        $this->assertNotNull($home);
        $this->assertNull($home['target'], 'no target is invented');
        $this->assertSame([], $home['waiting']);
        $this->assertNotSame('', $home['branchName']);
    }

    public function test_other_roles_get_nothing(): void
    {
        foreach (['ca', 'ca_supervisor', 'director', 'finance_officer', 'panel_officer'] as $role) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);
            $this->assertNull(app(RoleHomeDoctor::class)->for($actor), $role.' has no doctor home');
        }
    }

    public function test_my_day_carries_it_for_a_doctor_only(): void
    {
        $doctor = $this->actor('resident_doctor');
        $this->selectBranch($doctor);
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p->has('doctorHome.waiting')->where('doctorHome.target', null));

        $this->selectBranch($this->actor('ca'));
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p->where('doctorHome', null));
    }
}
