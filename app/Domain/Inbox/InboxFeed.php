<?php

namespace App\Domain\Inbox;

use App\Domain\Approvals\ApprovalInbox;
use App\Domain\Approvals\ApprovalSource;
use App\Domain\HR\Attendance\ClockPermissions;
use App\Domain\HR\Attendance\Models\ClockSession;
use App\Domain\HR\Attendance\Services\AttendanceSettingsService;
use App\Domain\HR\Attendance\Services\AttendanceSupport;
use App\Domain\HR\Claims\ClaimPermissions;
use App\Domain\HR\Credentials\Services\CredentialsPageService;
use App\Domain\HR\Leave\LeavePermissions;
use App\Domain\HR\Memos\MemoPermissions;
use App\Domain\HR\Memos\Services\MemosToRead;
use App\Domain\HR\Payroll\PayrollPermissions;
use App\Domain\HR\Records\RecordPermissions;
use App\Domain\HR\Roster\Models\RosterShift;
use App\Domain\HR\Roster\RosterPermissions;
use App\Domain\HR\Sops\Services\SopsToRead;
use App\Domain\HR\Sops\SopPermissions;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The Inbox (owner, 29 Dec 2026): one list for the whole system of what waits for this person ("Needs you", the number on
 * the button) and what the system told them lately ("Earlier"). Worked out from the records themselves each time it is
 * read: nothing is stored, sent or decided here, and a line goes away once its job is done. Only the person's own things,
 * plus two counts for people who already hold the permission (approvals waiting, who has not clocked in). A line never
 * carries an amount, a reason, or what a letter is about.
 *
 * @phpstan-type Line array{key: string, icon: string, title: string, detail: string, at: string|null, sort: int, action: array<string, mixed>|null}
 */
final class InboxFeed
{
    public const DAYS = 30;

    public const EARLIER_LIMIT = 15;

    private string $zone = 'UTC';

    public function __construct(private ClockReminders $clock, private MemosToRead $memos, private SopsToRead $sops, private CredentialsPageService $credentials,
        private ApprovalInbox $approvals, private AttendanceSettingsService $settings) {}

    /** @return array{needs: list<Line>, earlier: list<Line>, shift: array<string, string>|null} */
    public function for(User $actor): array
    {
        $now = CarbonImmutable::now('UTC');
        $this->zone = $this->settings->today((int) $actor->organisation_id)->getTimezone()->getName();
        $since = $now->subDays(self::DAYS);
        $shift = $actor->can(ClockPermissions::CLOCK_OWN) ? $this->clock->toClockIn($actor, $now) : null;
        $credentials = $this->credentialLines($actor);
        $needs = [
            ...($shift === null ? [] : [$this->shiftLine($shift, $now)]),
            ...($actor->can(ClockPermissions::CLOCK_OWN) ? $this->missingClockOuts($actor) : []),
            ...($actor->can(ClockPermissions::REVIEW) ? $this->notClockedIn($actor, $now) : []),
            ...$this->approvalsWaiting($actor),
            ...array_map(fn (\stdClass $m): array => $this->line('memo-'.$m->public_id, 'memo', (string) $m->title, 'Memo from HR', $m->published_at,
                ['kind' => 'memo', 'label' => 'Read', 'id' => (string) $m->public_id, 'hasPdf' => $m->pdf_path !== null]), $this->memos->waiting($actor)->all()),
            ...array_map(fn (\stdClass $v): array => $this->line('sop-'.$v->public_id, 'sop', (string) $v->title, 'SOP, version '.$v->version, $v->created_at,
                ['kind' => 'sop', 'label' => 'Read', 'id' => (string) $v->public_id]), $this->sops->waiting($actor)->all()),
            ...$this->letters($actor, false, $since),
            ...array_filter($credentials, fn (array $l): bool => $l['icon'] === 'expired'),
        ];
        $earlier = [
            ...($actor->can(ClockPermissions::CLOCK_OWN) ? $this->clocked($actor, $now) : []),
            ...($actor->can(LeavePermissions::REQUEST_OWN) ? $this->leave($actor, $since) : []),
            ...($actor->can(ClaimPermissions::SUBMIT_OWN) ? $this->claims($actor, $since) : []),
            ...($actor->can(ClockPermissions::CLOCK_OWN) ? $this->overtime($actor, $since) : []),
            ...($actor->can(RosterPermissions::VIEW_OWN) ? $this->rosters($actor, $since) : []),
            ...($actor->can(PayrollPermissions::PAYSLIPS_OWN) ? [...$this->payslips($actor, $since), ...$this->eaForms($actor, $since)] : []),
            ...$this->read($actor, $since),
            ...$this->letters($actor, true, $since),
        ];
        usort($earlier, fn (array $a, array $b): int => $b['sort'] <=> $a['sort']);
        // A credential that will expire has no day it was sent: it stays on top of the list until it is renewed.
        $soon = array_filter($credentials, fn (array $l): bool => $l['icon'] !== 'expired');

        return ['needs' => $needs, 'earlier' => array_slice([...array_values($soon), ...$earlier], 0, self::EARLIER_LIMIT),
            'shift' => $shift === null ? null : ['id' => (string) $shift->public_id, 'title' => $this->shiftTitle($shift, $now), 'detail' => $this->shiftHours($shift)]];
    }

    /** @return Line */
    private function shiftLine(RosterShift $shift, CarbonImmutable $now): array
    {
        return $this->line('shift-'.$shift->public_id, 'clock', $this->shiftTitle($shift, $now), 'You have not clocked in. '.$this->shiftHours($shift), null, ['kind' => 'clock', 'label' => 'Clock in']);
    }

    private function shiftTitle(RosterShift $shift, CarbonImmutable $now): string
    {
        $minutes = (int) ceil(($shift->starts_at->getTimestamp() - $now->getTimestamp()) / 60);

        return match (true) {
            $minutes < 1 => 'Your shift started at '.AttendanceSupport::time($shift->starts_at, $shift->timezone),
            $minutes === 1 => 'Your shift starts in 1 minute',
            default => "Your shift starts in {$minutes} minutes",
        };
    }

    private function shiftHours(RosterShift $shift): string
    {
        return AttendanceSupport::time($shift->starts_at, $shift->timezone).' to '.AttendanceSupport::time($shift->ends_at, $shift->timezone).', '.$this->branch($shift->branch_id);
    }

    /** @return list<Line> */
    private function missingClockOuts(User $actor): array
    {
        return array_map(function (array $row): array {
            // Still open today: the clock-out button closes it. Older ones need a correction (ClockService).
            $press = $row['session']['status'] === 'open' && $row['date'] === CarbonImmutable::now($this->zone)->toDateString();

            return $this->line('out-'.$row['session']['publicId'], 'clock', 'You have not clocked out', $row['dateLabel'].', clocked in '.$row['session']['in'].', '.$row['session']['branch'], null,
                $press ? ['kind' => 'clock', 'label' => 'Clock out'] : ['kind' => 'link', 'label' => 'Fix', 'href' => '/hr/attendance?tab=my']);
        }, $this->clock->missingClockOuts($actor));
    }

    /** @return list<Line> */
    private function notClockedIn(User $actor, CarbonImmutable $now): array
    {
        $late = $this->clock->lateStarters((int) $actor->organisation_id, $now)->reject(fn (RosterShift $s): bool => $s->staff_user_id === $actor->id);
        if ($late->isEmpty()) {
            return [];
        }
        $n = $late->count();
        $where = $late->countBy('branch_id')->map(fn (int $count, int|string $id): string => $this->branch((int) $id).' '.$count)->implode(', ');

        return [$this->line('late', 'people', $n === 1 ? '1 person has not clocked in' : "{$n} people have not clocked in", $where, null, ['kind' => 'link', 'label' => 'Open', 'href' => '/hr/attendance?tab=review'])];
    }

    /** @return list<Line> */
    private function approvalsWaiting(User $actor): array
    {
        $summary = $this->approvals->summary($actor);
        $areas = array_filter($summary['areas'], fn (array $a): bool => $a['kind'] === ApprovalSource::APPROVAL);
        $n = array_sum(array_column($areas, 'count'));

        return ! $summary['showNumber'] || $n === 0 ? [] : [$this->line('approvals', 'approve', $n === 1 ? '1 request waits for your approval' : "{$n} requests wait for your approval",
            implode(', ', array_map(fn (array $a): string => $a['area'].' '.$a['count'], $areas)), null, ['kind' => 'link', 'label' => 'Open', 'href' => '/approvals'])];
    }

    /** @return list<Line> the person's own letters; the line never says what a letter is about */
    private function letters(User $actor, bool $opened, CarbonImmutable $since): array
    {
        if (! $actor->can(RecordPermissions::VIEW_OWN)) {
            return [];
        }
        $own = fn ($q) => $q->from('hr_letter_opens as o')->whereColumn('o.letter_id', 'l.id')->where('o.opened_by_user_id', $actor->id);

        return array_values(DB::table('hr_letters as l')->join('hr_workers as w', 'w.id', '=', 'l.worker_id')->where('l.organisation_id', $actor->organisation_id)->where('w.user_id', $actor->id)
            ->whereNull('l.voided_at')->when($opened, fn ($q) => $q->whereExists($own)->where('l.issued_at', '>=', $since), fn ($q) => $q->whereNotExists($own))
            ->orderByDesc('l.issued_at')->limit(self::EARLIER_LIMIT)->get(['l.public_id', 'l.reference', 'l.issued_at'])
            ->map(fn (\stdClass $l): array => $this->line('letter-'.$l->public_id, 'letter', 'Letter from HR', (string) $l->reference, $l->issued_at,
                ['kind' => 'link', 'label' => $opened ? null : 'Read', 'href' => '/hr/letters/'.$l->public_id]))->all());
    }

    /** @return list<Line> memos and SOPs already read */
    private function read(User $actor, CarbonImmutable $since): array
    {
        $memos = ! $actor->can(MemoPermissions::READ_OWN) ? collect() : DB::table('hr_memo_acknowledgements as a')->join('hr_memos as m', 'm.id', '=', 'a.memo_id')->where('a.user_id', $actor->id)
            ->where('a.created_at', '>=', $since)->whereNull('m.withdrawn_at')->orderByDesc('a.created_at')->limit(self::EARLIER_LIMIT)->get(['m.public_id', 'm.title', 'a.created_at']);
        $sops = ! $actor->can(SopPermissions::ACKNOWLEDGE_OWN) ? collect() : DB::table('hr_sop_acknowledgements as a')->join('hr_sop_versions as v', 'v.id', '=', 'a.sop_version_id')->where('a.user_id', $actor->id)
            ->where('a.created_at', '>=', $since)->orderByDesc('a.created_at')->limit(self::EARLIER_LIMIT)->get(['v.public_id', 'v.title', 'a.created_at']);

        return [
            ...array_map(fn (\stdClass $m): array => $this->line('memo-'.$m->public_id, 'memo', (string) $m->title, 'Memo, read', $m->created_at, $this->to('/hr/memos?tab=my')), array_values($memos->all())),
            ...array_map(fn (\stdClass $v): array => $this->line('sop-'.$v->public_id, 'sop', (string) $v->title, 'SOP, read', $v->created_at, $this->to('/hr/sops?tab=my')), array_values($sops->all())),
        ];
    }

    /** @return list<Line> today's and yesterday's own clock-ins and clock-outs */
    private function clocked(User $actor, CarbonImmutable $now): array
    {
        $lines = [];
        foreach (ClockSession::query()->where('user_id', $actor->id)->where('clock_in_at', '>=', $now->subDays(2))->orderByDesc('clock_in_at')->limit(6)->get() as $s) {
            foreach (['in' => $s->clock_in_at, 'out' => $s->clock_out_at] as $way => $at) {
                if ($at !== null) {
                    $lines[] = $this->line("clock-{$way}-{$s->public_id}", 'clock', "You clocked {$way} at ".AttendanceSupport::time($at, $s->timezone), $this->branch($s->branch_id), $at, $this->to('/hr/attendance?tab=my'));
                }
            }
        }

        return $lines;
    }

    /** @return list<Line> */
    private function leave(User $actor, CarbonImmutable $since): array
    {
        return array_values(DB::table('hr_leave_requests as r')->join('hr_leave_types as t', 't.id', '=', 'r.leave_type_id')->where('r.user_id', $actor->id)->whereIn('r.status', ['approved', 'rejected'])
            ->where('r.decided_at', '>=', $since)->orderByDesc('r.decided_at')->limit(self::EARLIER_LIMIT)->get(['r.public_id', 'r.status', 'r.decided_at', 'r.start_date', 'r.end_date', 't.name'])
            ->map(fn (\stdClass $r): array => $this->line('leave-'.$r->public_id, 'leave', $r->name.' '.$r->status, self::range((string) $r->start_date, (string) $r->end_date), $r->decided_at, $this->to('/hr/leave?tab=my')))->all());
    }

    /** @return list<Line> */
    private function claims(User $actor, CarbonImmutable $since): array
    {
        $claims = DB::table('hr_staff_claims')->where('claimant_user_id', $actor->id)->whereIn('status', ['approved', 'rejected', 'paid'])->where('updated_at', '>=', $since)
            ->orderByDesc('updated_at')->limit(self::EARLIER_LIMIT)->get(['public_id', 'number', 'status', 'updated_at']);

        return array_values($claims->map(fn (\stdClass $c): array => $this->line('claim-'.$c->public_id, 'pay', 'Claim '.$c->number.' '.$c->status, '', $c->updated_at, $this->to('/hr/claims?tab=my')))->all());
    }

    /** @return list<Line> */
    private function overtime(User $actor, CarbonImmutable $since): array
    {
        return array_values(DB::table('hr_overtime_requests')->where('user_id', $actor->id)->whereIn('status', ['approved', 'rejected'])->where('decided_at', '>=', $since)->orderByDesc('decided_at')
            ->limit(self::EARLIER_LIMIT)->get(['public_id', 'status', 'local_date', 'decided_at'])
            ->map(fn (\stdClass $o): array => $this->line('overtime-'.$o->public_id, 'clock', 'Overtime '.$o->status, CarbonImmutable::parse((string) $o->local_date)->format('D j M Y'), $o->decided_at, $this->to('/hr/attendance?tab=my')))->all());
    }

    /** @return list<Line> one line per approved week: ready, or changed when the person's own shifts differ from the week it replaced */
    private function rosters(User $actor, CarbonImmutable $since): array
    {
        $versions = DB::table('hr_roster_versions as v')->join('hr_roster_weeks as w', 'w.id', '=', 'v.roster_week_id')->where('v.organisation_id', $actor->organisation_id)->whereIn('v.status', ['approved', 'superseded'])
            ->where('v.decided_at', '>=', $since)->whereNotNull('v.decided_at')->orderByDesc('v.version_number')->get(['v.id', 'v.public_id', 'v.roster_week_id', 'v.branch_id', 'v.status', 'v.decided_at', 'w.week_start']);
        $shifts = DB::table('hr_roster_shifts')->where('staff_user_id', $actor->id)->whereIn('roster_version_id', $versions->pluck('id')->all())->orderBy('starts_at')->get(['roster_version_id', 'starts_at', 'ends_at', 'session_type'])
            ->groupBy('roster_version_id')->map(fn ($rows): string => $rows->map(fn (\stdClass $s): string => "{$s->starts_at}|{$s->ends_at}|{$s->session_type}")->implode(';'));
        $lines = [];
        foreach ($versions->groupBy('roster_week_id') as $week) {
            $current = $week->first();
            if ($current->status !== 'approved') {
                continue;
            }
            $mine = $shifts->get($current->id, '');
            $changed = false;
            foreach ($week->slice(1) as $older) {
                if ($shifts->get($older->id, '') !== $mine) {
                    $changed = true;
                    break;
                }
                $current = $older; // same shifts for this person: they were told when that version came out
            }
            if ($mine === '' && ! $changed) {
                continue;
            }
            $start = CarbonImmutable::parse((string) $current->week_start);
            $lines[] = $this->line('roster-'.$current->public_id, 'roster', $changed ? 'Your roster changed' : 'Your roster is ready',
                self::range($start->toDateString(), $start->addDays(6)->toDateString()).', '.$this->branch((int) $current->branch_id), $current->decided_at, $this->to('/hr/roster?tab=my'));
        }

        return $lines;
    }

    /** @return list<Line> */
    private function payslips(User $actor, CarbonImmutable $since): array
    {
        return array_values(DB::table('hr_payslips as p')->join('hr_payroll_runs as r', 'r.id', '=', 'p.run_id')->where('p.user_id', $actor->id)->where('p.created_at', '>=', $since)->orderByDesc('p.created_at')
            ->limit(self::EARLIER_LIMIT)->get(['p.public_id', 'p.created_at', 'r.month'])
            ->map(fn (\stdClass $p): array => $this->line('payslip-'.$p->public_id, 'pay', CarbonImmutable::parse((string) $p->month)->format('F').' payslip is ready', '', $p->created_at, $this->to('/hr/records?tab=payslips')))->all());
    }

    /** @return list<Line> */
    private function eaForms(User $actor, CarbonImmutable $since): array
    {
        return array_values(DB::table('hr_ea_forms')->where('user_id', $actor->id)->where('issued_at', '>=', $since)->orderByDesc('issued_at')->limit(self::EARLIER_LIMIT)->get(['public_id', 'year', 'issued_at'])
            ->map(fn (\stdClass $f): array => $this->line('ea-'.$f->public_id, 'pay', "EA form {$f->year} is ready", 'For your income tax', $f->issued_at, $this->to('/hr/records?tab=payslips')))->all());
    }

    /** @return list<Line> */
    private function credentialLines(User $actor): array
    {
        return array_map(fn (array $c): array => $this->line('credential-'.md5($c['name']), $c['expired'] ? 'expired' : 'credential', $c['name'], $c['words'], null,
            ['kind' => 'link', 'label' => $c['expired'] ? 'Open' : null, 'href' => '/hr/credentials?tab=my']), $this->credentials->dueSoon($actor));
    }

    /** @return array{kind: string, label: null, href: string} the whole line opens the page; no button */
    private function to(string $href): array
    {
        return ['kind' => 'link', 'label' => null, 'href' => $href];
    }

    /**
     * @param  array<string, mixed>|null  $action
     * @return Line
     */
    private function line(string $key, string $icon, string $title, string $detail, mixed $at, ?array $action): array
    {
        $time = $at === null ? null : CarbonImmutable::parse((string) $at, 'UTC')->setTimezone($this->zone);

        return ['key' => $key, 'icon' => $icon, 'title' => $title, 'detail' => $detail, 'action' => $action, 'sort' => $time?->getTimestamp() ?? 0,
            'at' => $time === null ? null : ($time->isToday() ? $time->format('g:i A') : $time->format('j M'))];
    }

    /** @var array<int, string> */
    private array $branches = [];

    private function branch(int $id): string
    {
        return $this->branches[$id] ??= (string) DB::table('branches')->where('id', $id)->value('name');
    }

    /** "18 – 19 Jan 2027", "30 Dec 2026 – 2 Jan 2027" */
    private static function range(string $from, string $to): string
    {
        [$a, $b] = [CarbonImmutable::parse($from), CarbonImmutable::parse($to)];
        if ($a->isSameDay($b)) {
            return $b->format('j M Y');
        }

        return $a->format($a->isSameMonth($b) ? 'j' : ($a->year === $b->year ? 'j M' : 'j M Y')).' – '.$b->format('j M Y');
    }
}
