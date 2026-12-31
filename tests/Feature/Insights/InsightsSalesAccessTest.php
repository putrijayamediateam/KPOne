<?php

namespace Tests\Feature\Insights;

use App\Domain\Access\PermissionCatalogue;
use App\Domain\Access\ShellMenu;
use App\Domain\Agents\Tools\InsightsSalesSummaryTool;
use App\Domain\Agents\Tools\InsightsTodayTool;
use App\Domain\Agents\Tools\MoneyDaySummaryTool;
use App\Domain\Shared\Services\InsightsSalesAccess;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\Feature\Clinical\ClinicalTestCase;

/** Owner, 28 Dec 2026: Insights shows sales and payments to management only; stock value to people who may see cost. */
final class InsightsSalesAccessTest extends ClinicalTestCase
{
    private const MANAGEMENT = ['director', 'finance_officer', 'account_assistant', 'administrator', 'business_development', 'branch_manager'];

    private const OTHERS = ['resident_doctor', 'ca', 'ca_supervisor', 'medical_assistant', 'panel_officer', 'marketing', 'hr_manager', 'technical_admin', 'store_admin'];

    public function test_only_management_holds_the_permission_and_the_migration_is_repeatable(): void
    {
        $catalogue = array_keys(array_filter(PermissionCatalogue::roles(), fn (array $held): bool => in_array(InsightsSalesAccess::PERMISSION, $held, true)));
        $this->assertEqualsCanonicalizing(self::MANAGEMENT, $catalogue);
        $this->assertFalse(PermissionCatalogue::isAdministrativeAuthority(InsightsSalesAccess::PERMISSION));

        $holders = fn (): array => Role::query()->whereHas('permissions', fn ($q) => $q->where('name', InsightsSalesAccess::PERMISSION))->pluck('name')->all();
        Role::findByName('branch_manager')->revokePermissionTo(InsightsSalesAccess::PERMISSION);
        $migration = require database_path('migrations/2026_12_28_300100_grant_insights_sales_view.php');
        $migration->up();
        $migration->up();
        $this->assertEqualsCanonicalizing(self::MANAGEMENT, $holders());
    }

    public function test_everyone_else_keeps_insights_without_any_sales_figure(): void
    {
        foreach (self::OTHERS as $role) {
            $user = $this->actor($role);
            $this->selectBranch($user);
            $this->actingAs($user)->get(route('insights.today'))->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('canSeeSales', false)
                ->where('report.sales', ['patientCount' => 0, 'previousPatientCount' => 0])
                ->has('report.time.waiting')
                ->missing('report.salesTrend')
                ->missing('report.rankings'));
            foreach (['sales', 'payments'] as $section) {
                $this->get(route('insights.report', ['section' => $section]))->assertForbidden();
            }
            foreach (['in-clinic', 'patients'] as $section) {
                $this->get(route('insights.report', ['section' => $section]))->assertOk();
            }
            $this->get(route('insights.report', ['section' => 'inventory']))->assertOk()->assertInertia(fn (Assert $page) => $page
                ->has('data.report.summary.lowStockItems')
                ->where('data.report.cost', null)
                ->missing('data.report.medicineSales'));
        }
    }

    public function test_management_still_sees_sales_and_only_the_director_sees_the_stock_value(): void
    {
        foreach (self::MANAGEMENT as $role) {
            $user = $this->actor($role);
            $this->selectBranch($user);
            $this->actingAs($user)->get(route('insights.today'))->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('canSeeSales', true)->has('report.sales.totalSen')->has('report.rankings.packages'));
            foreach (['sales', 'payments'] as $section) {
                $this->get(route('insights.report', ['section' => $section]))->assertOk();
            }
            $this->get(route('insights.report', ['section' => 'inventory']))->assertOk()->assertInertia(fn (Assert $page) => $page
                ->has('data.report.medicineSales')
                ->where('data.report.cost', $role === 'director' ? ['valueSen' => 0, 'usedSen' => 0, 'uncostedItems' => 0] : null));
        }
    }

    public function test_a_range_longer_than_the_stock_value_report_keeps_the_value_and_leaves_out_the_cost_used(): void
    {
        $director = $this->actor('director');
        $this->selectBranch($director);
        $today = now($this->branch->timezone);
        foreach ([$this->branch->code, 'all'] as $branch) {
            foreach ([[91, 0], [92, null]] as [$back, $used]) {
                $this->actingAs($director)->get(route('insights.report', ['section' => 'inventory', 'branch' => $branch, 'from' => $today->copy()->subDays($back)->toDateString(), 'to' => $today->toDateString()]))
                    ->assertOk()->assertInertia(fn (Assert $page) => $page->where('data.report.cost.valueSen', 0)->where('data.report.cost.usedSen', $used));
            }
        }
    }

    public function test_the_agent_tools_that_read_sales_ask_for_the_same_permission(): void
    {
        foreach ([InsightsTodayTool::class, InsightsSalesSummaryTool::class, MoneyDaySummaryTool::class] as $tool) {
            $this->assertSame(InsightsSalesAccess::PERMISSION, app($tool)->requiredPermission(), $tool);
        }
    }

    public function test_the_side_panel_lights_reports_on_every_insights_tab_and_borrowed_report(): void
    {
        $director = $this->actor('director');
        $this->selectBranch($director);
        $sections = collect(collect(app(ShellMenu::class)->for($director))->firstWhere('key', 'reports')['sections'])->keyBy('title');
        $this->assertSame(['/insights/sales', '/insights/in-clinic', '/insights/payments', '/insights/inventory', '/insights/patients'], $sections['Insights']['match']);
        $this->assertSame(['/panel-invoices?via=reports', '/inventory/stock-value?via=reports'], $sections['Branch reports']['match']);
        // Reports idea 1: two rows; AI agents sits in Settings (Website and AI since 29 Dec 2026).
        $this->assertSame(['Insights', 'Branch reports'], $sections->keys()->all());
        $this->assertContains('/insights/overview', array_column($sections['Insights']['links'], 'href'));
        $this->assertContains('/sales-targets', array_column($sections['Insights']['links'], 'href'));
        $settings = collect(app(ShellMenu::class)->for($director))->firstWhere('key', 'settings')['sections'];
        $this->assertContains('/agents', array_column(collect($settings)->firstWhere('title', 'Website and AI')['links'], 'href'));
    }

    public function test_a_section_opens_on_this_month_so_far_on_the_clinic_calendar(): void
    {
        $director = $this->actor('director');
        $this->selectBranch($director);
        // 1 Jan 2027, 00:30 in Kuala Lumpur, is still 31 Dec 2026 in UTC.
        foreach (['2026-12-28 04:00:00' => ['2026-12-01', '2026-12-28'], '2026-12-31 16:30:00' => ['2027-01-01', '2027-01-01']] as $now => [$from, $to]) {
            $this->travelTo(CarbonImmutable::parse($now, 'UTC'));
            $this->actingAs($director)->get(route('insights.report', ['section' => 'patients']))->assertOk()
                ->assertInertia(fn (Assert $page) => $page->where('filters.from', $from)->where('filters.to', $to));
        }
    }
}
