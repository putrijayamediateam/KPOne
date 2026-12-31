<?php

namespace Tests\Feature\DepartmentSpace;

use App\Domain\DepartmentSpace\RoleHomeBranch;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Visit\Models\Visit;
use App\Domain\Visit\Services\VisitAdministrationService;
use Carbon\CarbonImmutable;
use Tests\Feature\Visit\VisitTestCase;

/**
 * Clean Look role homes: "<Branch> today" and "Branch watch" read only the person's own active branch, behind the permission each page
 * already needs. A missing permission leaves the part out, and a figure never counts another branch.
 */
class RoleHomeBranchTest extends VisitTestCase
{
    public function test_patients_today_count_registered_visits_of_this_branch_and_leave_out_cancelled_and_other_branches(): void
    {
        $ca = $this->actor('ca');
        $this->selectBranch($ca);
        $this->register($ca, $this->patient($ca, ['full_name' => 'Aina Today One']));
        $this->register($ca, $this->patient($ca, ['full_name' => 'Aina Today Two']));
        $cancelled = $this->register($ca, $this->patient($ca, ['full_name' => 'Aina Cancelled']));
        app(VisitAdministrationService::class)->cancel($cancelled, ['expected_branch_id' => $this->branch->id, 'lock_version' => $cancelled->lock_version, 'cancellation_reason' => 'Synthetic test'], $ca);

        $other = Branch::query()->where('organisation_id', $this->organisation->id)->where('code', '!=', 'CHERAS')->firstOrFail();
        $otherCa = $this->actor('ca', $other);
        $this->selectBranch($otherCa, $other);
        $this->register($otherCa, $this->patient($otherCa, ['full_name' => 'Other Branch Person']), ['expected_branch_id' => $other->id]);
        $this->selectBranch($ca);

        $patients = app(RoleHomeBranch::class)->patients($ca);
        $this->assertSame(2, $patients['today']);
        $this->assertSame(0, $patients['lastWeek']);
        $this->assertStringContainsString('/registration', $patients['href']);
    }

    public function test_last_week_counts_the_same_weekday_up_to_the_same_time(): void
    {
        // 10:00 in Kuala Lumpur: "now minus one minute" must stay on the same local weekday, whenever CI runs.
        CarbonImmutable::setTestNow(CarbonImmutable::now('Asia/Kuala_Lumpur')->setTime(10, 0));
        $ca = $this->actor('ca');
        $this->selectBranch($ca);
        $visit = $this->register($ca, $this->patient($ca, ['full_name' => 'Aina Last Week']));
        Visit::query()->whereKey($visit->id)->update(['registered_at' => CarbonImmutable::now($this->branch->timezone)->subDays(7)->subMinute()->utc()]);

        $patients = app(RoleHomeBranch::class)->patients($ca);
        $this->assertSame(0, $patients['today']);
        $this->assertSame(1, $patients['lastWeek']);
        CarbonImmutable::setTestNow();
    }

    public function test_a_person_without_the_permissions_gets_each_part_left_out(): void
    {
        $this->selectBranch($marketing = $this->actor('marketing'));
        $home = app(RoleHomeBranch::class);

        $today = $home->today($marketing);
        $this->assertSame($this->branch->name, $today['branchName']);
        $this->assertNull($today['patientsToday']);
        $this->assertNull($today['averageWait']);
        $this->assertNull($today['cashYesterday']);
        $this->assertArrayNotHasKey('approvalsWaiting', $today, 'the approvals count lives only in Approvals on your desk');
        $this->assertSame(['staffOnShift' => null, 'notReady' => null], $home->watch($marketing));
    }

    public function test_a_ca_gets_the_wait_the_cash_status_and_branch_watch(): void
    {
        $ca = $this->actor('ca');
        $this->selectBranch($ca);
        $home = app(RoleHomeBranch::class);

        $today = $home->today($ca);
        $this->assertSame(['minutes' => null, 'samples' => 0], $today['averageWait']);
        $this->assertSame('not_counted', $today['cashYesterday']['status']);
        $this->assertSame('Not counted', $today['cashYesterday']['text']);
        $watch = $home->watch($ca);
        $this->assertSame(0, $watch['notReady']['count']);
        $this->assertNull($watch['staffOnShift']);
    }

    public function test_my_day_carries_the_branch_blocks_on_first_load(): void
    {
        $ca = $this->actor('ca');
        $this->selectBranch($ca);
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p->has('branchToday.patientsToday.today')->has('branchWatch.notReady')->where('desk', null));
    }

    public function test_the_tv_account_gets_nothing_to_show(): void
    {
        $tv = $this->actor('queue_display');
        $this->selectBranch($tv);
        $home = app(RoleHomeBranch::class);
        $this->assertNull($home->patients($tv));
        $this->assertNull($home->cashYesterday($tv));
    }

    public function test_my_day_carries_hero_links_per_permission_and_a_for_you_list(): void
    {
        $ca = $this->actor('ca');
        $this->selectBranch($ca);
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p
            ->where('heroLinks.0.title', 'Registration board')->where('heroLinks.0.href', '/registration')
            ->where('heroLinks.1.title', 'Queue board')->where('heroLinks.1.href', '/queue')
            ->has('forYou'));

        $this->selectBranch($this->actor('marketing'));
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p->where('heroLinks', [['title' => 'My attendance', 'href' => '/hr/attendance']])->where('forYou', []));
    }

    public function test_the_doctor_gets_my_queue_and_never_a_link_that_would_be_refused(): void
    {
        $doctor = $this->actor('resident_doctor');
        $this->selectBranch($doctor);
        $links = $this->get(route('my-day'))->assertOk()->inertiaProps('heroLinks');
        $titles = array_column($links, 'title');

        $this->assertContains('My queue', $titles);
        $this->assertNotContains('Registration board', $titles, 'a doctor does not register visits');
        $this->assertNotContains('Queue board', $titles);
        // Every hero link opens for this person.
        foreach ($links as $link) {
            $this->get($link['href'])->assertOk();
        }
    }

    public function test_whoever_records_the_vaccine_fridge_gets_its_link_and_it_opens_the_log(): void
    {
        $link = ['title' => 'Vaccine fridge log', 'href' => '/fridge-log'];
        foreach (['ca', 'ca_supervisor'] as $role) {
            $this->selectBranch($this->actor($role));
            $this->assertContains($link, $this->get(route('my-day'))->assertOk()->inertiaProps('heroLinks'));
            $this->get($link['href'])->assertOk()->assertInertia(fn ($p) => $p->component('FridgeLog/Index')->where('fridge.canRecord', true));
        }

        $this->selectBranch($this->actor('resident_doctor'));
        $this->assertNotContains($link, $this->get(route('my-day'))->assertOk()->inertiaProps('heroLinks'));
    }

    public function test_shortcuts_leave_out_the_spaces_the_hero_already_links(): void
    {
        $ca = $this->actor('ca');
        $this->selectBranch($ca);
        $props = $this->get(route('my-day'))->assertOk()->inertiaProps();
        $this->assertContains('Registration board', array_column($props['heroLinks'], 'title'));
        $this->assertNotContains('Front desk', array_column($props['shortcuts'], 'title'));

        // A role with no hero link keeps its shortcut.
        $this->selectBranch($panel = $this->actor('panel_officer'));
        $props = $this->get(route('my-day'))->assertOk()->inertiaProps();
        $this->assertNotContains('Registration board', array_column($props['heroLinks'], 'title'));
    }

    public function test_the_leave_tile_offers_apply_only_when_a_leave_balance_is_set_up(): void
    {
        $ca = $this->actor('ca');
        $this->selectBranch($ca);
        // A fresh account has no counted leave balance: the tile says so and offers no Apply.
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p->where('today.tiles.leave.text', 'Not set up yet')->where('today.tiles.leave.action', null));
    }

    public function test_my_day_carries_the_money_card_for_a_supervisor_and_not_for_marketing(): void
    {
        $supervisor = $this->actor('ca_supervisor');
        $this->selectBranch($supervisor);
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p
            ->where('branchMoney.cash.direction', 'none')->where('branchMoney.cash.text', 'No difference')
            ->where('branchMoney.reorder.href', '/inventory/reorder-suggestions')
            ->where('branchMoney.expiring.href', '/inventory/stock-review')->has('branchMoney.expiring.windowDays'));

        $this->selectBranch($this->actor('marketing'));
        $this->get(route('my-day'))->assertOk()->assertInertia(fn ($p) => $p->where('branchMoney', null));
    }
}
