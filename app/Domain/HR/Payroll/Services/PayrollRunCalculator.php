<?php

namespace App\Domain\HR\Payroll\Services;

use App\Domain\HR\Attendance\Services\AttendanceTotals;
use App\Domain\HR\Payroll\PayProfileMtd;
use App\Domain\HR\Records\Models\Worker;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * HR-7b run calculation (HR-PLAN 16.2 to 16.4). Read only: it gathers the month's approved records and works out each
 * person's lines, errors and warnings in whole sen, rounding each line once (PayrollMath). It never writes; the run
 * service stores what it returns. Managers' own pay and locums stay outside KPJaya in v1.
 */
final class PayrollRunCalculator
{
    public const ERRORS = [
        'mtd_missing' => 'MTD not entered',
        'mtd_adjustment' => 'Type the MTD for this correction (RM 0.00 if none): KPJaya does not work out MTD on one-off pay',
        'no_mtd_schedule' => 'No checked MTD schedule for this year',
        'no_mtd_band' => 'No MTD band for this chargeable income',
        'mtd_one_off' => 'One-off pay on this run counts for MTD: type the MTD for this person',
        'mtd_earlier_open' => 'An earlier month this year is not locked yet: lock it and prepare again, or type the MTD',
        'no_rates' => 'No rate settings for overtime or unpaid leave',
        'no_type_overtime' => 'No pay item type chosen for overtime',
        'no_type_unpaid_leave' => 'No pay item type chosen for unpaid leave',
        'no_type_claim' => 'No pay item type chosen for staff claim refunds',
        'net_negative' => 'Net pay below zero',
        'unreadable_amount' => 'A saved amount could not be read. Check the pay profile',
        'late_no_profile' => 'Overtime approved after the lock needs a confirmed pay profile to work it out',
        'late_leave_no_profile' => 'Unpaid leave approved after the lock needs a confirmed monthly pay profile to work it out',
        'late_hours_not_hourly' => 'Hours corrected after the lock need a confirmed hourly pay profile to work them out',
        'late_hours_unknown' => 'The hours the locked run paid for are not recorded: add this correction as a manual line',
    ];

    public const WARNINGS = [
        'bank_missing' => 'No confirmed bank details',
        'bank_waiting' => 'Bank details waiting for confirmation',
        'open_clock' => 'A clock-in has no clock-out',
        'old_claim' => 'A staff claim is older than 90 days',
        'leave_crosses_month' => 'Unpaid leave crosses into another month; counted in its start month',
        'no_period' => 'No employment period recorded; counted for the whole month',
        'profile_waiting' => 'A pay profile change is waiting for confirmation',
        'net_negative_adjustment' => 'This correction takes money back: net below zero',
        'adjustment_lowers_wage' => 'This correction lowers a scheme wage: the contribution lines take money back',
        'adjustment_scheme_new' => 'A scheme was not charged on this month\'s locked run: its lines cover the whole month\'s wage, not only the difference',
        'adjustment_no_profile' => 'No confirmed pay profile: this correction carries no contributions or MTD',
        'mtd_typed' => 'MTD typed for this run instead of the worked-out figure',
        'mtd_tp3' => 'Joined this year: pay from a previous employer (TP3) is not counted in MTD',
        'mtd_not_worked' => 'MTD could not be worked out for this run; the typed figure is used',
        'mtd_earlier_months' => 'Employed earlier this year in months with no locked KPJaya run: that pay is not counted, so the worked-out MTD may be too low',
    ];

    public const SCHEME_LABELS = ['epf' => 'EPF', 'socso' => 'SOCSO', 'eis' => 'EIS', 'hrd' => 'HRD Corp levy'];

    /** Set when a saved amount for the person being worked out could not be read, so it is never silently RM 0. */
    private bool $unreadable = false;

    private string $kind = 'regular';

    /** @var array<int, int> worked minutes per hourly worker id, kept on the run person (G2b); not part of the fingerprint */
    private array $worked = [];

    public function __construct(private AttendanceTotals $attendance, private LateAfterLock $lateAfterLock) {}

    /**
     * @param  array<int, int>  $mtd  sen per worker id
     * @return array{people: array<int, array{workerId:int, profileId:?int, lines:list<array<string, mixed>>, errors:list<string>, warnings:list<string>, totals:array<string,int>}>, versions: array<string, mixed>, fingerprint: string, worked: array<int, int>}
     */
    public function calculate(int $org, \stdClass $run, array $mtd): array
    {
        $this->kind = (string) $run->kind;
        $this->unreadable = false;
        $this->worked = [];
        $start = CarbonImmutable::parse((string) $run->month)->startOfMonth();
        $end = $start->endOfMonth()->startOfDay();
        $from = $start->toDateString();
        $to = $end->toDateString();
        $days = (int) $end->format('j');
        $types = $this->itemTypes($org);
        $lineTypes = DB::table('hr_payroll_line_types')->where('organisation_id', $org)->orderByDesc('version')->first();
        $rates = DB::table('hr_rate_settings')->where('organisation_id', $org)->orderByDesc('version')->first();
        $versions = ['rates' => $rates?->version === null ? null : (int) $rates->version, 'lineTypes' => $lineTypes?->version === null ? null : (int) $lineTypes->version,
            'group' => ['name' => (string) $run->group_name, 'payDay' => $run->group_pay_day === null ? null : (int) $run->group_pay_day],
            'profiles' => [], 'tables' => [], 'itemTypes' => [], 'mtdSchedule' => null];
        $people = [];

        if ($run->kind === 'adjustment') {
            $manualByWorker = DB::table('hr_payroll_manual_lines')->where('run_id', $run->id)->orderBy('id')->get()->groupBy('worker_id');
            // G2a: overtime approved after the regular run was locked, added here by HR; worked out like any overtime line.
            $lateByWorker = DB::table('hr_payroll_late_items as i')->join('hr_overtime_requests as o', 'o.id', '=', 'i.overtime_request_id')
                ->where('i.run_id', $run->id)->where('i.kind', 'overtime')->where('o.status', 'approved')->orderBy('o.local_date')->orderBy('o.id')
                ->get(['i.worker_id', 'o.id', 'o.local_date', 'o.minutes_approved', 'o.multiplier', 'o.day_type'])->groupBy('worker_id');
            // G2b: unpaid leave cancelled or approved after the lock, and hourly people whose worked hours changed.
            $leaveByWorker = DB::table('hr_payroll_late_items as i')->join('hr_leave_requests as q', 'q.id', '=', 'i.leave_request_id')
                ->where('i.run_id', $run->id)->whereIn('i.kind', ['leave_cancelled', 'leave_approved'])
                ->whereRaw("q.status = CASE i.kind WHEN 'leave_cancelled' THEN 'cancelled' ELSE 'approved' END")
                ->orderBy('q.start_date')->orderBy('q.id')->get(['i.worker_id', 'i.kind', 'q.id', 'q.start_date', 'q.end_date', 'q.halves'])->groupBy('worker_id');
            $hoursFor = DB::table('hr_payroll_late_items')->where('run_id', $run->id)->where('kind', 'hours')->pluck('worker_id')->map(fn ($v): int => (int) $v)->all();
            $regular = $run->adjusts_run_id === null ? null : DB::table('hr_payroll_runs')->where('id', $run->adjusts_run_id)->first();
            $workerIds = array_values(array_unique([...$manualByWorker->keys()->map(fn ($v): int => (int) $v)->all(),
                ...$lateByWorker->keys()->map(fn ($v): int => (int) $v)->all(), ...$leaveByWorker->keys()->map(fn ($v): int => (int) $v)->all(), ...$hoursFor]));
            sort($workerIds);
            // S3 (owner, 16 Nov 2026): statutory parts on the difference, from the same checked tables as the regular run.
            $profiles = DB::table('hr_pay_profiles')->where('organisation_id', $org)->whereIn('worker_id', $workerIds)->where('status', 'confirmed')
                ->where('effective_from', '<=', $to)->orderByDesc('effective_from')->orderByDesc('id')->get()->groupBy('worker_id')
                ->map(fn (Collection $c): \stdClass => $c->first());
            $tables = $this->tables($org, $to);
            $before = $this->lockedMonthStatutory($org, $run, $types, $workerIds);
            foreach ($workerIds as $workerId) {
                $lines = [];
                $errors = [];
                $warnings = [];
                foreach ($manualByWorker->get($workerId, collect()) as $m) {
                    $lines[] = $this->manual($m, $types, $versions);
                }
                $profile = $profiles->get($workerId);
                $late = $lateByWorker->get($workerId, collect());
                if ($late->isNotEmpty()) {
                    if (! $profile instanceof \stdClass) {
                        $errors[] = 'late_no_profile';
                    } else {
                        $type = $this->lineType($lineTypes, 'overtime_type_id', $types, $errors, 'no_type_overtime', $versions);
                        $hourly = $profile->pay_type === 'hourly';
                        if (! $hourly && $rates === null) {
                            $errors[] = 'no_rates';
                        }
                        foreach ($late as $o) {
                            $lines[] = $this->overtimeLine($o, $hourly, (int) $this->decrypt((string) $profile->rate_encrypted), $rates, $type, true);
                        }
                    }
                }
                foreach ($leaveByWorker->get($workerId, collect()) as $l) {
                    $line = $this->lateLeaveLine($org, $l, $profile, $rates, $lineTypes, $types, $errors, $versions);
                    if ($line !== null) {
                        $lines[] = $line;
                    }
                }
                if (in_array((int) $workerId, $hoursFor, true)) {
                    $line = $this->lateHoursLine($org, (int) $workerId, $regular, $profile, $errors);
                    if ($line !== null) {
                        $lines[] = $line;
                    }
                }
                if (! $profile instanceof \stdClass) {
                    $warnings[] = 'adjustment_no_profile';
                } else {
                    $versions['profiles'][] = (int) $profile->id;
                    $statutory = [];
                    foreach (['epf', 'socso', 'eis', 'hrd'] as $scheme) {
                        $difference = self::schemeWage($lines, $types, $scheme);
                        if (! $profile->{$scheme} || $difference === 0) {
                            continue;
                        }
                        if ($difference < 0) {
                            $warnings[] = 'adjustment_lowers_wage';
                        }
                        $was = $before[(int) $workerId]['wage'][$scheme] ?? 0;
                        // Suresh M1: switched on (or a category changed) since the locked run, so nothing was charged on a wage.
                        if ($was > 0 && ($before[(int) $workerId]['paid'][$scheme] ?? []) === []) {
                            $warnings[] = 'adjustment_scheme_new';
                        }
                        $now = max(0, $was + $difference);
                        $found = $this->contribution($scheme, $profile, $tables, $now, $errors, $versions);
                        foreach ($found['parts'] ?? [] as $part => $c) {
                            $amount = $c['amount'] - ($before[(int) $workerId]['paid'][$scheme][$part] ?? 0);
                            if ($amount !== 0) {
                                $statutory[] = $this->line($part, $part, $amount, self::SCHEME_LABELS[$scheme].' '.$part.' · on the '.PayrollMoney::rm($difference)
                                    .' difference (wage now '.PayrollMoney::rm($now).')', 'table', $found['tableId'], null, null, $scheme);
                            }
                        }
                    }
                    $lines = [...$lines, ...$statutory];
                    // MTD on a correction is one-off pay (additional remuneration): HR types it, RM 0.00 allowed (S3, owner).
                    // Only when the correction changes the MTD wage; a typed figure always counts.
                    if ($profile->mtd && (self::schemeWage($lines, $types, 'mtd') !== 0 || array_key_exists((int) $workerId, $mtd))) {
                        if (array_key_exists((int) $workerId, $mtd)) {
                            $lines[] = $this->line('mtd', 'mtd', $mtd[(int) $workerId], 'MTD (PCB) · entered for this correction', 'profile', (int) $profile->id);
                        } else {
                            $errors[] = 'mtd_adjustment';
                        }
                    }
                }
                $people[(int) $workerId] = $this->finish((int) $workerId, $profile instanceof \stdClass ? (int) $profile->id : null, $lines, $errors, $warnings, $mtd);
            }

            return $this->result($people, $versions);
        }

        $workers = Worker::query()->with('user.roles')->where('organisation_id', $org)->where('kind', 'staff')->get()
            ->reject(fn (Worker $w): bool => PayrollSetupService::isManager($w))->keyBy('id');
        $profiles = DB::table('hr_pay_profiles')->where('organisation_id', $org)->whereIn('worker_id', $workers->keys()->all())->where('status', 'confirmed')
            ->where('effective_from', '<=', $to)->orderByDesc('effective_from')->orderByDesc('id')->get()->groupBy('worker_id')
            ->map(fn (Collection $c): \stdClass => $c->first())->filter(fn (\stdClass $p): bool => (int) $p->pay_group_id === (int) $run->pay_group_id);
        $waiting = DB::table('hr_pay_profiles')->where('organisation_id', $org)->where('status', 'waiting')->pluck('worker_id')->map(fn ($v) => (int) $v)->all();
        $tables = $this->tables($org, $to);
        $year = (int) $start->format('Y');
        $schedule = $this->mtdSchedule($org, $year);
        $yearToDate = $this->mtdYearToDate($org, $run, $types, array_values($profiles->keys()->map(fn ($v): int => (int) $v)->all()));
        $openEarlier = $this->openEarlierThisYear($org, $run);
        $periods = DB::table('hr_employment_periods')->whereIn('worker_id', $profiles->keys()->all())->get()->groupBy('worker_id');
        $paidMonths = $this->lockedMonthsThisYear($org, $run, array_values($profiles->keys()->map(fn ($v): int => (int) $v)->all()));

        foreach ($profiles as $workerId => $profile) {
            $worker = $workers->get($workerId);
            if (! $worker instanceof Worker || $worker->user_id === null) {
                continue;
            }
            $errors = [];
            $warnings = in_array((int) $workerId, $waiting, true) ? ['profile_waiting'] : [];
            $employed = $this->daysEmployed($periods->get($workerId, collect()), $from, $to, $warnings);
            if ($employed === 0) {
                continue;
            }
            $versions['profiles'][] = (int) $profile->id;
            $rate = (int) $this->decrypt((string) $profile->rate_encrypted);
            $hourly = $profile->pay_type === 'hourly';
            $lines = [];
            if (! $hourly) {
                $basic = $employed === $days ? $rate : PayrollMath::fraction([$rate, $employed], $days, PayrollMath::DOWN);
                $lines[] = $this->line('basic', 'earnings', $basic, $employed === $days ? 'Basic salary' : "Basic salary · {$employed} of {$days} days employed",
                    'profile', (int) $profile->id);
            } else {
                $worked = $this->attendance->worked($org, [(int) $worker->user_id], $start, $end)[(int) $worker->user_id]['minutes'] ?? 0;
                $this->worked[(int) $workerId] = (int) $worked;
                $lines[] = $this->line('hourly', 'earnings', PayrollMath::fraction([$rate, $worked], 60), 'Worked hours · '.self::duration($worked).' × '.PayrollMoney::rm($rate).' an hour',
                    'profile', (int) $profile->id);
            }
            foreach (DB::table('hr_pay_profile_items')->where('profile_id', $profile->id)->orderBy('position')->get() as $item) {
                $amount = (int) $this->decrypt((string) $item->amount_encrypted);
                $amount = $employed === $days ? $amount : PayrollMath::fraction([$amount, $employed], $days, PayrollMath::DOWN);
                $type = $types->get($item->item_type_id.':'.$item->item_type_version);
                $versions['itemTypes'][] = $item->item_type_id.':'.$item->item_type_version;
                $lines[] = $this->line('allowance', 'earnings', $amount, (string) ($type->name ?? 'Allowance'), 'profile', (int) $profile->id,
                    (int) $item->item_type_id, (int) $item->item_type_version);
            }

            // Overtime approved in the month, at the multiplier stored on its approval.
            $overtime = DB::table('hr_overtime_requests')->where('organisation_id', $org)->where('user_id', $worker->user_id)->where('status', 'approved')
                ->whereBetween('local_date', [$from, $to])->orderBy('local_date')->orderBy('id')->get();
            if ($overtime->isNotEmpty()) {
                $type = $this->lineType($lineTypes, 'overtime_type_id', $types, $errors, 'no_type_overtime', $versions);
                if (! $hourly && $rates === null) {
                    $errors[] = 'no_rates';
                }
                foreach ($overtime as $o) {
                    $lines[] = $this->overtimeLine($o, $hourly, $rate, $rates, $type);
                }
            }

            // Approved leave on unpaid types, starting in the month (monthly staff only; hourly staff are paid on hours).
            if (! $hourly) {
                $leave = DB::table('hr_leave_requests as r')->join('hr_leave_types as t', 't.id', '=', 'r.leave_type_id')
                    ->where('r.organisation_id', $org)->where('r.user_id', $worker->user_id)->where('r.status', 'approved')->where('t.is_paid', false)
                    ->whereBetween('r.start_date', [$from, $to])->orderBy('r.start_date')->get(['r.id', 'r.start_date', 'r.end_date', 'r.halves']);
                if ($leave->isNotEmpty()) {
                    $type = $this->lineType($lineTypes, 'unpaid_leave_type_id', $types, $errors, 'no_type_unpaid_leave', $versions);
                    if ($rates === null) {
                        $errors[] = 'no_rates';
                    }
                    foreach ($leave as $l) {
                        if ((string) $l->end_date > $to) {
                            $warnings[] = 'leave_crosses_month';
                        }
                        $halves = (int) $l->halves;
                        $amount = $rates === null ? 0 : PayrollMath::fraction([$rate, 100, $halves], (int) $rates->daily_divisor_hundredths * 2);
                        $lines[] = $this->line('unpaid_leave', 'deduction', $amount, 'Unpaid leave · '.self::halves($halves).' from '
                            .CarbonImmutable::parse((string) $l->start_date)->format('j M'), 'leave', (int) $l->id, $type['id'], $type['version']);
                    }
                }
            }

            // Staff claims approved and not yet paid.
            $claims = DB::table('hr_staff_claims')->where('organisation_id', $org)->where('claimant_user_id', $worker->user_id)->where('status', 'approved')
                ->orderBy('id')->get(['id', 'number', 'amount_sen', 'spent_on']);
            if ($claims->isNotEmpty()) {
                $type = $this->lineType($lineTypes, 'claim_type_id', $types, $errors, 'no_type_claim', $versions);
                foreach ($claims as $c) {
                    if ((string) $c->spent_on < $end->subDays(90)->toDateString()) {
                        $warnings[] = 'old_claim';
                    }
                    $lines[] = $this->line('claim', 'refund', (int) $c->amount_sen, "Staff claim {$c->number} refund", 'claim', (int) $c->id, $type['id'], $type['version']);
                }
            }

            foreach (DB::table('hr_payroll_manual_lines')->where('run_id', $run->id)->where('worker_id', $workerId)->orderBy('id')->get() as $m) {
                $lines[] = $this->manual($m, $types, $versions);
            }

            // Statutory parts on the scheme wage (16.3 items 3 to 5). Basic always counts.
            foreach (['epf', 'socso', 'eis', 'hrd'] as $scheme) {
                if (! $profile->{$scheme}) {
                    continue;
                }
                $found = $this->contribution($scheme, $profile, $tables, max(0, self::schemeWage($lines, $types, $scheme)), $errors, $versions);
                foreach ($found['parts'] ?? [] as $part => $c) {
                    $lines[] = $this->line($part, $part, $c['amount'], self::SCHEME_LABELS[$scheme].' '.$part.' · '.$c['how'], 'table', $found['tableId'], null, null, $scheme);
                }
            }

            if ($profile->mtd) {
                // HR-7d: worked out by KPJaya when the profile has MTD details (HR-PLAN 18.4). Anything the method cannot see
                // stops the worked figure and asks for a typed one; a typed MTD always counts (Suresh, S1, S2, M1).
                $worked = null;
                $typed = array_key_exists((int) $workerId, $mtd);
                $stop = null;
                $details = PayProfileMtd::read($profile);
                if ($details !== null) {
                    // Any manual line of a type that counts for MTD is one-off pay, even when lines cancel out (Suresh, re-check minor 1).
                    $oneOff = collect($lines)->contains(fn (array $l): bool => $l['kind'] === 'manual' && $l['itemTypeId'] !== null
                        && (bool) ($types->get($l['itemTypeId'].':'.$l['itemTypeVersion'])->counts_mtd ?? false));
                    if ($schedule === null) {
                        $stop = 'no_mtd_schedule';
                    } elseif ($oneOff) {
                        $stop = 'mtd_one_off'; // a manual line is one-off pay (additional remuneration), never projected over the year
                    } elseif (in_array((int) $workerId, $openEarlier, true)) {
                        $stop = 'mtd_earlier_open';
                    } else {
                        $versions['mtdSchedule'] = $schedule['id'];
                        $epf = 0;
                        foreach ($lines as $line) {
                            $epf += $line['kind'] === 'employee' && $line['scheme'] === 'epf' ? (int) $line['amount'] : 0;
                        }
                        $ytd = $yearToDate[(int) $workerId] ?? ['y' => 0, 'k' => 0, 'x' => 0];
                        $worked = MtdCalculator::month($schedule['values'], $schedule['bands'],
                            $details,
                            ['y' => $ytd['y'], 'k' => $ytd['k'], 'x' => $ytd['x'], 'y1' => self::schemeWage($lines, $types, 'mtd'), 'k1' => $epf], (int) $start->format('n'));
                        if ($worked === null) {
                            $stop = 'no_mtd_band';
                        } elseif (! $typed && $this->earlierMonthsMissing($periods->get($workerId, collect()), $paidMonths[(int) $workerId] ?? [], $start)) {
                            // HR month dry run, S2: the method only sees pay from locked KPJaya runs, so say so when earlier months are missing
                            // and the worked-out figure is the one used (a typed MTD replaces it; Suresh m2).
                            $warnings[] = 'mtd_earlier_months';
                        }
                    }
                    if ($this->joinedThisYear($periods->get($workerId, collect()), $year)) {
                        $warnings[] = 'mtd_tp3';
                    }
                    if ($stop !== null) {
                        if ($typed) {
                            $warnings[] = 'mtd_not_worked';
                        } else {
                            $errors[] = $stop;
                        }
                    }
                }
                $how = $worked === null ? null : PayrollMoney::rm($worked['chargeable']).' chargeable for the year, category '.(int) ($details['category'] ?? 0)
                    .', '.$worked['monthsLeft'].' '.($worked['monthsLeft'] === 1 ? 'month' : 'months').' left';
                if ($typed) {
                    if ($worked !== null) {
                        $warnings[] = 'mtd_typed';
                    }
                    $lines[] = $this->line('mtd', 'mtd', $mtd[(int) $workerId], 'MTD (PCB) · entered for this run'
                        .($worked === null ? '' : ' (worked out: '.PayrollMoney::rm($worked['amount']).')'), 'profile', (int) $profile->id);
                } elseif ($worked !== null) {
                    $lines[] = $this->line('mtd', 'mtd', $worked['amount'], 'MTD (PCB) · worked out: '.$how, 'mtd_schedule', $schedule['id'] ?? null);
                } elseif ($details === null) {
                    $errors[] = 'mtd_missing';
                }
            }
            $bank = DB::table('hr_bank_details')->where('worker_id', $workerId)->whereIn('status', ['confirmed', 'waiting'])->pluck('status')->all();
            if (! in_array('confirmed', $bank, true)) {
                $warnings[] = 'bank_missing';
            }
            if (in_array('waiting', $bank, true)) {
                $warnings[] = 'bank_waiting';
            }
            if ($hourly && DB::table('hr_clock_sessions')->where('user_id', $worker->user_id)->whereBetween('local_date', [$from, $to])->whereIn('status', ['open', 'missing_out'])->exists()) {
                $warnings[] = 'open_clock';
            }
            $people[(int) $workerId] = $this->finish((int) $workerId, (int) $profile->id, $lines, $errors, $warnings, $mtd);
        }

        return $this->result($people, $versions);
    }

    /**
     * The statutory table band for a scheme and wage, and each part's amount (16.3 items 3 to 5), or null with an error
     * when no checked table or band applies. Shared by regular runs and, on the difference, by adjustment runs (S3).
     *
     * @param  array<string, Collection<int, array{id:int, category:string, rounding:string, rows:list<\stdClass>}>>  $tables
     * @param  list<string>  $errors
     * @param  array<string, mixed>  $versions
     * @return array{tableId:int, parts:array<string, array{amount:int, how:string}>}|null
     */
    private function contribution(string $scheme, \stdClass $profile, array $tables, int $wage, array &$errors, array &$versions): ?array
    {
        $category = in_array($scheme, ['epf', 'socso'], true) ? mb_strtolower((string) $profile->{"{$scheme}_category"}) : null;
        $candidates = ($tables[$scheme] ?? collect())->filter(fn (array $t): bool => $category === null || mb_strtolower($t['category']) === $category);
        if ($candidates->isEmpty()) {
            $errors[] = "no_table_{$scheme}";

            return null;
        }
        if ($category === null && $candidates->count() > 1) {
            $errors[] = "two_tables_{$scheme}";

            return null;
        }
        $table = $candidates->first();
        $versions['tables'][] = $table['id'];
        $band = collect($table['rows'])->first(fn (\stdClass $r): bool => $wage >= (int) $r->wage_from_sen && ($r->wage_to_sen === null || $wage <= (int) $r->wage_to_sen));
        if (! $band instanceof \stdClass) {
            $errors[] = "no_band_{$scheme}";

            return null;
        }
        $parts = [];
        foreach (['employee', 'employer'] as $part) {
            $kind = (string) $band->{"{$part}_kind"};
            $value = (int) $band->{"{$part}_value"};
            $amount = $kind === 'rate' ? PayrollMath::fraction([$wage, $value], 10000, PayrollMath::forTable($table['rounding'])) : $value;
            $how = $kind === 'rate' ? PayrollMoney::percent($value).' of '.PayrollMoney::rm($wage).' ('.strtolower(PayrollSetupService::ROUNDING[$table['rounding']] ?? '').')'
                : 'fixed for wages '.PayrollMoney::rm((int) $band->wage_from_sen).($band->wage_to_sen === null ? ' and above' : ' to '.PayrollMoney::rm((int) $band->wage_to_sen));
            $parts[$part] = ['amount' => $amount, 'how' => $how];
        }

        return ['tableId' => (int) $table['id'], 'parts' => $parts];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  list<string>  $errors
     * @param  list<string>  $warnings
     * @param  array<int, int>  $mtd
     * @return array{workerId:int, profileId:?int, lines:list<array<string, mixed>>, errors:list<string>, warnings:list<string>, totals:array<string,int>}
     */
    private function finish(int $workerId, ?int $profileId, array $lines, array $errors, array $warnings, array $mtd): array
    {
        $totals = ['earnings' => 0, 'deduction' => 0, 'refund' => 0, 'employee' => 0, 'employer' => 0, 'mtd' => 0];
        foreach ($lines as $line) {
            $totals[$line['section']] += $line['amount'];
        }
        $totals['net'] = $totals['earnings'] - $totals['deduction'] - $totals['employee'] - $totals['mtd'] + $totals['refund'];
        if ($totals['net'] < 0) {
            // An adjustment holds only differences, so a recovery is negative by nature (Suresh, S2).
            if ($this->kind === 'adjustment') {
                $warnings[] = 'net_negative_adjustment';
            } else {
                $errors[] = 'net_negative';
            }
        }
        if ($this->unreadable) {
            $errors[] = 'unreadable_amount';
            $this->unreadable = false;
        }

        return ['workerId' => $workerId, 'profileId' => $profileId, 'lines' => $lines, 'errors' => array_values(array_unique($errors)),
            'warnings' => array_values(array_unique($warnings)), 'totals' => $totals];
    }

    /**
     * @param  array<int, array{workerId:int, profileId:?int, lines:list<array<string, mixed>>, errors:list<string>, warnings:list<string>, totals:array<string,int>}>  $people
     * @param  array<string, mixed>  $versions
     * @return array{people: array<int, array{workerId:int, profileId:?int, lines:list<array<string, mixed>>, errors:list<string>, warnings:list<string>, totals:array<string,int>}>, versions: array<string, mixed>, fingerprint: string, worked: array<int, int>}
     */
    private function result(array $people, array $versions): array
    {
        foreach (['profiles', 'tables', 'itemTypes'] as $key) {
            $list = array_values(array_unique($versions[$key]));
            sort($list);
            $versions[$key] = $list;
        }
        ksort($people);

        // Worked minutes stay outside the fingerprint: they come from the same sessions as the hourly lines it covers.
        return ['people' => $people, 'versions' => $versions, 'fingerprint' => hash('sha256', json_encode([$people, $versions], JSON_THROW_ON_ERROR)),
            'worked' => $this->worked];
    }

    /**
     * @param  Collection<string, \stdClass>  $types
     * @param  array<string, mixed>  $versions
     * @return array<string, mixed>
     */
    private function manual(\stdClass $m, Collection $types, array &$versions): array
    {
        $type = $types->get($m->item_type_id.':'.$m->item_type_version);
        $section = match ($type->kind ?? 'earnings') {
            'deduction' => 'deduction', 'refund' => 'refund', default => 'earnings'
        };
        $versions['itemTypes'][] = $m->item_type_id.':'.$m->item_type_version;

        return $this->line('manual', $section, (int) $this->decrypt((string) $m->amount_encrypted), (string) ($type->name ?? 'Manual line').' · '
            .(PayrollRunService::MANUAL_REASONS[$m->reason_code] ?? (string) $m->reason_code), 'manual', (int) $m->id, (int) $m->item_type_id, (int) $m->item_type_version);
    }

    /**
     * G2b: unpaid leave changed after the lock. Cancelled leave gives back exactly what the locked runs took off pay,
     * with the same pay item type; leave approved after the lock is worked out like the regular run's deduction.
     *
     * @param  Collection<string, \stdClass>  $types
     * @param  list<string>  $errors
     * @param  array<string, mixed>  $versions
     * @return array<string, mixed>|null
     */
    private function lateLeaveLine(int $org, \stdClass $l, ?\stdClass $profile, ?\stdClass $rates, ?\stdClass $lineTypes, Collection $types, array &$errors, array &$versions): ?array
    {
        $from = CarbonImmutable::parse((string) $l->start_date)->format('j M');
        if ($l->kind === 'leave_cancelled') {
            $taken = DB::table('hr_payroll_lines as x')->join('hr_payroll_runs as r', 'r.id', '=', 'x.run_id')->where('r.organisation_id', $org)
                ->where('r.status', 'locked')->where('x.source_kind', 'leave')->where('x.source_id', $l->id)->orderBy('x.id')
                ->get(['x.section', 'x.amount_encrypted', 'x.item_type_id', 'x.item_type_version']);
            $amount = 0;
            foreach ($taken as $t) {
                $value = (int) $this->decrypt((string) $t->amount_encrypted, true);
                $amount += $t->section === 'deduction' ? $value : -$value;
            }
            $first = $taken->firstWhere('section', 'deduction');
            if ($amount <= 0 || ! $first instanceof \stdClass) {
                return null;
            }
            if ($first->item_type_id !== null) {
                $versions['itemTypes'][] = $first->item_type_id.':'.$first->item_type_version;
            }

            return $this->line('unpaid_leave', 'earnings', $amount, 'Unpaid leave cancelled after the lock · '.self::halves((int) $l->halves).' from '.$from,
                'leave', (int) $l->id, $first->item_type_id === null ? null : (int) $first->item_type_id, $first->item_type_version === null ? null : (int) $first->item_type_version);
        }
        if (! $profile instanceof \stdClass || $profile->pay_type !== 'monthly') {
            $errors[] = 'late_leave_no_profile';

            return null;
        }
        $type = $this->lineType($lineTypes, 'unpaid_leave_type_id', $types, $errors, 'no_type_unpaid_leave', $versions);
        if ($rates === null) {
            $errors[] = 'no_rates';
        }
        $rate = (int) $this->decrypt((string) $profile->rate_encrypted);
        $amount = $rates === null ? 0 : PayrollMath::fraction([$rate, 100, (int) $l->halves], (int) $rates->daily_divisor_hundredths * 2);

        return $this->line('unpaid_leave', 'deduction', $amount, 'Unpaid leave · '.self::halves((int) $l->halves).' from '.$from.' · approved after the lock',
            'leave', (int) $l->id, $type['id'], $type['version']);
    }

    /**
     * G2b: an hourly person's worked hours changed after the lock. One line for the difference between the month's
     * worked hours now and what the locked runs paid for, at the current hourly rate; the new total is kept.
     *
     * @param  list<string>  $errors
     * @return array<string, mixed>|null
     */
    private function lateHoursLine(int $org, int $workerId, ?\stdClass $regular, ?\stdClass $profile, array &$errors): ?array
    {
        if (! $profile instanceof \stdClass || $profile->pay_type !== 'hourly') {
            $errors[] = 'late_hours_not_hourly';

            return null;
        }
        $worker = Worker::query()->find($workerId);
        $hours = $regular instanceof \stdClass && $worker instanceof Worker ? $this->lateAfterLock->hoursFor($org, $regular, $worker) : null;
        if ($hours === null) {
            $errors[] = 'late_hours_unknown';

            return null;
        }
        $this->worked[$workerId] = $hours['now'];
        $rate = (int) $this->decrypt((string) $profile->rate_encrypted);
        $amount = PayrollMath::fraction([$rate, $hours['now']], 60) - PayrollMath::fraction([$rate, $hours['was']], 60);
        if ($amount === 0) {
            return null;
        }

        return $this->line('hourly', $amount > 0 ? 'earnings' : 'deduction', abs($amount), 'Worked hours corrected after the lock · '
            .self::duration($hours['was']).' → '.self::duration($hours['now']).' × '.PayrollMoney::rm($rate).' an hour', 'profile', (int) $profile->id);
    }

    /**
     * One approved overtime request at the multiplier stored on its approval; the same rule for the regular run and for
     * overtime added to an adjustment after the lock (G2a).
     *
     * @param  array{id: ?int, version: ?int}  $type
     * @return array<string, mixed>
     */
    private function overtimeLine(\stdClass $o, bool $hourly, int $rate, ?\stdClass $rates, array $type, bool $late = false): array
    {
        $minutes = (int) $o->minutes_approved;
        $multiplier = PayrollMath::hundredths((string) $o->multiplier);
        $amount = $hourly ? PayrollMath::fraction([$rate, $minutes, $multiplier], 6000)
            : ($rates === null ? 0 : PayrollMath::fraction([$rate, 10000, $minutes, $multiplier],
                (int) $rates->daily_divisor_hundredths * (int) $rates->hourly_divisor_hundredths * 60 * 100));

        return $this->line('overtime', 'earnings', $amount, 'Overtime · '.self::duration($minutes).' × '.self::multiplier($multiplier).' ('
            .str_replace('_', ' ', (string) $o->day_type).', '.CarbonImmutable::parse((string) $o->local_date)->format('j M').')'.($late ? ' · approved after the lock' : ''),
            'overtime', (int) $o->id, $type['id'], $type['version']);
    }

    /** @return array<string, mixed> */
    private function line(string $kind, string $section, int $amount, string $explanation, ?string $sourceKind, ?int $sourceId, ?int $typeId = null,
        ?int $typeVersion = null, ?string $scheme = null): array
    {
        return ['kind' => $kind, 'section' => $section, 'amount' => $amount, 'explanation' => $explanation, 'sourceKind' => $sourceKind, 'sourceId' => $sourceId,
            'itemTypeId' => $typeId, 'itemTypeVersion' => $typeVersion, 'scheme' => $scheme];
    }

    /**
     * The pay item type a run uses for overtime, unpaid leave or claim refunds, at its current version.
     *
     * @param  Collection<string, \stdClass>  $types
     * @param  list<string>  $errors
     * @param  array<string, mixed>  $versions
     * @return array{id: ?int, version: ?int}
     */
    private function lineType(?\stdClass $lineTypes, string $column, Collection $types, array &$errors, string $error, array &$versions): array
    {
        $id = $lineTypes?->{$column};
        if ($id === null) {
            $errors[] = $error;

            return ['id' => null, 'version' => null];
        }
        $current = DB::table('hr_pay_item_types')->where('id', $id)->value('current_version');
        $versions['itemTypes'][] = $id.':'.$current;

        return ['id' => (int) $id, 'version' => (int) $current];
    }

    /** @return Collection<string, \stdClass> every pay item type version, keyed "id:version" */
    private function itemTypes(int $org): Collection
    {
        return DB::table('hr_pay_item_type_versions')->where('organisation_id', $org)->get()->keyBy(fn (\stdClass $v): string => $v->item_type_id.':'.$v->version);
    }

    /**
     * Checked tables in force on the month's last day: for each scheme and category, the latest effective one.
     *
     * @return array<string, Collection<int, array{id:int, category:string, rounding:string, rows:list<\stdClass>}>>
     */
    private function tables(int $org, string $to): array
    {
        $out = [];
        $rows = DB::table('hr_statutory_table_rows')->where('organisation_id', $org)->orderBy('position')->get()->groupBy('table_id');
        foreach (DB::table('hr_statutory_tables')->where('organisation_id', $org)->where('status', 'checked')->where('effective_from', '<=', $to)
            ->orderByDesc('effective_from')->orderByDesc('id')->get()->groupBy(fn (\stdClass $t): string => $t->scheme.'|'.mb_strtolower((string) $t->category)) as $group) {
            $t = $group->first();
            $out[$t->scheme] ??= collect();
            $out[$t->scheme]->push(['id' => (int) $t->id, 'category' => (string) $t->category, 'rounding' => (string) $t->rounding,
                'rows' => $rows->get($t->id, collect())->values()->all()]);
        }

        return $out;
    }

    /**
     * The scheme wage of a person's lines (16.3): basic or worked hours always count, and a line of a pay item type
     * counts where that type is ticked for the scheme; a deduction counts against it.
     *
     * @param  list<array<string, mixed>>  $lines
     * @param  Collection<string, \stdClass>  $types
     */
    private static function schemeWage(array $lines, Collection $types, string $scheme): int
    {
        $wage = 0;
        foreach ($lines as $line) {
            $counts = in_array($line['kind'], ['basic', 'hourly'], true)
                || ($line['itemTypeId'] !== null && (bool) ($types->get($line['itemTypeId'].':'.$line['itemTypeVersion'])->{"counts_{$scheme}"} ?? false));
            if ($counts) {
                $wage += $line['section'] === 'deduction' ? -(int) $line['amount'] : ($line['section'] === 'earnings' ? (int) $line['amount'] : 0);
            }
        }

        return (int) $wage;
    }

    /**
     * The checked MTD schedule for the year, with its bands (HR-PLAN 18.2), or null.
     *
     * @return array{id:int, values:array{rounding:string, minimum_sen:int, individual_relief_sen:int, spouse_relief_sen:int, disabled_self_relief_sen:int, disabled_spouse_relief_sen:int, child_relief_sen:int, epf_relief_cap_sen:int}, bands:list<array{from:int, to:?int, rate_bps:int, base_cat13:int, base_cat2:int}>}|null
     */
    private function mtdSchedule(int $org, int $year): ?array
    {
        $s = DB::table('hr_mtd_schedules')->where('organisation_id', $org)->where('year', $year)->where('status', 'checked')->first();
        if (! $s instanceof \stdClass) {
            return null;
        }
        $bands = DB::table('hr_mtd_schedule_rows')->where('schedule_id', $s->id)->orderBy('position')->get()
            ->map(fn (\stdClass $r): array => ['from' => (int) $r->chargeable_from_sen, 'to' => $r->chargeable_to_sen === null ? null : (int) $r->chargeable_to_sen,
                'rate_bps' => (int) $r->rate_bps, 'base_cat13' => (int) $r->base_cat13_sen, 'base_cat2' => (int) $r->base_cat2_sen])->values()->all();
        $bands = array_values($bands);
        $values = ['rounding' => (string) $s->rounding];
        foreach (['minimum_sen', 'individual_relief_sen', 'spouse_relief_sen', 'disabled_self_relief_sen', 'disabled_spouse_relief_sen', 'child_relief_sen', 'epf_relief_cap_sen'] as $k) {
            $values[$k] = (int) $s->{$k};
        }

        /** @var array{rounding:string, minimum_sen:int, individual_relief_sen:int, spouse_relief_sen:int, disabled_self_relief_sen:int, disabled_spouse_relief_sen:int, child_relief_sen:int, epf_relief_cap_sen:int} $values */
        return ['id' => (int) $s->id, 'values' => $values, 'bands' => $bands];
    }

    /**
     * Year to date from each person's lines in this year's locked runs before this run's month (HR-PLAN 18.4): the pay
     * that counts for MTD (Y), the EPF employee part (K) and the MTD already deducted (X). KPJaya's own runs only.
     *
     * @param  Collection<string, \stdClass>  $types
     * @param  list<int>  $workerIds
     * @return array<int, array{y:int, k:int, x:int}>
     */
    private function mtdYearToDate(int $org, \stdClass $run, Collection $types, array $workerIds): array
    {
        $start = CarbonImmutable::parse((string) $run->month)->startOfMonth();
        $runs = DB::table('hr_payroll_runs')->where('organisation_id', $org)->where('status', 'locked')->where('id', '<>', $run->id)
            ->where('month', '>=', $start->startOfYear()->toDateString())->where('month', '<', $start->toDateString())->pluck('id')->all();
        if ($runs === [] || $workerIds === []) {
            return [];
        }
        $people = DB::table('hr_payroll_run_people')->whereIn('run_id', $runs)->whereIn('worker_id', $workerIds)->pluck('worker_id', 'id');
        $out = [];
        $byPerson = DB::table('hr_payroll_lines')->whereIn('run_person_id', $people->keys()->all())->orderBy('id')->get()->groupBy('run_person_id');
        foreach ($byPerson as $personId => $rows) {
            $workerId = (int) $people[$personId];
            $out[$workerId] ??= ['y' => 0, 'k' => 0, 'x' => 0];
            $lines = $rows->map(fn (\stdClass $l): array => ['kind' => (string) $l->kind, 'section' => (string) $l->section, 'amount' => (int) $this->decrypt((string) $l->amount_encrypted),
                'itemTypeId' => $l->item_type_id === null ? null : (int) $l->item_type_id, 'itemTypeVersion' => $l->item_type_version === null ? null : (int) $l->item_type_version,
                'scheme' => $l->scheme])->values()->all();
            $lines = array_values($lines);
            $out[$workerId]['y'] += self::schemeWage($lines, $types, 'mtd');
            foreach ($lines as $line) {
                $out[$workerId]['k'] += $line['kind'] === 'employee' && $line['scheme'] === 'epf' ? $line['amount'] : 0;
                $out[$workerId]['x'] += $line['kind'] === 'mtd' ? $line['amount'] : 0;
            }
        }

        return $out;
    }

    /**
     * Workers in a run (regular or adjustment) of an earlier month this year that is not locked yet: their year to date
     * would be missing that month, so KPJaya does not work their MTD out (Suresh, S2 and re-check minor 2).
     *
     * @return list<int>
     */
    private function openEarlierThisYear(int $org, \stdClass $run): array
    {
        $start = CarbonImmutable::parse((string) $run->month)->startOfMonth();

        return array_values(DB::table('hr_payroll_run_people as p')->join('hr_payroll_runs as r', 'r.id', '=', 'p.run_id')->where('r.organisation_id', $org)
            ->where('r.status', '<>', 'locked')->where('r.id', '<>', $run->id)
            ->where('r.month', '>=', $start->startOfYear()->toDateString())->where('r.month', '<', $start->toDateString())
            ->distinct()->pluck('p.worker_id')->map(fn ($v): int => (int) $v)->all());
    }

    /**
     * S3: for each person, the scheme wages and the contributions already in this month's locked runs (the regular run
     * and any earlier locked adjustments), so an adjustment works out only the difference.
     *
     * @param  Collection<string, \stdClass>  $types
     * @param  list<int>  $workerIds
     * @return array<int, array{wage: array<string, int>, paid: array<string, array<string, int>>}>
     */
    private function lockedMonthStatutory(int $org, \stdClass $run, Collection $types, array $workerIds): array
    {
        if ($workerIds === []) {
            return [];
        }
        // Contributions belong to the person and the month, whichever pay group ran them (Suresh m2).
        $runs = DB::table('hr_payroll_runs')->where('organisation_id', $org)->where('month', $run->month)
            ->where('status', 'locked')->where('id', '<>', $run->id)->pluck('id')->all();
        $people = DB::table('hr_payroll_run_people')->whereIn('run_id', $runs)->whereIn('worker_id', $workerIds)->pluck('worker_id', 'id');
        $out = [];
        foreach (DB::table('hr_payroll_lines')->whereIn('run_person_id', $people->keys()->all())->orderBy('id')->get()->groupBy('run_person_id') as $personId => $rows) {
            $workerId = (int) $people[$personId];
            $lines = $rows->map(fn (\stdClass $l): array => ['kind' => (string) $l->kind, 'section' => (string) $l->section, 'amount' => (int) $this->decrypt((string) $l->amount_encrypted, true),
                'itemTypeId' => $l->item_type_id === null ? null : (int) $l->item_type_id, 'itemTypeVersion' => $l->item_type_version === null ? null : (int) $l->item_type_version,
                'scheme' => $l->scheme])->values()->all();
            $lines = array_values($lines);
            $out[$workerId] ??= ['wage' => [], 'paid' => []];
            foreach (['epf', 'socso', 'eis', 'hrd'] as $scheme) {
                $out[$workerId]['wage'][$scheme] = ($out[$workerId]['wage'][$scheme] ?? 0) + self::schemeWage($lines, $types, $scheme);
            }
            foreach ($lines as $line) {
                if (in_array($line['kind'], ['employee', 'employer'], true) && is_string($line['scheme'])) {
                    $out[$workerId]['paid'][$line['scheme']][$line['kind']] = ($out[$workerId]['paid'][$line['scheme']][$line['kind']] ?? 0) + $line['amount'];
                }
            }
        }

        return $out;
    }

    /**
     * S2: for each person, the months (1 to 12) of this year before the run's month that have a locked KPJaya run with
     * that person in it, regular or adjustment.
     *
     * @param  list<int>  $workerIds
     * @return array<int, list<int>>
     */
    private function lockedMonthsThisYear(int $org, \stdClass $run, array $workerIds): array
    {
        $start = CarbonImmutable::parse((string) $run->month)->startOfMonth();
        if ($workerIds === [] || (int) $start->format('n') === 1) {
            return [];
        }
        $rows = DB::table('hr_payroll_run_people')->join('hr_payroll_runs', 'hr_payroll_runs.id', '=', 'hr_payroll_run_people.run_id')
            ->where('hr_payroll_runs.organisation_id', $org)->where('hr_payroll_runs.status', 'locked')->where('hr_payroll_runs.id', '<>', $run->id)
            ->where('hr_payroll_runs.month', '>=', $start->startOfYear()->toDateString())->where('hr_payroll_runs.month', '<', $start->toDateString())
            ->whereIn('hr_payroll_run_people.worker_id', $workerIds)->get(['hr_payroll_run_people.worker_id', 'hr_payroll_runs.month']);
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->worker_id][] = (int) CarbonImmutable::parse((string) $row->month)->format('n');
        }

        return array_map(fn (array $months): array => array_values(array_unique($months)), $out);
    }

    /**
     * S2: true when an employment period covers some month of this year before the run's month that has no locked KPJaya
     * run for the person, so pay from that month is missing from the year to date.
     *
     * @param  Collection<int, \stdClass>  $periods
     * @param  list<int>  $paidMonths
     */
    private function earlierMonthsMissing(Collection $periods, array $paidMonths, CarbonImmutable $start): bool
    {
        for ($m = 1; $m < (int) $start->format('n'); $m++) {
            $first = $start->setDate((int) $start->format('Y'), $m, 1);
            $from = $first->toDateString();
            $to = $first->endOfMonth()->toDateString();
            $employed = $periods->contains(fn (\stdClass $p): bool => (string) $p->starts_on <= $to && ($p->ends_on === null || (string) $p->ends_on >= $from));
            if ($employed && ! in_array($m, $paidMonths, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the person's employment began this year after 1 January, so pay from a previous employer may be missing.
     *
     * @param  Collection<int, \stdClass>  $periods
     */
    private function joinedThisYear(Collection $periods, int $year): bool
    {
        $first = $periods->min('starts_on');

        return is_string($first) && $first > sprintf('%04d-01-01', $year) && $first <= sprintf('%04d-12-31', $year);
    }

    /**
     * Calendar days employed in the month, from HR-4 employment periods; the whole month, with a warning, when none is
     * recorded (16.3 item 2).
     *
     * @param  Collection<int, \stdClass>  $periods
     * @param  list<string>  $warnings
     */
    private function daysEmployed(Collection $periods, string $from, string $to, array &$warnings): int
    {
        $days = (int) CarbonImmutable::parse($to)->format('j');
        if ($periods->isEmpty()) {
            $warnings[] = 'no_period';

            return $days;
        }
        $covered = [];
        foreach ($periods as $p) {
            $s = max((string) $p->starts_on, $from);
            $e = min($p->ends_on === null ? $to : (string) $p->ends_on, $to);
            for ($d = CarbonImmutable::parse($s); $d->toDateString() <= $e; $d = $d->addDay()) {
                $covered[$d->toDateString()] = true;
            }
        }

        return count($covered);
    }

    /** A saved amount; $signed allows a negative one, as on an adjustment run's take-back lines (S3). */
    private function decrypt(string $value, bool $signed = false): string
    {
        try {
            $plain = Crypt::decryptString($value);
        } catch (DecryptException) {
            $this->unreadable = true;

            return '0';
        }
        if (preg_match($signed ? '/\A-?[0-9]{1,9}\z/' : '/\A[0-9]{1,9}\z/', $plain) !== 1) {
            $this->unreadable = true;

            return '0';
        }

        return $plain;
    }

    public static function duration(int $minutes): string
    {
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        return trim(($h > 0 ? "{$h} h " : '').($m > 0 || $h === 0 ? "{$m} min" : ''));
    }

    private static function multiplier(int $hundredths): string
    {
        return $hundredths % 100 === 0 ? (string) intdiv($hundredths, 100) : rtrim(intdiv($hundredths, 100).'.'.str_pad((string) ($hundredths % 100), 2, '0', STR_PAD_LEFT), '0');
    }

    public static function halves(int $halves): string
    {
        $days = intdiv($halves, 2);
        $half = $halves % 2 === 1;

        return ($days > 0 ? $days.($half ? '½' : '') : ($half ? '½' : '0')).($halves === 2 ? ' day' : ' days');
    }
}
