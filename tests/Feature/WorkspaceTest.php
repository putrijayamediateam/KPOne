<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Visit\VisitTestCase;

class WorkspaceTest extends VisitTestCase
{
    public function test_workspace_landing_is_role_aware_without_implying_clinical_authority(): void
    {
        foreach ([
            // Owner, 1 Dec 2026: every role lands on My home (My day), as in the demo; the boards are one link away.
            'ca' => 'my-day',
            'ca_supervisor' => 'my-day',
            'resident_doctor' => 'my-day',
            'medical_assistant' => 'my-day',
            'director' => 'my-day',
            'technical_admin' => 'my-day',
            'hr_manager' => 'my-day',
            'finance_officer' => 'my-day',
            'panel_officer' => 'my-day',
            'administrator' => 'my-day',
            'marketing' => 'my-day',
            'business_development' => 'my-day',
            'branch_manager' => 'my-day',
            'account_assistant' => 'my-day',
            'store_admin' => 'my-day',
        ] as $role => $destination) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);

            $this->get(route('workspace'))->assertRedirectToRoute($destination);
        }
    }

    public function test_a_multi_role_director_who_is_also_a_resident_doctor_lands_on_my_day(): void
    {
        $actor = $this->actor('director');
        $actor->assignRole('resident_doctor');
        $this->selectBranch($actor);

        $this->get(route('workspace'))->assertRedirectToRoute('my-day');
    }

    public function test_root_and_shared_workspace_navigation_converge_on_workspace(): void
    {
        $ca = $this->actor('ca');
        $this->selectBranch($ca);

        $this->get('/')->assertRedirectToRoute('workspace');
        $this->get(route('registration.index'))->assertInertia(fn (Assert $page) => $page
            ->where('workspace.defaultUrl', '/workspace')
            ->where('workspace.canEnterClinic', true)
            ->where('workspace.navigation.registration', true)
            ->where('workspace.navigation.consultation', true)
            ->where('workspace.navigation.patientRecords', true)
            ->missing('workspace.navigation.placeholders'));
    }

    public function test_shared_navigation_capabilities_follow_direct_route_permissions(): void
    {
        $expectations = [
            'ca' => [true, true, true, false, false, false, false, false],
            'resident_doctor' => [true, true, true, false, false, false, false, false],
            'ca_supervisor' => [true, true, true, false, false, false, false, false],
            'panel_officer' => [false, false, false, true, true, false, false, true],
            // PCA-1 (owner decision 2026-11-13): Finance Officer and Director handle Panel claims too.
            'finance_officer' => [false, false, false, false, true, true, false, true],
            'technical_admin' => [false, false, false, false, false, false, true, true],
            // ROLE-1: the Account Assistant reads the audit log without administering access.
            'account_assistant' => [false, false, false, false, false, false, false, true],
            'store_admin' => [false, false, false, false, false, false, false, false],
            'director' => [true, true, true, true, true, true, true, true],
        ];

        foreach ($expectations as $role => [$registration, $consultation, $patients, $panel, $panelClaims, $finance, $access, $audit]) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);

            $this->get(route('dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('workspace.navigation.registration', $registration)
                ->where('workspace.navigation.consultation', $consultation)
                ->where('workspace.navigation.patientRecords', $patients)
                ->where('workspace.navigation.panelWork', $panel)
                ->where('workspace.navigation.panelClaims', $panelClaims)
                ->where('workspace.navigation.financeWork', $finance)
                ->where('workspace.navigation.accessControl', $access)
                ->where('workspace.navigation.auditLogs', $audit)
                ->missing('workspace.navigation.placeholders'));
        }
    }

    public function test_placeholder_modules_are_lightweight_and_clinic_authority_gated(): void
    {
        $ca = $this->actor('ca');
        $this->selectBranch($ca);

        foreach ([
            'clinic.reviews' => 'Reviews',
            'clinic.purchase' => 'Purchase',
        ] as $route => $module) {
            $this->get(route($route))->assertOk()->assertInertia(fn (Assert $page) => $page
                ->component('Clinic/Placeholder')
                ->where('module', $module)
                ->missing('records')
                ->missing('analytics'));
        }

        $this->get(route('clinic.insight'))->assertRedirectToRoute('insights.today');

        $technical = $this->actor('technical_admin');
        $this->selectBranch($technical);
        $this->get(route('clinic.reviews'))->assertForbidden();
    }
}
