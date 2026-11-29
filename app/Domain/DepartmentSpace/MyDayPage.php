<?php

namespace App\Domain\DepartmentSpace;

use App\Domain\Access\BranchAccessService;
use App\Domain\Access\ClinicManagementNavigation;
use App\Domain\Approvals\ApprovalInbox;
use App\Domain\MyDay\MyRoutineService;
use App\Models\User;

/**
 * DAY-1a: the "My day" first page. Today (the person's own clock, shift, leave and credentials, read through the same own-HR
 * services as the Me space, under the same `.own` permissions) and Shortcuts (the person's own spaces and menus). It reads
 * nothing about anyone else and shows no patient, amount or reason. The routine (DAY-1b) and Waiting for me (DAY-1c) come later.
 */
final class MyDayPage
{
    public function __construct(
        private BranchAccessService $branches,
        private MeSpace $me,
        private DepartmentSpaceNavigation $spaces,
        private ClinicManagementNavigation $management,
        private ApprovalInbox $inbox,
        private MyRoutineService $routine,
        private RoleNextThings $nextThings,
        private RoleHomeBranch $branchHome,
    ) {}

    /** @return array<string, mixed> */
    public function for(User $actor): array
    {
        $branch = $this->branches->activeBranch($actor);
        $zone = $branch === null ? 'Asia/Kuala_Lumpur' : $branch->timezone;
        $me = $this->me->home($actor);
        $date = now()->setTimezone($zone)->format('D j M Y');
        $shortcuts = [];
        foreach ($this->spaces->spaces($actor) as $space) {
            if ($space['key'] !== DepartmentSpaceNavigation::ME[0]) {
                $shortcuts[] = ['title' => $space['title'], 'href' => route('spaces.show', ['space' => $space['key']], absolute: false)];
            }
        }
        if ($this->management->hasDestinations($actor)) {
            $shortcuts[] = ['title' => 'Clinic management', 'href' => route('clinic-management.index', absolute: false)];
        }
        if ($actor->can('dashboard.view.own')) {
            $shortcuts[] = ['title' => 'Main menu', 'href' => route('dashboard', absolute: false)];
        }

        return [
            'header' => ['date' => $date, 'branchName' => $branch?->name],
            'today' => [
                'ring' => $me['ring'], 'station' => $me['station'], 'stationHref' => $me['stationHref'], 'week' => $me['week'], 'tiles' => $me['tiles'], 'time' => $me['time'],
                'credentials' => $me['credentials'], 'branchName' => $me['branchName'], 'asOf' => $me['asOf'],
            ],
            'waiting' => $this->waiting($actor),
            'next' => $this->nextThings->for($actor),
            'branchToday' => $this->branchHome->today($actor),
            'branchWatch' => $this->branchHome->watch($actor),
            'desk' => $this->desk($actor),
            'routine' => $this->routine->page($actor),
            'shortcuts' => $shortcuts,
        ];
    }

    /**
     * DAY-1c: the "Waiting for me" block, from the same cached per-area totals as the account-button number (there is no second
     * count path). Only people who hold an approval decide permission see it, and it is left out when nothing is waiting. Counts
     * only: no document number, name, amount or reason.
     *
     * @return array{total: int, areas: list<array{area: string, count: int}>}|null
     */
    private function waiting(User $actor): ?array
    {
        $summary = $this->inbox->summary($actor);
        if (! $summary['showNumber'] || $summary['total'] < 1) {
            return null;
        }
        $areas = [];
        foreach ($summary['areas'] as $area) {
            if ($area['kind'] === 'approval') {
                $areas[$area['area']] = ($areas[$area['area']] ?? 0) + $area['count'];
            }
        }
        arsort($areas);
        $rows = [];
        foreach (array_slice($areas, 0, 4, true) as $name => $count) {
            $rows[] = ['area' => (string) $name, 'count' => $count];
        }

        return ['total' => $summary['total'], 'areas' => $rows];
    }

    /**
     * "Approvals on your desk": the approval sources (never the read-only tasks) this person may decide now, from the same inbox page
     * and the same per-source permission and branch checks as Approvals & tasks. Each row is a source with its count, how long the
     * oldest has waited and the desk that opens it; nothing is decided here. Null when the person holds no approval permission.
     *
     * @return array{total: int, sources: list<array{label: string, area: string, count: int, oldest: string|null, href: string}>}|null
     */
    private function desk(User $actor): ?array
    {
        if (! $this->inbox->summary($actor)['showNumber']) {
            return null;
        }
        $sources = [];
        $total = 0;
        foreach ($this->inbox->page($actor)['sections'] as $section) {
            if ($section['kind'] !== 'approval') {
                continue;
            }
            foreach ($section['areas'] as $area) {
                foreach ($area['sources'] as $source) {
                    $total += $source['count'];
                    $sources[] = ['label' => $source['label'], 'area' => $area['area'], 'count' => $source['count'], 'oldest' => $source['oldest'], 'href' => $source['href']];
                }
            }
        }

        return $total < 1 ? null : ['total' => $total, 'sources' => array_slice($sources, 0, 5)];
    }
}
