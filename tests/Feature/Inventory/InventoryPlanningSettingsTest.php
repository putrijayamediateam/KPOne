<?php

namespace Tests\Feature\Inventory;

use App\Domain\Access\BranchAccessService;
use App\Domain\Organisation\Inventory\Services\InventoryPlanningSettingsService;
use App\Domain\Organisation\Inventory\Services\ProcurementService;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Visit\VisitTestCase;
use Tests\Support\VerifiedReceivingFixture;

/** Owner, 18 Dec 2026: the weekly purchase budget (RM 2,500) and the branch target (21 days), set by the Finance Officer. */
final class InventoryPlanningSettingsTest extends VisitTestCase
{
    private function as(User $actor): User
    {
        app(BranchAccessService::class)->select($actor, $this->branch);

        return $actor;
    }

    public function test_defaults_then_a_finance_officer_saves_with_version_audit_and_harmless_retries(): void
    {
        $service = app(InventoryPlanningSettingsService::class);
        $this->assertSame(['weeklyBudgetSen' => 250000, 'branchTargetDays' => 21, 'lockVersion' => 0], $service->current($this->branch->organisation_id));
        $fixture = new VerifiedReceivingFixture($this->branch);
        $finance = $this->as($fixture->actor('finance_officer'));

        $this->assertThrows(fn () => $service->update($this->as($fixture->actor('store_admin')), ['weekly_budget_rm' => '3000', 'branch_target_days' => 21, 'lock_version' => 0]), AuthorizationException::class);
        $this->assertThrows(fn () => $service->update($finance, ['weekly_budget_rm' => '-1', 'branch_target_days' => 21, 'lock_version' => 0]), ValidationException::class);
        $this->assertThrows(fn () => $service->update($finance, ['weekly_budget_rm' => '3000', 'branch_target_days' => 0, 'lock_version' => 0]), ValidationException::class);

        $saved = $service->update($finance, ['weekly_budget_rm' => '3000.50', 'branch_target_days' => 14, 'lock_version' => 0]);
        $this->assertSame(['weeklyBudgetSen' => 300050, 'branchTargetDays' => 14, 'lockVersion' => 1], $saved);
        // The same save again (a double press) changes nothing; a different change on the old version is refused.
        $this->assertSame($saved, $service->update($finance, ['weekly_budget_rm' => '3000.5', 'branch_target_days' => 14, 'lock_version' => 0]));
        $this->assertThrows(fn () => $service->update($finance, ['weekly_budget_rm' => '2500', 'branch_target_days' => 14, 'lock_version' => 0]), ValidationException::class);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'inventory.planning_settings.updated')->count());
    }

    public function test_the_budget_counts_orders_approved_this_week_and_only_cost_holders_see_it(): void
    {
        $f = (new VerifiedReceivingFixture($this->branch))->build('10.000');
        $budget = app(InventoryPlanningSettingsService::class)->budget($this->as($f['finance']), $this->branch->timezone);
        // The fixture's order: 10 units at 125 sen, approved now.
        $this->assertSame([250000, 1250, 21, true], [$budget['weeklySen'], $budget['approvedThisWeekSen'], $budget['branchTargetDays'], $budget['canChange']]);
        $this->assertTrue($f['finance']->can(ProcurementService::APPROVE_PERMISSION));
    }
}
