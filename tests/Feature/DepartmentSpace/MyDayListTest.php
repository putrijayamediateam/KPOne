<?php

namespace Tests\Feature\DepartmentSpace;

use App\Domain\Queue\Services\QueueEntryService;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Visit\VisitTestCase;

/** My day design A (owner, 31 Dec 2026): one To do now list and one branch card, each figure behind its own permission. */
final class MyDayListTest extends VisitTestCase
{
    /** @return array{0: User, 1: User} the CA and the doctor of one waiting patient */
    private function waiting(): array
    {
        $ca = $this->actor('ca');
        $doctor = $this->actor('resident_doctor');
        $visit = $this->register($ca, $this->patient($ca, ['full_name' => 'Ahmad Ismail bin Ali']), ['visit_type' => 'consultation', 'assigned_doctor_user_id' => $doctor->id, 'visit_reason' => 'Synthetic reason']);
        app(QueueEntryService::class)->enter($ca, $visit, ['expected_branch_id' => $this->branch->id, 'visit_lock_version' => $visit->lock_version]);

        return [$ca, $doctor];
    }

    /** @return array<string, mixed> */
    private function page(User $actor): array
    {
        $this->selectBranch($actor);

        return $this->get(route('my-day'))->assertOk()->viewData('page')['props'];
    }

    public function test_the_doctor_gets_their_patient_to_call_in_with_a_short_name_only(): void
    {
        [, $doctor] = $this->waiting();
        $props = $this->page($doctor);
        $this->assertSame('Call in', $props['todo'][0]['button']);
        $this->assertSame(route('queue.index', absolute: false), $props['todo'][0]['href']);
        $this->assertFalse($props['todo'][0]['late']);
        $this->assertSame(['1', 'patient waiting'], [$props['now']['lead'], $props['now']['leadLabel']]);
        $this->assertStringNotContainsString('Ismail', (string) json_encode([$props['todo'], $props['now']]));
        $this->assertStringNotContainsString('Synthetic reason', (string) json_encode([$props['todo'], $props['now']]));
    }

    public function test_a_long_wait_becomes_a_late_row_for_the_front_desk_and_the_card_counts_each_patient_once(): void
    {
        [$ca] = $this->waiting();
        $this->assertSame([], array_filter(array_column($this->page($ca)['todo'], 'key'), static fn (string $k): bool => str_starts_with($k, 'wait-')));

        $this->travel(2)->hours();
        $props = $this->page($ca);
        $this->assertStringStartsWith('wait-', $props['todo'][0]['key']);
        $this->assertTrue($props['todo'][0]['late']);
        $this->assertSame($this->branch->name.' now', $props['now']['title']);
        $this->assertSame((string) array_sum(array_column($props['now']['parts'], 'n')), $props['now']['lead']);
        $this->assertSame('1', $props['now']['lead']);
    }

    public function test_every_role_opens_my_day_and_someone_without_a_board_gets_no_patient(): void
    {
        $this->waiting();
        foreach (['director', 'administrator', 'hr_manager', 'finance_officer', 'account_assistant', 'panel_officer', 'store_admin', 'branch_manager', 'ca_supervisor', 'medical_assistant', 'business_development', 'marketing', 'technical_admin'] as $role) {
            $actor = $this->actor($role);
            $this->selectBranch($actor);
            $this->get(route('my-day'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('todo')->has('now'));
        }
        $props = $this->page($this->actor('marketing'));
        $this->assertNull($props['now']);
        $this->assertStringNotContainsString('Ahmad', (string) json_encode($props['todo']));
    }

    public function test_the_week_shows_seven_days_with_today_marked(): void
    {
        $days = $this->page($this->actor('ca'))['today']['sevenDays']['days'];
        $this->assertCount(7, $days);
        $this->assertCount(1, array_filter(array_column($days, 'today')));
    }
}
