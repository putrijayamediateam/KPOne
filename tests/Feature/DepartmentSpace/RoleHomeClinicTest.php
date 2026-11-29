<?php

namespace Tests\Feature\DepartmentSpace;

use App\Domain\DepartmentSpace\RoleHomeClinic;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Queue\Models\QueueEntry;
use Tests\Feature\Visit\VisitTestCase;

/**
 * Clean Look "Clinic right now": Director and Finance (the organisation overview permission) see every active branch; a CA Supervisor sees only
 * their own active branch; people without queue access get nothing. Counts only.
 */
class RoleHomeClinicTest extends VisitTestCase
{
    private function waitingAt(Branch $branch, string $name): QueueEntry
    {
        $ca = $this->actor('ca', $branch);
        $this->selectBranch($ca, $branch);
        $visit = $this->register($ca, $this->patient($ca, ['full_name' => $name]), ['expected_branch_id' => $branch->id]);

        return QueueEntry::factory()->create(['visit_id' => $visit->id]);
    }

    public function test_a_supervisor_sees_only_their_own_branch_and_a_director_sees_all(): void
    {
        $other = Branch::query()->where('organisation_id', $this->organisation->id)->where('code', '!=', 'CHERAS')->firstOrFail();
        $this->waitingAt($this->branch, 'Aina Clinic One');
        $this->waitingAt($this->branch, 'Aina Clinic Two');
        $this->waitingAt($other, 'Aina Other Branch');

        $supervisor = $this->actor('ca_supervisor');
        $this->selectBranch($supervisor);
        $home = app(RoleHomeClinic::class)->for($supervisor);
        $this->assertSame('branch', $home['scope']);
        $this->assertCount(1, $home['branches']);
        $this->assertSame($this->branch->name, $home['branches'][0]['name']);
        $this->assertSame(2, $home['totals']['waiting'], 'the other branch is never counted');
        $this->assertNull($home['totals']['staffOnShift'], 'no roster permission, so no staff figure');

        $director = $this->actor('director');
        $this->selectBranch($director);
        $all = app(RoleHomeClinic::class)->for($director);
        $this->assertSame('all', $all['scope']);
        $this->assertSame(Branch::query()->where('organisation_id', $this->organisation->id)->where('is_active', true)->count(), count($all['branches']));
        $this->assertSame(3, $all['totals']['waiting']);
        $this->assertNotNull($all['totals']['staffOnShift']);
    }

    public function test_people_without_queue_access_get_nothing(): void
    {
        foreach (['marketing', 'panel_officer', 'queue_display'] as $role) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);
            $this->assertNull(app(RoleHomeClinic::class)->for($actor), $role.' must not see the clinic figures');
        }
    }

    public function test_my_day_carries_the_clinic_card_for_a_supervisor(): void
    {
        $this->selectBranch($supervisor = $this->actor('ca_supervisor'));
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p->where('clinicHome.scope', 'branch')->has('clinicHome.totals.waiting'));
    }
}
