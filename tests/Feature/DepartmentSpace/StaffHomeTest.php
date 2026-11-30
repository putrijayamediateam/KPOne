<?php

namespace Tests\Feature\DepartmentSpace;

use App\Domain\DepartmentSpace\RoleHomeStaff;
use Tests\Feature\Visit\VisitTestCase;

/** Clean Look staff homes: a layout flag for the HR Manager only. */
class StaffHomeTest extends VisitTestCase
{
    public function test_the_hr_manager_gets_the_hr_layout_and_branch(): void
    {
        $hr = $this->actor('hr_manager');
        $this->selectBranch($hr);
        $home = app(RoleHomeStaff::class)->for($hr);

        $this->assertNotNull($home);
        $this->assertSame('hr', $home['layout']);
        $this->assertNotSame('', $home['branchName']);
    }

    public function test_the_administrator_and_the_office_roles_get_their_own_layouts(): void
    {
        foreach (['administrator' => 'admin', 'technical_admin' => 'office', 'marketing' => 'office', 'business_development' => 'office'] as $role => $layout) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);
            $home = app(RoleHomeStaff::class)->for($actor);
            $this->assertNotNull($home, $role);
            $this->assertSame($layout, $home['layout'], $role);
        }
        $admin = $this->actor('administrator');
        $this->selectBranch($admin);
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p->where('staffHome.layout', 'admin'));
    }

    public function test_other_roles_get_nothing(): void
    {
        foreach (['ca', 'ca_supervisor', 'resident_doctor', 'finance_officer', 'panel_officer', 'director'] as $role) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);
            $this->assertNull(app(RoleHomeStaff::class)->for($actor), $role.' has no staff layout');
        }
    }

    public function test_my_day_carries_it_for_the_hr_manager_only(): void
    {
        $hr = $this->actor('hr_manager');
        $this->selectBranch($hr);
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p->where('staffHome.layout', 'hr'));

        $this->selectBranch($this->actor('ca'));
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p->where('staffHome', null));
    }
}
