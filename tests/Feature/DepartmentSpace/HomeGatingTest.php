<?php

namespace Tests\Feature\DepartmentSpace;

use App\Domain\DepartmentSpace\RoleHomeBranch;
use App\Domain\DepartmentSpace\RoleHomeTotals;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Visit\VisitTestCase;

/**
 * Reviewer questions on the Medical Assistant and Administrator homes: each figure is gated by the permission of the page it comes from.
 * "Cash differences" needs payments.reconcile.branch or payments.cash_closing.view.branch (own active branch only); the Administrator's
 * "Clinic totals" needs reports.sales.export.organisation and, like the Sales summary, covers every active branch of the organisation.
 */
class HomeGatingTest extends VisitTestCase
{
    private function revoke(string $role, array $permissions): void
    {
        Role::query()->where('name', $role)->where('guard_name', 'web')->firstOrFail()->revokePermissionTo($permissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_the_cash_differences_tile_needs_a_cash_closing_permission(): void
    {
        // Roles review (owner, 30 Nov 2026): the Medical Assistant no longer holds a cash closing permission, so the tile is
        // left out; given the permission directly, the same person sees it.
        $ma = $this->actor('medical_assistant');
        $this->selectBranch($ma);
        $this->assertFalse($ma->canAny(['payments.reconcile.branch', 'payments.cash_closing.view.branch']), 'the Medical Assistant holds no cash closing permission');
        $this->assertNull(app(RoleHomeBranch::class)->money($ma)['cash'] ?? null, 'without the permission the cash tile is left out');
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p->where('branchMoney.cash', null));

        $this->grantPermissions($ma, 'payments.reconcile.branch');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $fresh = User::query()->findOrFail($ma->id);
        $this->assertTrue($fresh->can('payments.reconcile.branch'));
        $this->assertNotNull(app(RoleHomeBranch::class)->money($fresh)['cash'] ?? null);
        $this->actingAs($fresh)->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p->whereNot('branchMoney.cash', null));
    }

    public function test_the_administrator_clinic_totals_need_the_sales_export_permission_and_cover_every_active_branch(): void
    {
        $admin = $this->actor('administrator');
        $this->selectBranch($admin);
        $totals = app(RoleHomeTotals::class)->for($admin);

        $this->assertNotNull($totals);
        $activeBranches = Branch::query()->where('organisation_id', $admin->organisation_id)->where('is_active', true)->count();
        $this->assertCount($activeBranches, $totals['branches'], 'organisation-wide by design, like the Sales summary: one row per active branch, not only the viewer\'s own');

        $this->selectBranch($ca = $this->actor('ca'));
        $this->assertNull(app(RoleHomeTotals::class)->for($ca), 'a role without reports.sales.export.organisation gets none');

        $this->revoke('administrator', [RoleHomeTotals::PERMISSION]);
        $this->assertNull(app(RoleHomeTotals::class)->for(User::query()->findOrFail($admin->id)));
    }
}
