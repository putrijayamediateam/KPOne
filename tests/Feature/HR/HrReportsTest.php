<?php

namespace Tests\Feature\HR;

use App\Domain\HR\Attendance\Models\ClockSession;
use App\Domain\HR\Records\Models\Worker;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Visit\VisitTestCase;

/** Staff reports (owner, 28 Dec 2026, HR prototype idea 28): totals for a period and an audited CSV. Synthetic data only. */
class HrReportsTest extends VisitTestCase
{
    private User $hr;

    private User $ca;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-01-02 09:00', $this->branch->timezone));
        $this->hr = $this->actor('hr_manager');
        $this->ca = $this->actor('ca');
        $this->travelTo(CarbonImmutable::parse('2026-11-20 09:00', $this->branch->timezone));
    }

    public function test_each_report_adds_up_the_period_and_nothing_outside_it(): void
    {
        $first = $this->clocked('2026-11-12', '09:00', '17:30');
        $second = $this->clocked('2026-11-12', '18:00', '20:00');
        $this->clocked('2026-10-31', '09:00', '17:00');
        $this->overtime($first, 90, 60);
        $this->overtime($second, 30, null);
        $this->leave('ANNUAL', 'Annual leave', '2026-11-02', 3);
        $this->leave('SICK', 'Sick leave', '2026-11-05', 2);
        $this->leave('UNPAID', 'Unpaid leave', '2026-11-09', 2);
        $this->leave('ANNUAL', 'Annual leave', '2026-10-05', 2);
        $worker = new Worker;
        $worker->forceFill(['public_id' => (string) Str::uuid(), 'organisation_id' => $this->ca->organisation_id, 'kind' => 'staff', 'user_id' => $this->ca->id, 'created_by_user_id' => $this->hr->id])->save();
        $this->training($worker, '2026-11-03', '2.5', 'attended');
        $this->training($worker, '2026-11-04', '4', 'absent');
        $this->selectBranch($this->hr);

        $this->assertSame([[$this->ca->name, 630, '10 h 30 min', '1 day', ['No shift planned']]], $this->rows('attendance'));
        $this->assertSame([[$this->ca->name, 120, '1 h', 'of 2 h', ['1 waiting']]], $this->rows('overtime'));
        $this->assertSame([[$this->ca->name, 3.5, '3.5 days', null, ['1.5 annual', '1 sick', '1 other']]], $this->rows('leave'));
        $this->assertSame([[$this->ca->name, 2.5, '2.5 h', '1 course', ['No certificate']]], $this->rows('training'));
        $this->assertSame([[$this->ca->name, 1, '1 day', null, ['1 annual']]], $this->rows('leave', '2026-10-01', '2026-10-31'));

        // Requested 2 h: 1 h approved, 30 min waiting, and 30 min of the first request not approved.
        $this->assertSame([['Requested', '2 h'], ['Waiting', '30 min'], ['Not approved', '30 min']], $this->report('overtime')['hero']['tiles']);

        $csv = $this->get(route('hr.reports.csv', ['report' => 'overtime', 'from' => '2026-11-01', 'to' => '2026-11-30']))->assertOk();
        $this->assertStringContainsString('no-store', (string) $csv->headers->get('Cache-Control'));
        $this->assertStringContainsString('kpjaya-hr-overtime-2026-11-01-to-2026-11-30.csv', (string) $csv->headers->get('Content-Disposition'));
        $this->assertStringContainsString("Person,Requests,\"Asked (hours)\",\"Approved (hours)\",Waiting\r\n\"{$this->ca->name}\",2,2.00,1.00,1\r\n", $csv->streamedContent());
        $audit = DB::table('audit_logs')->where('event', 'hr.report.downloaded')->sole();
        $this->assertStringContainsString('overtime', json_encode($audit));
        $this->assertStringNotContainsString($this->ca->name, json_encode($audit));
    }

    public function test_claims_are_by_type_and_finance_sees_none_still_waiting(): void
    {
        $category = $this->category('Parking');
        $this->claim($category, 1250, 'waiting');
        $this->claim($category, 3000, 'approved');
        $this->claim($category, 9900, 'rejected');
        $this->selectBranch($this->hr);
        $this->assertSame([['Parking', 4250, 'RM 42.50', '2 claims', []]], $this->rows('claims'));
        $this->selectBranch($this->actor('finance_officer'));
        $this->assertSame([['Parking', 3000, 'RM 30.00', '1 claim', []]], $this->rows('claims'));
        $this->assertStringNotContainsString('Waiting', json_encode($this->report('claims')));
        $this->get(route('hr.reports.csv', ['report' => 'labour-cost', 'month' => '2026-11']))->assertOk();
        foreach (['attendance', 'overtime', 'leave', 'training'] as $report) {
            $this->get(route('hr.reports.index', ['report' => $report]))->assertForbidden();
            $this->get(route('hr.reports.csv', ['report' => $report]))->assertForbidden();
        }
    }

    public function test_other_roles_are_refused_and_a_wrong_period_opens_this_month(): void
    {
        foreach (['ca', 'resident_doctor', 'technical_admin', 'queue_display'] as $role) {
            $this->selectBranch($this->actor($role));
            $this->get(route('hr.reports.index', ['report' => 'attendance']))->assertForbidden();
            $this->get(route('hr.reports.csv', ['report' => 'labour-cost']))->assertForbidden();
        }
        $this->selectBranch($this->hr);
        foreach ([['2026-02-31', '2026-03-01'], ['2026-11-02', '2026-11-01'], ['2024-01-01', '2026-01-01'], ['x', '2026-01-01']] as [$from, $to]) {
            $this->get(route('hr.reports.index', ['report' => 'leave', 'from' => $from, 'to' => $to]))->assertRedirect(route('hr.reports.index', ['report' => 'leave']));
        }
        $props = $this->get(route('hr.reports.index', ['report' => 'leave']))->viewData('page')['props']['hrReport'];
        $this->assertSame(['2026-11-01', '2026-11-20'], [$props['from'], $props['to']]);
        $this->assertDatabaseMissing('audit_logs', ['event' => 'hr.report.downloaded']);
    }

    /** @return list<array{string, int|float, string, ?string, list<string>}> name, bar length, figure, line under it and chips */
    private function rows(string $report, string $from = '2026-11-01', string $to = '2026-11-30'): array
    {
        return array_map(fn (array $r): array => [$r['name'], $r['size'], $r['value'], $r['sub'], array_column($r['chips'], 1)], $this->report($report, $from, $to)['rows']);
    }

    /** @return array<string, mixed> */
    private function report(string $report, string $from = '2026-11-01', string $to = '2026-11-30'): array
    {
        return $this->get(route('hr.reports.index', ['report' => $report, 'from' => $from, 'to' => $to]))->assertOk()->viewData('page')['props']['hrReport'];
    }

    private function clocked(string $date, string $in, string $out): ClockSession
    {
        $zone = $this->branch->timezone;
        $session = new ClockSession;
        $session->forceFill(['public_id' => (string) Str::uuid(), 'organisation_id' => $this->ca->organisation_id, 'user_id' => $this->ca->id, 'branch_id' => $this->branch->id,
            'local_date' => $date, 'timezone' => $zone, 'clock_in_at' => CarbonImmutable::parse("{$date} {$in}", $zone)->utc(),
            'clock_out_at' => CarbonImmutable::parse("{$date} {$out}", $zone)->utc(), 'status' => 'closed'])->save();

        return $session;
    }

    private function overtime(ClockSession $session, int $asked, ?int $approved): void
    {
        $setting = DB::table('hr_overtime_settings')->where('organisation_id', $this->ca->organisation_id)->value('id') ?? DB::table('hr_overtime_settings')->insertGetId([
            'organisation_id' => $this->ca->organisation_id, 'effective_from' => '2026-01-01', 'normal_multiplier' => '1.50', 'rest_day_multiplier' => '2.00',
            'public_holiday_multiplier' => '3.00', 'nearing_hours' => 40, 'limit_hours' => 45, 'created_by_user_id' => $this->hr->id, 'created_at' => now()]);
        $id = DB::table('hr_overtime_requests')->insertGetId(['public_id' => (string) Str::uuid(), 'organisation_id' => $this->ca->organisation_id, 'user_id' => $this->ca->id,
            'requested_by_user_id' => $this->ca->id, 'clock_session_id' => $session->id, 'branch_id' => $this->branch->id, 'local_date' => $session->local_date->toDateString(),
            'minutes_requested' => $asked, 'reason_code' => 'patient_load', 'day_type' => 'normal', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        if ($approved !== null) {
            DB::table('hr_overtime_requests')->where('id', $id)->update(['status' => 'approved', 'minutes_approved' => $approved, 'overtime_setting_id' => $setting,
                'multiplier' => '1.50', 'worked_minutes_at_decision' => $asked, 'decided_by_user_id' => $this->hr->id, 'decided_at' => now()]);
        }
    }

    private function leave(string $code, string $name, string $from, int $halves): void
    {
        $keys = ['organisation_id' => $this->ca->organisation_id, 'code' => $code];
        $type = DB::table('hr_leave_types')->where($keys)->value('id') ?? DB::table('hr_leave_types')->insertGetId([...$keys, 'name' => $name, 'is_paid' => true, 'uses_balance' => false,
            'allow_half_days' => true, 'evidence_needed' => false, 'updated_by_user_id' => $this->hr->id, 'created_at' => now(), 'updated_at' => now()]);
        $to = CarbonImmutable::parse($from)->addDays(intdiv($halves - 1, 2))->toDateString();
        $half = $halves % 2 === 1;
        $id = DB::table('hr_leave_requests')->insertGetId(['public_id' => (string) Str::uuid(), 'organisation_id' => $this->ca->organisation_id, 'user_id' => $this->ca->id,
            'leave_type_id' => $type, 'branch_id' => $this->branch->id, 'start_date' => $from, 'end_date' => $to, 'start_part' => 'full', 'end_part' => $half ? 'am' : 'full',
            'slot_start' => "{$from} 00:00:00", 'slot_end' => $to.($half ? ' 12:00:00' : ' 23:59:59'), 'year' => 2026, 'halves' => $halves,
            'status' => 'pending', 'reason_encrypted' => encrypt('Synthetic reason'), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('hr_leave_requests')->where('id', $id)->update(['status' => 'approved', 'decided_by_user_id' => $this->hr->id, 'decided_at' => now()]);
    }

    private function training(Worker $worker, string $date, string $hours, string $status): void
    {
        $id = DB::table('hr_trainings')->insertGetId(['public_id' => (string) Str::uuid(), 'organisation_id' => $worker->organisation_id, 'title' => 'Synthetic course', 'type' => 'in_house',
            'provider' => 'Synthetic provider', 'held_on' => $date, 'hours' => $hours, 'cost_sen' => 0, 'hrd_claimable' => false, 'created_by_user_id' => $this->hr->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('hr_training_participants')->insert(['public_id' => (string) Str::uuid(), 'organisation_id' => $worker->organisation_id, 'training_id' => $id, 'worker_id' => $worker->id,
            'status' => $status, 'marked_by_user_id' => $this->hr->id, 'marked_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function category(string $name): int
    {
        $id = DB::table('hr_claim_categories')->insertGetId(['public_id' => (string) Str::uuid(), 'organisation_id' => $this->ca->organisation_id, 'current_version' => 1,
            'created_by_user_id' => $this->hr->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('hr_claim_category_versions')->insert(['organisation_id' => $this->ca->organisation_id, 'category_id' => $id, 'version' => 1, 'name' => $name,
            'needs_receipt' => false, 'is_active' => true, 'set_by_user_id' => $this->hr->id, 'created_at' => now()]);

        return $id;
    }

    private function claim(int $category, int $sen, string $status): void
    {
        $number = 'SC-'.str_pad((string) (DB::table('hr_staff_claims')->count() + 900001), 6, '0', STR_PAD_LEFT);
        $id = DB::table('hr_staff_claims')->insertGetId(['public_id' => (string) Str::uuid(), 'organisation_id' => $this->ca->organisation_id, 'number' => $number,
            'claimant_user_id' => $this->ca->id, 'branch_id' => $this->branch->id, 'category_id' => $category, 'category_version' => 1, 'settings_version' => 1,
            'spent_on' => '2026-11-10', 'amount_sen' => $sen, 'purpose_encrypted' => encrypt('Synthetic purpose'), 'status' => 'waiting', 'created_at' => now(), 'updated_at' => now()]);
        if ($status !== 'waiting') {
            DB::table('hr_staff_claims')->where('id', $id)->update(['status' => $status, 'decided_by_user_id' => $this->hr->id, 'decided_at' => now(),
                'reject_reason' => $status === 'rejected' ? 'not_work' : null, 'lock_version' => 2]);
        }
    }
}
