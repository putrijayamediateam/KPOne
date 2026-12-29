<?php

namespace Tests\Feature;

use App\Domain\HR\Roster\Models\RosterShift;
use App\Domain\HR\Roster\Models\RosterVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Visit\VisitTestCase;
use Tests\Support\ClockPhotoFixture;

/** The Inbox (owner, 29 Dec 2026). Monday 8 Mar 2027, branch-local time, as in AttendanceTest. */
class InboxTest extends VisitTestCase
{
    private const WEEK = '2027-03-08';

    protected function setUp(): void
    {
        parent::setUp();
        $this->at('2027-03-08 07:00');
    }

    public function test_the_shift_reminder_starts_five_minutes_before_and_goes_after_clock_in(): void
    {
        [$ca, $other] = [$this->actor('ca'), $this->actor('ca')];
        $this->roster([$ca]);

        $this->at('2027-03-08 07:54');
        $this->assertNull($this->inbox($ca)['shift']);
        $this->at('2027-03-08 07:55');
        $inbox = $this->inbox($ca);
        $this->assertSame('Your shift starts in 5 minutes', $inbox['shift']['title']);
        $this->assertSame(['Your shift starts in 5 minutes'], array_column($inbox['needs'], 'title'));
        $this->assertSame('clock', $inbox['needs'][0]['action']['kind']);
        $this->assertNull($this->inbox($other)['shift'], 'only the person on the shift');
        $this->at('2027-03-08 08:10');
        $this->assertSame('Your shift started at 8:00 AM', $this->inbox($ca)['shift']['title']);

        $this->clock($ca, 'in');
        $inbox = $this->inbox($ca);
        $this->assertNull($inbox['shift']);
        $this->assertSame([], $inbox['needs']);
        $this->assertContains('You clocked in at 8:10 AM', array_column($inbox['earlier'], 'title'));

        // Clocked out: nothing more to do. The confirmation is in the list, never in the number.
        $this->at('2027-03-08 17:00');
        $this->clock($ca, 'out');
        $inbox = $this->inbox($ca);
        $this->assertSame([], $inbox['needs']);
        $this->assertContains('You clocked out at 5:00 PM', array_column($inbox['earlier'], 'title'));
    }

    public function test_leave_and_on_call_never_remind_and_a_forgotten_clock_out_does(): void
    {
        [$away, $onCall, $forgot] = [$this->actor('ca'), $this->actor('ca'), $this->actor('ca')];
        $this->selectBranch($this->actor('hr_manager'));
        $this->put(route('hr.attendance.settings'), ['grace_minutes' => 5, 'forgotten_window_minutes' => 60, 'correction_days' => 7, 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->leave($away, 'approved');
        // Straight into the approved roster: only the reminder rule is under test here.
        $this->roster([$forgot]);
        $shift = RosterShift::query()->where('staff_user_id', $forgot->id)->sole();
        foreach ([[$away, 'full_day'], [$onCall, 'on_call']] as [$person, $type]) {
            DB::unprepared('SET session_replication_role = replica');
            DB::table('hr_roster_shifts')->insert([...array_diff_key($shift->getRawOriginal(), ['id' => 1]), 'public_id' => (string) Str::uuid(), 'staff_user_id' => $person->id, 'session_type' => $type]);
            DB::unprepared('SET session_replication_role = origin');
        }
        $this->at('2027-03-08 08:00');
        $this->clock($forgot, 'in');
        $this->at('2027-03-08 08:30');
        $this->assertNull($this->inbox($away)['shift']);
        $this->assertNull($this->inbox($onCall)['shift']);
        $this->assertNotContains('late', array_column($this->inbox($this->actor('hr_manager'))['needs'], 'key'));

        $this->at('2027-03-08 19:00');
        $this->assertSame(['You have not clocked out'], array_column($this->inbox($forgot)['needs'], 'title'));
        $this->assertSame('Clock out', $this->inbox($forgot)['needs'][0]['action']['label']);
    }

    public function test_only_reviewers_see_who_has_not_clocked_in_and_the_tv_account_is_refused(): void
    {
        [$ca, $other] = [$this->actor('ca'), $this->actor('ca')];
        $this->roster([$ca, $other]);
        $this->at('2027-03-08 08:30');
        $late = collect($this->inbox($this->actor('hr_manager'))['needs'])->firstWhere('key', 'late');
        $this->assertSame(['2 people have not clocked in', $this->branch->name.' 2'], [$late['title'], $late['detail']]);
        $this->assertNotContains('late', array_column($this->inbox($ca)['needs'], 'key'));

        $this->selectBranch($this->actor('queue_display'));
        $this->getJson('/inbox')->assertForbidden();
    }

    public function test_a_memo_is_read_and_acknowledged_without_leaving_the_page(): void
    {
        $ca = $this->actor('ca');
        $this->selectBranch($this->actor('hr_manager'));
        $this->post(route('hr.memos.publish'), ['title' => 'Synthetic memo', 'body' => 'A synthetic memo body for the test.', 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $line = $this->inbox($ca)['needs'][0];
        $this->assertSame(['Synthetic memo', 'memo', false], [$line['title'], $line['action']['kind'], $line['action']['hasPdf']]);

        $key = ['idempotency_key' => (string) Str::uuid()];
        $this->postJson("/hr/memos/{$line['action']['id']}/acknowledge", $key)->assertStatus(422)->assertJsonValidationErrors(['memo' => 'Open the memo first.']);
        $this->postJson("/hr/memos/{$line['action']['id']}/open")->assertOk();
        $this->postJson("/hr/memos/{$line['action']['id']}/acknowledge", $key)->assertOk()->assertExactJson(['done' => true]);
        $inbox = $this->inbox($ca);
        $this->assertSame([], $inbox['needs']);
        $this->assertSame(['Synthetic memo'], array_column($inbox['earlier'], 'title'));
    }

    public function test_decisions_and_rosters_show_to_the_person_only(): void
    {
        [$ca, $other] = [$this->actor('ca'), $this->actor('ca')];
        $this->leave($ca, 'rejected', '2027-03-15');
        $this->roster([$ca]);
        $titles = array_column($this->inbox($ca)['earlier'], 'title');
        $this->assertContains('Synthetic annual rejected', $titles);
        $this->assertContains('Your roster is ready', $titles);
        $this->assertStringNotContainsString('wrong_type', (string) json_encode($this->inbox($ca)));
        $this->assertSame([], $this->inbox($other)['earlier']);
    }

    /** @return array<string, mixed> */
    private function inbox(User $actor): array
    {
        $this->selectBranch($actor);

        return $this->getJson('/inbox')->assertOk()->json();
    }

    private function at(string $time): void
    {
        $this->travelTo(CarbonImmutable::parse($time, $this->branch->timezone));
    }

    private function clock(User $actor, string $kind): void
    {
        $this->selectBranch($actor);
        $this->post(route("hr.attendance.clock-{$kind}"), ['idempotency_key' => (string) Str::uuid(), ...ClockPhotoFixture::press($this, $kind)])->assertSessionHasNoErrors();
    }

    private function leave(User $person, string $status, string $day = self::WEEK): void
    {
        $decider = $this->actor('director');
        $type = DB::table('hr_leave_types')->insertGetId(['organisation_id' => $person->organisation_id, 'code' => 'AL', 'name' => 'Synthetic annual', 'is_paid' => true,
            'uses_balance' => false, 'allow_half_days' => false, 'evidence_needed' => false, 'updated_by_user_id' => $decider->id, 'created_at' => now(), 'updated_at' => now()]);
        $id = DB::table('hr_leave_requests')->insertGetId(['public_id' => (string) Str::uuid(), 'organisation_id' => $person->organisation_id, 'user_id' => $person->id,
            'leave_type_id' => $type, 'branch_id' => $this->branch->id, 'start_date' => $day, 'end_date' => $day, 'start_part' => 'full', 'end_part' => 'full',
            'slot_start' => "{$day} 00:00:00", 'slot_end' => CarbonImmutable::parse($day)->addDay()->format('Y-m-d H:i:s'), 'year' => 2027, 'halves' => 2, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('hr_leave_requests')->where('id', $id)->update(['status' => $status, 'decided_by_user_id' => $decider->id, 'decided_at' => now(),
            ...($status === 'rejected' ? ['decision_reason' => 'wrong_type'] : [])]);
    }

    /** @param list<User> $people 8:00 AM to 5:00 PM on Monday */
    private function roster(array $people): void
    {
        $this->selectBranch($this->actor('hr_manager'));
        $this->post(route('hr.roster.drafts.store'), ['branch_id' => $this->branch->id, 'week' => self::WEEK, 'mode' => 'blank', 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $version = RosterVersion::query()->latest('id')->firstOrFail();
        foreach ($people as $person) {
            $this->post(route('hr.roster.shifts.store', $version->public_id), ['staff_user_id' => $person->id, 'date' => self::WEEK, 'start_time' => '08:00', 'end_time' => '17:00',
                'break_minutes' => 60, 'session_type' => 'full_day', 'branch_room_id' => null, 'branch_id' => $this->branch->id, 'week' => self::WEEK,
                'expected_version_lock' => $version->refresh()->lock_version, 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        }
        $this->post(route('hr.roster.submit', $version->public_id), ['expected_version_lock' => $version->refresh()->lock_version, 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->selectBranch($this->actor('director'));
        $this->post(route('hr.roster.approve', $version->public_id), ['expected_version_lock' => $version->refresh()->lock_version, 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
    }
}
