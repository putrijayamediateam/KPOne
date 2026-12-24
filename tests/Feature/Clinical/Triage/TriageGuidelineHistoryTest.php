<?php

namespace Tests\Feature\Clinical\Triage;

use App\Domain\Clinical\Triage\TriageGuidelineService;
use App\Domain\Clinical\Triage\TriageGuidelineVersion;
use App\Domain\Organisation\Models\Organisation;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * CL3 (owner, 29 Nov 2026): a replaced or discarded guideline version opened from the Versions list (?version=id). Read
 * only, for the guideline managers of the same organisation. Synthetic data only.
 */
class TriageGuidelineHistoryTest extends TriageTestCase
{
    /** @return array{TriageGuidelineVersion, TriageGuidelineVersion, TriageGuidelineVersion} replaced v1, in-force v2, discarded v3 */
    private function threeVersions(): array
    {
        $hr = $this->actor('hr_manager');
        $director = $this->actor('director');
        $v1 = $this->approveGuideline($director, $this->enterGuideline($hr));
        $v2 = $this->approveGuideline($director, $this->enterGuideline($hr, ['red_flags' => ['Synthetic red flag one', 'Synthetic red flag two', 'Synthetic red flag three']]));
        $v3 = $this->enterGuideline($hr, ['yellow_signs' => ['Synthetic yellow sign one', 'Synthetic yellow sign two']]);
        $v3->refresh();
        app(TriageGuidelineService::class)->discard($hr, $v3, ['lock_version' => $v3->lock_version, 'idempotency_key' => (string) Str::uuid()]);

        return [$v1->refresh(), $v2->refresh(), $v3->refresh()];
    }

    public function test_a_manager_opens_a_replaced_version_with_its_own_flags_and_limits(): void
    {
        [$v1, $v2] = $this->threeVersions();
        $this->assertSame(TriageGuidelineVersion::STATUS_REPLACED, $v1->status);
        $director = $this->actor('director');
        $this->selectBranch($director);

        $this->get(route('triage-guideline.index', ['version' => $v1->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('TriageGuideline/Index')
            ->where('selected.id', $v1->id)
            ->where('selected.status', 'replaced')
            ->where('selected.versionNumber', 1)
            ->where('selected.redFlags', ['Synthetic red flag one', 'Synthetic red flag two'])
            ->has('selected.limits', 4)
            ->where('inForce.id', $v2->id)
            ->has('history', 3)
            ->has('history.0.approvingDoctorName')
            ->has('history.0.doctorSignedOn'));
    }

    public function test_a_discarded_version_opens_and_the_current_or_unknown_ones_add_nothing(): void
    {
        [, $v2, $v3] = $this->threeVersions();
        $hr = $this->actor('hr_manager');
        $this->selectBranch($hr);

        $this->get(route('triage-guideline.index', ['version' => $v3->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('selected.status', 'discarded')
            ->where('selected.yellowSigns', ['Synthetic yellow sign one', 'Synthetic yellow sign two']));

        foreach ([$v2->id, 999999, 0] as $id) {
            $this->get(route('triage-guideline.index', ['version' => $id]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('selected', null));
        }
        $this->get(route('triage-guideline.index', ['version' => 'abc']))->assertOk()->assertInertia(fn (Assert $page) => $page->where('selected', null));
    }

    public function test_another_organisations_version_is_never_shown_and_other_roles_are_refused(): void
    {
        [$v1] = $this->threeVersions();
        // A guideline manager of another organisation asks for this organisation's replaced version: nothing is shown.
        $other = Organisation::query()->create(['code' => 'SYN-TRIAGE-HIST', 'name' => 'Synthetic triage history organisation']);
        $outsider = $this->actor('director');
        $outsider->forceFill(['organisation_id' => $other->id])->save();
        $this->actingAs($outsider->refresh());
        $this->get(route('triage-guideline.index', ['version' => $v1->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('selected', null)
            ->where('history', []));

        foreach (['ca', 'resident_doctor', 'finance_officer'] as $role) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);
            $this->get(route('triage-guideline.index', ['version' => $v1->id]))->assertForbidden();
        }
    }
}
