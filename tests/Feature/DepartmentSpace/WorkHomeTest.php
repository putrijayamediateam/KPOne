<?php

namespace Tests\Feature\DepartmentSpace;

use App\Domain\DepartmentSpace\RoleHomeWork;
use Tests\Feature\Visit\VisitTestCase;

/** Clean Look work homes: a layout flag for Panel Officer and Store Admin only. */
class WorkHomeTest extends VisitTestCase
{
    public function test_panel_officer_and_store_admin_get_their_layout(): void
    {
        foreach (['panel_officer' => 'panel', 'store_admin' => 'store'] as $role => $layout) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);
            $home = app(RoleHomeWork::class)->for($actor);

            $this->assertNotNull($home, $role);
            $this->assertSame($layout, $home['layout']);
            $this->assertNotSame('', $home['branchName']);
        }
    }

    public function test_other_roles_get_nothing(): void
    {
        foreach (['ca', 'ca_supervisor', 'resident_doctor', 'finance_officer', 'branch_manager', 'account_assistant', 'director'] as $role) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);
            $this->assertNull(app(RoleHomeWork::class)->for($actor), $role.' has no work layout');
        }
    }

    public function test_my_day_carries_it_for_those_roles_only(): void
    {
        $panel = $this->actor('panel_officer');
        $this->selectBranch($panel);
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p->where('workHome.layout', 'panel'));

        $this->selectBranch($this->actor('ca'));
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p->where('workHome', null));
    }
}
