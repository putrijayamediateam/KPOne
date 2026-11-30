<?php

namespace Tests\Feature\DepartmentSpace;

use App\Domain\DepartmentSpace\RoleHomeSupervisor;
use Tests\Feature\Visit\VisitTestCase;

/** Clean Look CA Supervisor home: a layout flag for an active CA Supervisor only; the figures are the page's existing blocks. */
class SupervisorHomeTest extends VisitTestCase
{
    public function test_a_ca_supervisor_gets_the_flag_with_their_branch(): void
    {
        $sup = $this->actor('ca_supervisor');
        $this->selectBranch($sup);
        $home = app(RoleHomeSupervisor::class)->for($sup);

        $this->assertNotNull($home);
        $this->assertNotSame('', $home['branchName']);
    }

    public function test_a_medical_assistant_gets_the_layout_without_the_approvals_desk(): void
    {
        $ma = $this->actor('medical_assistant');
        $this->selectBranch($ma);
        $home = app(RoleHomeSupervisor::class)->for($ma);

        $this->assertNotNull($home);
        $this->assertFalse($home['approvals']);
        $this->assertTrue(app(RoleHomeSupervisor::class)->for($this->actor('ca_supervisor'))['approvals']);
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p->where('supervisorHome.approvals', false));
    }

    public function test_other_roles_get_nothing(): void
    {
        foreach (['ca', 'resident_doctor', 'director', 'finance_officer', 'panel_officer'] as $role) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);
            $this->assertNull(app(RoleHomeSupervisor::class)->for($actor), $role.' has no supervisor layout');
        }
    }

    public function test_my_day_carries_it_for_a_supervisor_only(): void
    {
        $sup = $this->actor('ca_supervisor');
        $this->selectBranch($sup);
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p->has('supervisorHome.branchName'));

        $this->selectBranch($this->actor('ca'));
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p->where('supervisorHome', null));
    }
}
