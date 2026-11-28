<?php

namespace Tests\Feature\Insights;

use App\Domain\Organisation\Models\Branch;
use App\Domain\Shared\Services\ClinicInsightsReportService;
use App\Domain\Shared\Services\ClinicInsightsService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Feature\Clinical\ClinicalTestCase;
use Tests\Support\StaffBranchAssignmentBootstrapper;

/**
 * INS-BM-7 (follow-up to INS-BM-1 and INS-BM-2): the Insights services guard branch scope themselves, so a future
 * caller cannot give a branch-only person another branch's or the whole organisation's figures. Organisation
 * accounts and the unsaved organisation scope of scheduled agent runs are unchanged.
 */
final class InsightsServiceBranchScopeTest extends ClinicalTestCase
{
    private function puchong(): Branch
    {
        return Branch::query()->where('organisation_id', $this->organisation->id)->where('code', 'PUCHONG')->firstOrFail();
    }

    private function assertRefused(callable $read, string $case): void
    {
        try {
            $read();
            $this->fail("Must be refused: {$case}.");
        } catch (HttpException $refused) {
            $this->assertSame(403, $refused->getStatusCode(), $case);
        }
    }

    public function test_a_branch_only_person_is_refused_all_and_other_branches_by_the_services(): void
    {
        $reports = app(ClinicInsightsReportService::class);
        $today = app(ClinicInsightsService::class);
        $other = $this->puchong();
        foreach (['branch_manager', 'ca', 'ca_supervisor', 'resident_doctor', 'medical_assistant'] as $role) {
            $person = $this->actor($role);
            foreach (['all', $other->code] as $scope) {
                $this->assertRefused(fn () => $reports->report($person, 'sales', $scope, '2026-10-01', '2026-10-01', null), "{$role} report {$scope}");
                $this->assertRefused(fn () => $today->today($person, $scope), "{$role} today {$scope}");
            }
            $this->assertRefused(fn () => $reports->branchReceiptRows($person, $other, '2026-10-01', '2026-10-01'), "{$role} receipts {$other->code}");

            $this->assertSame($this->branch->code, $reports->report($person, 'sales', $this->branch->code, '2026-10-01', '2026-10-01', null)['branch'], $role);
            $this->assertIsArray($today->today($person, $this->branch->code));
            $this->assertIsArray($reports->branchReceiptRows($person, $this->branch, '2026-10-01', '2026-10-01'));
        }
    }

    public function test_the_service_rule_is_an_assignment_in_effect_today(): void
    {
        $reports = app(ClinicInsightsReportService::class);
        $other = $this->puchong();
        $ca = $this->actor('ca');
        // Dates are the branch's local dates (Kuala Lumpur is ahead of UTC), never the UTC clock's.
        $local = CarbonImmutable::now($other->timezone);
        $second = StaffBranchAssignmentBootstrapper::create($ca->staffProfile, $other, [
            'is_primary' => false,
            'assignment_type' => 'permanent',
            'valid_from' => $local->subDay()->toDateString(),
            'valid_until' => null,
        ]);

        // A second branch assigned today is allowed by the service (the gateway rule); the page stays stricter (INS-BM-1).
        $this->assertSame($other->code, $reports->report($ca, 'sales', $other->code, '2026-10-01', '2026-10-01', null)['branch']);

        $second->forceFill(['valid_from' => $local->subDays(5)->toDateString(), 'valid_until' => $local->subDay()->toDateString()])->save();
        $this->assertRefused(fn () => $reports->report($ca, 'sales', $other->code, '2026-10-01', '2026-10-01', null), 'an ended assignment');

        $second->forceFill(['valid_from' => $local->addDay()->toDateString(), 'valid_until' => null])->save();
        $this->assertRefused(fn () => $reports->report($ca, 'sales', $other->code, '2026-10-01', '2026-10-01', null), 'an assignment starting tomorrow');

        $this->assertRefused(fn () => $reports->report($ca, 'sales', 'NOT_A_BRANCH', '2026-10-01', '2026-10-01', null), 'an unknown branch code');
    }

    public function test_organisation_accounts_and_the_scheduled_run_scope_are_unchanged(): void
    {
        $reports = app(ClinicInsightsReportService::class);
        $director = $this->actor('director');
        $this->assertSame('all', $reports->report($director, 'sales', 'all', '2026-10-01', '2026-10-01', null)['branch']);
        $this->assertSame('PUCHONG', $reports->report($director, 'sales', 'PUCHONG', '2026-10-01', '2026-10-01', null)['branch']);

        // The unsaved organisation scope scheduled agent runs read with (ReadsBranches::organisationScope).
        $scope = new User;
        $scope->forceFill(['organisation_id' => $this->organisation->id]);
        $this->assertSame('all', $reports->report($scope, 'sales', 'all', '2026-10-01', '2026-10-01', null)['branch']);
        $this->assertIsArray(app(ClinicInsightsService::class)->today($scope, 'all'));
        $this->assertIsArray($reports->branchReceiptRows($scope, $this->puchong(), '2026-10-01', '2026-10-01'));
    }
}
