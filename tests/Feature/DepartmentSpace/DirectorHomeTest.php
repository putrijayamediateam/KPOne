<?php

namespace Tests\Feature\DepartmentSpace;

use App\Domain\DepartmentSpace\DirectorHome;
use App\Domain\Visit\Models\Visit;
use Illuminate\Support\Facades\Date;
use Tests\Feature\Visit\VisitTestCase;

/** Clean Look Director dashboard: read-only figures for people who hold the overview permission. */
class DirectorHomeTest extends VisitTestCase
{
    public function test_only_overview_holders_get_the_dashboard(): void
    {
        foreach (['ca', 'ca_supervisor', 'marketing', 'panel_officer', 'queue_display'] as $role) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);
            $this->assertNull(app(DirectorHome::class)->for($actor), $role.' must not get the Director figures');
        }
    }

    public function test_empty_clinic_shows_zeros_and_no_target_never_a_made_up_number(): void
    {
        $director = $this->actor('director');
        $this->selectBranch($director);
        $home = app(DirectorHome::class)->for($director);

        $this->assertNotNull($home);
        $this->assertSame('day', $home['period']);
        $this->assertSame('RM 0.00', $home['money']['text']);
        $this->assertSame(0, $home['visits']['count']);
        $this->assertNull($home['money']['changePercent'], 'no percent change against zero');
        $this->assertSame('none', $home['need']['state']);
        $this->assertNull($home['need']['percent']);
        $this->assertSame(['new' => 0, 'returning' => 0], array_intersect_key($home['mix'], ['new' => 1, 'returning' => 1]));
        $this->assertSame('RM 0.00', $home['panel']['stillText']);
        $this->assertSame('RM 0.00', $home['panel']['claimsText']);
        $this->assertSame('RM 0.00', $home['panel']['unclaimedText']);
        $this->assertSame(0, $home['panel']['claimsPercent']);
    }

    public function test_first_ever_visit_is_new_and_an_earlier_visit_makes_returning(): void
    {
        Date::setTestNow(now());
        $director = $this->actor('director');
        $this->selectBranch($director);
        $ca = $this->actor('ca');
        $this->selectBranch($ca);

        $returning = $this->patient($ca);
        $first = $this->patient($ca);
        $old = $this->register($ca, $returning);
        Visit::query()->whereKey($old->id)->update(['registered_at' => now()->subDays(5)]);
        $this->register($ca, $returning);
        $this->register($ca, $first);

        $this->selectBranch($director);
        $home = app(DirectorHome::class)->for($director);

        $this->assertSame(2, $home['mix']['new'] + $home['mix']['returning'], 'two patients today');
        $this->assertSame(1, $home['mix']['new']);
        $this->assertSame(1, $home['mix']['returning']);
        $this->assertSame(2, $home['visits']['count']);
        Date::setTestNow();
    }

    public function test_my_day_carries_the_dashboard_for_a_director_and_not_for_a_ca(): void
    {
        $director = $this->actor('director');
        $this->selectBranch($director);
        $this->get(route('my-day', ['scope' => 'all', 'period' => 'month']))->assertOk()
            ->assertInertia(fn ($p) => $p->where('directorHome.period', 'month')->has('directorHome.cards')->has('directorHome.mix'));

        $this->selectBranch($this->actor('ca'));
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p->where('directorHome', null));
    }
}
