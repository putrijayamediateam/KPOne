<?php

namespace App\Domain\HR\Leave\Services;

use App\Domain\HR\Leave\Models\LeaveRequest;
use App\Domain\HR\Roster\Models\RosterShift;
use App\Domain\HR\Roster\Models\RosterVersion;
use App\Domain\HR\Roster\RosterPermissions;
use App\Domain\HR\Roster\Services\CoverSuggestions;
use App\Domain\HR\Roster\Services\RosterRules;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The cover behind one leave request (owner, 28 Dec 2026, prototype Ideas 23 and 29): for each day, how many people of the
 * same role are on the approved roster at that branch, how many are away, and how many are left if this leave is approved.
 * A person who plans the roster also sees who is free for the shifts this person would miss. Read only; the reason and
 * the leave type never leave this service.
 */
final class LeaveCoverService
{
    private const MAX_DAYS = 14;

    public function __construct(private RosterRules $rules, private CoverSuggestions $suggestions) {}

    /** @return array{branchId: int, days: list<array<string, mixed>>, cover: list<array<string, mixed>>} */
    public function for(User $actor, string $publicId): array
    {
        $request = LeaveRequest::query()->with('person.roles')->where('organisation_id', $actor->organisation_id)->where('public_id', $publicId)
            ->where('user_id', '<>', $actor->id)->whereIn('status', ['pending', 'approved'])->firstOrFail();
        $branch = Branch::query()->where('organisation_id', $actor->organisation_id)->findOrFail($request->branch_id);
        $zone = $branch->timezone;
        $first = CarbonImmutable::parse($request->start_date->toDateString(), $zone)->startOfDay();
        $last = CarbonImmutable::parse($request->end_date->toDateString(), $zone)->startOfDay()->min($first->addDays(self::MAX_DAYS - 1));
        $role = collect(array_keys(RosterRules::ROLE_LABELS))->first(fn (string $r): bool => $request->person->roles->contains('name', $r));
        $colleagues = $role === null ? collect() : User::query()->where('organisation_id', $actor->organisation_id)->where('id', '<>', $request->user_id)
            ->whereHas('roles', fn ($q) => $q->where('name', $role))->pluck('id');

        $versions = RosterVersion::query()->with('week')->where('branch_id', $branch->id)->where('status', 'approved')
            ->whereHas('week', fn ($q) => $q->whereDate('week_start', '>', $first->subDays(7)->toDateString())->whereDate('week_start', '<=', $last->toDateString()))->get();
        $shifts = RosterShift::query()->whereIn('roster_version_id', $versions->pluck('id'))
            ->where('starts_at', '>=', $first->utc())->where('starts_at', '<', $last->addDay()->utc())->orderBy('starts_at')->get()
            ->reject(fn (RosterShift $s): bool => RosterRules::isOnCall($s->session_type));
        $away = LeaveRequest::query()->where('branch_id', $branch->id)->where('status', 'approved')->whereIn('user_id', $colleagues)
            ->whereDate('start_date', '<=', $last->toDateString())->whereDate('end_date', '>=', $first->toDateString())->get(['user_id', 'start_date', 'end_date']);

        $days = [];
        for ($d = $first; $d->lessThanOrEqualTo($last); $d = $d->addDay()) {
            $date = $d->toDateString();
            $working = $shifts->filter(fn (RosterShift $s): bool => $s->starts_at->setTimezone($zone)->toDateString() === $date)->pluck('staff_user_id')->intersect($colleagues)->unique();
            $off = $away->filter(fn (LeaveRequest $l): bool => $l->start_date->toDateString() <= $date && $l->end_date->toDateString() >= $date)->pluck('user_id')->unique();
            $days[] = ['date' => $date, 'label' => $d->format('D j M'), 'hasRoster' => $this->versionFor($versions, $date) !== null,
                'sameRole' => $working->count() + (int) $shifts->contains(fn (RosterShift $s): bool => $s->staff_user_id === $request->user_id && $s->starts_at->setTimezone($zone)->toDateString() === $date), 'sameRoleAway' => $off->count(), 'left' => $working->diff($off)->count()];
        }

        return ['branchId' => $branch->id, 'days' => $days, 'cover' => isset(RosterRules::STAFFING_ROLES[$role]) && $actor->can(RosterPermissions::MANAGE)
            ? $this->cover($actor, $branch, (string) $role, $versions, $shifts->where('staff_user_id', $request->user_id)) : []];
    }

    /**
     * @param  Collection<int, RosterVersion>  $versions
     * @param  Collection<int, RosterShift>  $missed
     * @return list<array<string, mixed>>
     */
    private function cover(User $actor, Branch $branch, string $role, Collection $versions, Collection $missed): array
    {
        $out = [];
        foreach ($missed->groupBy('roster_version_id') as $versionId => $shifts) {
            $version = $versions->firstWhere('id', $versionId);
            $gaps = array_values($shifts->map(fn (RosterShift $s): array => ['date' => $s->starts_at->setTimezone($branch->timezone)->toDateString(), 'session' => $s->session_type, 'role' => $role,
                'count' => 0, 'minimum' => 1, 'shift' => $s])->all());
            array_push($out, ...$this->suggestions->forWeek($actor, $branch, $this->rules->weekStart($branch, $version->week->week_start->toDateString()), $version, $gaps, collect(), collect()));
        }

        return $out;
    }

    /** @param  Collection<int, RosterVersion>  $versions */
    private function versionFor(Collection $versions, string $date): ?RosterVersion
    {
        return $versions->first(fn (RosterVersion $v): bool => $v->week->week_start->toDateString() <= $date
            && CarbonImmutable::parse($v->week->week_start->toDateString())->addDays(6)->toDateString() >= $date);
    }
}
