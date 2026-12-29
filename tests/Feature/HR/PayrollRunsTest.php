<?php

namespace Tests\Feature\HR;

use App\Domain\Access\PermissionCatalogue;
use App\Domain\HR\Attendance\Models\ClockSession;
use App\Domain\HR\Payroll\Services\PayrollMath;
use App\Domain\HR\Payroll\Services\PayrollRunService;
use App\Domain\HR\Payroll\Services\PayrollSetupService;
use App\Domain\HR\Payroll\Services\ProtectedZip;
use App\Domain\HR\Records\Models\Worker;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Visit\VisitTestCase;

/**
 * HR-7b payroll runs (HR-PLAN section 16; B.E.R.N.I.S.S for the owner, 2026-11-06). Every expected figure below is written
 * by hand from synthetic inputs, never computed by the code under test, and no figure is an official statutory rate.
 */
class PayrollRunsTest extends VisitTestCase
{
    /** PDPA 14: a synthetic file password; never a real one. */
    private const FILE_PASSWORD = ['file_password' => 'Synthetic-file-pass-2026', 'file_password_confirmation' => 'Synthetic-file-pass-2026'];

    private const MONEY_TABLES = ['invoices', 'invoice_lines', 'payments', 'payment_allocations', 'payment_reversals', 'payment_refunds', 'cash_closings', 'panel_claims'];

    private User $hr;

    private User $director;

    private User $director2;

    /** @var array<string, string> */
    private array $types = [];

    private string $group = '';

    /** @var array<string, list<User>> */
    private array $staff = [];

    protected function setUp(): void
    {
        parent::setUp();
        // Staff are assigned from the start of the year, so November clock sessions have a branch assignment.
        $this->travelTo(CarbonImmutable::parse('2026-01-02 09:00', $this->branch->timezone));
        $this->hr = $this->actor('hr_manager');
        $this->director = $this->actor('director');
        $this->director2 = $this->actor('director');
        $this->staff = ['ca' => [$this->actor('ca'), $this->actor('ca')], 'ca_supervisor' => [$this->actor('ca_supervisor')]];
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00', $this->branch->timezone));
    }

    public function test_a_monthly_run_works_out_each_line_once_from_approved_records(): void
    {
        [$aina, $ben, $cara] = $this->clinic();
        $money = $this->moneySnapshot();

        // Without the run line types or MTD, the run prepares but names what stops sending.
        $run = $this->prepare($this->hr)->assertRedirect();
        $id = (string) DB::table('hr_payroll_runs')->value('public_id');
        $this->selectBranch($this->hr);
        $this->get(route('hr.payroll.runs.show', $id))->assertOk()->assertInertia(fn (Assert $page) => $page->component('HR/PayrollRun')
            ->where('run.people', fn ($people) => collect($people)->firstWhere('name', $aina->name())['errors'] === ['No pay item type chosen for overtime',
                'No pay item type chosen for unpaid leave', 'No pay item type chosen for staff claim refunds', 'MTD not entered'])
            ->where('run.sendRefusal', 'Fix 4 errors first.'));
        $this->step($this->hr, $id, 'send')->assertSessionHasErrors('payroll');

        $this->lineTypes($this->hr);
        $this->step($this->hr, $id, 'mtd', ['worker_id' => $aina->public_id, 'mtd' => '12.00'])->assertSessionHasNoErrors();
        $runRow = DB::table('hr_payroll_runs')->first();
        $this->assertNotNull($runRow);
        $this->assertSame(['Cheras pay', 28], [$runRow->group_name, (int) $runRow->group_pay_day]);

        $lines = $this->lines($aina);
        $this->assertSame([
            ['basic', 'earnings', 260000, 'Basic salary'],
            ['allowance', 'earnings', 15000, 'Fixed allowance'],
            ['overtime', 'earnings', 6563, 'Overtime · 3 h 30 min × 1.5 (normal, 12 Nov)'],
            ['unpaid_leave', 'deduction', 15000, 'Unpaid leave · 1½ days from 18 Nov'],
            ['claim', 'refund', 4560, 'Staff claim SC-000001 refund'],
            ['employee', 'employee', 28600, 'EPF employee · 11.00% of RM 2,600.00 (up to the next ringgit)'],
            ['employer', 'employer', 33800, 'EPF employer · 13.00% of RM 2,600.00 (up to the next ringgit)'],
            ['employee', 'employee', 1408, 'SOCSO employee · 0.50% of RM 2,815.63 (to the nearest sen)'],
            ['employer', 'employer', 4927, 'SOCSO employer · 1.75% of RM 2,815.63 (to the nearest sen)'],
            ['employee', 'employee', 563, 'EIS employee · 0.20% of RM 2,815.63 (to the nearest sen)'],
            ['employer', 'employer', 563, 'EIS employer · 0.20% of RM 2,815.63 (to the nearest sen)'],
            ['mtd', 'mtd', 1200, 'MTD (PCB) · entered for this run'],
        ], $lines);
        $this->assertSame(['earnings' => 281563, 'deduction' => 15000, 'refund' => 4560, 'employee' => 30571, 'employer' => 39290, 'mtd' => 1200, 'net' => 239352],
            $this->totals($aina));
        // Hourly: 12 h 45 min × RM 9.00, and EIS only.
        $this->assertSame([['hourly', 'earnings', 11475, 'Worked hours · 12 h 45 min × RM 9.00 an hour'],
            ['employee', 'employee', 23, 'EIS employee · 0.20% of RM 114.75 (to the nearest sen)'],
            ['employer', 'employer', 23, 'EIS employer · 0.20% of RM 114.75 (to the nearest sen)']], $this->lines($ben));
        $this->assertSame(11452, $this->totals($ben)['net']);
        // A joiner on 16 November: 15 of 30 days, rounded down.
        $this->assertSame([['basic', 'earnings', 150000, 'Basic salary · 15 of 30 days employed']], $this->lines($cara));
        // Managers and locums are never in a run.
        $this->assertSame(3, DB::table('hr_payroll_run_people')->count());

        // Stage 3: the run page also carries each person's role, what the employer pays by scheme and the total cost,
        // all integer sen. Hand-checked from the lines above: EPF 33,800; SOCSO 4,927; EIS 563 + 23; employer 39,313;
        // earnings 281,563 + 11,475 + 150,000 = 443,038; total cost 443,038 + 39,313 = 482,351.
        $this->get(route('hr.payroll.runs.show', $id))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('run.employerPays', [
                ['scheme' => 'epf', 'label' => 'EPF', 'amountSen' => 33800],
                ['scheme' => 'socso', 'label' => 'SOCSO', 'amountSen' => 4927],
                ['scheme' => 'eis', 'label' => 'EIS', 'amountSen' => 586],
            ])
            ->where('run.total.earnings', 443038)->where('run.total.employer', 39313)->where('run.totalCostSen', 482351)
            ->where('run.people', function ($people) use ($aina, $ben, $cara): bool {
                // People are listed by name and the test names are random, so compare the name-to-role map without order.
                $roles = collect($people)->pluck('role', 'name')->all();
                $expected = [$aina->name() => 'CA', $ben->name() => 'CA', $cara->name() => 'CA Supervisor'];
                ksort($roles);
                ksort($expected);

                return $roles === $expected;
            }));

        // The preparer never approves; another Director does, and the approver locks.
        $this->step($this->hr, $id, 'send')->assertSessionHasNoErrors();
        $this->assertSame('sent', DB::table('hr_payroll_runs')->value('status'));
        $this->step($this->hr, $id, 'mtd', ['worker_id' => $aina->public_id, 'mtd' => '13.00'])->assertSessionHasErrors(['payroll' => 'Only a draft run changes. This one has been sent.']);
        $this->step($this->director, $id, 'return', ['reason' => 'missing_record'])->assertSessionHasNoErrors();
        $this->assertSame('draft', DB::table('hr_payroll_runs')->value('status'));
        $this->step($this->director, $id, 'send')->assertSessionHasNoErrors(); // the Director sends this time
        $this->step($this->director, $id, 'approve')->assertSessionHasErrors(['payroll' => 'Someone else approves this. You prepared or sent it.']);
        $this->step($this->director2, $id, 'approve')->assertSessionHasNoErrors();
        $this->step($this->director, $id, 'lock')->assertSessionHasErrors('payroll');
        $this->step($this->director2, $id, 'lock')->assertSessionHasNoErrors();
        $locked = DB::table('hr_payroll_runs')->first();
        $this->assertNotNull($locked);
        $this->assertSame('locked', $locked->status);
        $this->assertSame((int) $this->director2->id, (int) $locked->locked_by_user_id);
        $this->assertSame([(int) $runRow->id + 0], [(int) $locked->id]);
        $versions = json_decode((string) $locked->versions, true);
        $this->assertCount(3, $versions['profiles']);
        $this->assertSame(1, $versions['rates']);

        // The claim is paid once, through payroll, with HR-6's own payment row.
        $claim = DB::table('hr_staff_claims')->first();
        $this->assertNotNull($claim);
        $this->assertSame('paid', $claim->status);
        $this->assertSame(['payroll'], DB::table('hr_staff_claim_payments')->where('claim_id', $claim->id)->pluck('method')->all());
        // Finance sees it as paid through payroll and cannot reverse it there; the correction is an adjustment run.
        $finance = $this->actor('finance_officer');
        $this->selectBranch($finance);
        $this->get(route('hr.claims.index', ['tab' => 'pay']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('claims.pay.claims.0.paid.method', 'Payroll')
            ->where('claims.pay.claims.0.refusal', 'Paid through a locked payroll run. Correct it with an adjustment run.')
            ->where('claims.options.methods', fn ($methods) => ! collect($methods)->contains('value', 'payroll')));
        $this->post(route('hr.claims.reverse', $claim->public_id), ['reason' => 'wrong_amount', 'expected_lock_version' => (int) $claim->lock_version,
            'idempotency_key' => (string) Str::uuid()])->assertSessionHasErrors(['claims' => 'Paid through a locked payroll run. Correct it with an adjustment run.']);
        $this->assertSame('paid', DB::table('hr_staff_claims')->where('id', $claim->id)->value('status'));
        $this->assertSame(1, DB::table('hr_staff_claim_payments')->where('claim_id', $claim->id)->count());

        // A locked run and its lines never change; a second regular run for the month is refused.
        $this->assertRefused('P0001', fn () => DB::table('hr_payroll_runs')->where('id', $locked->id)->update(['group_name' => 'Changed']));
        $this->assertRefused('P0001', fn () => DB::table('hr_payroll_lines')->where('run_id', $locked->id)->delete());
        $this->assertRefused('P0001', fn () => DB::table('hr_payroll_run_people')->where('run_id', $locked->id)->update(['errors' => '[]']));
        $this->prepare($this->hr)->assertSessionHasErrors(['month' => 'This pay group already has a run for this month.']);

        // An adjustment holds only difference lines and goes through the same steps.
        $this->prepare($this->hr, 'adjustment')->assertRedirect();
        $adjustment = (string) DB::table('hr_payroll_runs')->where('kind', 'adjustment')->value('public_id');
        $this->step($this->hr, $adjustment, 'manual', ['worker_id' => $aina->public_id, 'item_type_id' => $this->types['Other addition'], 'amount' => '20.00',
            'reason_code' => 'correction'])->assertSessionHasNoErrors();
        $this->assertSame([['manual', 'earnings', 2000, 'Other addition · Correction']], $this->lines($aina, $adjustment));
        $this->prepare($this->hr, 'adjustment')->assertSessionHasErrors(['month' => 'An adjustment for this run is already open.']);

        // Nothing else moves: clinic money is untouched, and no amount reaches audit.
        $this->assertSame($money, $this->moneySnapshot());
        $audit = (string) json_encode(DB::table('audit_logs')->where('event', 'like', 'hr.payroll.%')->pluck('metadata')->all());
        foreach (['260000', '239352', '6563', 'amount', 'rate'] as $value) {
            $this->assertStringNotContainsString($value, $audit);
        }
        $this->assertStringNotContainsString('Basic salary', (string) DB::table('hr_payroll_lines')->value('explanation_encrypted'));
    }

    public function test_g1_a_run_whose_sources_changed_after_it_was_sent_is_not_approved_or_locked(): void
    {
        [$aina] = $this->clinic();
        $this->lineTypes($this->hr);
        $this->prepare($this->hr)->assertRedirect();
        $id = (string) DB::table('hr_payroll_runs')->value('public_id');
        $this->step($this->hr, $id, 'mtd', ['worker_id' => $aina->public_id, 'mtd' => '12.00'])->assertSessionHasNoErrors();
        $this->step($this->hr, $id, 'send')->assertSessionHasNoErrors();

        // Overtime approved after the run was sent: approving is refused, and the run stays Sent.
        $this->approvedOvertime($aina->user, $this->closedSession($aina->user, '2026-11-20', '18:00', '19:00'), 60);
        $this->step($this->director, $id, 'approve')->assertSessionHasErrors(['payroll' => PayrollRunService::CHANGED_SINCE_SENT]);
        $this->assertSame('sent', DB::table('hr_payroll_runs')->value('status'));

        // Sending it back still works; prepared again, it is sent and approved.
        $this->step($this->director, $id, 'return', ['reason' => 'missing_record'])->assertSessionHasNoErrors();
        $this->step($this->hr, $id, 'again')->assertSessionHasNoErrors();
        $this->step($this->hr, $id, 'send')->assertSessionHasNoErrors();
        $this->step($this->director, $id, 'approve')->assertSessionHasNoErrors();

        // Another change after approval: locking is refused, nothing is paid and no payslip is issued.
        $this->approvedOvertime($aina->user, $this->closedSession($aina->user, '2026-11-21', '18:00', '18:30'), 30);
        $this->step($this->director, $id, 'lock')->assertSessionHasErrors(['payroll' => PayrollRunService::CHANGED_SINCE_SENT]);
        $this->assertSame('approved', DB::table('hr_payroll_runs')->value('status'));
        $this->assertSame(0, DB::table('hr_payslips')->count());
        $this->assertSame(0, DB::table('audit_logs')->where('event', 'hr.payroll.run_locked')->count());
    }

    public function test_a_stale_draft_is_not_sent_and_a_claim_paid_meanwhile_stops_the_lock(): void
    {
        [$aina] = $this->clinic();
        $this->lineTypes($this->hr);
        $this->prepare($this->hr)->assertRedirect();
        $id = (string) DB::table('hr_payroll_runs')->value('public_id');
        $this->step($this->hr, $id, 'mtd', ['worker_id' => $aina->public_id, 'mtd' => '12.00'])->assertSessionHasNoErrors();

        // A new approved overtime after preparing: sending asks to prepare again.
        $session = $this->closedSession($aina->user, '2026-11-20', '18:00', '19:00');
        $this->approvedOvertime($aina->user, $session, 60);
        $this->step($this->hr, $id, 'send')->assertSessionHasErrors(['payroll' => 'Something this run was prepared from has changed. Prepare it again, check it, then send it.']);
        $this->step($this->hr, $id, 'again')->assertSessionHasNoErrors();
        $this->step($this->hr, $id, 'send')->assertSessionHasNoErrors();
        $this->step($this->director, $id, 'approve')->assertSessionHasNoErrors();

        // Finance pays the claim outside payroll after the run was sent: the lock is refused and names the claim.
        $claim = DB::table('hr_staff_claims')->first();
        $this->assertNotNull($claim);
        $finance = $this->actor('finance_officer');
        $this->selectBranch($finance);
        $this->post(route('hr.claims.pay', $claim->public_id), ['method' => 'bank_transfer', 'paid_on' => '2026-12-02', 'reference' => 'SYN-TRF-0001',
            'expected_lock_version' => (int) $claim->lock_version, 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $paid = 'Staff claim SC-000001 was paid or changed after this run was sent. Send the run back and prepare it again.';
        $this->step($this->director, $id, 'lock')->assertSessionHasErrors(['payroll' => $paid]);
        $this->assertSame('approved', DB::table('hr_payroll_runs')->value('status'));
        $this->assertSame(1, DB::table('hr_staff_claim_payments')->count());
        $this->selectBranch($this->director);
        $this->get(route('hr.payroll.runs.show', $id))->assertInertia(fn (Assert $page) => $page->where('run.steps.lock.refusal', $paid)
            ->where('run.steps.return.refusal', null));

        // The approved run is not stuck: only its approver sends it back, it is prepared again without the paid claim, then locked.
        $this->step($this->director2, $id, 'return', ['reason' => 'missing_record'])->assertSessionHasErrors(['payroll' => 'The person who approved this run sends it back.']);
        $this->step($this->director, $id, 'return', ['reason' => 'missing_record'])->assertSessionHasNoErrors();
        $run = DB::table('hr_payroll_runs')->first();
        $this->assertNotNull($run);
        $this->assertSame(['draft', null, null], [$run->status, $run->approved_by_user_id, $run->sent_by_user_id]);
        $this->step($this->hr, $id, 'again')->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('hr_payroll_lines')->where('kind', 'claim')->count());
        $this->step($this->hr, $id, 'send')->assertSessionHasNoErrors();
        $this->step($this->director, $id, 'approve')->assertSessionHasNoErrors();
        $this->step($this->director, $id, 'lock')->assertSessionHasNoErrors();
        $this->assertSame('locked', DB::table('hr_payroll_runs')->value('status'));
        $this->assertSame(['bank_transfer'], DB::table('hr_staff_claim_payments')->pluck('method')->all());
    }

    public function test_the_only_approver_left_never_prepares_so_a_run_can_always_be_approved(): void
    {
        [$aina] = $this->clinic();
        $this->lineTypes($this->hr);
        // With no other Director and no HR Manager active, the one Director left neither prepares a run nor takes a draft step.
        $hrActive = fn (bool $active) => DB::table('users')->where('id', $this->hr->id)->update(['is_active' => $active]);
        DB::table('users')->where('id', $this->director2->id)->update(['is_active' => false]);
        $hrActive(false);
        $last = 'You are the only person left who can approve this run, so the HR Manager makes this change.';
        $prepare = 'You are the only person left who can approve payroll runs, so the HR Manager prepares them.';
        $this->prepare($this->director)->assertSessionHasErrors(['payroll' => $prepare]);
        $this->assertSame(0, DB::table('hr_payroll_runs')->count());
        $this->selectBranch($this->director);
        $this->get(route('hr.payroll.index', ['tab' => 'runs']))->assertInertia(fn (Assert $page) => $page->where('payroll.runs.prepareRefusal', $prepare));
        // An active HR Manager can always approve, so the Director may prepare (owner, 28 Dec 2026).
        $hrActive(true);
        $this->get(route('hr.payroll.index', ['tab' => 'runs']))->assertInertia(fn (Assert $page) => $page->where('payroll.runs.prepareRefusal', null));

        $this->prepare($this->hr)->assertRedirect();
        $id = (string) DB::table('hr_payroll_runs')->value('public_id');
        $hrActive(false);
        foreach ([['again', []], ['mtd', ['worker_id' => $aina->public_id, 'mtd' => '12.00']], ['send', []],
            ['manual', ['worker_id' => $aina->public_id, 'item_type_id' => $this->types['Other addition'], 'amount' => '5.00', 'reason_code' => 'bonus']]] as [$step, $input]) {
            $this->step($this->director, $id, $step, $input)->assertSessionHasErrors(['payroll' => $last]);
        }
        $this->assertFalse(DB::table('hr_payroll_run_actions')->where('actor_user_id', $this->director->id)->exists());
        $this->selectBranch($this->director);
        $this->get(route('hr.payroll.runs.show', $id))->assertInertia(fn (Assert $page) => $page->where('run.draftRefusal', $last));
        $hrActive(true);
        $this->selectBranch($this->hr);
        $this->get(route('hr.payroll.runs.show', $id))->assertInertia(fn (Assert $page) => $page->where('run.draftRefusal', null));

        // So the HR Manager finishes the draft and the one Director can still approve and lock it.
        $this->step($this->hr, $id, 'mtd', ['worker_id' => $aina->public_id, 'mtd' => '12.00'])->assertSessionHasNoErrors();
        $this->step($this->hr, $id, 'send')->assertSessionHasNoErrors();
        $this->step($this->director, $id, 'approve')->assertSessionHasNoErrors();
        $this->step($this->director, $id, 'lock')->assertSessionHasNoErrors();
        $this->assertSame('locked', DB::table('hr_payroll_runs')->value('status'));
    }

    public function test_the_hr_manager_prepares_approves_in_one_press_and_locks_but_never_a_run_that_pays_their_own_claim(): void
    {
        [$aina] = $this->clinic();
        $this->lineTypes($this->hr);
        $this->prepare($this->hr)->assertRedirect();
        $id = (string) DB::table('hr_payroll_runs')->value('public_id');
        // Errors still stop it: MTD is not entered yet.
        $this->step($this->hr, $id, 'approve')->assertSessionHasErrors('payroll');
        $this->step($this->hr, $id, 'mtd', ['worker_id' => $aina->public_id, 'mtd' => '12.00'])->assertSessionHasNoErrors();
        $this->selectBranch($this->hr);
        $this->get(route('hr.payroll.index'))->assertInertia(fn (Assert $page) => $page->where('payroll.tab', 'runs')
            ->where('payroll.close.month', '2026-11')->where('payroll.close.run.id', $id)->where('payroll.close.run.steps.approve.refusal', null));
        $this->step($this->hr, $id, 'approve')->assertSessionHasNoErrors();
        $run = DB::table('hr_payroll_runs')->first();
        $this->assertNotNull($run);
        $this->assertSame(['approved', (int) $this->hr->id, (int) $this->hr->id], [$run->status, (int) $run->sent_by_user_id, (int) $run->approved_by_user_id]);
        // Someone whose own claim is paid by the run never locks it, in PostgreSQL too.
        $claimant = (int) DB::table('hr_staff_claims')->value('claimant_user_id');
        $this->assertRefused('23514', fn () => DB::table('hr_payroll_run_actions')->insert(['organisation_id' => $run->organisation_id, 'run_id' => $run->id,
            'action' => 'locked', 'actor_user_id' => $claimant, 'created_at' => now()]));
        $this->step($this->hr, $id, 'lock')->assertSessionHasNoErrors();
        $this->assertSame('locked', DB::table('hr_payroll_runs')->value('status'));
        $this->assertSame(3, DB::table('hr_payslips')->count());
    }

    public function test_one_press_approves_and_locks_or_does_neither_and_the_next_month_is_compared_with_it(): void
    {
        [$aina] = $this->clinic();
        $this->lineTypes($this->hr);
        $this->prepare($this->hr)->assertRedirect();
        $id = (string) DB::table('hr_payroll_runs')->value('public_id');
        // MTD is not entered yet: neither step happens.
        $this->step($this->hr, $id, 'finish')->assertSessionHasErrors('payroll');
        $this->assertSame('draft', DB::table('hr_payroll_runs')->value('status'));
        $this->step($this->hr, $id, 'mtd', ['worker_id' => $aina->public_id, 'mtd' => '12.00'])->assertSessionHasNoErrors();
        $press = ['expected_lock_version' => (int) DB::table('hr_payroll_runs')->value('lock_version'), 'idempotency_key' => (string) Str::uuid()];
        // The same press twice locks once.
        $this->post(route('hr.payroll.runs.step', [$id, 'finish']), $press)->assertSessionHasNoErrors();
        $this->post(route('hr.payroll.runs.step', [$id, 'finish']), $press)->assertSessionHasNoErrors();
        $this->assertSame('locked', DB::table('hr_payroll_runs')->value('status'));
        $this->assertSame(['sent' => 1, 'approved' => 1, 'locked' => 1], DB::table('hr_payroll_run_actions')->whereIn('action', ['sent', 'approved', 'locked'])
            ->orderBy('id')->pluck('action')->countBy()->all());
        $this->assertSame(3, DB::table('hr_payslips')->count());

        $november = $this->people($id);
        $this->assertNull($november[$aina->name()]['compare'], 'Nothing was locked before November.');
        $this->post(route('hr.payroll.runs.prepare'), ['pay_group_id' => $this->group, 'month' => '2026-12', 'kind' => 'regular', 'idempotency_key' => (string) Str::uuid()])
            ->assertSessionHasNoErrors();
        $december = $this->people((string) DB::table('hr_payroll_runs')->where('month', '2026-12-01')->value('public_id'))[$aina->name()];
        $this->assertSame($december['totals']['net'] - $november[$aina->name()]['totals']['net'], $december['compare']['differenceSen']);
        $this->assertStringContainsString('No overtime this month', $december['compare']['why']);
        $this->assertSame($december['totals']['net'], array_sum(array_column($december['compare']['rows'], 'nowSen')));
        $this->assertSame($november[$aina->name()]['totals']['net'], array_sum(array_column($december['compare']['rows'], 'beforeSen')));
    }

    /** @return array<string, array<string, mixed>> the run page's people by name */
    private function people(string $run): array
    {
        $this->selectBranch($this->hr);
        $people = [];
        $this->get(route('hr.payroll.runs.show', $run))->assertOk()->assertInertia(function (Assert $page) use (&$people): void {
            $page->where('run.people', function ($rows) use (&$people): bool {
                $people = collect($rows)->keyBy('name')->map(fn ($p): array => collect($p)->toArray())->all();

                return true;
            });
        });

        return $people;
    }

    public function test_anyone_who_prepared_never_approves_and_a_recovery_adjustment_can_be_sent(): void
    {
        [$aina] = $this->clinic();
        $this->lineTypes($this->hr);
        $this->prepare($this->hr)->assertRedirect();
        $id = (string) DB::table('hr_payroll_runs')->value('public_id');
        // The Director types a bonus; the HR Manager enters the MTD last and sends. The Director still never approves it.
        $this->step($this->director, $id, 'manual', ['worker_id' => $aina->public_id, 'item_type_id' => $this->types['Other addition'], 'amount' => '500.00',
            'reason_code' => 'bonus'])->assertSessionHasNoErrors();
        $this->step($this->hr, $id, 'mtd', ['worker_id' => $aina->public_id, 'mtd' => '12.00'])->assertSessionHasNoErrors();
        $this->assertSame((int) $this->hr->id, (int) DB::table('hr_payroll_runs')->value('prepared_by_user_id'));
        $this->step($this->hr, $id, 'send')->assertSessionHasNoErrors();
        $this->step($this->director, $id, 'approve')->assertSessionHasErrors(['payroll' => 'Someone else approves this. You prepared or sent it.']);
        $run = DB::table('hr_payroll_runs')->first();
        $this->assertNotNull($run);
        $this->assertRefused('23514', fn () => DB::table('hr_payroll_run_actions')->insert(['organisation_id' => $run->organisation_id, 'run_id' => $run->id,
            'action' => 'approved', 'actor_user_id' => $this->director->id, 'created_at' => now()]));
        $this->step($this->director2, $id, 'approve')->assertSessionHasNoErrors();
        $this->step($this->director2, $id, 'lock')->assertSessionHasNoErrors();

        // A correction that takes money back is negative by nature: a warning, never a block.
        $this->prepare($this->hr, 'adjustment')->assertRedirect();
        $adjustment = (string) DB::table('hr_payroll_runs')->where('kind', 'adjustment')->value('public_id');
        $this->step($this->hr, $adjustment, 'manual', ['worker_id' => $aina->public_id, 'item_type_id' => $this->types['Unpaid leave'], 'amount' => '45.60',
            'reason_code' => 'recovery'])->assertSessionHasNoErrors();
        $person = DB::table('hr_payroll_run_people')->where('run_id', DB::table('hr_payroll_runs')->where('public_id', $adjustment)->value('id'))->first();
        $this->assertNotNull($person);
        $this->assertSame([], json_decode((string) $person->errors, true));
        $this->assertContains('net_negative_adjustment', json_decode((string) $person->warnings, true));
        $this->step($this->hr, $adjustment, 'send')->assertSessionHasNoErrors();
        // A manual line amount is never flashed back into the session.
        $this->step($this->hr, $adjustment, 'manual', ['worker_id' => (string) Str::uuid(), 'item_type_id' => $this->types['Other addition'], 'amount' => '77.00',
            'reason_code' => 'bonus'])->assertSessionMissing('_old_input.amount');
    }

    public function test_m1_reversing_overtime_a_locked_run_paid_is_allowed_and_says_which_run(): void
    {
        [$aina] = $this->clinic();
        $this->lineTypes($this->hr);
        $this->prepare($this->hr)->assertRedirect();
        $id = (string) DB::table('hr_payroll_runs')->value('public_id');
        $this->step($this->hr, $id, 'mtd', ['worker_id' => $aina->public_id, 'mtd' => '12.00'])->assertSessionHasNoErrors();
        $this->step($this->hr, $id, 'send')->assertSessionHasNoErrors();
        $this->step($this->director2, $id, 'approve')->assertSessionHasNoErrors();
        $this->step($this->director2, $id, 'lock')->assertSessionHasNoErrors();
        $overtime = DB::table('hr_overtime_requests')->where('user_id', $aina->user_id)->first();
        $this->assertNotNull($overtime);

        // Before reversing, the Overtime tab names the locked run that paid it.
        $this->selectBranch($this->director);
        $this->get(route('hr.attendance.index', ['tab' => 'overtime', 'month' => '2026-11']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('attendance.overtime.decided.0.paidIn', 'November 2026 payroll run'));

        // Reversing is still allowed: the locked run and its payslip keep the line, the notice says where to recover it,
        // and the audit names the run.
        $this->post(route('hr.attendance.overtime.reverse', $overtime->public_id), ['reason' => 'mistake', 'expected_lock_version' => $overtime->lock_version,
            'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors()
            ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success',
                'message' => 'Overtime reversed. It was paid in the locked November 2026 payroll run: add a recovery on an adjustment run.']);
        $this->assertSame('reversed', DB::table('hr_overtime_requests')->where('id', $overtime->id)->value('status'));
        $metadata = json_decode((string) DB::table('audit_logs')->where('event', 'hr.overtime.reversed')->value('metadata'), true);
        $this->assertSame((int) DB::table('hr_payroll_runs')->value('id'), $metadata['paid_in_run']);
        $this->assertSame([['overtime', 'earnings', 6563, 'Overtime · 3 h 30 min × 1.5 (normal, 12 Nov)']], array_values(array_filter($this->lines($aina),
            fn (array $l): bool => $l[0] === 'overtime')));
    }

    public function test_g2a_overtime_approved_after_the_lock_is_flagged_and_paid_only_when_added_to_an_adjustment(): void
    {
        [$aina, , , $id] = $this->lockedClinic();
        $regular = DB::table('hr_payroll_runs')->where('public_id', $id)->first();
        $this->assertNotNull($regular);

        // Aina asks for overtime in November after the run was locked; the approve dialog says the month is locked.
        $session = $this->closedSession($aina->user, '2026-11-26', '18:00', '19:00');
        $this->approvedOvertime($aina->user, $session, 60, approve: false);
        $late = DB::table('hr_overtime_requests')->where('clock_session_id', $session->id)->first();
        $this->assertNotNull($late);
        $this->selectBranch($this->hr);
        $this->get(route('hr.attendance.index', ['tab' => 'overtime', 'month' => '2026-11']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('attendance.overtime.pending.0.lockedMonth', 'November 2026'));
        $this->post(route('hr.attendance.overtime.decide', [$late->public_id, 'approve']), ['expected_lock_version' => (int) $late->lock_version,
            'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors()
            ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success',
                'message' => "Overtime approved. November 2026's payroll is already locked: add it on an adjustment run."]);

        // The locked run lists it and pays nothing for it; it cannot go on a regular run.
        $this->selectBranch($this->hr);
        $this->get(route('hr.payroll.runs.show', $id))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('run.late.0.id', $late->public_id)->where('run.late.0.state', 'waiting')->where('run.late.0.duration', '1 h')
            ->where('run.lateAdjustment.id', null)->where('run.lateAdjustment.month', '2026-11')->where('run.lateAdjustment.payGroupId', $this->group));
        $this->assertCount(1, array_filter($this->lines($aina), fn (array $l): bool => $l[0] === 'overtime'));

        // A draft adjustment offers it; nothing is added until HR presses the button.
        $this->prepare($this->hr, 'adjustment')->assertRedirect();
        $adjustment = (string) DB::table('hr_payroll_runs')->where('kind', 'adjustment')->value('public_id');
        $this->assertSame(0, DB::table('hr_payroll_late_items')->count());
        $this->selectBranch($this->hr);
        $this->get(route('hr.payroll.runs.show', $id))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('run.lateAdjustment.id', $adjustment)->where('run.lateAdjustment.draft', true));
        $this->selectBranch($this->hr);
        $this->get(route('hr.payroll.runs.show', $adjustment))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('run.late.0.state', 'waiting')->where('run.late.0.itemId', null));
        $this->lateStep($adjustment, 'hr.payroll.runs.late.add', $late->public_id)->assertSessionHasNoErrors();
        $item = (string) DB::table('hr_payroll_late_items')->value('public_id');
        $overtimeLines = array_values(array_filter($this->lines($aina, $adjustment), fn (array $l): bool => $l[0] === 'overtime'));
        $this->assertCount(1, $overtimeLines);
        $this->assertSame('Overtime · 1 h × 1.5 (normal, 26 Nov) · approved after the lock', $overtimeLines[0][3]);
        $this->assertSame(1875, $overtimeLines[0][2]); // 6,563 sen for 3 h 30 min, so 1 h at the same rate
        $this->selectBranch($this->hr);
        $this->get(route('hr.payroll.runs.show', $adjustment))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('run.late.0.state', 'here')->where('run.late.0.itemId', $item));
        $this->lateStep($adjustment, 'hr.payroll.runs.late.add', $late->public_id)->assertSessionHasErrors(['payroll' => 'This overtime is already on an adjustment run.']);

        // Taken off, it leaves the run; added again, it goes through the usual steps.
        $this->lateStep($adjustment, 'hr.payroll.runs.late.remove', $item)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([], array_filter($this->lines($aina, $adjustment), fn (array $l): bool => $l[0] === 'overtime'));
        $this->lateStep($adjustment, 'hr.payroll.runs.late.add', $late->public_id)->assertSessionHasNoErrors();
        $this->step($this->hr, $adjustment, 'send')->assertSessionHasNoErrors();
        $this->step($this->director2, $adjustment, 'approve')->assertSessionHasNoErrors();
        $this->step($this->director2, $adjustment, 'lock')->assertSessionHasNoErrors();

        // Once a locked run pays it, it is no longer late, and approving more overtime in November is still flagged.
        $this->selectBranch($this->hr);
        $this->get(route('hr.payroll.runs.show', $id))->assertOk()->assertInertia(fn (Assert $page) => $page->where('run.late', [])->where('run.lateAdjustment', null));
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'hr.payroll.run_late_removed')->count());
        $this->assertSame(2, DB::table('audit_logs')->where('event', 'hr.payroll.run_late_added')->count());

        // PostgreSQL refuses a late item for overtime a locked run already paid, even on a new draft adjustment.
        $paid = (int) DB::table('hr_overtime_requests')->where('user_id', $aina->user_id)->where('local_date', '2026-11-12')->value('id');
        $draft = DB::table('hr_payroll_runs')->insertGetId(['public_id' => (string) Str::uuid(), 'organisation_id' => $aina->organisation_id, 'pay_group_id' => $regular->pay_group_id,
            'month' => $regular->month, 'kind' => 'adjustment', 'adjusts_run_id' => $regular->id, 'status' => 'draft', 'group_name' => $regular->group_name,
            'prepared_by_user_id' => $this->hr->id, 'prepared_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->assertRefused('23514', fn () => DB::table('hr_payroll_late_items')->insert(['public_id' => (string) Str::uuid(), 'organisation_id' => $aina->organisation_id,
            'run_id' => $draft, 'worker_id' => $aina->id, 'overtime_request_id' => $paid, 'added_by_user_id' => $this->hr->id, 'created_at' => now()]));

        // PostgreSQL refuses a late item on a locked run and refuses to change or remove one there.
        $adjustmentId = (int) DB::table('hr_payroll_runs')->where('public_id', $adjustment)->value('id');
        $this->assertRefused('23514', fn () => DB::table('hr_payroll_late_items')->insert(['public_id' => (string) Str::uuid(), 'organisation_id' => $aina->organisation_id,
            'run_id' => $adjustmentId, 'worker_id' => $aina->id, 'overtime_request_id' => $late->id, 'added_by_user_id' => $this->hr->id, 'created_at' => now()]));
        $this->assertRefused('P0001', fn () => DB::table('hr_payroll_late_items')->where('run_id', $adjustmentId)->update(['created_at' => now()]));
        $this->assertRefused('P0001', fn () => DB::table('hr_payroll_late_items')->where('run_id', $adjustmentId)->delete());
    }

    public function test_g1_covers_late_overtime_reversed_after_its_adjustment_run_was_sent(): void
    {
        [$aina] = $this->lockedClinic();
        $session = $this->closedSession($aina->user, '2026-11-26', '18:00', '19:00');
        $this->approvedOvertime($aina->user, $session, 60);
        $late = DB::table('hr_overtime_requests')->where('clock_session_id', $session->id)->first();
        $this->assertNotNull($late);
        $this->prepare($this->hr, 'adjustment')->assertRedirect();
        $adjustment = (string) DB::table('hr_payroll_runs')->where('kind', 'adjustment')->value('public_id');
        $this->lateStep($adjustment, 'hr.payroll.runs.late.add', $late->public_id)->assertSessionHasNoErrors();
        $this->step($this->hr, $adjustment, 'send')->assertSessionHasNoErrors();

        // The late overtime is reversed after the adjustment was sent: its line would change, so approving is refused.
        $this->selectBranch($this->director);
        $this->post(route('hr.attendance.overtime.reverse', $late->public_id), ['reason' => 'mistake', 'expected_lock_version' => (int) DB::table('hr_overtime_requests')
            ->where('id', $late->id)->value('lock_version'), 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->step($this->director2, $adjustment, 'approve')->assertSessionHasErrors(['payroll' => PayrollRunService::CHANGED_SINCE_SENT]);
        $this->assertSame('sent', DB::table('hr_payroll_runs')->where('public_id', $adjustment)->value('status'));
    }

    public function test_g2b_leave_and_hours_changed_after_the_lock_are_flagged_and_go_on_an_adjustment_only_when_added(): void
    {
        [$aina, $ben, , $id] = $this->lockedClinic();
        // The locked run keeps the minutes it paid hourly Ben for (8 h 30 min + 4 h 15 min), and none for monthly Aina.
        $this->assertSame(765, (int) DB::table('hr_payroll_run_people')->where('worker_id', $ben->id)->value('worked_minutes'));
        $this->assertNull(DB::table('hr_payroll_run_people')->where('worker_id', $aina->id)->value('worked_minutes'));
        $this->selectBranch($this->hr);
        $this->get(route('hr.payroll.runs.show', $id))->assertOk()->assertInertia(fn (Assert $page) => $page->where('run.late', [])->where('run.lateHoursUnknown', 0));

        // HR cancels Aina's unpaid leave the locked run took off pay: the row and the notice say it goes back on an adjustment.
        $leave = DB::table('hr_leave_requests')->where('user_id', $aina->user_id)->first();
        $this->assertNotNull($leave);
        $this->selectBranch($this->hr);
        $this->get(route('hr.leave.index', ['tab' => 'approvals']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('leave.approvals.approved.0.takenInMonth', 'November 2026'));
        $this->post(route('hr.leave.requests.cancel', $leave->public_id), ['expected_lock_version' => (int) $leave->lock_version, 'reason' => 'entered_in_error',
            'tab' => 'approvals', 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors()
            ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success',
                'message' => "Leave request cancelled. November 2026's payroll is already locked and took this leave off pay: add it back on an adjustment run."]);

        // Unpaid leave in November approved after the lock: the approval row and the notice say so.
        $late = DB::table('hr_leave_requests')->insertGetId(['public_id' => (string) Str::uuid(), 'organisation_id' => $aina->organisation_id, 'user_id' => $aina->user_id,
            'leave_type_id' => $leave->leave_type_id, 'branch_id' => $this->branch->id, 'start_date' => '2026-11-25', 'end_date' => '2026-11-25', 'start_part' => 'full',
            'end_part' => 'full', 'slot_start' => '2026-11-25 00:00:00', 'slot_end' => '2026-11-26 00:00:00', 'year' => 2026, 'halves' => 2, 'status' => 'pending',
            'created_at' => now(), 'updated_at' => now()]);
        $lateLeave = DB::table('hr_leave_requests')->where('id', $late)->first();
        $this->assertNotNull($lateLeave);
        $this->selectBranch($this->hr);
        $this->get(route('hr.leave.index', ['tab' => 'approvals']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('leave.approvals.pending.0.lockedMonth', 'November 2026'));
        $this->post(route('hr.leave.requests.approve', $lateLeave->public_id), ['expected_lock_version' => (int) $lateLeave->lock_version,
            'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors()
            ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => "Leave approved. November 2026's payroll is already locked: add it on an adjustment run."]);

        // Ben's 24 Nov clock-out is corrected from 13:15 to 14:00 after the lock.
        $session = DB::table('hr_clock_sessions')->where('user_id', $ben->user_id)->where('local_date', '2026-11-24')->first();
        $this->assertNotNull($session);
        DB::table('hr_attendance_corrections')->insert(['public_id' => $correctionId = (string) Str::uuid(), 'organisation_id' => $ben->organisation_id,
            'user_id' => $ben->user_id, 'branch_id' => $this->branch->id, 'clock_session_id' => $session->id, 'kind' => 'set_out',
            'proposed_out_at' => CarbonImmutable::parse('2026-11-24 14:00', $this->branch->timezone)->utc(), 'reason_code' => 'wrong_time', 'status' => 'pending',
            'proposed_by_user_id' => $ben->user_id, 'created_at' => now(), 'updated_at' => now()]);
        $this->selectBranch($this->hr);
        $this->get(route('hr.attendance.index', ['tab' => 'review']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('attendance.review.pending.0.lockedMonth', 'November 2026'));
        $this->post(route('hr.attendance.corrections.decide', [$correctionId, 'approve']), ['expected_lock_version' => 1, 'idempotency_key' => (string) Str::uuid()])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => "Correction approved. November 2026's payroll is already locked: add the hours on an adjustment run."]);

        // The locked run lists all three, with no money; nothing is paid or taken yet.
        $this->selectBranch($this->hr);
        $late = collect($this->get(route('hr.payroll.runs.show', $id))->assertOk()->viewData('page')['props']['run']['late'])->keyBy('kind');
        $this->assertSame(['hours', 'leave_approved', 'leave_cancelled'], $late->keys()->sort()->values()->all());
        $this->assertSame(['1½ days', $leave->public_id, 'waiting'], [$late['leave_cancelled']['days'], $late['leave_cancelled']['id'], $late['leave_cancelled']['state']]);
        $this->assertSame(['1 day', $lateLeave->public_id], [$late['leave_approved']['days'], $late['leave_approved']['id']]);
        $this->assertSame(['12 h 45 min', '13 h 30 min', $ben->public_id], [$late['hours']['was'], $late['hours']['now'], $late['hours']['id']]);
        $this->assertStringNotContainsString('RM', (string) json_encode($late->all()));

        // A draft adjustment offers them; each is added only when HR presses the button.
        $this->prepare($this->hr, 'adjustment')->assertRedirect();
        $adjustment = (string) DB::table('hr_payroll_runs')->where('kind', 'adjustment')->value('public_id');
        $this->assertSame(0, DB::table('hr_payroll_late_items')->count());
        $this->lateStep($adjustment, 'hr.payroll.runs.late.add', $leave->public_id, 'leave_cancelled')->assertSessionHasNoErrors()
            ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Cancelled leave added to this adjustment.']);
        $this->lateStep($adjustment, 'hr.payroll.runs.late.add', $lateLeave->public_id, 'leave_approved')->assertSessionHasNoErrors();
        $this->lateStep($adjustment, 'hr.payroll.runs.late.add', $ben->public_id, 'hours')->assertSessionHasNoErrors();
        $this->lateStep($adjustment, 'hr.payroll.runs.late.add', $ben->public_id, 'hours')->assertSessionHasErrors(['payroll' => 'This is already on an adjustment run.']);
        // The kind must match the record: a leave id offered as hours is refused.
        $this->lateStep($adjustment, 'hr.payroll.runs.late.add', $lateLeave->public_id, 'hours')->assertSessionHasErrors(['payroll' => 'This is not waiting to be added. Reload the page.']);

        $leaveLines = array_values(array_filter($this->lines($aina, $adjustment), fn (array $l): bool => $l[0] === 'unpaid_leave'));
        $this->assertSame([
            ['unpaid_leave', 'earnings', 15000, 'Unpaid leave cancelled after the lock · 1½ days from 18 Nov'],
            ['unpaid_leave', 'deduction', 10000, 'Unpaid leave · 1 day from 25 Nov · approved after the lock'],
        ], $leaveLines);
        // The refund equals what the locked run took off.
        $this->assertSame([['unpaid_leave', 'deduction', 15000]], array_map(fn (array $l): array => [$l[0], $l[1], $l[2]],
            array_values(array_filter($this->lines($aina), fn (array $l): bool => $l[0] === 'unpaid_leave'))));
        $hours = array_values(array_filter($this->lines($ben, $adjustment), fn (array $l): bool => $l[0] === 'hourly'));
        $this->assertCount(1, $hours);
        $this->assertSame(['hourly', 'earnings', 675], [$hours[0][0], $hours[0][1], $hours[0][2]]); // 45 min at RM 9.00 an hour
        $this->assertStringStartsWith('Worked hours corrected after the lock · 12 h 45 min → 13 h 30 min', $hours[0][3]);

        // Taken off, it leaves the run; added again, the run goes through the usual steps and the card empties.
        $approvedItem = (string) DB::table('hr_payroll_late_items')->where('kind', 'leave_approved')->value('public_id');
        $this->lateStep($adjustment, 'hr.payroll.runs.late.remove', $approvedItem, 'leave_approved')->assertSessionHasNoErrors()
            ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Leave approved after the lock taken off this adjustment.']);
        $this->assertCount(1, array_filter($this->lines($aina, $adjustment), fn (array $l): bool => $l[0] === 'unpaid_leave'));
        $this->lateStep($adjustment, 'hr.payroll.runs.late.add', $lateLeave->public_id, 'leave_approved')->assertSessionHasNoErrors();
        $this->step($this->hr, $adjustment, 'send')->assertSessionHasNoErrors();
        $this->step($this->director2, $adjustment, 'approve')->assertSessionHasNoErrors();
        $this->step($this->director2, $adjustment, 'lock')->assertSessionHasNoErrors();
        $this->assertSame(810, (int) DB::table('hr_payroll_run_people')->join('hr_payroll_runs as r', 'r.id', '=', 'hr_payroll_run_people.run_id')
            ->where('r.public_id', $adjustment)->where('worker_id', $ben->id)->value('worked_minutes'));
        $this->selectBranch($this->hr);
        $this->get(route('hr.payroll.runs.show', $id))->assertOk()->assertInertia(fn (Assert $page) => $page->where('run.late', [])->where('run.lateAdjustment', null));
        $kinds = DB::table('audit_logs')->where('event', 'hr.payroll.run_late_added')->pluck('metadata')->map(fn ($m): string => (string) json_decode((string) $m, true)['kind'])->sort()->values()->all();
        $this->assertSame(['hours', 'leave_approved', 'leave_approved', 'leave_cancelled'], $kinds);

        // PostgreSQL refuses a second give-back, a second deduction, a kind without its record, and a record on the wrong kind.
        $regular = DB::table('hr_payroll_runs')->where('public_id', $id)->first();
        $this->assertNotNull($regular);
        $draft = DB::table('hr_payroll_runs')->insertGetId(['public_id' => (string) Str::uuid(), 'organisation_id' => $aina->organisation_id, 'pay_group_id' => $regular->pay_group_id,
            'month' => $regular->month, 'kind' => 'adjustment', 'adjusts_run_id' => $regular->id, 'status' => 'draft', 'group_name' => $regular->group_name,
            'prepared_by_user_id' => $this->hr->id, 'prepared_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $row = fn (array $extra): array => ['public_id' => (string) Str::uuid(), 'organisation_id' => $aina->organisation_id, 'run_id' => $draft, 'worker_id' => $aina->id,
            'added_by_user_id' => $this->hr->id, 'created_at' => now(), ...$extra];
        $this->assertRefused('23514', fn () => DB::table('hr_payroll_late_items')->insert($row(['kind' => 'leave_cancelled', 'leave_request_id' => $leave->id])));
        $this->assertRefused('23514', fn () => DB::table('hr_payroll_late_items')->insert($row(['kind' => 'leave_approved', 'leave_request_id' => $lateLeave->id])));
        $this->assertRefused('23514', fn () => DB::table('hr_payroll_late_items')->insert($row(['kind' => 'leave_approved'])));
        $this->assertRefused('23514', fn () => DB::table('hr_payroll_late_items')->insert($row(['kind' => 'hours', 'leave_request_id' => $lateLeave->id])));
    }

    public function test_postgresql_refuses_what_the_service_refuses(): void
    {
        [$aina] = $this->clinic();
        $this->lineTypes($this->hr);
        $this->prepare($this->hr)->assertRedirect();
        $run = DB::table('hr_payroll_runs')->first();
        $this->assertNotNull($run);
        // A Director who prepared never approves, and only the approver locks.
        $this->assertRefused('23514', fn () => DB::table('hr_payroll_runs')->where('id', $run->id)->update(['status' => 'sent', 'sent_by_user_id' => $this->hr->id,
            'sent_at' => now(), 'versions' => '{}', 'approved_by_user_id' => $this->hr->id, 'approved_at' => now()]));
        $this->assertRefused('P0001', fn () => DB::table('hr_payroll_runs')->where('id', $run->id)->update(['status' => 'approved', 'approved_by_user_id' => $this->director->id,
            'approved_at' => now()]));
        DB::table('hr_payroll_run_actions')->insert(['organisation_id' => $run->organisation_id, 'run_id' => $run->id, 'action' => 'prepared', 'actor_user_id' => $this->director->id, 'created_at' => now()]);
        $this->assertRefused('23514', fn () => DB::table('hr_payroll_run_actions')->insert(['organisation_id' => $run->organisation_id, 'run_id' => $run->id,
            'action' => 'approved', 'actor_user_id' => $this->director->id, 'created_at' => now()]));
        $this->assertRefused('P0001', fn () => DB::table('hr_payroll_runs')->where('id', $run->id)->update(['month' => '2026-10-01']));
        $this->assertRefused('P0001', fn () => DB::table('hr_payroll_runs')->delete());
        // Managers and locums are never in a run.
        $manager = Worker::query()->where('user_id', $this->hr->id)->first() ?? $this->workerFor($this->director, $this->hr);
        $this->assertRefused('23514', fn () => DB::table('hr_payroll_run_people')->insert(['organisation_id' => $run->organisation_id, 'run_id' => $run->id,
            'worker_id' => $manager->id, 'errors' => '[]', 'warnings' => '[]']));
        // An adjustment corrects only a locked regular run.
        $this->assertRefused('23514', fn () => DB::table('hr_payroll_runs')->insert(['public_id' => (string) Str::uuid(), 'organisation_id' => $run->organisation_id,
            'pay_group_id' => $run->pay_group_id, 'month' => $run->month, 'kind' => 'adjustment', 'adjusts_run_id' => $run->id, 'status' => 'draft',
            'group_name' => 'x', 'prepared_by_user_id' => $this->hr->id, 'prepared_at' => now(), 'created_at' => now(), 'updated_at' => now()]));
        // Payroll is now an HR-6 payment method, and only that changed.
        $claim = DB::table('hr_staff_claims')->first();
        $this->assertNotNull($claim);
        $this->assertRefused('23514', fn () => DB::table('hr_staff_claim_payments')->insert(['public_id' => (string) Str::uuid(), 'organisation_id' => $claim->organisation_id,
            'claim_id' => $claim->id, 'kind' => 'payment', 'method' => 'crypto', 'paid_on' => '2026-12-01', 'recorded_by_user_id' => $this->director->id, 'created_at' => now()]));
        $this->assertSame(1, DB::table('hr_payroll_runs')->count());
        unset($aina);
    }

    public function test_only_payroll_holders_open_runs_and_the_payroll_code_has_no_float_on_money(): void
    {
        $this->clinic();
        $this->prepare($this->hr)->assertRedirect();
        $id = (string) DB::table('hr_payroll_runs')->value('public_id');
        foreach (['ca', 'finance_officer', 'queue_display'] as $role) {
            $this->selectBranch($this->actor($role));
            $this->get(route('hr.payroll.runs.show', $id))->assertForbidden();
            $this->get(route('hr.payroll.index', ['tab' => 'runs']))->assertForbidden();
            $this->post(route('hr.payroll.runs.step', [$id, 'send']), ['expected_lock_version' => 1, 'idempotency_key' => (string) Str::uuid()])->assertForbidden();
        }
        $this->selectBranch($this->hr);
        $this->get(route('hr.payroll.index', ['tab' => 'runs']))->assertInertia(fn (Assert $page) => $page->where('payroll.runs.runs.0.status', 'draft')
            ->where('payroll.runs.runs.0.people', 3)->missing('payroll.runs.runs.0.dbId'));
        $this->step($this->hr, $id, 'mtd', ['worker_id' => (string) Str::uuid(), 'mtd' => '1.00'])->assertNotFound();

        // One rounding per line, and a figure too large for 64 bits is refused rather than wrapped.
        $this->assertSame(8, PayrollMath::fraction([10, 3], 4));
        $this->assertSame(7, PayrollMath::fraction([10, 3], 4, PayrollMath::DOWN));
        $this->assertThrows(fn () => PayrollMath::fraction([PHP_INT_MAX - 2, 4], PHP_INT_MAX - 1), \RuntimeException::class);

        foreach (glob(base_path('app/Domain/HR/Payroll/Services/*.php')) ?: [] as $file) {
            $source = (string) file_get_contents($file);
            $this->assertDoesNotMatchRegularExpression('/\(float\)|floatval\(|\bround\(|number_format\(|\bfloor\(|\bceil\(/', $source, basename($file));
        }
    }

    // ---- HR-7c payslips and exports (HR-PLAN section 17; B.E.R.N.I.S.S for the owner, 2026-11-07) ----

    public function test_locking_issues_one_frozen_payslip_per_person_and_each_person_opens_only_their_own(): void
    {
        [$aina, $ben, $cara, $id] = $this->lockedClinic();
        $this->assertSame(3, DB::table('hr_payslips')->count());
        $payslip = DB::table('hr_payslips')->where('worker_id', $aina->id)->first();
        $this->assertNotNull($payslip);
        $json = Crypt::decryptString((string) $payslip->snapshot_encrypted);
        $this->assertSame(hash('sha256', $json), $payslip->snapshot_hash);
        $snapshot = json_decode($json, true);
        $this->assertSame(['earnings' => 281563, 'deduction' => 15000, 'refund' => 4560, 'employee' => 30571, 'employer' => 39290, 'mtd' => 1200, 'net' => 239352], $snapshot['totals']);
        $this->assertSame(array_map(fn (array $l): array => [$l[1], $l[2], $l[3]], $this->lines($aina, $id)),
            array_map(fn (array $l): array => [$l['section'], $l['amountSen'], $l['explanation']], $snapshot['lines']));
        $this->assertSame(['November 2026', 'regular', 'Cheras pay', 28, null], [$snapshot['period'], $snapshot['kind'], $snapshot['group'], $snapshot['payDay'], $snapshot['bank']]);
        $this->assertSame($aina->name(), $snapshot['name']);

        // My payslips lists it with no amount; opening it is recorded with no amount.
        $this->selectBranch($aina->user);
        $this->get(route('hr.records.index', ['tab' => 'payslips']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('records.payslips', [['id' => (string) $payslip->public_id, 'period' => 'November 2026', 'kind' => 'regular', 'group' => 'Cheras pay', 'issuedOn' => '3 Dec 2026']]));
        $this->get(route('hr.payslips.show', $payslip->public_id))->assertOk()->assertInertia(fn (Assert $page) => $page->component('HR/Payslip')
            ->where('payslip.own', true)->where('payslip.totals.net', 239352)->where('payslip.period', 'November 2026')->where('payslip.bank', null));
        $this->assertSame(1, DB::table('hr_payslip_opens')->where('payslip_id', $payslip->id)->where('opened_by_user_id', $aina->user->id)->count());
        $audit = (string) DB::table('audit_logs')->where('event', 'hr.payslips.opened')->value('metadata');
        $this->assertStringNotContainsString('239352', $audit);
        $this->assertStringNotContainsString('amount', $audit);

        // Nobody else opens it, except a payroll preparer or approver.
        $this->selectBranch($ben->user);
        $this->get(route('hr.payslips.show', $payslip->public_id))->assertForbidden();
        $this->get(route('hr.payslips.show', (string) Str::uuid()))->assertNotFound();
        $this->selectBranch($this->actor('queue_display'));
        $this->get(route('hr.payslips.show', $payslip->public_id))->assertForbidden();
        $this->selectBranch($this->hr);
        $this->get(route('hr.payslips.show', $payslip->public_id))->assertOk()->assertInertia(fn (Assert $page) => $page->where('payslip.own', false));
        $this->assertSame(2, DB::table('hr_payslip_opens')->count());
        // The locked run links each person's payslip; opening the run page records no open.
        $this->get(route('hr.payroll.runs.show', $id))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('run.people', fn ($people): bool => collect($people)->firstWhere('id', $aina->public_id)['payslipId'] === (string) $payslip->public_id
                && collect($people)->every(fn (array $p): bool => is_string($p['payslipId']))));
        $this->assertSame(2, DB::table('hr_payslip_opens')->count());

        // A payslip never changes, and only a locked run gives one.
        $this->assertRefused('P0001', fn () => DB::table('hr_payslips')->where('id', $payslip->id)->update(['snapshot_hash' => str_repeat('0', 64)]));
        $this->assertRefused('P0001', fn () => DB::table('hr_payslips')->where('id', $payslip->id)->delete());
        $this->assertRefused('P0001', fn () => DB::table('hr_payslip_opens')->delete());
        $this->assertRefused('23505', fn () => DB::table('hr_payslips')->insert(['public_id' => (string) Str::uuid(), 'organisation_id' => $aina->organisation_id,
            'run_id' => $payslip->run_id, 'worker_id' => $aina->id, 'user_id' => $aina->user_id, 'snapshot_encrypted' => 'x', 'snapshot_hash' => str_repeat('a', 64), 'created_at' => now()]));
        $this->prepare($this->hr, 'adjustment')->assertRedirect();
        $draft = DB::table('hr_payroll_runs')->where('kind', 'adjustment')->first();
        $this->assertNotNull($draft);
        $this->assertRefused('23514', fn () => DB::table('hr_payslips')->insert(['public_id' => (string) Str::uuid(), 'organisation_id' => $aina->organisation_id,
            'run_id' => $draft->id, 'worker_id' => $aina->id, 'user_id' => $aina->user_id, 'snapshot_encrypted' => 'x', 'snapshot_hash' => str_repeat('a', 64), 'created_at' => now()]));
        $this->assertSame(3, DB::table('hr_payslips')->count());
    }

    public function test_an_ea_form_adds_the_earlier_months_to_the_locked_runs_and_is_checked_issued_and_frozen(): void
    {
        [$aina, $ben, $cara] = $this->lockedClinic();
        // Nobody works in December, so the year is complete with November.
        DB::table('hr_employment_periods')->whereIn('worker_id', [$aina->id, $cara->id])->update(['ends_on' => '2026-11-30', 'end_reason' => 'resigned']);
        $rows = $this->eaRows($this->hr);
        $this->assertSame(['earlier', 'december', 'check'], [$rows[$aina->public_id]['status'], $rows[$ben->public_id]['status'], $rows[$cara->public_id]['status']]);
        $this->assertSame(['January to October', 'November'], [$rows[$aina->public_id]['missing'], $rows[$aina->public_id]['runMonths']]);
        // November by hand: basic 260,000 + overtime 6,563 - unpaid leave 15,000; the RM 45.60 claim refund is not income.
        $this->assertSame(['salary' => 251563, 'bonus' => 0, 'allowance' => 15000, 'benefits' => 0, 'mtd' => 1200, 'cp38' => 0, 'zakat' => 0, 'epf' => 28600, 'socso' => 1971, 'exempt' => 0],
            $rows[$aina->public_id]['figures']);

        // The main amounts are needed; the rest may stay empty.
        $typed = ['salary' => '26,000.00', 'allowance' => '1500', 'epf' => '2,860.00', 'socso' => '197.10', 'mtd' => '120', 'bonus' => '1,000.00'];
        $this->ea($this->hr, $aina, 'amounts', ['epf' => ''] + $typed)->assertSessionHasErrors('epf');
        $this->ea($this->hr, $aina, 'check')->assertSessionHasErrors('ea');
        $this->ea($this->hr, $aina, 'amounts', $typed)->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('2600000', (string) DB::table('hr_ea_forms')->value('typed_encrypted'));
        // By hand: 2,600,000 + 251,563; 150,000 + 15,000; 286,000 + 28,600; 19,710 + 1,971; 12,000 + 1,200; bonus 100,000.
        $row = $this->eaRows($this->hr)[$aina->public_id];
        $this->assertSame(['salary' => 2851563, 'bonus' => 100000, 'allowance' => 165000, 'benefits' => 0, 'mtd' => 13200, 'cp38' => 0, 'zakat' => 0, 'epf' => 314600, 'socso' => 21681, 'exempt' => 0], $row['figures']);
        $this->assertSame([3116563, 'check', null], [$row['income'], $row['status'], $row['checkRefusal']]);

        // A form is checked on the figures that were seen, then issued; it is never issued unchecked.
        $this->ea($this->hr, $aina, 'issue')->assertSessionHasErrors('ea');
        $this->ea($this->hr, $aina, 'check', ['figures_hash' => str_repeat('0', 64)])->assertSessionHasErrors('ea');
        $this->ea($this->hr, $aina, 'check', ['figures_hash' => $row['hash']])->assertSessionHasNoErrors();
        $this->ea($this->hr, $cara, 'check', ['figures_hash' => $this->eaRows($this->hr)[$cara->public_id]['hash']])->assertSessionHasNoErrors();
        $this->selectBranch($this->hr);
        $all = fn (int $n): TestResponse => $this->post(route('hr.ea-forms.issue-all', 2026), ['expected_count' => $n, 'idempotency_key' => (string) Str::uuid()]);
        $all(1)->assertSessionHasErrors('ea');
        $this->assertSame(0, DB::table('hr_ea_forms')->whereNotNull('issued_at')->count());
        $all(2)->assertSessionHasNoErrors();
        $form = DB::table('hr_ea_forms')->where('worker_id', $aina->id)->first();
        $this->assertNotNull($form);

        // The person finds and opens their own; nobody else does, except a payroll preparer. No amount is audited.
        $this->selectBranch($aina->user);
        $this->get(route('hr.records.index', ['tab' => 'payslips']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('records.eaForms', [['id' => (string) $form->public_id, 'year' => 2026, 'issuedOn' => '3 Dec 2026']]));
        $this->get(route('hr.ea-forms.show', $form->public_id))->assertOk()->assertInertia(fn (Assert $page) => $page->component('HR/EaForm')
            ->where('form.own', true)->where('form.income', 3116563)->where('form.figures.epf', 314600)->where('form.to', '30 Nov 2026')->where('form.officer.name', $this->hr->name));
        $this->get(route('hr.ea-forms.index'))->assertForbidden();
        $this->selectBranch($ben->user);
        $this->get(route('hr.ea-forms.show', $form->public_id))->assertForbidden();
        $this->selectBranch($this->actor('finance_officer'));
        $this->get(route('hr.ea-forms.show', $form->public_id))->assertForbidden();
        $this->assertStringNotContainsString('3116563', DB::table('audit_logs')->where('event', 'like', 'hr.ea_forms.%')->pluck('metadata')->implode(' '));

        // An issued form never changes; a correction is a new version, and the person keeps seeing the issued one.
        $this->ea($this->hr, $aina, 'amounts', $typed)->assertSessionHasErrors('ea');
        $this->assertRefused('P0001', fn () => DB::table('hr_ea_forms')->where('id', $form->id)->update(['snapshot_hash' => str_repeat('0', 64)]));
        $this->assertRefused('P0001', fn () => DB::table('hr_ea_forms')->where('id', $form->id)->delete());
        $this->ea($this->hr, $aina, 'version')->assertSessionHasNoErrors();
        $this->ea($this->hr, $aina, 'amounts', ['bonus' => '2,000.00'] + $typed)->assertSessionHasNoErrors();
        $row = $this->eaRows($this->hr)[$aina->public_id];
        $this->assertSame([2, 3216563, 'check', null], [$row['version'], $row['income'], $row['status'], $row['formId']]);
        $this->selectBranch($aina->user);
        $this->get(route('hr.records.index', ['tab' => 'payslips']))->assertInertia(fn (Assert $page) => $page->where('records.eaForms.0.id', (string) $form->public_id));

        // A Director who typed the amounts leaves the check to someone else, in the service and in PostgreSQL.
        $this->ea($this->director, $aina, 'amounts', $typed)->assertSessionHasNoErrors();
        $row = $this->eaRows($this->director)[$aina->public_id];
        $this->assertNotNull($row['checkRefusal']);
        $this->ea($this->director, $aina, 'check', ['figures_hash' => $row['hash']])->assertSessionHasErrors('ea');
        $this->assertRefused('23514', fn () => DB::table('hr_ea_forms')->where('worker_id', $aina->id)->where('version', 2)
            ->update(['decided_by_user_id' => $this->director->id, 'decided_at' => now(), 'checked_hash' => $row['hash']]));
        $this->ea($this->director2, $aina, 'check', ['figures_hash' => $row['hash']])->assertSessionHasNoErrors();
    }

    /** @return array<string, array<string, mixed>> the EA forms of 2026 by person */
    private function eaRows(User $actor): array
    {
        $this->selectBranch($actor);
        $rows = [];
        $this->get(route('hr.ea-forms.index', ['year' => 2026]))->assertOk()->assertInertia(function (Assert $page) use (&$rows): void {
            $page->component('HR/EaForms')->where('ea.people', function ($people) use (&$rows): bool {
                $rows = collect($people)->map(fn ($p): array => collect($p)->toArray())->keyBy('id')->all();

                return true;
            });
        });

        return $rows;
    }

    /** @param array<string, mixed> $input */
    private function ea(User $actor, Worker $worker, string $step, array $input = []): TestResponse
    {
        $this->selectBranch($actor);
        $lock = (int) (DB::table('hr_ea_forms')->where('worker_id', $worker->id)->orderByDesc('version')->value('lock_version') ?? 0);

        return $this->post(route(in_array($step, ['check', 'issue'], true) ? 'hr.ea-forms.decide' : 'hr.ea-forms.step', [2026, $worker->public_id, $step]),
            [...$input, 'expected_lock_version' => $lock, 'idempotency_key' => (string) Str::uuid()]);
    }

    public function test_the_payslip_letterhead_is_the_clinic_name_address_and_printed_phone_frozen_at_locking(): void
    {
        $branchOf = fn (Worker $w): int => (int) DB::table('staff_branch_assignments as a')->join('staff_profiles as p', 'p.id', '=', 'a.staff_profile_id')
            ->where('p.user_id', $w->user_id)->where('a.is_primary', true)->value('a.branch_id');
        $profiled = 0;
        [$aina, $ben] = $this->lockedClinic(function (Worker $aina) use ($branchOf, &$profiled): void {
            $profiled = $branchOf($aina);
            DB::table('branch_business_profiles')->insert(['organisation_id' => $aina->organisation_id, 'branch_id' => $profiled, 'clinic_name' => 'Klinik Contoh Synthetic',
                'address_line_1' => '1 Jalan Contoh', 'address_line_2' => null, 'postcode' => '56000', 'city' => 'Kuala Lumpur', 'state' => 'WP Kuala Lumpur', 'country' => 'MY',
                'phone' => '+60320000001', 'email' => 'clinic@kpone.test', 'lock_version' => 1, 'created_at' => now(), 'updated_at' => now()]);
        });
        $snapshot = fn (Worker $w): array => json_decode(Crypt::decryptString((string) DB::table('hr_payslips')->where('worker_id', $w->id)->value('snapshot_encrypted')), true)['letterhead'];
        $mine = $snapshot($aina);
        $this->assertSame(['Klinik Contoh Synthetic', ['1 Jalan Contoh, 56000 Kuala Lumpur, WP Kuala Lumpur'], ['Tel: 03-2000 0001 · clinic@kpone.test']],
            [$mine['clinicName'], $mine['address'], $mine['contact']]);

        // A branch with no Business details shows the organisation's name, never the bare branch name.
        if ($branchOf($ben) !== $profiled) {
            $theirs = $snapshot($ben);
            $this->assertSame([(string) DB::table('organisations')->where('id', $ben->organisation_id)->value('name'), [], []],
                [$theirs['clinicName'], $theirs['address'], $theirs['contact']]);
        }

        // A later change to Business details never reaches the issued payslip.
        DB::table('branch_business_profiles')->where('branch_id', $profiled)->update(['clinic_name' => 'Renamed later', 'phone' => '+60320009999']);
        $this->assertSame('Klinik Contoh Synthetic', $snapshot($aina)['clinicName']);
    }

    public function test_the_director_and_the_hr_manager_export_a_locked_run_and_each_download_is_recorded_first(): void
    {
        $holders = fn (string $permission): array => collect(PermissionCatalogue::roles())->filter(fn (array $p) => in_array($permission, $p, true))->keys()->sort()->values()->all();
        $this->assertSame(['director', 'hr_manager'], $holders('hr.payroll.export.organisation'));
        $this->assertCount(15, $holders('hr.payslips.view.own'));
        $this->assertNotContains('queue_display', $holders('hr.payslips.view.own'));
        foreach (['hr.payroll.export.organisation', 'hr.payslips.view.own'] as $permission) {
            $this->assertFalse(PermissionCatalogue::isAdministrativeAuthority($permission));
        }

        // Aina and Ben have confirmed bank details when the run is locked; Cara has none.
        [$aina, $ben, $cara, $id] = $this->lockedClinic(function (Worker $aina, Worker $ben): void {
            $this->confirmBank($aina, '1111222233');
            $this->confirmBank($ben, '4444555566');
        });
        $this->assertSame([(int) DB::table('hr_bank_details')->where('worker_id', $aina->id)->value('id'), null],
            [(int) DB::table('hr_payslips')->where('worker_id', $aina->id)->value('bank_detail_id'), DB::table('hr_payslips')->where('worker_id', $cara->id)->value('bank_detail_id')]);
        // The Director and the HR Manager export (PDPA 14, owner 2026-11-11); the Finance Officer gets no payroll access in v1.
        foreach (['finance_officer', 'ca'] as $role) {
            $this->selectBranch($this->actor($role));
            $this->postJson(route('hr.payroll.runs.export', [$id, 'bank']), self::FILE_PASSWORD)->assertForbidden();
        }
        $this->selectBranch($this->actor('finance_officer'));
        $this->get(route('hr.payroll.index'))->assertForbidden();
        $this->selectBranch($this->hr);
        $this->get(route('hr.payroll.index'))->assertInertia(fn (Assert $page) => $page->where('payroll.tabs', ['runs', 'profiles', 'tables', 'settings']));

        // The statutory summary is on screen, totalled by hand from the run's own lines.
        $this->selectBranch($this->director);
        $this->get(route('hr.payroll.runs.show', $id))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('run.files.netSen', 239352 + 11452 + 150000)->where('run.files.people', 3)
            ->where('run.files.missingBank', [$cara->name()])
            ->where('run.files.statutory', [
                ['scheme' => 'EPF', 'people' => 1, 'employeeSen' => 28600, 'employerSen' => 33800],
                ['scheme' => 'SOCSO', 'people' => 1, 'employeeSen' => 1408, 'employerSen' => 4927],
                ['scheme' => 'EIS', 'people' => 2, 'employeeSen' => 586, 'employerSen' => 586],
                ['scheme' => 'MTD (PCB)', 'people' => 1, 'employeeSen' => 1200, 'employerSen' => 0],
            ]));

        // A new account confirmed after locking never changes the file: it pays the account frozen on the payslip (Suresh, S1).
        $this->confirmBank($aina, '9999000011');
        $this->selectBranch($this->director);
        $response = $this->postJson(route('hr.payroll.runs.export', [$id, 'bank']), self::FILE_PASSWORD)->assertOk();
        $this->assertSame('application/zip', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('payroll-bank-2026-11.zip', (string) $response->headers->get('Content-Disposition'));
        $csv = $this->unzip((string) $response->getContent(), 'payroll-bank-2026-11.csv');
        $this->assertStringStartsWith("\xEF\xBB\xBFName,\"Account holder\",Bank,\"Account number\",\"Amount (MYR)\",Reference\r\n", $csv);
        // Cara had no confirmed bank details when the run was locked, so she is left out of the file and named on the tab.
        $this->assertSame([
            ['Name', 'Account holder', 'Bank', 'Account number', 'Amount (MYR)', 'Reference'],
            ...collect([[$aina->name(), 'Synthetic Holder', 'Synthetic Bank', '1111222233', '2393.52', 'Salary November 2026'],
                [$ben->name(), 'Synthetic Holder', 'Synthetic Bank', '4444555566', '114.52', 'Salary November 2026']])->sortBy(fn (array $r): string => mb_strtolower($r[0]))->values()->all(),
        ], $this->csvRows($csv));
        $this->assertStringNotContainsString('9999000011', $csv);
        $export = DB::table('hr_payroll_exports')->first();
        $this->assertNotNull($export);
        $this->assertSame(['bank', 'generic_csv', 2, (int) $this->director->id], [$export->kind, $export->layout, (int) $export->row_count, (int) $export->exported_by_user_id]);
        $audit = (string) DB::table('audit_logs')->where('event', 'hr.payroll.exported')->value('metadata');
        foreach (['1111222233', '2393', '239352', 'Synthetic Bank'] as $secret) {
            $this->assertStringNotContainsString($secret, $audit);
        }

        // The accountant summary: totals by person and item, with the accountant line. Two people who share a name stay
        // apart, because rows are grouped by the worker, not the name (Suresh, S2).
        DB::table('users')->where('id', $cara->user_id)->update(['name' => $aina->user->name]);
        $csv = $this->unzip((string) $this->postJson(route('hr.payroll.runs.export', [$id, 'accountant']), self::FILE_PASSWORD)->assertOk()->getContent(), 'payroll-accountant-2026-11.csv');
        $this->assertStringContainsString('Statutory figures come from the tables the clinic entered and checked in KPJaya. Check them against current law (official KWSP/EPF, PERKESO/SOCSO, HRD Corp and LHDN schedules) before real use. Synthetic data only.', $csv);
        // Daniel (M4): the title row first, then the Note as one quoted cell that never splits on its commas.
        $lines = explode("\r\n", ltrim($csv, "\xEF\xBB\xBF"));
        $this->assertSame('Payroll run', str_getcsv($lines[0], ',', '"', '')[0]);
        $this->assertStringContainsString('"Statutory figures come from the tables the clinic entered and checked in KPJaya. Check them against current law (official KWSP/EPF, PERKESO/SOCSO, HRD Corp and LHDN schedules) before real use. Synthetic data only."', $lines[1]);
        $this->assertSame(['Note', 'Statutory figures come from the tables the clinic entered and checked in KPJaya. Check them against current law (official KWSP/EPF, PERKESO/SOCSO, HRD Corp and LHDN schedules) before real use. Synthetic data only.'], str_getcsv($lines[1], ',', '"', ''));
        $rows = $this->csvRows($csv);
        $this->assertContains([$aina->name(), 'Earnings', 'Basic salary', '2600.00'], $rows);
        $this->assertContains([$aina->name(), 'Earnings', 'Basic salary', '1500.00'], $rows);
        $this->assertContains([$aina->name(), 'Employee contributions', 'EPF employee', '286.00'], $rows);
        $this->assertContains([$aina->name(), 'Employer contributions (information)', 'EPF employer', '338.00'], $rows);
        $this->assertContains([$aina->name(), 'Refunds', 'Staff claim refund', '45.60'], $rows);
        $this->assertContains([$ben->name(), 'Earnings', 'Worked hours', '114.75'], $rows);
        $this->assertStringNotContainsString('1111222233', $csv);
        $this->assertSame(['bank', 'accountant'], DB::table('hr_payroll_exports')->orderBy('id')->pluck('kind')->all());
        $this->assertRefused('P0001', fn () => DB::table('hr_payroll_exports')->delete());
        $this->assertRefused('23514', fn () => DB::table('hr_payroll_exports')->insert(['public_id' => (string) Str::uuid(), 'organisation_id' => $aina->organisation_id,
            'run_id' => DB::table('hr_payroll_runs')->value('id'), 'kind' => 'bank', 'layout' => 'summary_csv', 'row_count' => 1, 'exported_by_user_id' => $this->director->id, 'created_at' => now()]));
    }

    public function test_an_export_needs_a_password_that_is_never_kept_and_the_hr_manager_can_download(): void
    {
        // PDPA 14 (owner, 2026-11-11, "go with b"): the file is an AES-256 zip under a password the downloader types.
        $this->assertTrue(ProtectedZip::supported(), 'This PHP must support AES-256 zips (CI included).');
        [$aina, , , $id] = $this->lockedClinic(function (Worker $aina): void {
            $this->confirmBank($aina, '1111222233');
        });
        $this->selectBranch($this->hr);
        $export = fn (array $input) => $this->postJson(route('hr.payroll.runs.export', [$id, 'bank']), $input);
        $export([])->assertStatus(422)->assertJsonPath('errors.file_password.0', 'Type a password of at least 12 characters for the file.');
        $export(['file_password' => 'short', 'file_password_confirmation' => 'short'])->assertStatus(422);
        $export(['file_password' => 'Synthetic pass 2026', 'file_password_confirmation' => 'Synthetic pass 2026'])
            ->assertStatus(422)->assertJsonPath('errors.file_password.0', 'Use only letters, numbers and symbols, with no spaces.');
        $export(['file_password' => 'Synthetic-file-pass-2026', 'file_password_confirmation' => 'Something-else-2026'])
            ->assertStatus(422)->assertJsonPath('errors.file_password.0', 'The two passwords do not match.');
        $this->assertSame(0, DB::table('hr_payroll_exports')->count()); // a refused password records nothing

        $response = $export(self::FILE_PASSWORD)->assertOk();
        $this->assertStringContainsString('1111222233', $this->unzip((string) $response->getContent(), 'payroll-bank-2026-11.csv'));
        $this->assertStringNotContainsString('1111222233', (string) $response->getContent()); // encrypted inside the zip
        $this->assertSame([(int) $this->hr->id], DB::table('hr_payroll_exports')->pluck('exported_by_user_id')->map(fn ($v): int => (int) $v)->all());
        // The password is never stored, audited or kept in the session.
        $everything = json_encode([DB::table('audit_logs')->get(), DB::table('hr_payroll_exports')->get(), DB::table('hr_record_retries')->get(), session()->all()]);
        $this->assertStringNotContainsString('Synthetic-file-pass-2026', (string) $everything);
        $this->assertNotNull($aina);
    }

    public function test_only_a_locked_run_is_exported(): void
    {
        [$aina] = $this->clinic();
        $this->lineTypes($this->hr);
        $this->prepare($this->hr)->assertRedirect();
        $id = (string) DB::table('hr_payroll_runs')->value('public_id');
        $this->selectBranch($this->director);
        $this->postJson(route('hr.payroll.runs.export', [$id, 'accountant']), self::FILE_PASSWORD)->assertStatus(422)->assertJsonPath('errors.export.0', 'Only a locked run is exported.');
        $this->postJson(route('hr.payroll.runs.export', [(string) Str::uuid(), 'accountant']), self::FILE_PASSWORD)->assertNotFound();
        $this->get(route('hr.payroll.runs.show', $id))->assertInertia(fn (Assert $page) => $page->where('run.files', null));
        $this->assertSame(0, DB::table('hr_payroll_exports')->count());
        $this->assertSame(0, DB::table('hr_payslips')->count());
        $this->assertNotNull($aina);
    }

    /**
     * @param  (callable(Worker, Worker, Worker): void)|null  $before  runs before the run is prepared
     * @return array{0: Worker, 1: Worker, 2: Worker, 3: string} the clinic with its November run locked by the second Director
     */
    private function lockedClinic(?callable $before = null): array
    {
        [$aina, $ben, $cara] = $this->clinic();
        if ($before !== null) {
            $before($aina, $ben, $cara);
        }
        $this->lineTypes($this->hr);
        $this->prepare($this->hr)->assertRedirect();
        $id = (string) DB::table('hr_payroll_runs')->value('public_id');
        $this->step($this->hr, $id, 'mtd', ['worker_id' => $aina->public_id, 'mtd' => '12.00'])->assertSessionHasNoErrors();
        $this->step($this->hr, $id, 'send')->assertSessionHasNoErrors();
        $this->step($this->director2, $id, 'approve')->assertSessionHasNoErrors();
        $this->step($this->director2, $id, 'lock')->assertSessionHasNoErrors();
        $this->assertSame('locked', DB::table('hr_payroll_runs')->value('status'));

        return [$aina, $ben, $cara, $id];
    }

    /** @return list<list<string>> */
    /** The CSV inside a protected export, opened with the password it was made with (and refused without it). */
    private function unzip(string $bytes, string $entry): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'kpone-test-zip-');
        file_put_contents($path, $bytes);
        try {
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($path));
            $this->assertSame([$entry], [$zip->getNameIndex(0)]);
            $this->assertSame(\ZipArchive::EM_AES_256, $zip->statIndex(0)['encryption_method'] ?? null);
            $this->assertFalse($zip->getFromName($entry)); // no password, no content
            $zip->setPassword(self::FILE_PASSWORD['file_password']);
            $csv = $zip->getFromName($entry);
            $zip->close();
            $this->assertIsString($csv);

            return $csv;
        } finally {
            @unlink($path);
        }
    }

    private function csvRows(string $csv): array
    {
        $lines = preg_split('/\r\n/', substr($csv, 3), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_map(fn (string $line): array => array_map('strval', str_getcsv($line, ',', '"', '')), $lines);
    }

    private function confirmBank(Worker $worker, string $account): void
    {
        $this->selectBranch($this->hr);
        $this->post(route('hr.records.bank.store', $worker->public_id), ['bank_name' => 'Synthetic Bank', 'holder' => 'Synthetic Holder', 'account' => $account,
            'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $bank = DB::table('hr_bank_details')->where('worker_id', $worker->id)->where('status', 'waiting')->first();
        $this->assertNotNull($bank);
        $this->selectBranch($this->director);
        $this->postJson(route('hr.records.show-value', $worker->public_id), ['field' => 'bank_account', 'bank_id' => $bank->public_id])->assertOk();
        $this->post(route('hr.records.bank.decide', [$worker->public_id, $bank->public_id, 'confirm']), ['expected_lock_version' => (int) $bank->lock_version,
            'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
    }

    /** @return array{0: Worker, 1: Worker, 2: Worker} the monthly worker, the hourly part-timer and the joiner */
    private function clinic(): array
    {
        $setup = app(PayrollSetupService::class);
        $k = fn (): string => (string) Str::uuid();
        $this->group = $setup->saveGroup($this->hr, ['name' => 'Cheras pay', 'pay_day' => '28', 'is_active' => true, 'idempotency_key' => $k()]);
        foreach ([['Fixed allowance', 'earnings', ['counts_epf' => true, 'counts_socso' => true, 'counts_eis' => true]], ['Overtime', 'earnings', ['counts_socso' => true, 'counts_eis' => true]],
            ['Unpaid leave', 'deduction', ['counts_epf' => true]], ['Staff claim refund', 'refund', []], ['Other addition', 'earnings', []]] as [$name, $kind, $counts]) {
            $this->types[$name] = $setup->saveItemType($this->hr, ['name' => $name, 'kind' => $kind, ...$counts, 'is_active' => true, 'idempotency_key' => $k()]);
        }
        $setup->saveRates($this->hr, ['daily_divisor' => '26', 'hourly_divisor' => '8', 'expected_version' => 0, 'idempotency_key' => $k()]);
        $note = 'Synthetic test figures, not an official table';
        foreach ([
            ['epf', 'Malaysian below 60', 'up_ringgit', [['0', '5,000.00', 'rate', '11', 'rate', '13'], ['5,000.01', '', 'rate', '11', 'rate', '12']]],
            ['socso', 'Category 1', 'nearest_sen', [['0', '6,000.00', 'rate', '0.5', 'rate', '1.75'], ['6,000.01', '', 'fixed', '29.75', 'fixed', '104.15']]],
            ['eis', 'All staff', 'nearest_sen', [['0', '6,000.00', 'rate', '0.2', 'rate', '0.2'], ['6,000.01', '', 'fixed', '11.90', 'fixed', '11.90']]],
        ] as [$scheme, $category, $rounding, $bands]) {
            $table = $setup->enterTable($this->hr, ['scheme' => $scheme, 'category' => $category, 'effective_from' => '2026-01-01', 'rounding' => $rounding, 'source_note' => $note,
                'rows' => array_map(fn (array $b): array => ['from' => $b[0], 'to' => $b[1], 'employee_kind' => $b[2], 'employee' => $b[3], 'employer_kind' => $b[4], 'employer' => $b[5]], $bands),
                'idempotency_key' => $k()]);
            $setup->decideTable($this->director, $table, 'check', ['expected_lock_version' => 1, 'idempotency_key' => $k()]);
        }

        $aina = $this->workerFor($this->director, $this->staff['ca'][0]);
        $ben = $this->workerFor($this->director, $this->staff['ca'][1]);
        $cara = $this->workerFor($this->director, $this->staff['ca_supervisor'][0]);
        $this->period($aina, '2026-01-01');
        $this->period($ben, '2026-01-01', 'part_time');
        $this->period($cara, '2026-11-16');
        $profile = ['pay_group_id' => $this->group, 'effective_from' => '2026-01-01', 'epf' => false, 'socso' => false, 'eis' => false, 'mtd' => false, 'hrd' => false, 'items' => []];
        $confirm = fn (string $id) => $setup->decideProfile($this->director, $id, 'confirm', ['expected_lock_version' => 1, 'idempotency_key' => $k()]);
        $confirm($setup->enterProfile($this->hr, [...$profile, 'worker_id' => $aina->public_id, 'pay_type' => 'monthly', 'rate' => '2,600.00', 'epf' => true,
            'epf_category' => 'Malaysian below 60', 'socso' => true, 'socso_category' => 'Category 1', 'eis' => true, 'mtd' => true,
            'items' => [['item_type_id' => $this->types['Fixed allowance'], 'amount' => '150.00']], 'idempotency_key' => $k()]));
        $confirm($setup->enterProfile($this->hr, [...$profile, 'worker_id' => $ben->public_id, 'pay_type' => 'hourly', 'rate' => '9.00', 'eis' => true, 'idempotency_key' => $k()]));
        $confirm($setup->enterProfile($this->hr, [...$profile, 'worker_id' => $cara->public_id, 'pay_type' => 'monthly', 'rate' => '3,000.00', 'idempotency_key' => $k()]));
        // A locum never joins a run.
        $this->selectBranch($this->director);
        $this->post(route('hr.records.locums.store'), ['display_name' => 'Synthetic Locum', 'phone' => '+60123456780', 'idempotency_key' => $k()])->assertSessionHasNoErrors();

        // Aina: 3 h 30 min overtime on a normal day at 1.5, 1½ days of unpaid leave, an approved RM 45.60 claim.
        $session = $this->closedSession($aina->user, '2026-11-12', '18:00', '21:30');
        $this->approvedOvertime($aina->user, $session, 210);
        $this->unpaidLeave($aina->user, '2026-11-18', '2026-11-19', 3);
        $this->approvedClaim($aina->user, 4560);
        // Ben: 8 h 30 min and 4 h 15 min worked.
        $this->closedSession($ben->user, '2026-11-10', '09:00', '17:30');
        $this->closedSession($ben->user, '2026-11-24', '09:00', '13:15');

        return [$aina->refresh()->load('user'), $ben->refresh()->load('user'), $cara->refresh()->load('user')];
    }

    private function lineTypes(User $actor): void
    {
        app(PayrollRunService::class)->saveLineTypes($actor, ['overtime_type_id' => $this->types['Overtime'], 'unpaid_leave_type_id' => $this->types['Unpaid leave'],
            'claim_type_id' => $this->types['Staff claim refund'], 'expected_version' => 0, 'idempotency_key' => (string) Str::uuid()]);
    }

    private function prepare(User $actor, string $kind = 'regular'): TestResponse
    {
        $this->selectBranch($actor);

        return $this->post(route('hr.payroll.runs.prepare'), ['pay_group_id' => $this->group, 'month' => '2026-11', 'kind' => $kind, 'idempotency_key' => (string) Str::uuid()]);
    }

    /** @param array<string, mixed> $input */
    private function step(User $actor, string $run, string $step, array $input = []): TestResponse
    {
        $this->selectBranch($actor);

        return $this->post(route('hr.payroll.runs.step', [$run, $step]), [...$input,
            'expected_lock_version' => (int) (DB::table('hr_payroll_runs')->where('public_id', $run)->value('lock_version') ?? 1), 'idempotency_key' => (string) Str::uuid()]);
    }

    private function lateStep(string $run, string $route, string $target, ?string $kind = null): TestResponse
    {
        $this->selectBranch($this->hr);

        return $this->post(route($route, [$run, $target]), ['expected_lock_version' => (int) DB::table('hr_payroll_runs')->where('public_id', $run)->value('lock_version'),
            'idempotency_key' => (string) Str::uuid(), ...($kind === null ? [] : ['kind' => $kind])]);
    }

    /** @return list<array{0:string, 1:string, 2:int, 3:string}> */
    private function lines(Worker $worker, ?string $runId = null): array
    {
        $run = $runId === null ? DB::table('hr_payroll_runs')->where('kind', 'regular')->value('id') : DB::table('hr_payroll_runs')->where('public_id', $runId)->value('id');
        $person = DB::table('hr_payroll_run_people')->where('run_id', $run)->where('worker_id', $worker->id)->value('id');

        return DB::table('hr_payroll_lines')->where('run_person_id', $person)->orderBy('position')->get()
            ->map(fn ($l) => [(string) $l->kind, (string) $l->section, (int) Crypt::decryptString((string) $l->amount_encrypted), Crypt::decryptString((string) $l->explanation_encrypted)])
            ->all();
    }

    /** @return array<string, int> */
    private function totals(Worker $worker): array
    {
        $run = DB::table('hr_payroll_runs')->where('kind', 'regular')->value('id');
        $encrypted = DB::table('hr_payroll_run_people')->where('run_id', $run)->where('worker_id', $worker->id)->value('totals_encrypted');

        return json_decode(Crypt::decryptString((string) $encrypted), true);
    }

    private function workerFor(User $manager, User $subject): Worker
    {
        $this->selectBranch($manager);
        $this->post(route('hr.records.files.store'), ['user_id' => $subject->id, 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();

        return Worker::query()->with('user')->where('user_id', $subject->id)->firstOrFail();
    }

    private function period(Worker $worker, string $from, string $type = 'permanent'): void
    {
        DB::table('hr_employment_periods')->insert(['public_id' => (string) Str::uuid(), 'organisation_id' => $worker->organisation_id, 'worker_id' => $worker->id,
            'type' => $type, 'starts_on' => $from, 'created_by_user_id' => $this->director->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function closedSession(User $person, string $date, string $in, string $out): ClockSession
    {
        $zone = $this->branch->timezone;
        $session = new ClockSession;
        $session->forceFill(['public_id' => (string) Str::uuid(), 'organisation_id' => $person->organisation_id, 'user_id' => $person->id, 'branch_id' => $this->branch->id,
            'local_date' => $date, 'timezone' => $zone, 'clock_in_at' => CarbonImmutable::parse("{$date} {$in}", $zone)->utc(),
            'clock_out_at' => CarbonImmutable::parse("{$date} {$out}", $zone)->utc(), 'status' => 'closed'])->save();

        return $session->refresh();
    }

    private function approvedOvertime(User $person, ClockSession $session, int $minutes, bool $approve = true): void
    {
        $setting = DB::table('hr_overtime_settings')->where('organisation_id', $person->organisation_id)->value('id') ?? DB::table('hr_overtime_settings')->insertGetId([
            'organisation_id' => $person->organisation_id, 'effective_from' => '2026-01-01', 'normal_multiplier' => '1.50', 'rest_day_multiplier' => '2.00',
            'public_holiday_multiplier' => '3.00', 'nearing_hours' => 40, 'limit_hours' => 45, 'created_by_user_id' => $this->hr->id, 'created_at' => now()]);
        $id = DB::table('hr_overtime_requests')->insertGetId(['public_id' => (string) Str::uuid(), 'organisation_id' => $person->organisation_id, 'user_id' => $person->id,
            'requested_by_user_id' => $person->id, 'clock_session_id' => $session->id, 'branch_id' => $session->branch_id, 'local_date' => $session->local_date->toDateString(),
            'minutes_requested' => $minutes, 'reason_code' => 'patient_load', 'day_type' => 'normal', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        if (! $approve) {
            return;
        }
        DB::table('hr_overtime_requests')->where('id', $id)->update(['status' => 'approved', 'minutes_approved' => $minutes, 'overtime_setting_id' => $setting,
            'multiplier' => '1.50', 'worked_minutes_at_decision' => $minutes, 'decided_by_user_id' => $this->hr->id, 'decided_at' => now()]);
    }

    private function unpaidLeave(User $person, string $from, string $to, int $halves): void
    {
        $type = DB::table('hr_leave_types')->insertGetId(['organisation_id' => $person->organisation_id, 'code' => 'UNPAID', 'name' => 'Unpaid leave', 'is_paid' => false,
            'uses_balance' => false, 'allow_half_days' => true, 'evidence_needed' => false, 'updated_by_user_id' => $this->hr->id, 'created_at' => now(), 'updated_at' => now()]);
        $id = DB::table('hr_leave_requests')->insertGetId(['public_id' => (string) Str::uuid(), 'organisation_id' => $person->organisation_id, 'user_id' => $person->id,
            'leave_type_id' => $type, 'branch_id' => $this->branch->id, 'start_date' => $from, 'end_date' => $to, 'start_part' => 'full', 'end_part' => 'am',
            'slot_start' => "{$from} 00:00:00", 'slot_end' => "{$to} 12:00:00", 'year' => 2026, 'halves' => $halves, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('hr_leave_requests')->where('id', $id)->update(['status' => 'approved', 'decided_by_user_id' => $this->hr->id, 'decided_at' => now()]);
    }

    private function approvedClaim(User $person, int $sen): void
    {
        $category = DB::table('hr_claim_categories')->insertGetId(['public_id' => (string) Str::uuid(), 'organisation_id' => $person->organisation_id, 'current_version' => 1,
            'created_by_user_id' => $this->hr->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('hr_claim_category_versions')->insert(['organisation_id' => $person->organisation_id, 'category_id' => $category, 'version' => 1, 'name' => 'Meals',
            'needs_receipt' => false, 'is_active' => true, 'set_by_user_id' => $this->hr->id, 'created_at' => now()]);
        $id = DB::table('hr_staff_claims')->insertGetId(['public_id' => (string) Str::uuid(), 'organisation_id' => $person->organisation_id, 'number' => 'SC-000001',
            'claimant_user_id' => $person->id, 'branch_id' => $this->branch->id, 'category_id' => $category, 'category_version' => 1, 'spent_on' => '2026-11-20',
            'amount_sen' => $sen, 'purpose_encrypted' => Crypt::encryptString('Synthetic team lunch'), 'status' => 'waiting', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('hr_staff_claims')->where('id', $id)->update(['status' => 'approved', 'decided_by_user_id' => $this->hr->id, 'decided_at' => now()]);
    }

    /** @return array<string, string> */
    private function moneySnapshot(): array
    {
        $out = [];
        foreach (self::MONEY_TABLES as $table) {
            $out[$table] = md5((string) json_encode(DB::table($table)->orderBy('id')->get()));
        }

        return $out;
    }

    private function assertRefused(string $state, callable $write): void
    {
        try {
            DB::transaction(fn () => $write());
            $this->fail("Expected PostgreSQL to refuse with {$state}.");
        } catch (QueryException $e) {
            $this->assertSame($state, $e->errorInfo[0] ?? null, $e->getMessage());
        }
    }
}
