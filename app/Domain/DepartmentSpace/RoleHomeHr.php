<?php

namespace App\Domain\DepartmentSpace;

use App\Domain\Access\BranchAccessService;
use App\Models\User;

/**
 * Clean Look role home for the HR Manager (and anyone else who holds these permissions): "HR this week". Roster gaps, credentials due
 * and who is away today, each read from the HR page service behind its own existing permission, for the active branch only, never
 * cached. Leave, attendance and claim approvals are in "Approvals on your desk", so they are not repeated here. Counts only: no
 * name, no reason, no leave type, no credential reference.
 */
final class RoleHomeHr
{
    public function __construct(private BranchAccessService $branches, private HrSpace $hr) {}

    /**
     * @return array{branchName: string, roster: array{label: string, status: string, shortDays: int, href: string}|null, credentialsDue: array{count: int, href: string}|null, awayToday: array{count: int, href: string}|null}|null
     */
    public function for(User $actor): ?array
    {
        $branch = $this->branches->activeBranch($actor);
        if ($branch === null) {
            return null;
        }
        $roster = $this->hr->rosterWeek($actor);
        $due = $this->hr->credentialsDue($actor);
        $away = $this->hr->away($actor);
        if ($roster === null && $due === null && $away === null) {
            return null;
        }

        return [
            'branchName' => $branch->name,
            'roster' => $roster,
            'credentialsDue' => $due === null ? null : ['count' => count($due), 'href' => route('hr.credentials.index', absolute: false)],
            'awayToday' => $away === null ? null : ['count' => count($away['today']), 'href' => route('hr.leave.index', ['tab' => 'calendar'], absolute: false)],
        ];
    }
}
