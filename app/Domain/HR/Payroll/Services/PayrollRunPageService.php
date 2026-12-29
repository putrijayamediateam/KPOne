<?php

namespace App\Domain\HR\Payroll\Services;

use App\Domain\HR\Payroll\PayrollPermissions;
use App\Domain\HR\Records\Models\Worker;
use App\Domain\HR\Roster\Services\RosterRules;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * HR-7b page props: the Runs tab on /hr/payroll and one run at /hr/payroll/runs/{run}. Read only. Amounts reach these
 * pages, for payroll preparers and approvers only; internal ids stay on the server. Every step button carries the
 * service's own refusal.
 */
final class PayrollRunPageService
{
    public function __construct(private PayrollRunService $runs, private LateAfterLock $lateAfterLock, private PayrollExportService $exports) {}

    /** @return array<string, mixed> */
    public function list(User $actor): array
    {
        $org = $actor->organisation_id;
        $runs = DB::table('hr_payroll_runs')->where('organisation_id', $org)->orderByDesc('month')->orderByDesc('id')->limit(60)->get();
        $people = DB::table('hr_payroll_run_people')->whereIn('run_id', $runs->pluck('id')->all())->get()->groupBy('run_id');
        $lineTypes = DB::table('hr_payroll_line_types')->where('organisation_id', $org)->orderByDesc('version')->first();
        $publicIds = DB::table('hr_pay_item_types')->where('organisation_id', $org)->pluck('public_id', 'id');
        $zone = $this->zone($org);
        $months = [];
        for ($m = CarbonImmutable::now($zone)->startOfMonth()->subMonths(2), $i = 0; $i < 4; $i++, $m = $m->addMonth()) {
            $months[] = ['value' => $m->format('Y-m'), 'label' => $m->format('F Y')];
        }

        return [
            'runs' => $runs->map(function (\stdClass $r) use ($people): array {
                $group = $people->get($r->id, collect());
                $net = 0;
                foreach ($group as $p) {
                    $net += $this->totals($p)['net'];
                }

                return ['id' => (string) $r->public_id, 'kind' => (string) $r->kind, 'month' => CarbonImmutable::parse((string) $r->month)->format('F Y'),
                    'monthValue' => CarbonImmutable::parse((string) $r->month)->format('Y-m'), 'group' => (string) $r->group_name, 'status' => (string) $r->status,
                    'people' => $group->count(), 'netSen' => $net,
                    'errors' => $group->sum(fn (\stdClass $p): int => count(json_decode((string) $p->errors, true) ?: [])),
                    'lockedAt' => $r->locked_at === null ? null : CarbonImmutable::parse((string) $r->locked_at)->toIso8601String()];
            })->values()->all(),
            'months' => $months,
            'prepareRefusal' => $this->runs->lastApproverRefusal($actor, null),
            'lineTypes' => ['version' => $lineTypes === null ? 0 : (int) $lineTypes->version,
                'overtime' => $lineTypes?->overtime_type_id === null ? null : (string) $publicIds->get($lineTypes->overtime_type_id),
                'unpaidLeave' => $lineTypes?->unpaid_leave_type_id === null ? null : (string) $publicIds->get($lineTypes->unpaid_leave_type_id),
                'claim' => $lineTypes?->claim_type_id === null ? null : (string) $publicIds->get($lineTypes->claim_type_id)],
        ];
    }

    /** @return array<string, mixed> */
    public function show(User $actor, string $runId): array
    {
        $org = $actor->organisation_id;
        $run = DB::table('hr_payroll_runs')->where('organisation_id', $org)->where('public_id', $runId)->first();
        abort_if(! $run instanceof \stdClass, 404);
        $people = DB::table('hr_payroll_run_people')->where('run_id', $run->id)->get();
        $workers = Worker::query()->with('user.roles')->whereIn('id', $people->pluck('worker_id')->all())->get()->keyBy('id');
        $lines = DB::table('hr_payroll_lines')->where('run_id', $run->id)->orderBy('position')->get()->groupBy('run_person_id');
        $manual = DB::table('hr_payroll_manual_lines')->where('run_id', $run->id)->orderBy('id')->get()->groupBy('worker_id');
        // Page 83 (owner, 9 Dec 2026): a locked run links each person's payslip; opening one is still checked and recorded.
        $payslips = DB::table('hr_payslips')->where('organisation_id', $org)->where('run_id', $run->id)->pluck('public_id', 'worker_id');
        $names = DB::table('users')->whereIn('id', array_filter([$run->prepared_by_user_id, $run->sent_by_user_id, $run->approved_by_user_id, $run->locked_by_user_id]))
            ->pluck('name', 'id');
        $rows = $people->map(function (\stdClass $p) use ($workers, $lines, $manual, $payslips): array {
            $worker = $workers->get($p->worker_id);
            $mtd = $p->mtd_encrypted === null ? null : (int) $this->decrypt((string) $p->mtd_encrypted);

            return ['id' => (string) ($worker->public_id ?? ''), 'name' => $worker instanceof Worker ? $worker->name() : 'Staff member', 'role' => $worker instanceof Worker ? $this->roleLabel($worker->user) : '',
                'totals' => $this->totals($p), 'mtdSen' => $mtd, 'payslipId' => isset($payslips[$p->worker_id]) ? (string) $payslips[$p->worker_id] : null,
                // HR-7d: a worked-out MTD can still be typed over, so the box shows for it too.
                'needsMtd' => array_intersect(['mtd_missing', 'mtd_adjustment'], json_decode((string) $p->errors, true) ?: []) !== [] || $mtd !== null
                    || $lines->get($p->id, collect())->contains(fn (\stdClass $l): bool => $l->kind === 'mtd'),
                'errors' => array_map(fn (string $c): string => $this->errorWords($c), json_decode((string) $p->errors, true) ?: []),
                'warnings' => array_map(fn (string $c): string => PayrollRunCalculator::WARNINGS[$c] ?? $c, json_decode((string) $p->warnings, true) ?: []),
                'lines' => $lines->get($p->id, collect())->map(fn (\stdClass $l): array => ['kind' => (string) $l->kind, 'section' => (string) $l->section,
                    'amountSen' => (int) $this->decrypt((string) $l->amount_encrypted), 'explanation' => $this->decryptText((string) $l->explanation_encrypted)])->values()->all(),
                'manual' => $manual->get($p->worker_id, collect())->map(fn (\stdClass $m): array => ['id' => (string) $m->public_id])->values()->all()];
        })->sortBy(fn (array $r): string => mb_strtolower($r['name']))->values();
        $total = ['earnings' => 0, 'deduction' => 0, 'refund' => 0, 'employee' => 0, 'employer' => 0, 'mtd' => 0, 'net' => 0];
        foreach ($rows as $r) {
            foreach ($total as $k => $v) {
                $total[$k] = $v + $r['totals'][$k];
            }
        }
        $errorCount = $rows->sum(fn (array $r): int => count($r['errors']));
        $employer = $this->employerBreakdown($lines);
        $draft = $run->status === 'draft';
        $sendRefusal = ! $draft ? null : ($rows->isEmpty() ? 'Nobody is in this run yet.' : ($errorCount > 0 ? "Fix {$errorCount} ".($errorCount === 1 ? 'error' : 'errors').' first.' : null));
        $types = DB::table('hr_pay_item_types as t')->join('hr_pay_item_type_versions as v', function ($join): void {
            $join->on('v.item_type_id', '=', 't.id')->on('v.version', '=', 't.current_version');
        })->where('t.organisation_id', $org)->where('v.is_active', true)->orderBy('v.name')->get(['t.public_id', 'v.name', 'v.kind']);
        $steps = [];
        foreach (['approve', 'return', 'lock'] as $step) {
            $steps[$step] = ['refusal' => $actor->can(PayrollPermissions::APPROVE) ? $this->runs->deciderRefusal($actor, $run, $step) : PayrollRunService::APPROVERS];
        }

        return [
            'id' => (string) $run->public_id, 'kind' => (string) $run->kind, 'status' => (string) $run->status,
            'month' => CarbonImmutable::parse((string) $run->month)->format('F Y'), 'group' => (string) $run->group_name,
            'payDay' => $run->group_pay_day === null ? null : (int) $run->group_pay_day, 'lockVersion' => (int) $run->lock_version,
            'preparedBy' => (string) ($names->get($run->prepared_by_user_id) ?? 'Staff member'),
            'sentBy' => $run->sent_by_user_id === null ? null : (string) ($names->get($run->sent_by_user_id) ?? 'Staff member'),
            'approvedBy' => $run->approved_by_user_id === null ? null : (string) ($names->get($run->approved_by_user_id) ?? 'Staff member'),
            'lockedAt' => $run->locked_at === null ? null : CarbonImmutable::parse((string) $run->locked_at)->toIso8601String(),
            'people' => $rows->all(), 'total' => $total, 'employerPays' => $employer,
            // Management view: gross earnings plus employer contributions, integer sen; refunds are not part of it.
            'totalCostSen' => $total['earnings'] + $total['employer'], 'errorCount' => $errorCount, 'late' => $late = $this->late($org, $run),
            'lateAdjustment' => $this->lateAdjustment($run, $late),
            'lateHoursUnknown' => $this->lateAfterLock->hoursUnknown($run),
            'files' => $run->status === 'locked' ? $this->exports->files($actor, $run) : null,
            'canEdit' => $draft, 'sendRefusal' => $sendRefusal, 'steps' => $steps,
            'draftRefusal' => $draft ? $this->runs->lastApproverRefusal($actor, $run) : null,
            'options' => ['itemTypes' => $types->map(fn (\stdClass $t): array => ['value' => (string) $t->public_id, 'label' => $t->name.' ('.(PayrollSetupService::KINDS[$t->kind] ?? $t->kind).')'])->all(),
                'manualReasons' => array_map(fn ($v, $l) => ['value' => $v, 'label' => $l], array_keys(PayrollRunService::MANUAL_REASONS), PayrollRunService::MANUAL_REASONS),
                'returnReasons' => array_map(fn ($v, $l) => ['value' => $v, 'label' => $l], array_keys(PayrollRunService::RETURN_REASONS), PayrollRunService::RETURN_REASONS)],
        ];
    }

    /**
     * G2a and G2b: what changed after the regular run was locked (overtime, unpaid leave cancelled or approved, hourly
     * people's worked hours). A locked regular run lists it; a draft adjustment of that run offers each item with "Add
     * to this adjustment" (or, once added, "Take off"). No money is shown: amounts appear only as run lines.
     *
     * @return list<array{kind: string, kindLabel: string, change: string, id: string, name: string, date: string, duration: string,
     *     days: string, was: string, now: string, approvedAt: string, state: string, itemId: ?string}>
     */
    private function late(int $org, \stdClass $run): array
    {
        $regular = $run->kind === 'regular' ? $run : ($run->adjusts_run_id === null ? null : DB::table('hr_payroll_runs')->where('id', $run->adjusts_run_id)->first());
        if (! $regular instanceof \stdClass || ($run->kind === 'adjustment' && $run->status !== 'draft')) {
            return [];
        }
        $here = $run->kind === 'adjustment'
            ? DB::table('hr_payroll_late_items')->where('run_id', $run->id)->get(['public_id', 'kind', 'overtime_request_id', 'leave_request_id', 'worker_id'])
                ->mapWithKeys(fn (\stdClass $i): array => [LateAfterLock::key((string) $i->kind, (int) ($i->overtime_request_id ?? $i->leave_request_id ?? $i->worker_id)) => (string) $i->public_id])
            : collect();

        return array_map(fn (array $i): array => ['kind' => $i['kind'], 'kindLabel' => self::LATE_KINDS[$i['kind']], 'change' => self::lateChange($i),
            'id' => $i['id'], 'name' => $i['name'], 'date' => $i['date'],
            'duration' => $i['kind'] === 'overtime' ? PayrollRunCalculator::duration($i['minutes']) : '',
            'days' => str_starts_with($i['kind'], 'leave_') ? PayrollRunCalculator::halves($i['halves']) : '',
            'was' => $i['kind'] === 'hours' ? PayrollRunCalculator::duration($i['wasMinutes']) : '',
            'now' => $i['kind'] === 'hours' ? PayrollRunCalculator::duration($i['nowMinutes']) : '',
            'approvedAt' => $i['at'],
            'state' => $i['inRunId'] === null ? 'waiting' : ($run->kind === 'adjustment' && $i['inRunId'] === (int) $run->id ? 'here' : 'elsewhere'),
            'itemId' => $here->get(LateAfterLock::key($i['kind'], $i['sourceId']))], $this->lateAfterLock->forRegularRun($org, $regular));
    }

    /** Daniel (G2b): each kind of late item has its own word on a neutral chip. */
    private const LATE_KINDS = ['overtime' => 'Overtime', 'leave_cancelled' => 'Leave cancelled', 'leave_approved' => 'Leave approved after the lock',
        'hours' => 'Hours corrected'];

    /**
     * What the item does to pay, in words and without money (Daniel, G2b): which way and by how much of what.
     *
     * @param  array{kind: string, minutes: int, halves: int, wasMinutes: int, nowMinutes: int}  $i
     */
    private static function lateChange(array $i): string
    {
        return match ($i['kind']) {
            'overtime' => 'Adds '.PayrollRunCalculator::duration($i['minutes']).' of overtime',
            'leave_cancelled' => 'Gives back '.PayrollRunCalculator::halves($i['halves']).' of unpaid leave',
            'leave_approved' => 'Takes off '.PayrollRunCalculator::halves($i['halves']).' of unpaid leave',
            default => 'Worked hours '.PayrollRunCalculator::duration($i['wasMinutes']).' → '.PayrollRunCalculator::duration($i['nowMinutes']).': '
                .($i['nowMinutes'] >= $i['wasMinutes'] ? 'adds ' : 'takes off ').PayrollRunCalculator::duration(abs($i['nowMinutes'] - $i['wasMinutes'])),
        };
    }

    /**
     * G2a (Daniel): on a locked regular run with late items, the open adjustment run to add them on, or what is needed
     * to start one. Null on any other run.
     *
     * @param  list<array<string, mixed>>  $late
     * @return array{id: ?string, draft: bool, payGroupId: string, month: string}|null
     */
    private function lateAdjustment(\stdClass $run, array $late): ?array
    {
        if ($run->kind !== 'regular' || $late === []) {
            return null;
        }
        $open = DB::table('hr_payroll_runs')->where('adjusts_run_id', $run->id)->where('status', '<>', 'locked')->first(['public_id', 'status']);

        return ['id' => $open === null ? null : (string) $open->public_id, 'draft' => $open !== null && $open->status === 'draft', 'payGroupId' => (string) DB::table('hr_pay_groups')->where('id', $run->pay_group_id)->value('public_id'),
            'month' => CarbonImmutable::parse((string) $run->month)->format('Y-m')];
    }

    /**
     * What the employer pays on top of earnings, by scheme (EPF, SOCSO, EIS, HRD Corp levy), summed over the run's people.
     * Integer sen, read only; the figures are the run's own employer lines.
     *
     * @param  Collection<int|string, Collection<int, \stdClass>>  $lines  the run's lines by person
     * @return list<array{scheme: string, label: string, amountSen: int}>
     */
    private function employerBreakdown($lines): array
    {
        $bySchemeSen = [];
        foreach ($lines as $group) {
            foreach ($group as $line) {
                if ($line->section === 'employer' && is_string($line->scheme)) {
                    $bySchemeSen[$line->scheme] = ($bySchemeSen[$line->scheme] ?? 0) + (int) $this->decrypt((string) $line->amount_encrypted);
                }
            }
        }
        $out = [];
        foreach (PayrollRunCalculator::SCHEME_LABELS as $scheme => $label) {
            if (isset($bySchemeSen[$scheme])) {
                $out[] = ['scheme' => $scheme, 'label' => $label, 'amountSen' => $bySchemeSen[$scheme]];
            }
        }

        return $out;
    }

    /** The person's role in words, as the staff file shows it ("Locum" for a worker with no sign-in). */
    private function roleLabel(?User $user): string
    {
        if ($user === null) {
            return 'Locum';
        }
        $roles = $user->roles->pluck('name')->all();
        foreach (array_keys(RosterRules::ROLE_LABELS) as $role) {
            if (in_array($role, $roles, true)) {
                return RosterRules::ROLE_LABELS[$role];
            }
        }

        return '';
    }

    /** @return array<string, int> */
    private function totals(\stdClass $person): array
    {
        $plain = $person->totals_encrypted === null ? null : $this->decryptText((string) $person->totals_encrypted);
        $totals = $plain === '' || $plain === null ? [] : (json_decode($plain, true) ?: []);
        $out = [];
        foreach (['earnings', 'deduction', 'refund', 'employee', 'employer', 'mtd', 'net'] as $k) {
            $out[$k] = (int) ($totals[$k] ?? 0);
        }

        return $out;
    }

    private function errorWords(string $code): string
    {
        if (isset(PayrollRunCalculator::ERRORS[$code])) {
            return PayrollRunCalculator::ERRORS[$code];
        }
        if (preg_match('/\A(no_table|two_tables|no_band)_(epf|socso|eis|hrd)\z/', $code, $m) === 1) {
            $scheme = PayrollRunCalculator::SCHEME_LABELS[$m[2]];

            return match ($m[1]) {
                'no_table' => "No checked {$scheme} table for this person's category",
                'two_tables' => "More than one checked {$scheme} table in force",
                default => "No {$scheme} band for this wage",
            };
        }

        return $code;
    }

    private function decrypt(string $value): string
    {
        $plain = $this->decryptText($value);

        return preg_match('/\A-?[0-9]{1,10}\z/', $plain) === 1 ? $plain : '0';
    }

    private function decryptText(string $value): string
    {
        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return '';
        }
    }

    private function zone(int $organisationId): string
    {
        $zone = DB::table('branches')->where('organisation_id', $organisationId)->where('is_active', true)->orderBy('id')->value('timezone');

        return is_string($zone) ? $zone : 'UTC';
    }
}
