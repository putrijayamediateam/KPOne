<?php

namespace Tests\Feature\DepartmentSpace;

use App\Domain\DepartmentSpace\RoleHomeFinance;
use App\Domain\Organisation\Models\Branch;
use Tests\Feature\Visit\VisitTestCase;

/**
 * Clean Look Finance home: the overview's own figures for every active branch, only for people who hold the overview permission;
 * each link stands behind its own page's permission.
 */
class RoleHomeFinanceTest extends VisitTestCase
{
    public function test_finance_sees_every_active_branch_with_zero_money_and_no_target(): void
    {
        $finance = $this->actor('finance_officer');
        $this->selectBranch($finance);
        $home = app(RoleHomeFinance::class)->for($finance);

        $this->assertNotNull($home);
        $this->assertSame(Branch::query()->where('organisation_id', $this->organisation->id)->where('is_active', true)->count(), count($home['branches']));
        $this->assertSame('RM 0.00', $home['money']['salesToday']['text']);
        $this->assertSame(0, $home['money']['daysToApprove']['count']);
        $this->assertMatchesRegularExpression('/^[A-Z][a-z]+ \d{4}$/', $home['month'], 'a readable month, not 2026-11');
        $this->assertNull($home['target'], 'no branch has a target, so no clinic bar');
        $this->assertContains('Director and Finance overview', array_column($home['links'], 'title'));
        $this->assertContains('Daily cash closing', array_column($home['links'], 'title'));
    }

    public function test_roles_without_the_overview_permission_get_nothing(): void
    {
        foreach (['ca', 'ca_supervisor', 'marketing', 'panel_officer', 'queue_display'] as $role) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);
            $this->assertNull(app(RoleHomeFinance::class)->for($actor), $role.' must not get the all-branch money figures');
        }
    }

    public function test_my_day_carries_the_finance_home_for_finance_and_not_for_a_ca(): void
    {
        $finance = $this->actor('finance_officer');
        $this->selectBranch($finance);
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p->has('financeHome.money.salesToday.text')->has('financeHome.branches'));

        $this->selectBranch($this->actor('ca'));
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p->where('financeHome', null));
    }
}
