<?php

namespace App\Domain\HR\Reports;

use App\Domain\HR\Attendance\ClockPermissions;
use App\Domain\HR\Attendance\Models\ClockSession;
use App\Domain\HR\Attendance\Services\AttendanceTotals;
use App\Domain\HR\Claims\ClaimPermissions;
use App\Domain\HR\LabourCost\LabourCostPermissions;
use App\Domain\HR\LabourCost\Services\LabourCostService;
use App\Domain\HR\Leave\LeavePermissions;
use App\Domain\HR\Records\Models\Worker;
use App\Domain\HR\Records\RecordPermissions;
use App\Domain\HR\Records\Services\RecordSupport;
use App\Domain\HR\Roster\Services\RosterRules;
use App\Domain\HR\Training\TrainingService;
use App\Domain\Shared\Services\ReportCsv;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Staff reports (owner, 28 Dec 2026, HR prototype idea 28): plain totals for a period, worked out when the page opens and
 * never stored, each behind the permission of the page its figures come from. Never a reason, a note or a person's pay.
 * A CSV is audited with no names or values before its bytes leave. Labour cost keeps its own page and its privacy rules.
 */
final class HrReportService
{
    /** report => [title, the permissions that open it] */
    public const REPORTS = [
        'attendance' => ['Attendance by person', [ClockPermissions::REVIEW]],
        'overtime' => ['Overtime', [ClockPermissions::REVIEW]],
        'leave' => ['Leave taken', [LeavePermissions::MANAGE]],
        'training' => ['Training hours', [RecordPermissions::MANAGE]],
        'claims' => ['Claims by type', [ClaimPermissions::APPROVE, ClaimPermissions::MANAGE, ClaimPermissions::PAY]],
    ];

    private const MAX_DAYS = 366;

    /** Column kinds => what the CSV heading adds, so a figure is a plain number in the file. */
    private const CSV_UNITS = ['minutes' => ' (hours)', 'money' => ' (RM)'];

    public function __construct(private AttendanceTotals $totals, private TrainingService $trainings, private RecordSupport $support, private LabourCostService $labourCost) {}

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function page(User $actor, array $query): array
    {
        $open = array_keys(array_filter(self::REPORTS, fn (array $r): bool => $this->held($actor, $r[1]) !== null));
        $report = $query['report'] ?? $open[0] ?? null;
        if (! is_string($report) || ! in_array($report, $open, true)) {
            throw new AuthorizationException;
        }
        [$from, $to] = $this->period($actor, $query);
        [$columns, $rows, $note] = $this->table($actor, $report, $from, $to);

        return [
            'report' => $report, 'title' => self::REPORTS[$report][0], 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'note' => $note,
            ...HrReportView::make($report, $rows, isset($columns['Waiting']), $report === 'claims' ? [] : $this->roles(array_keys($rows))),
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array{name: string, csv: string}
     */
    public function download(User $actor, string $report, array $query): array
    {
        [$title, $permissions] = $report === 'labour-cost' ? ['Labour cost', [LabourCostPermissions::VIEW]] : self::REPORTS[$report];
        $permission = $this->held($actor, $permissions) ?? throw new AuthorizationException;

        return DB::transaction(function () use ($actor, $report, $query, $title, $permission): array {
            $actor = $this->support->lock($actor, $permission);
            if ($report === 'labour-cost') {
                $page = $this->labourCost->page($actor, $query);
                $period = ['month' => $page['month']];
                [$headings, $rows] = $this->labourCostRows($page);
                $about = [['Month', $page['monthLabel']], ['Note', 'Estimate from approved pay runs and paid locum months. Fewer than 3 people: not shown.']];
            } else {
                [$from, $to] = $this->period($actor, $query);
                $period = ['from' => $from->toDateString(), 'to' => $to->toDateString()];
                [$columns, $raw, $note] = $this->table($actor, $report, $from, $to);
                $headings = array_map(fn (string $label, string $kind): string => $label.(self::CSV_UNITS[$kind] ?? ''), array_keys($columns), $columns);
                $rows = array_values(array_map(fn (array $row): array => array_map(self::plain(...), array_values($columns), array_slice($row, 0, count($columns))), $raw));
                $about = [['From', $period['from']], ['To', $period['to']], ['Branches', 'All'], ...($note === null ? [] : [['Note', $note]])];
            }
            $csv = ReportCsv::encode($headings, $rows, [['Report', $title], ...$about]);
            $this->support->audit->record('hr.report.downloaded', null, ['report' => $report, ...$period, 'rows' => count($rows)], $actor, null, $actor->organisation_id);

            return ['name' => "kpjaya-hr-{$report}-".implode('-to-', $period).'.csv', 'csv' => $csv];
        });
    }

    /** @param  list<string>  $permissions */
    private function held(User $actor, array $permissions): ?string
    {
        return collect($permissions)->first(fn (string $permission): bool => $actor->can($permission));
    }

    /**
     * This month up to today when no dates are given.
     *
     * @param  array<string, mixed>  $query
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private function period(User $actor, array $query): array
    {
        $today = CarbonImmutable::parse($this->trainings->today((int) $actor->organisation_id));
        if (! isset($query['from']) && ! isset($query['to'])) {
            return [$today->startOfMonth(), $today];
        }
        [$from, $to] = array_map(function (string $key) use ($query): CarbonImmutable {
            $value = $query[$key] ?? null;
            $date = is_string($value) && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value) === 1 ? CarbonImmutable::parse('2000-01-01')->setDate(...array_map('intval', explode('-', $value))) : null;
            if ($date === null || $date->toDateString() !== $value) { // 2027-02-31 never rolls over into March.
                throw ValidationException::withMessages(['from' => 'Choose the dates again.']);
            }

            return $date;
        }, ['from', 'to']);
        if ($to->lessThan($from) || $from->diffInDays($to) >= self::MAX_DAYS) {
            throw ValidationException::withMessages(['from' => 'Choose a period of one year or less, the first date earlier.']);
        }

        return [$from, $to];
    }

    /** @return array{array<string, string>, array<int, list<int|float|string>>, ?string} columns with their kind; rows by user id, figures the page alone needs after the columns; a note */
    private function table(User $actor, string $report, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $organisationId = (int) $actor->organisation_id;
        $between = [$from->toDateString(), $to->toDateString()];

        return match ($report) {
            'attendance' => [['Person' => 'text', 'Days' => 'number', 'Worked' => 'minutes', 'Late' => 'number', 'Left early' => 'number', 'No clock-out' => 'number'],
                $this->attendance($organisationId, $from, $to), null],
            'overtime' => [['Person' => 'text', 'Requests' => 'number', 'Asked' => 'minutes', 'Approved' => 'minutes', 'Waiting' => 'number'],
                $this->overtime($organisationId, $between), 'Time only, never pay.'],
            'leave' => [['Person' => 'text', 'Annual leave' => 'number', 'Sick leave' => 'number', 'Other' => 'number', 'Days' => 'number'],
                $this->leave($organisationId, $between), 'Approved leave, counted by its first day.'],
            'training' => [['Person' => 'text', 'Courses' => 'number', 'Hours' => 'number', 'Certificates' => 'number'],
                $this->training($organisationId, $between), null],
            default => $this->claims($organisationId, $between, $this->held($actor, [ClaimPermissions::APPROVE, ClaimPermissions::MANAGE]) !== null),
        };
    }

    /** @return array<int, list<int|float|string>> everyone who clocked in, with the figures of the Attendance page */
    private function attendance(int $organisationId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $days = ClockSession::query()->where('organisation_id', $organisationId)->whereDate('local_date', '>=', $from->toDateString())->whereDate('local_date', '<=', $to->toDateString())
            ->groupBy('user_id')->selectRaw('user_id, count(distinct local_date) as days')->pluck('days', 'user_id');
        $ids = array_values(array_map('intval', $days->keys()->all()));
        $names = $this->names($ids);

        $totals = $this->totals->summary($organisationId, $ids, $from, $to);

        return $this->byName(array_combine($ids, array_map(fn (int $id): array => [$names[$id], (int) $days[$id], $totals[$id]['worked'], $totals[$id]['late'],
            $totals[$id]['leftEarly'], $totals[$id]['noClockOut'], $totals[$id]['rostered']], $ids)));
    }

    /**
     * @param  array{string, string}  $between
     * @return array<int, list<int|float|string>>
     */
    private function overtime(int $organisationId, array $between): array
    {
        $rows = DB::table('hr_overtime_requests')->where('organisation_id', $organisationId)->whereBetween('local_date', $between)->where('status', '<>', 'withdrawn')
            ->groupBy('user_id')->selectRaw("user_id, count(*) as requests, sum(minutes_requested) as asked, coalesce(sum(minutes_approved) filter (where status = 'approved'), 0) as approved, count(*) filter (where status = 'pending') as waiting, coalesce(sum(minutes_requested) filter (where status = 'pending'), 0) as waiting_minutes")->get();
        $names = $this->names($rows->pluck('user_id')->all());

        return $this->byName($rows->mapWithKeys(fn (\stdClass $r): array => [(int) $r->user_id => [$names[$r->user_id], (int) $r->requests, (int) $r->asked, (int) $r->approved, (int) $r->waiting, (int) $r->waiting_minutes]])->all());
    }

    /**
     * @param  array{string, string}  $between
     * @return array<int, list<int|float|string>>
     */
    private function leave(int $organisationId, array $between): array
    {
        $rows = DB::table('hr_leave_requests as r')->join('hr_leave_types as t', 't.id', '=', 'r.leave_type_id')->where('r.organisation_id', $organisationId)
            ->where('r.status', 'approved')->whereBetween('r.start_date', $between)->groupBy('r.user_id')
            ->selectRaw("r.user_id, coalesce(sum(r.halves) filter (where t.code = 'ANNUAL'), 0) as annual, coalesce(sum(r.halves) filter (where t.code = 'SICK'), 0) as sick, sum(r.halves) as days")->get();
        $names = $this->names($rows->pluck('user_id')->all());

        return $this->byName($rows->mapWithKeys(fn (\stdClass $r): array => [(int) $r->user_id => [$names[$r->user_id], $r->annual / 2, $r->sick / 2, ($r->days - $r->annual - $r->sick) / 2, $r->days / 2]])->all());
    }

    /**
     * @param  array{string, string}  $between
     * @return array<int, list<int|float|string>> attended courses only
     */
    private function training(int $organisationId, array $between): array
    {
        $rows = DB::table('hr_training_participants as p')->join('hr_trainings as t', 't.id', '=', 'p.training_id')->where('p.organisation_id', $organisationId)
            ->where('p.status', 'attended')->whereNull('t.cancelled_at')->whereBetween('t.held_on', $between)->groupBy('p.worker_id')
            ->selectRaw('p.worker_id, count(*) as courses, sum(t.hours) as hours, count(p.document_id) as certificates')->get();
        $workers = Worker::query()->whereIn('id', $rows->pluck('worker_id'))->with('user')->get()->keyBy('id');

        // A locum without an account has no user id: a negative key keeps the row apart from every account.
        return $this->byName($rows->mapWithKeys(fn (\stdClass $r): array => [(int) ($workers[$r->worker_id]->user_id ?? -$r->worker_id) => [$workers[$r->worker_id]->name(), (int) $r->courses, (float) $r->hours, (int) $r->certificates]])->all());
    }

    /**
     * By the date the money was spent. Someone who only pays claims does not see the ones still waiting for approval.
     *
     * @param  array{string, string}  $between
     * @return array{array<string, string>, array<int, list<int|float|string>>, null}
     */
    private function claims(int $organisationId, array $between, bool $waiting): array
    {
        $rows = DB::table('hr_staff_claims as c')->join('hr_claim_categories as g', 'g.id', '=', 'c.category_id')
            ->join('hr_claim_category_versions as v', fn ($join) => $join->on('v.category_id', '=', 'g.id')->on('v.version', '=', 'g.current_version'))
            ->where('c.organisation_id', $organisationId)->whereBetween('c.spent_on', $between)->whereIn('c.status', [...($waiting ? ['waiting'] : []), 'approved', 'paid'])
            ->groupBy('g.id', 'v.name')->selectRaw("v.name, count(*) as claims, coalesce(sum(c.amount_sen) filter (where c.status = 'waiting'), 0) as waiting, coalesce(sum(c.amount_sen) filter (where c.status = 'approved'), 0) as approved, coalesce(sum(c.amount_sen) filter (where c.status = 'paid'), 0) as paid, sum(c.amount_sen) as total")->get();

        return [['Type' => 'text', 'Claims' => 'number', ...($waiting ? ['Waiting' => 'money'] : []), 'To pay' => 'money', 'Paid' => 'money', 'Total' => 'money'],
            $this->byName($rows->map(fn (\stdClass $r): array => [(string) $r->name, (int) $r->claims, ...($waiting ? [(int) $r->waiting] : []), (int) $r->approved, (int) $r->paid, (int) $r->total])->all()), null];
    }

    /**
     * @param  array<string, mixed>  $page
     * @return array{list<string>, list<list<string>>} the figures of the Labour cost page, hidden ones still hidden
     */
    private function labourCostRows(array $page): array
    {
        $plain = fn (?string $amount): string => $amount === null ? 'Not shown' : str_replace(['RM ', ','], '', $amount);
        $rows = array_map(fn (array $r): array => [$r['branch'], ...match ($r['state']) {
            'shown' => [(string) $r['people'], $plain($r['pay']), $plain($r['employer']), $plain($r['locum']), $plain($r['total'])],
            'few' => array_fill(0, 5, 'Not shown'),
            default => array_fill(0, 5, ''),
        }], [...$page['rows'], ...($page['total'] === null ? [] : [['branch' => 'Clinic total', 'state' => 'shown', ...$page['total']]])]);

        return [['Branch', 'People paid', 'Pay (RM)', 'Employer contributions (RM)', 'Locum pay (RM)', 'Total (RM)'], array_values($rows)];
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string> the job shown under a name
     */
    private function roles(array $ids): array
    {
        return User::query()->with('roles:id,name')->whereIn('id', $ids)->get()->mapWithKeys(fn (User $u): array => [$u->id => collect(RosterRules::ROLE_LABELS)->only($u->roles->pluck('name')->all())->first() ?? ($u->hasRole('locum') ? 'Locum' : '')])->all();
    }

    /**
     * @param  array<int, int>  $ids
     * @return Collection<int, string>
     */
    private function names(array $ids): Collection
    {
        return User::query()->whereIn('id', $ids)->pluck('name', 'id');
    }

    /**
     * @param  array<int, list<int|float|string>>  $rows
     * @return array<int, list<int|float|string>>
     */
    private function byName(array $rows): array
    {
        uasort($rows, fn (array $a, array $b): int => mb_strtolower((string) $a[0]) <=> mb_strtolower((string) $b[0]));

        return $rows;
    }

    private static function plain(string $kind, int|float|string $value): string
    {
        return match ($kind) {
            'minutes' => number_format((int) $value / 60, 2, '.', ''),
            'money' => ReportCsv::money((int) $value),
            default => (string) $value,
        };
    }
}
