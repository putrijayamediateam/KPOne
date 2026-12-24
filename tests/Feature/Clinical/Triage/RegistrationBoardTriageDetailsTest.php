<?php

namespace Tests\Feature\Clinical\Triage;

use App\Domain\Visit\Models\Visit;
use App\Domain\Visit\Services\VisitDirectoryService;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/**
 * Registration board = demo: the opened row's triage summary and its "Triaged" timeline step are clinical content. They
 * ride on the existing zone gate (TriageZoneProjection): the CA, the CA Supervisor, the Medical Assistant and the patient's
 * own doctor see them; another doctor, the Director and every role without triage view get neither. The phone arrives
 * masked from the server. Synthetic data only.
 */
class RegistrationBoardTriageDetailsTest extends TriageTestCase
{
    /** @return array<string, mixed>|null the row for the visit as this viewer gets it from the server */
    private function rowFor(User $viewer, Visit $visit): ?array
    {
        $this->selectBranch($viewer, $visit->branch);

        return app(VisitDirectoryService::class)->search($viewer, [])['data']
            ->firstWhere('visitNumber', $visit->visit_number);
    }

    /** @return list<string> */
    private function steps(array $row): array
    {
        return array_map(fn (array $step): string => $step['what'], $row['details']['timeline']);
    }

    public function test_the_triage_summary_and_triaged_step_reach_only_who_already_sees_the_zone(): void
    {
        $this->approvedGuideline();
        [$ca, $visit] = $this->waitingFixture();
        $ownDoctor = User::query()->findOrFail($visit->assigned_doctor_user_id);
        $supervisor = $this->actor('ca_supervisor');
        $assistant = $this->actor('medical_assistant');
        $otherDoctor = $this->doctor();
        $director = $this->actor('director');
        $this->triage($ca, $visit, ['pulse_bpm' => 130, 'chosen_zone' => 'yellow']);
        $visit->refresh();

        foreach ([$ca, $supervisor, $assistant, $ownDoctor] as $viewer) {
            $row = $this->rowFor($viewer, $visit);
            $this->assertSame(['zone' => 'yellow', 'triaged' => true], $row['triage'], $viewer->getRoleNames()->first());
            $this->assertSame(['Registered', 'Sent to waiting', 'Triaged'], $this->steps($row), $viewer->getRoleNames()->first());
        }

        foreach ([$otherDoctor, $director] as $viewer) {
            $row = $this->rowFor($viewer, $visit);
            $this->assertNull($row['triage'], $viewer->getRoleNames()->first());
            $this->assertNotContains('Triaged', $this->steps($row), $viewer->getRoleNames()->first());
            $this->assertStringNotContainsString('yellow', json_encode($row), $viewer->getRoleNames()->first());
        }
    }

    public function test_a_role_without_triage_view_cannot_get_the_row_at_all(): void
    {
        $this->approvedGuideline();
        [$ca, $visit] = $this->waitingFixture();
        $this->triage($ca, $visit, ['pulse_bpm' => 130, 'chosen_zone' => 'yellow']);

        foreach (['panel_officer', 'finance_officer', 'hr_manager'] as $role) {
            $viewer = $this->actor($role);
            $this->selectBranch($viewer, $visit->branch);
            try {
                app(VisitDirectoryService::class)->search($viewer, []);
                $this->fail("{$role} must not read the Registration rows");
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_a_visit_without_triage_has_no_triaged_step_for_anyone(): void
    {
        $this->approvedGuideline();
        [$ca, $visit] = $this->waitingFixture();
        $ownDoctor = User::query()->findOrFail($visit->assigned_doctor_user_id);

        foreach ([$ca, $ownDoctor] as $viewer) {
            $row = $this->rowFor($viewer, $visit);
            $this->assertSame(['zone' => null, 'triaged' => false], $row['triage']);
            $this->assertSame(['Registered', 'Sent to waiting'], $this->steps($row));
        }
    }

    public function test_the_phone_arrives_masked_from_the_server_and_the_full_number_never_does(): void
    {
        $this->approvedGuideline();
        [$ca, $visit] = $this->waitingFixture();
        $this->triage($ca, $visit);

        foreach ([$ca, User::query()->findOrFail($visit->refresh()->assigned_doctor_user_id), $this->doctor()] as $viewer) {
            $row = $this->rowFor($viewer, $visit);
            // Rebuild page 3 (owner, 22 Dec 2026): the whole number, in national form, only for a viewer who may open the
            // patient's record; masked for anyone else. The raw stored number is never sent.
            $this->assertSame(Gate::forUser($viewer)->allows('view', $visit->patient) ? '012-345 6789' : '••••6789', $row['details']['phone']);
            $this->assertStringNotContainsString('60123456789', json_encode($row));
        }
    }
}
