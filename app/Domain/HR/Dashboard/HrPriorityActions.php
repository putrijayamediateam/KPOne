<?php

namespace App\Domain\HR\Dashboard;

use App\Domain\Approvals\ApprovalInbox;
use App\Domain\HR\Applications\ApplicationPermissions;
use App\Domain\HR\Applications\Services\HiringDeadlines;
use App\Domain\HR\Appraisals\AppraisalPermissions;
use App\Domain\HR\Credentials\CredentialPermissions;
use App\Domain\HR\Credentials\Services\WorkPermits;
use App\Domain\HR\Incidents\IncidentPermissions;
use App\Domain\HR\Letters\LetterPermissions;
use App\Domain\HR\Letters\Services\LetterService;
use App\Domain\HR\OpenShifts\OpenShiftPermissions;
use App\Domain\HR\Payroll\PayrollPermissions;
use App\Domain\HR\Records\Models\EmploymentPeriod;
use App\Domain\HR\Records\Models\Worker;
use App\Domain\HR\Records\RecordPermissions;
use App\Domain\HR\Records\Services\RecordSupport;
use App\Domain\HR\Records\Services\StaffFileOverview;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * "Priority actions" on the HR dashboard (owner, 28 Dec 2026, from the HR prototype): what HR has to do today, this week
 * and soon, each line linking to the page where it is done and gone once it is done. Read only. Every line needs the
 * permission of the page it opens, and leaves out what that page hides from the viewer. No amount, no reason and no text
 * of a letter, case or report ever appears here.
 *
 * @phpstan-type Line array{when: 'today'|'week'|'soon', what: string, details: string, action: string, href: string}
 */
final class HrPriorityActions
{
    /** A contract shows from this many days before it ends. */
    public const CONTRACT_DAYS = 60;

    /** Onboarding is asked for only in a person's first months: items added later must not flag everyone hired long ago. */
    public const ONBOARDING_DAYS = 90;

    private const APPROVALS = ['hr_leave', 'hr_attendance_correction', 'hr_overtime', 'hr_staff_claim'];

    public function __construct(private ApprovalInbox $inbox, private HiringDeadlines $deadlines, private LetterService $letters, private RecordSupport $records) {}

    /**
     * @param  list<array<string, mixed>>  $branches  the dashboard's own branch cards (today's staffing is not worked out twice)
     * @param  array<array-key, array{key: string, label: string, count: int}>  $waiting  from waiting(), so the inbox is read once
     * @param  array{sops: int|null, accountsToConfirm: int|null, ...}  $attention  the dashboard's own counts (null: not for this viewer)
     * @return list<Line>
     */
    public function for(User $actor, array $branches, string $today, array $waiting, array $attention): array
    {
        $day = CarbonImmutable::parse($today);
        $lines = [
            ...$this->approvals($waiting),
            ...$this->shortBranches($actor, $branches),
            ...($actor->can(IncidentPermissions::MANAGE) ? $this->incidents($actor) : []),
            ...($actor->can(ApplicationPermissions::MANAGE) ? $this->applications($actor) : []),
            ...($actor->can(PayrollPermissions::PREPARE) || $actor->can(PayrollPermissions::APPROVE) ? $this->payroll($actor) : []),
            ...($actor->can(LetterPermissions::ISSUE) ? $this->letters($actor) : []),
            ...($actor->can(RecordPermissions::VIEW_ORGANISATION) ? $this->people($actor, $day) : []),
            ...($actor->can(CredentialPermissions::MANAGE) ? $this->credentials($actor, $today) : []),
            ...($actor->can(RecordPermissions::MANAGE) ? $this->training($actor, $day) : []),
            ...$this->counted((int) $attention['accountsToConfirm'], 'week', ' bank change to confirm', ' bank changes to confirm', 'Staff files', '/hr/records'),
            ...$this->counted((int) $attention['sops'], 'soon', ' SOP not acknowledged', ' SOPs not acknowledged', 'Staff still to read them', '/hr/sops'),
            ...($actor->can(AppraisalPermissions::MANAGE) ? $this->appraisals($actor) : []),
        ];
        $order = ['today' => 0, 'week' => 1, 'soon' => 2];
        usort($lines, fn (array $a, array $b): int => $order[$a['when']] <=> $order[$b['when']]);

        return $lines;
    }

    /** @return array<array-key, array{key: string, label: string, count: int}> HR requests this viewer may decide */
    public function waiting(User $actor): array
    {
        return array_filter($this->inbox->waitingIn($actor, 'HR'), fn (array $row): bool => in_array($row['key'], self::APPROVALS, true));
    }

    /**
     * @param  array<array-key, array{key: string, label: string, count: int}>  $waiting
     * @return list<Line>
     */
    private function approvals(array $waiting): array
    {
        $n = array_sum(array_column($waiting, 'count'));

        return $n === 0 ? [] : [$this->line('today', $n.($n === 1 ? ' request to decide' : ' requests to decide'),
            implode(', ', array_map(fn (array $row): string => $row['label'].' '.$row['count'], $waiting)), 'Open Approvals', '/approvals')];
    }

    /**
     * @param  list<array<string, mixed>>  $branches
     * @return list<Line>
     */
    private function shortBranches(User $actor, array $branches): array
    {
        $post = $actor->can(OpenShiftPermissions::MANAGE);
        $lines = [];
        foreach ($branches as $branch) {
            if (data_get($branch, 'today.staffing.state') === 'short') {
                $lines[] = $this->line('today', $branch['name'].' is short of staff', implode(' ', data_get($branch, 'today.staffing.messages', [])),
                    $post ? 'Post an open shift' : 'Open Roster', $post ? '/hr/open-shifts' : '/hr/roster?tab=planner');
            }
        }

        return $lines;
    }

    /** @return list<Line> */
    private function incidents(User $actor): array
    {
        // Only a Director sees "Director only" reports (IncidentsPageService), so nobody else is told one exists.
        $new = DB::table('hr_incidents')->where('organisation_id', $actor->organisation_id)->where('status', 'reported')
            ->when(! $actor->hasRole('director'), fn ($q) => $q->where('director_only', false))->get(['branch_id', 'category']);
        $branches = DB::table('branches')->whereIn('id', $new->pluck('branch_id')->unique()->all())->orderBy('name')->pluck('name')->implode(', ');
        $n = $new->count();

        return $n === 0 ? [] : [$this->line('today', $n.($n === 1 ? ' new incident report' : ' new incident reports'), $branches, 'Open',
            $new->every(fn (\stdClass $r): bool => $r->category === 'patient_care') ? '/hr/incidents?tab=clinical' : '/hr/incidents?tab=open')];
    }

    /** @return list<Line> also read by My day */
    public function applications(User $actor): array
    {
        $new = DB::table('hr_job_applications')->where('organisation_id', $actor->organisation_id)->where('status', 'new')->whereNull('purged_at')->orderBy('stage_entered_at')->get();
        $n = $new->count();
        if ($n === 0) {
            return [];
        }
        $by = $new->map(fn (\stdClass $a): ?string => $this->deadlines->deadlines($a)['remind'] ?? null)->filter()->min();

        return [$this->line('week', $n.($n === 1 ? ' new job application' : ' new job applications'), $by === null ? 'Not answered yet' : 'Answer by '.$this->date((string) $by),
            'Open', '/hr/applications')];
    }

    /** @return list<Line> */
    private function payroll(User $actor): array
    {
        $next = ['draft' => 'Next: send it for approval', 'sent' => 'Next: the HR Manager or the Director approves it', 'approved' => 'Next: lock the run'];

        $runs = DB::table('hr_payroll_runs')->where('organisation_id', $actor->organisation_id)->where('status', '<>', 'locked')->orderBy('month')->orderBy('id')
            ->get(['public_id', 'month', 'kind', 'status', 'group_name'])->all();

        return array_values(array_map(fn (\stdClass $r): array => $this->line('week', ($r->kind === 'adjustment' ? 'Payroll adjustment for ' : 'Payroll for ').CarbonImmutable::parse((string) $r->month)->format('F Y'),
            $next[$r->status].' · '.$r->group_name, 'Open Payroll', '/hr/payroll/runs/'.$r->public_id), $runs));
    }

    /** @return list<Line> */
    private function letters(User $actor): array
    {
        $ids = DB::table('hr_letters')->where('organisation_id', $actor->organisation_id)->whereNull('voided_at')->whereNull('given_on')->pluck('worker_id');
        // LettersPageService: a letter to someone the viewer may not manage is not listed, so it is not counted either.
        $workers = Worker::query()->with('user.roles')->whereIn('id', $ids->unique()->all())->get()
            ->filter(fn (Worker $w): bool => $w->user === null || $this->letters->refusalFor($actor, $w->user) === null)->keyBy('id');
        $n = $ids->filter(fn ($id): bool => $workers->has($id))->count();

        return $n === 0 ? [] : [$this->line('week', $n.($n === 1 ? ' letter not given yet' : ' letters not given yet'),
            $workers->map(fn (Worker $w): string => $w->name())->sort()->implode(', '), 'Open Letters', '/hr/letters?tab=issued')];
    }

    /** @return list<Line> contracts about to end and onboarding lists not finished */
    private function people(User $actor, CarbonImmutable $day): array
    {
        $periods = EmploymentPeriod::query()->where('organisation_id', $actor->organisation_id)->whereDate('starts_on', '<=', $day->toDateString())
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $day->toDateString()))->orderBy('ends_on')->orderBy('starts_on')->get();
        $workers = Worker::query()->with('user')->whereIn('id', $periods->pluck('worker_id')->unique()->all())->get()->keyBy('id');
        // A later period already entered means the contract was renewed.
        $renewed = EmploymentPeriod::query()->where('organisation_id', $actor->organisation_id)->whereDate('starts_on', '>', $day->toDateString())->pluck('worker_id')->flip();
        $continued = EmploymentPeriod::query()->where('organisation_id', $actor->organisation_id)->whereDate('ends_on', '<', $day->toDateString())
            ->whereDate('ends_on', '>=', $day->subDays(self::ONBOARDING_DAYS + 1)->toDateString())->get(['id', 'worker_id', 'ends_on']);
        $items = DB::table('hr_checklist_items')->where('organisation_id', $actor->organisation_id)->where('list', 'onboarding')->where('is_active', true)->pluck('id');
        $ticked = DB::table('hr_checklist_ticks')->whereIn('period_id', $periods->pluck('id')->all())->whereIn('item_id', $items->all())
            ->groupBy('period_id')->selectRaw('period_id, count(*) as n')->pluck('n', 'period_id');
        $lines = [];
        foreach ($periods as $period) {
            $worker = $workers->get($period->worker_id);
            if (! $worker instanceof Worker) {
                continue;
            }
            $file = '/hr/records/'.$worker->public_id;
            $manages = $actor->can(RecordPermissions::MANAGE) && $this->records->refusal($actor, $worker->user_id) === null;
            $probation = StaffFileOverview::probation($period, $day);
            if ($probation !== null && $probation['soon']) {
                $lines[] = $this->line('week', $worker->name().': '.lcfirst(StaffFileOverview::probationWords($probation['daysLeft'])),
                    ($probation['daysLeft'] < 0 ? 'Ended ' : 'Ends ').$this->date($probation['endsOn']), ...($manages
                        ? ['Confirm staff', $file.'?tab=employment&confirm=1'] : ['Open file', $file.'?tab=employment']));
            }
            if ($period->end_reason === 'contract_ended' && $period->ends_on !== null && ! $renewed->has($period->worker_id) && $period->ends_on->lessThanOrEqualTo($day->addDays(self::CONTRACT_DAYS))) {
                $left = (int) $day->diffInDays($period->ends_on);
                $lines[] = $this->line('week', $worker->name().': contract ends '.($left === 0 ? 'today' : ($left === 1 ? 'tomorrow' : "in {$left} days")),
                    'Ends '.$this->date($period->ends_on->toDateString()), ...($manages
                        ? ['Renew contract', $file.'?tab=employment&renew=1'] : ['Open file', $file.'?tab=employment']));
            }
            $done = (int) ($ticked[$period->id] ?? 0);
            // A renewed contract carries on from the day before: the person is not new.
            if (! $continued->contains(fn (EmploymentPeriod $p): bool => $p->worker_id === $period->worker_id && $p->ends_on?->addDay()->equalTo($period->starts_on) === true) && $done < $items->count() && $period->starts_on->greaterThanOrEqualTo($day->subDays(self::ONBOARDING_DAYS))) {
                $lines[] = $this->line('week', $worker->name().': onboarding not finished', $done.' of '.$items->count().' done · started '.$this->date($period->starts_on->toDateString()),
                    'Open checklist', $file.'?tab=checklist');
            }
        }

        return $lines;
    }

    /** @return list<Line> */
    private function credentials(User $actor, string $today): array
    {
        $permits = array_map(fn (array $p): array => $this->line($p['expired'] ? 'week' : 'soon', $p['name'].': work permit', $p['words'].' · '.$this->date($p['expiresOn']),
            'Open file', '/hr/records/'.$p['workerId']), WorkPermits::due((int) $actor->organisation_id, $today));
        $others = array_map(fn (array $c): array => $this->line($c['expired'] ? 'week' : 'soon', $c['name'].': '.$c['type'].($c['expired'] ? ' expired' : ' expiring'),
            $c['words'].' · '.$this->date($c['expiresOn']), 'Open', '/hr/credentials?tab=register'), WorkPermits::due((int) $actor->organisation_id, $today, permits: false));

        return [...$permits, ...$others];
    }

    /** @return list<Line> courses in the next month, and past ones whose attendance is not recorded */
    private function training(User $actor, CarbonImmutable $day): array
    {
        $courses = DB::table('hr_trainings as t')->join('hr_training_participants as p', 'p.training_id', '=', 't.id')->where('t.organisation_id', $actor->organisation_id)
            ->whereNull('t.cancelled_at')->where('p.status', 'registered')->where('t.held_on', '<=', $day->addDays(30)->toDateString())->groupBy('t.id', 't.title', 't.held_on')->orderBy('t.held_on')
            ->selectRaw('t.title, t.held_on, count(*) as n')->get()->all();

        return array_values(array_map(fn (\stdClass $t): array => (string) $t->held_on > $day->toDateString()
                ? $this->line('soon', (string) $t->title, $this->date((string) $t->held_on).' · '.$t->n.' registered', 'Open', '/hr/training')
                : $this->line('week', 'Record attendance: '.$t->title, $this->date((string) $t->held_on).' · '.$t->n.' to record', 'Open', '/hr/training'), $courses));
    }

    /** @return list<Line> */
    private function appraisals(User $actor): array
    {
        $cycles = DB::table('hr_appraisals as a')->join('hr_appraisal_cycles as c', 'c.id', '=', 'a.cycle_id')->where('a.organisation_id', $actor->organisation_id)
            ->where('c.status', 'open')->where('a.status', 'draft')->groupBy('c.public_id', 'c.name', 'c.period_end')->orderBy('c.period_end')
            ->selectRaw('c.public_id, c.name, count(*) as n')->get()->all();

        return array_values(array_map(fn (\stdClass $c): array => $this->line('soon', $c->n.((int) $c->n === 1 ? ' appraisal not sent yet' : ' appraisals not sent yet'), (string) $c->name,
            'Open', '/hr/appraisals?tab=cycles&cycle='.$c->public_id), $cycles));
    }

    /**
     * @param  'today'|'week'|'soon'  $when
     * @return list<Line>
     */
    private function counted(int $n, string $when, string $one, string $many, string $details, string $href): array
    {
        return $n === 0 ? [] : [$this->line($when, $n.($n === 1 ? $one : $many), $details, 'Open', $href)];
    }

    private function date(string $day): string
    {
        return CarbonImmutable::parse($day)->format('j M Y');
    }

    /**
     * @param  'today'|'week'|'soon'  $when
     * @return Line
     */
    private function line(string $when, string $what, string $details, string $action, string $href): array
    {
        return ['when' => $when, 'what' => $what, 'details' => $details, 'action' => $action, 'href' => $href];
    }
}
