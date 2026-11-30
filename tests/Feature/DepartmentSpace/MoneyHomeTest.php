<?php

namespace Tests\Feature\DepartmentSpace;

use App\Domain\DepartmentSpace\RoleHomeMoney;
use Tests\Feature\Visit\VisitTestCase;

/** Clean Look money homes: a layout flag for Finance, Branch Manager and Account Assistant only; a Director keeps the overview. */
class MoneyHomeTest extends VisitTestCase
{
    public function test_each_money_role_gets_its_layout_and_branch(): void
    {
        foreach (['finance_officer' => 'finance', 'branch_manager' => 'branch_manager', 'account_assistant' => 'account_assistant'] as $role => $layout) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);
            $home = app(RoleHomeMoney::class)->for($actor);

            $this->assertNotNull($home, $role);
            $this->assertSame($layout, $home['layout']);
            $this->assertNotSame('', $home['branchName']);
        }
    }

    public function test_other_roles_get_nothing_and_a_director_keeps_the_overview(): void
    {
        foreach (['ca', 'ca_supervisor', 'resident_doctor', 'panel_officer', 'director'] as $role) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);
            $this->assertNull(app(RoleHomeMoney::class)->for($actor), $role.' has no money layout');
        }
    }

    public function test_my_day_swaps_the_director_overview_for_the_finance_layout(): void
    {
        $finance = $this->actor('finance_officer');
        $this->selectBranch($finance);
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p->where('moneyHome.layout', 'finance')->where('directorHome', null));

        $director = $this->actor('director');
        $this->selectBranch($director);
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p->where('moneyHome', null)->has('directorHome.cards'));
    }
}
