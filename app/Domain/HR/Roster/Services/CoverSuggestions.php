<?php

namespace App\Domain\HR\Roster\Services;

use App\Domain\HR\Compliance\Services\ComplianceRulesService;
use App\Domain\HR\Credentials\CredentialPermissions;
use App\Domain\HR\Credentials\Services\CredentialService;
use App\Domain\HR\Credentials\Services\WorkPermits;
use App\Domain\HR\Leave\Services\LeaveCalendar;
use App\Domain\HR\OpenShifts\Services\OpenShiftService;
use App\Domain\HR\Roster\Models\RosterShift;
use App\Domain\HR\Roster\Models\RosterVersion;
use App\Domain\Identity\Models\StaffBranchAssignment;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who can cover a short day in a draft week (owner, 28 Dec 2026, prototype Idea 29). People with the missing role who are
 * assigned to the branch that day, not on approved leave and not already working that day. Under the weekly limit, with
 * no expired credential and from this branch come first, then the fewest planned hours. A suggestion only: adding a
 * person runs every normal shift check, and the week still needs approval. Read only.
 */
final class CoverSuggestions
{
    /** Start and end used when the branch has no earlier shift of that session to follow. */
    private const TIMES = ['morning' => ['08:00', '14:00'], 'afternoon' => ['14:00', '20:00'], 'evening' => ['17:00', '22:00'], 'night' => ['22:00', '08:00'],
        'full_day' => ['08:00', '17:00'], 'other' => ['08:00', '14:00']];

    private const MAX_CHOICES = 6;

    public function __construct(private RosterRules $rules, private LeaveCalendar $leave) {}

    /**
     * @param  list<array{date:string, session:string, role:string, count:int, minimum:int}>  $gaps
     * @param  Collection<int, RosterShift>  $shifts
     * @param  Collection<int, User>  $people
     * @return list<array<string, mixed>>
     */
    public function forWeek(User $actor, Branch $branch, CarbonImmutable $weekStart, RosterVersion $version, array $gaps, Collection $shifts, Collection $people): array
    {
        $today = CarbonImmutable::now($branch->timezone)->toDateString();
        $gaps = array_values(array_filter($gaps, fn (array $g): bool => $g['date'] >= $today));
        if ($gaps === []) {
            return [];
        }
        $zone = $branch->timezone;
        $weekEnd = $weekStart->addDays(6)->toDateString();
        $assignments = StaffBranchAssignment::query()->with('staffProfile')->whereDate('valid_from', '<=', $weekEnd)
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhereDate('valid_until', '>=', $weekStart->toDateString()))
            ->whereIn('staff_profile_id', StaffBranchAssignment::query()->select('staff_profile_id')->where('branch_id', $branch->id))->get()
            ->groupBy(fn (StaffBranchAssignment $a): int => (int) $a->staffProfile->user_id);
        $staff = User::query()->with('roles')->where('organisation_id', $actor->organisation_id)->where('is_active', true)
            ->whereIn('id', $assignments->keys())->whereHas('roles', fn ($q) => $q->whereIn('name', array_unique(array_column($gaps, 'role'))))
            ->orderBy('name')->get();
        $ids = $staff->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
        $branchNames = Branch::query()->where('organisation_id', $actor->organisation_id)->pluck('name', 'id');

        // Everything these people already do around the week: this draft, and the current version of every other week.
        $from = $weekStart->subDay()->utc();
        $to = $weekStart->addDays(8)->utc();
        $busy = RosterShift::query()->whereIn('staff_user_id', $ids)->where('ends_at', '>', $from)->where('starts_at', '<', $to)
            ->where(fn ($q) => $q->where('roster_version_id', $version->id)->orWhereIn('roster_version_id', RosterVersion::query()->select('id')
                ->where('organisation_id', $actor->organisation_id)->where('status', 'approved')->where('roster_week_id', '<>', $version->roster_week_id)))
            ->get()->groupBy('staff_user_id');
        $leave = $this->leave->overlapping($ids, $from, $to)->groupBy('user_id');
        $limit = ComplianceRulesService::workHours((int) $actor->organisation_id)['maxWeekMinutes'] ?? null;
        $credentials = $actor->can(CredentialPermissions::MANAGE) ? $this->credentials($actor, $ids) : null;

        $rows = [];
        foreach (collect($gaps)->groupBy(fn (array $g): string => $g['date'].'|'.$g['role']) as $group) {
            $date = $group[0]['date'];
            $role = $group[0]['role'];
            $sessions = $group->pluck('session')->all();
            // Short both morning and afternoon: one full-day shift counts for both.
            $session = in_array('morning', $sessions, true) && in_array('afternoon', $sessions, true) ? 'full_day' : $sessions[0];
            [$start, $end, $break] = $this->times($branch, $session);
            $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, $zone) ?: $weekStart;
            $startsAt = $day->setTimeFromTimeString($start);
            $endsAt = $day->setTimeFromTimeString($end);
            $endsAt = $endsAt->lessThanOrEqualTo($startsAt) ? $endsAt->addDay() : $endsAt;
            $minutes = (int) $startsAt->diffInMinutes($endsAt) - $break;

            $choices = $staff->filter(fn (User $u): bool => $u->hasRole($role))->map(function (User $u) use ($assignments, $branch, $branchNames, $busy, $leave, $date, $zone, $startsAt, $endsAt, $minutes, $limit, $credentials, $weekStart): ?array {
                $mine = $assignments->get($u->id, collect());
                $covers = fn (StaffBranchAssignment $a, string $d): bool => $a->valid_from->toDateString() <= $d && ($a->valid_until === null || $a->valid_until->toDateString() >= $d);
                foreach ($this->rules->touchedDates($branch, $startsAt->utc(), $endsAt->utc()) as $touched) {
                    if (! $mine->contains(fn (StaffBranchAssignment $a): bool => $a->branch_id === $branch->id && $covers($a, $touched))) {
                        return null;
                    }
                }
                $shifts = $busy->get($u->id, collect());
                $works = $shifts->contains(fn (RosterShift $s): bool => $s->starts_at->setTimezone($zone)->toDateString() === $date || ($s->starts_at < $endsAt && $s->ends_at > $startsAt));
                $away = $leave->get($u->id, collect())->contains(fn ($r): bool => $r->start_date->toDateString() <= $date && $r->end_date->toDateString() >= $date);
                if ($works || $away) {
                    return null;
                }
                $planned = (int) $shifts->reject(fn (RosterShift $s): bool => RosterRules::isOnCall($s->session_type))
                    ->filter(fn (RosterShift $s): bool => ($d = $s->starts_at->setTimezone($zone)->toDateString()) >= $weekStart->toDateString() && $d <= $weekStart->addDays(6)->toDateString())
                    ->sum(fn (RosterShift $s): int => max(0, (int) $s->starts_at->diffInMinutes($s->ends_at) - (int) $s->break_minutes));
                $primary = $mine->first(fn (StaffBranchAssignment $a): bool => $a->is_primary && $covers($a, $date));
                $other = $primary !== null && $primary->branch_id !== $branch->id;
                $over = $limit !== null && $planned + $minutes > $limit;
                $expired = collect($credentials['due'][$u->id] ?? [])->first(fn (array $c): bool => $c['expiresOn'] < $date);
                $label = collect(array_keys(RosterRules::ROLE_LABELS))->first(fn (string $r): bool => $u->hasRole($r));

                return ['id' => $u->id, 'name' => $u->name, 'role' => RosterRules::ROLE_LABELS[$label] ?? '', 'branch' => (string) ($branchNames[$primary->branch_id ?? $branch->id] ?? $branch->name),
                    'otherBranch' => $other, 'hours' => round($planned / 60, 1),
                    'credentials' => $credentials === null ? null : match (true) {
                        $expired !== null => $expired['type'].' ends '.$this->rules->dayLabel(CarbonImmutable::parse($expired['expiresOn'])),
                        isset($credentials['held'][$u->id]) => 'Credentials valid',
                        default => 'No credential on file',
                    },
                    'warning' => $over ? 'Over '.round($limit / 60, 1).' h' : ($expired === null ? null : $expired['type'].' ends '.$this->rules->dayLabel(CarbonImmutable::parse($expired['expiresOn']))),
                    'score' => ($over ? 4 : 0) + ($expired === null ? 0 : 2) + ($other ? 1 : 0) + $planned / 60000];
            })->filter()->sortBy('score')->take(self::MAX_CHOICES)->map(fn (array $c): array => array_diff_key($c, ['score' => true]))->values()->all();

            $onShift = $shifts->filter(fn (RosterShift $s): bool => ! RosterRules::isOnCall($s->session_type) && $s->starts_at->setTimezone($zone)->toDateString() === $date)
                ->map(fn (RosterShift $s): string => $people->get($s->staff_user_id)->name ?? 'Staff member')->unique()->values()->all();
            $rows[] = ['date' => $date, 'day' => $this->rules->dayLabel($day), 'role' => $role, 'roleLabel' => RosterRules::STAFFING_ROLES[$role][0],
                // The open-shift form has its own role list; a CA Supervisor has no entry there.
                'openShiftRole' => array_key_exists($role, OpenShiftService::ROLES) ? $role : ($role === 'ca_supervisor' ? 'ca' : 'other'),
                'missing' => (int) $group->max(fn (array $g): int => $g['minimum'] - $g['count']), 'onShift' => $onShift,
                'session' => $session, 'sessionLabel' => RosterRules::SESSIONS[$session], 'startTime' => $start, 'endTime' => $end, 'breakMinutes' => $break,
                'timeLabel' => $this->rules->timeLabel($startsAt).' to '.$this->rules->timeLabel($endsAt), 'choices' => $choices];
        }

        return $rows;
    }

    /** @return array{string, string, int} the times and break of the branch's latest shift of that session, else a default */
    private function times(Branch $branch, string $session): array
    {
        $last = RosterShift::query()->where('branch_id', $branch->id)->where('session_type', $session)->orderByDesc('starts_at')->first();
        if ($last === null) {
            return [...(self::TIMES[$session] ?? self::TIMES['other']), 0];
        }

        return [$last->starts_at->setTimezone($branch->timezone)->format('H:i'), $last->ends_at->setTimezone($branch->timezone)->format('H:i'), (int) $last->break_minutes];
    }

    /**
     * @param  list<int>  $ids
     * @return array{due: array<int, list<array{type:string, expiresOn:string}>>, held: array<int, true>}
     */
    private function credentials(User $actor, array $ids): array
    {
        $workers = DB::table('hr_workers')->whereIn('user_id', $ids)->pluck('user_id', 'public_id');
        $today = app(CredentialService::class)->today((int) $actor->organisation_id);
        $due = [];
        foreach ([true, false] as $permits) {
            foreach (WorkPermits::due((int) $actor->organisation_id, $today, permits: $permits) as $c) {
                if (isset($workers[$c['workerId']])) {
                    $due[(int) $workers[$c['workerId']]][] = ['type' => $c['type'], 'expiresOn' => $c['expiresOn']];
                }
            }
        }
        $held = DB::table('hr_credential_records as r')->join('hr_workers as w', 'w.id', '=', 'r.worker_id')->whereIn('w.user_id', $ids)->where('r.status', 'accepted')
            ->distinct()->pluck('w.user_id')->mapWithKeys(fn ($id): array => [(int) $id => true])->all();

        return ['due' => $due, 'held' => $held];
    }
}
