<?php

namespace Tests\Feature\Billing;

use App\Domain\Organisation\Models\Branch;
use App\Domain\Visit\Billing\Models\CashClosing;
use App\Domain\Visit\Billing\Models\Payment;
use App\Domain\Visit\Billing\Models\PaymentMethod;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Clinical\ClinicalTestCase;

/**
 * BIL-7 (started 2026-11-05, B.E.R.N.I.S.S for the owner): a read-only month view of the daily cash closings of the
 * active branch, one row per day up to today, with the same status and "changed after approval" rules as the daily page.
 */
class CashClosingMonthTest extends ClinicalTestCase
{
    private CarbonImmutable $today;

    protected function setUp(): void
    {
        parent::setUp();
        $this->today = CarbonImmutable::parse('2026-11-05 10:00', $this->branch->timezone);
        $this->travelTo($this->today);
    }

    public static function viewers(): array
    {
        return [['ca', 200], ['ca_supervisor', 200], ['finance_officer', 200], ['director', 200],
            ['resident_doctor', 403], ['panel_officer', 403], ['administrator', 403], ['technical_admin', 403]];
    }

    #[DataProvider('viewers')]
    public function test_only_reconcilers_open_the_month_view(string $role, int $status): void
    {
        $actor = $this->actor($role);
        $this->selectBranch($actor);
        $this->get(route('cash-closings.month'))->assertStatus($status);
    }

    public function test_each_day_up_to_today_shows_its_latest_count_status_and_flags_and_the_summary_adds_the_counts_shown(): void
    {
        $ca = $this->actor('ca');
        $finance = $this->actor('finance_officer');
        $this->selectBranch($ca);
        $this->countDay('2026-11-01', '0.00', null);
        $this->countDay('2026-11-02', '5.00', 'Synthetic: RM 5.00 over');
        $this->countDay('2026-11-03', '0.00', null);
        $this->countDay('2026-11-05', '0.00', null); // Today: counted, so it waits for approval although the day has not ended (B5).
        $this->selectBranch($finance);
        $this->decide('2026-11-01', 'approved');
        $this->decide('2026-11-03', 'returned', 'Synthetic: count again');
        // A Cash receipt recorded on 1 Nov after approval: the approved snapshot no longer matches the live figure.
        $this->cashReceipt($ca, CarbonImmutable::parse('2026-11-01 09:00', $this->branch->timezone), 1250);
        // Another branch's closing never shows.
        $puchong = Branch::query()->where('organisation_id', $this->branch->organisation_id)->where('code', 'PUCHONG')->firstOrFail();
        $other = CashClosing::query()->firstOrFail()->getAttributes();
        DB::table('cash_closings')->insert(['public_id' => (string) Str::uuid(), 'idempotency_key' => (string) Str::uuid(), 'branch_id' => $puchong->id, 'business_date' => '2026-11-04']
            + collect($other)->except(['id'])->all());
        $before = $this->rows();

        $this->selectBranch($ca);
        $this->get(route('cash-closings.month'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Billing/CashClosingMonth')
            ->where('cashClosingMonth.month', '2026-11')->where('cashClosingMonth.today', '2026-11-05')
            ->where('cashClosingMonth.isCurrentMonth', true)->where('cashClosingMonth.previousMonth', '2026-10')->where('cashClosingMonth.nextMonth', null)
            ->where('cashClosingMonth.hasClosings', true)
            ->has('cashClosingMonth.rows', 5)
            ->where('cashClosingMonth.rows.0.date', '2026-11-01')->where('cashClosingMonth.rows.0.status', 'approved')
            ->where('cashClosingMonth.rows.0.decision', 'approved')->where('cashClosingMonth.rows.0.expectedCashSen', 0)
            ->where('cashClosingMonth.rows.0.flags', ['changed_after_approval'])
            ->where('cashClosingMonth.rows.1.status', 'waiting')->where('cashClosingMonth.rows.1.countedCashSen', 500)
            ->where('cashClosingMonth.rows.1.differenceSen', 500)->where('cashClosingMonth.rows.1.decidedBy', null)
            ->where('cashClosingMonth.rows.1.flags', ['not_approved'])
            ->where('cashClosingMonth.rows.2.status', 'returned')->where('cashClosingMonth.rows.2.decision', 'returned')
            ->where('cashClosingMonth.rows.2.flags', ['not_approved'])
            ->where('cashClosingMonth.rows.3.date', '2026-11-04')->where('cashClosingMonth.rows.3.status', 'not_counted')
            ->where('cashClosingMonth.rows.3.countedCashSen', null)->where('cashClosingMonth.rows.3.countedBy', null)
            ->where('cashClosingMonth.rows.3.flags', ['no_count'])
            ->where('cashClosingMonth.rows.4.date', '2026-11-05')->where('cashClosingMonth.rows.4.status', 'waiting')
            ->where('cashClosingMonth.rows.4.countedCashSen', 0)->where('cashClosingMonth.rows.4.flags', [])
            ->where('cashClosingMonth.summary', ['approved' => 1, 'waiting' => 2, 'returned' => 1, 'notCounted' => 1,
                'countedSen' => 500, 'expectedSen' => 0, 'differenceSen' => 500, 'countsShown' => 4]));

        // Read only: nothing changes by opening the month.
        $this->assertSame($before, $this->rows());
    }

    public function test_an_earlier_month_lists_every_day_and_a_future_or_malformed_month_shows_the_current_month(): void
    {
        $ca = $this->actor('ca');
        $this->selectBranch($ca);
        $this->get(route('cash-closings.month', ['month' => '2026-10']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('cashClosingMonth.month', '2026-10')->where('cashClosingMonth.isCurrentMonth', false)
            ->where('cashClosingMonth.previousMonth', '2026-09')->where('cashClosingMonth.nextMonth', '2026-11')
            ->where('cashClosingMonth.hasClosings', false)->has('cashClosingMonth.rows', 31)
            // The branch has never counted: no day was due, so nothing is an alarm.
            ->where('cashClosingMonth.startsOn', null)->where('cashClosingMonth.beforeStart', true)
            ->where('cashClosingMonth.rows.30.date', '2026-10-31')->where('cashClosingMonth.rows.30.status', 'before_start')
            ->where('cashClosingMonth.rows.30.flags', [])
            ->where('cashClosingMonth.summary.notCounted', 0)->where('cashClosingMonth.summary.countsShown', 0));

        // From the first count on, a day with no count is missed; days before it stay "before start".
        $this->countDay('2026-10-20', '0.00', null);
        $this->get(route('cash-closings.month', ['month' => '2026-10']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('cashClosingMonth.startsOn', '2026-10-20')->where('cashClosingMonth.beforeStart', false)
            ->where('cashClosingMonth.rows.18.status', 'before_start')->where('cashClosingMonth.rows.18.flags', [])
            ->where('cashClosingMonth.rows.19.status', 'waiting')
            ->where('cashClosingMonth.rows.20.status', 'not_counted')->where('cashClosingMonth.rows.20.flags', ['no_count'])
            ->where('cashClosingMonth.summary.notCounted', 11)->where('cashClosingMonth.summary.waiting', 1));
        $this->get(route('cash-closings.month', ['month' => '2026-09']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('cashClosingMonth.beforeStart', true)->where('cashClosingMonth.summary.notCounted', 0));

        foreach (['2026-12', '2026-13', 'november', '1999-01', '2026-1'] as $month) {
            $this->get(route('cash-closings.month', ['month' => $month]))->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('cashClosingMonth.month', '2026-11')->has('cashClosingMonth.rows', 5));
        }

        // The first day of a month with nothing counted: one open row, no "not counted" days.
        $this->travelTo(CarbonImmutable::parse('2026-12-01 08:00', $this->branch->timezone));
        $this->get(route('cash-closings.month'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('cashClosingMonth.month', '2026-12')->has('cashClosingMonth.rows', 1)
            ->where('cashClosingMonth.rows.0.status', 'open')->where('cashClosingMonth.summary.notCounted', 0));
    }

    public function test_the_month_and_today_follow_the_branch_clock_not_utc(): void
    {
        $this->selectBranch($this->actor('ca'));
        $this->countDay('2026-11-01', '0.00', null); // Cash closing in use from 1 Nov.
        // 07:59 in Kuala Lumpur on 1 Dec is still 30 Nov in UTC: the page must already show December.
        $this->travelTo(CarbonImmutable::parse('2026-12-01 07:59', $this->branch->timezone));
        $this->get(route('cash-closings.month'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('cashClosingMonth.month', '2026-12')->where('cashClosingMonth.today', '2026-12-01')->has('cashClosingMonth.rows', 1)
            ->where('cashClosingMonth.rows.0.status', 'open')->where('cashClosingMonth.summary.notCounted', 0)->where('cashClosingMonth.nextMonth', null));
        // 23:59 on 30 Nov in Kuala Lumpur: 30 Nov is still open, 29 Nov has ended.
        $this->travelTo(CarbonImmutable::parse('2026-11-30 23:59', $this->branch->timezone));
        $this->get(route('cash-closings.month'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('cashClosingMonth.month', '2026-11')->has('cashClosingMonth.rows', 30)
            ->where('cashClosingMonth.rows.29.status', 'open')->where('cashClosingMonth.rows.28.status', 'not_counted')
            ->where('cashClosingMonth.rows.28.flags', ['no_count']));
        // The earliest month offers no earlier one.
        $this->get(route('cash-closings.month', ['month' => '2000-01']))->assertInertia(fn (Assert $page) => $page
            ->where('cashClosingMonth.month', '2000-01')->where('cashClosingMonth.previousMonth', null));
    }

    public function test_a_recount_after_a_return_shows_the_new_count_and_a_returned_today_shows_returned(): void
    {
        $ca = $this->actor('ca');
        $supervisor = $this->actor('ca_supervisor');
        $this->selectBranch($ca);
        $this->countDay('2026-11-02', '0.00', null);
        $this->countDay('2026-11-03', '0.00', null);
        $this->countDay('2026-11-05', '0.00', null);
        $this->selectBranch($supervisor);
        $this->decide('2026-11-02', 'returned', 'Synthetic: count again');
        $this->decide('2026-11-03', 'returned', 'Synthetic: count again');
        $this->decide('2026-11-05', 'returned', 'Synthetic: count again'); // Today can be returned, not approved.
        $this->selectBranch($ca);
        $this->countDay('2026-11-02', '2.00', 'Synthetic: RM 2.00 over'); // Recount, waiting.
        $this->countDay('2026-11-03', '1.00', 'Synthetic: RM 1.00 over'); // Recount, then approved.
        $this->selectBranch($supervisor);
        $this->decide('2026-11-03', 'approved');

        $this->selectBranch($ca);
        $this->get(route('cash-closings.month'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('cashClosingMonth.rows.1.status', 'waiting')->where('cashClosingMonth.rows.1.countedCashSen', 200)
            ->where('cashClosingMonth.rows.1.decision', null)->where('cashClosingMonth.rows.1.flags', ['not_approved'])
            ->where('cashClosingMonth.rows.2.status', 'approved')->where('cashClosingMonth.rows.2.countedCashSen', 100)
            ->where('cashClosingMonth.rows.2.decision', 'approved')->where('cashClosingMonth.rows.2.flags', [])
            ->where('cashClosingMonth.rows.4.status', 'returned')->where('cashClosingMonth.rows.4.decision', 'returned')
            ->where('cashClosingMonth.rows.4.flags', [])
            ->where('cashClosingMonth.rows.0.status', 'before_start')->where('cashClosingMonth.rows.0.flags', [])
            ->where('cashClosingMonth.rows.3.status', 'not_counted')
            ->where('cashClosingMonth.summary', ['approved' => 1, 'waiting' => 1, 'returned' => 1, 'notCounted' => 1,
                'countedSen' => 300, 'expectedSen' => 0, 'differenceSen' => 300, 'countsShown' => 3]));
    }

    /** CL3 (demo CashClosing): the daily page lists the month's days, newest first, with the month view's status and difference. */
    public function test_the_daily_page_lists_the_days_of_its_month_by_the_month_views_rule_and_only_for_this_branch(): void
    {
        $ca = $this->actor('ca');
        $finance = $this->actor('finance_officer');
        $this->selectBranch($ca);
        $this->countDay('2026-11-01', '0.00', null);
        $this->countDay('2026-11-02', '5.00', 'Synthetic: RM 5.00 over'); // Hand check: counted 500 sen, expected 0 sen, difference +500 sen.
        $this->countDay('2026-11-03', '0.00', null);
        $this->selectBranch($finance);
        $this->decide('2026-11-01', 'approved');
        $this->decide('2026-11-03', 'returned', 'Synthetic: count again');
        $this->cashReceipt($ca, CarbonImmutable::parse('2026-11-01 09:00', $this->branch->timezone), 1250);
        // A count at another branch on 4 Nov never shows here: 4 Nov stays "Not counted" for this branch.
        $puchong = Branch::query()->where('organisation_id', $this->branch->organisation_id)->where('code', 'PUCHONG')->firstOrFail();
        $other = CashClosing::query()->firstOrFail()->getAttributes();
        DB::table('cash_closings')->insert(['public_id' => (string) Str::uuid(), 'idempotency_key' => (string) Str::uuid(), 'branch_id' => $puchong->id, 'business_date' => '2026-11-04']
            + collect($other)->except(['id'])->all());
        $before = $this->rows();

        $this->selectBranch($ca);
        // Billing page 4 (owner, 24 Dec 2026): each row also carries the day's expected and counted cash (null when not counted).
        $this->get(route('cash-closings.index', ['date' => '2026-11-03']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Billing/CashClosings')
            ->where('cashClosingDays.month', '2026-11')
            ->has('cashClosingDays.rows', 5)
            ->where('cashClosingDays.rows.0', ['date' => '2026-11-05', 'status' => 'open', 'differenceSen' => null, 'changed' => false, 'expectedSen' => null, 'countedSen' => null])
            ->where('cashClosingDays.rows.1', ['date' => '2026-11-04', 'status' => 'not_counted', 'differenceSen' => null, 'changed' => false, 'expectedSen' => null, 'countedSen' => null])
            ->where('cashClosingDays.rows.2', ['date' => '2026-11-03', 'status' => 'returned', 'differenceSen' => 0, 'changed' => false, 'expectedSen' => 0, 'countedSen' => 0])
            ->where('cashClosingDays.rows.3', ['date' => '2026-11-02', 'status' => 'waiting', 'differenceSen' => 500, 'changed' => false, 'expectedSen' => 0, 'countedSen' => 500])
            ->where('cashClosingDays.rows.4', ['date' => '2026-11-01', 'status' => 'approved', 'differenceSen' => 0, 'changed' => true, 'expectedSen' => 0, 'countedSen' => 0]));
        // An earlier month lists all of its days.
        $this->get(route('cash-closings.index', ['date' => '2026-10-15']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('cashClosingDays.month', '2026-10')->has('cashClosingDays.rows', 31)->where('cashClosingDays.rows.0.date', '2026-10-31'));
        $this->assertSame($before, $this->rows(), 'reading the page changes nothing');
    }

    private function countDay(string $date, string $counted, ?string $reason): void
    {
        $this->post(route('cash-closings.store'), ['expected_branch_id' => $this->branch->id, 'business_date' => $date, 'counted_cash' => $counted,
            'variance_reason' => $reason, 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
    }

    private function decide(string $date, string $decision, ?string $reason = null): void
    {
        $closing = CashClosing::query()->where('branch_id', $this->branch->id)->whereDate('business_date', $date)->orderByDesc('revision')->firstOrFail();
        $this->post(route('cash-closings.decide', [$closing->public_id, $decision]), ['expected_branch_id' => $this->branch->id, 'business_date' => $date,
            'reason' => $reason, 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
    }

    private function cashReceipt(User $actor, CarbonImmutable $at, int $sen): void
    {
        $method = new PaymentMethod;
        $method->forceFill(['organisation_id' => $actor->organisation_id, 'code' => 'CASH', 'name' => 'Synthetic CASH', 'is_active' => true, 'classification' => 'cash'])->save();
        (new Payment)->forceFill(['public_id' => (string) Str::uuid(), 'organisation_id' => $actor->organisation_id, 'branch_id' => $this->branch->id,
            'patient_id' => $this->patient($this->actor('director'))->id, 'payment_method_id' => $method->id, 'receipt_number' => 'SYN-'.Str::upper(Str::random(12)),
            'amount_sen' => $sen, 'currency' => 'MYR', 'method_snapshot' => $method->name, 'status' => 'posted', 'reference' => null,
            'idempotency_key' => (string) Str::uuid(), 'payload_hash' => hash('sha256', (string) Str::uuid()), 'received_at' => $at->utc(),
            'recorded_by_user_id' => $actor->id, 'lock_version' => 1])->save();
    }

    /** @return array<string, string> */
    private function rows(): array
    {
        return collect(['cash_closings', 'cash_closing_decisions', 'payments', 'audit_logs'])
            ->mapWithKeys(fn (string $table) => [$table => DB::table($table)->orderBy('id')->get()->toJson()])->all();
    }
}
