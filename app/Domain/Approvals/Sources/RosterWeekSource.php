<?php

namespace App\Domain\Approvals\Sources;

use App\Domain\Approvals\ApprovalRequest;
use App\Domain\HR\Roster\RosterPermissions;
use App\Domain\HR\Roster\Services\RosterService;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** A branch's week sent for approval, when this person may decide it (never one they sent; an HR Manager never one with their own shift). */
final class RosterWeekSource extends WaitingRowsSource
{
    public function key(): string
    {
        return 'hr_roster';
    }

    public function label(): string
    {
        return 'Rosters to approve';
    }

    public function area(): string
    {
        return 'HR';
    }

    public function permissions(): array
    {
        return [RosterPermissions::APPROVE];
    }

    public function branchScoped(): bool
    {
        return false;
    }

    public function route(): string
    {
        return 'hr.roster.index';
    }

    protected function since(): string
    {
        return 'v.submitted_at';
    }

    /** RosterRules::decideRefusal() as one query. */
    protected function waiting(User $actor, ?Branch $branch): Builder
    {
        return DB::table('hr_roster_versions as v')->where('v.organisation_id', $actor->organisation_id)->where('v.status', 'submitted')
            ->when($actor->hasRole('hr_manager'),
                fn (Builder $q) => $q->whereNotExists(fn (Builder $own) => $own->selectRaw('1')->from('hr_roster_shifts as s')->whereColumn('s.roster_version_id', 'v.id')->where('s.staff_user_id', $actor->id)),
                fn (Builder $q) => $q->where('v.submitted_by_user_id', '<>', $actor->id));
    }

    public function requests(User $actor, ?Branch $branch): array
    {
        $rows = $this->waiting($actor, $branch)->join('hr_roster_weeks as w', 'w.id', '=', 'v.roster_week_id')->join('branches as b', 'b.id', '=', 'v.branch_id')->orderBy('v.submitted_at')->orderBy('v.id')
            ->select(['v.public_id', 'v.branch_id', 'v.submitted_by_user_id', 'v.submitted_at', 'v.lock_version', 'w.week_start', 'b.name as branch'])
            ->selectSub(DB::table('hr_roster_shifts as s')->whereColumn('s.roster_version_id', 'v.id')->selectRaw('count(*)'), 'shifts')
            ->selectSub(DB::table('hr_roster_shifts as s')->whereColumn('s.roster_version_id', 'v.id')->selectRaw('count(distinct s.staff_user_id)'), 'staff')->get();
        $name = self::people($actor, $rows->pluck('submitted_by_user_id'));

        return array_values($rows->map(function (\stdClass $r) use ($name): ApprovalRequest {
            $start = CarbonImmutable::parse((string) $r->week_start);
            $week = $start->format('j M').' to '.$start->addDays(6)->format('j M Y');
            $body = ['expected_version_lock' => (int) $r->lock_version];

            return new ApprovalRequest('roster-'.$r->public_id, 'Roster', 'HR', (string) $r->branch, 'Week of '.$week, (string) $r->branch, self::at($r->submitted_at), $week,
                [['Week', $week], ['Staff', self::counted((int) $r->staff, 'person')], ['Shifts', (string) $r->shifts], ['Prepared by', $name($r->submitted_by_user_id)]],
                ['label' => 'Roster', 'href' => route('hr.roster.index', ['tab' => 'planner', 'branch' => $r->branch_id, 'week' => $start->toDateString()], false)],
                self::send('Approve', route('hr.roster.approve', $r->public_id, false), $body),
                self::send('Send back', route('hr.roster.return', $r->public_id, false), $body, [self::choice(RosterService::RETURN_REASONS)]));
        })->all());
    }
}
