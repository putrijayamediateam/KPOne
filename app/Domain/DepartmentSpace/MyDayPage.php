<?php

namespace App\Domain\DepartmentSpace;

use App\Domain\Access\BranchAccessService;
use App\Domain\Access\ClinicManagementNavigation;
use App\Domain\Approvals\ApprovalInbox;
use App\Domain\Identity\Services\ClinicianCredentialService;
use App\Domain\MyDay\MyRoutineService;
use App\Domain\Organisation\Compliance\CompliancePermissions;
use App\Domain\Organisation\Inventory\Services\CentralStoreService;
use App\Domain\Queue\Display\DoctorRoomService;
use App\Models\User;

/**
 * DAY-1a: the "My day" first page. Today (the person's own clock, shift, leave and credentials, read through the same own-HR
 * services as the Me space, under the same `.own` permissions) and Shortcuts (the person's own menus; no department space since 29 Nov 2026). It reads
 * nothing about anyone else and shows no patient, amount or reason. The routine (DAY-1b) and Waiting for me (DAY-1c) come later.
 */
final class MyDayPage
{
    public function __construct(
        private BranchAccessService $branches,
        private MeSpace $me,
        private ClinicManagementNavigation $management,
        private ApprovalInbox $inbox,
        private MyRoutineService $routine,
        private RoleNextThings $nextThings,
        private RoleHomeBranch $branchHome,
        private DoctorRoomService $rooms,
        private ClinicianCredentialService $clinician,
        private RoleHomePanel $panelHome,
        private RoleHomeFinance $financeHome,
        private RoleHomeClinic $clinicHome,
        private RoleHomeStore $storeHome,
        private RoleHomeHr $hrHome,
        private RoleHomeStaff $staffHome,
        private DirectorHome $directorHome,
        private RoleHomeMoney $moneyHome,
        private RoleHomeSupervisor $supervisorHome,
        private RoleHomeDoctor $doctorHome,
        private RoleHomeWork $workHome,
        private RoleHomeTotals $totalsHome,
        private RoleHomeSupplierBills $billsHome,
        private RoleHomeFrontDesk $frontDeskHome,
        private CentralStoreService $store,
        private MyDayList $list,
    ) {}

    /** @return array<string, mixed> */
    public function for(User $actor): array
    {
        $branch = $this->branches->activeBranch($actor);
        $zone = $branch === null ? 'Asia/Kuala_Lumpur' : $branch->timezone;
        $me = $this->me->home($actor);
        $date = now()->setTimezone($zone)->format('D j M Y');
        $hero = $this->hero($actor);
        $money = $this->moneyHome->for($actor);
        $shortcuts = [];
        // Owner, 29 Nov 2026: no shortcut into a department space (My day replaces them); the pages themselves stay.
        if ($this->management->hasDestinations($actor)) {
            $shortcuts[] = ['title' => 'Clinic Management', 'href' => route('clinic-management.index', absolute: false)];
        }

        // CL3 (owner, 29 Nov 2026): the Clinic Assistant's My day follows the demo's CA home exactly. Layout choice only; every block
        // below keeps its own permission and branch checks.
        $ca = $actor->hasRole('ca');
        $flow = $this->frontDeskHome->for($actor);

        $page = [
            'layout' => $ca ? 'ca' : 'default',
            'caNow' => $ca ? $flow : null,
            'leave' => $ca ? $this->me->leaveLeft($actor) : null,
            'header' => ['date' => $date, 'branchName' => $branch?->name],
            'today' => [
                'ring' => $me['ring'], 'sevenDays' => $me['sevenDays'], 'station' => $me['station'], 'stationHref' => $me['stationHref'], 'week' => $me['week'], 'tiles' => $me['tiles'], 'time' => $me['time'],
                'credentials' => $me['credentials'], 'branchName' => $me['branchName'], 'asOf' => $me['asOf'],
            ],
            'waiting' => $this->waiting($actor),
            'next' => $this->nextThings->for($actor),
            'room' => $this->room($actor),
            'mmc' => $this->clinician->ownStatus($actor),
            'heroLinks' => array_map(static fn (array $l): array => ['title' => $l['title'], 'href' => $l['href']], $hero),
            'forYou' => $this->forYou($actor, $me),
            'branchToday' => $this->branchHome->today($actor),
            'branchWatch' => $this->branchHome->watch($actor),
            'branchMoney' => $this->branchHome->money($actor),
            'panelHome' => $this->panelHome->for($actor),
            'financeHome' => $this->financeHome->for($actor),
            'clinicHome' => $this->clinicHome->for($actor),
            'storeHome' => $this->storeHome->for($actor),
            'hrHome' => $this->hrHome->for($actor),
            'staffHome' => $this->staffHome->for($actor),
            'directorHome' => $money === null ? $this->directorHome->for($actor) : null,
            'moneyHome' => $money,
            'supervisorHome' => $this->supervisorHome->for($actor),
            'doctorHome' => $this->doctorHome->for($actor),
            'workHome' => $this->workHome->for($actor),
            'totalsHome' => $this->totalsHome->for($actor),
            'billsHome' => $this->billsHome->for($actor),
            'desk' => $this->desk($actor),
            'routine' => $this->routine->page($actor),
            // STK-60: the store request day reminder, inside KPJaya only (null unless it applies to this person today).
            'storeReminder' => $this->store->reminderFor($actor),
            'shortcuts' => $shortcuts,
        ];

        // Owner, 31 Dec 2026 (design A): the page draws these two; the blocks above are what they are made from.
        return [...$page, ...$this->list->for($actor, $page, $flow)];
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

    /**
     * The hero's quick links: the places a person on the floor opens first, each only when the person holds the permission the page
     * itself needs, so a link that would be refused never shows. Registration board is front-desk work (it needs the permission to
     * register as well as to view); a person who may see the whole queue gets Queue board, a doctor with only their own queue gets
     * My queue. `space` names the space shortcut the link replaces, so Shortcuts does not repeat it.
     *
     * @return list<array{title: string, href: string, space: string|null}>
     */
    private function hero(User $actor): array
    {
        if ($this->branches->activeBranch($actor) === null) {
            return [];
        }
        $links = [];
        if ($actor->can('visits.view.branch') && $actor->can('visits.create.branch')) {
            $links[] = ['title' => 'Registration board', 'href' => route('registration.index', absolute: false), 'space' => 'front_desk'];
        }
        if ($actor->can('queue.view.branch')) {
            $links[] = ['title' => 'Queue board', 'href' => route('queue.index', absolute: false), 'space' => 'consultation'];
        } elseif ($actor->can('queue.view.own')) {
            $links[] = ['title' => 'My queue', 'href' => route('queue.index', absolute: false), 'space' => 'consultation'];
        }
        if ($actor->can('hr.attendance.clock.own')) {
            // A manager's plain address opens the clinic's attendance.
            $links[] = ['title' => 'My attendance', 'href' => route('hr.attendance.index', $actor->can('hr.attendance.review.organisation') ? ['tab' => 'my'] : [], false), 'space' => null];
        }
        // Owner, 29 Dec 2026: the fridge is read every day, but its page sits under Settings, where the floor does not look.
        if ($actor->can(CompliancePermissions::FRIDGE_RECORD)) {
            $links[] = ['title' => 'Vaccine fridge log', 'href' => route('clinic-compliance.index', ['tab' => 'fridge'], absolute: false), 'space' => null];
        }

        return $links;
    }

    /**
     * "For you": things that are the person's own to read or renew, from the sources they already have: the read-only tasks in their
     * Approvals & tasks (an SOP or a memo to read), their own credentials that are expiring and their own claims waiting. Counts and
     * titles only; nothing here asks for a decision.
     *
     * @param  array<string, mixed>  $me
     * @return list<array{kind: string, title: string, detail: string, href: string, tone?: string}>
     */
    private function forYou(User $actor, array $me): array
    {
        $items = [];
        foreach ($this->inbox->page($actor)['sections'] as $section) {
            if ($section['kind'] !== 'task') {
                continue;
            }
            foreach ($section['areas'] as $area) {
                foreach ($area['sources'] as $source) {
                    $items[] = ['kind' => 'read', 'title' => $source['label'], 'detail' => $source['count'].' to read'.($source['oldest'] === null ? '' : ' · '.$source['oldest']), 'href' => $source['href']];
                }
            }
        }
        foreach (($me['credentials']['rows'] ?? []) as $credential) {
            $items[] = ['kind' => 'credential', 'title' => $credential['name'], 'detail' => $credential['words'], 'href' => route('hr.credentials.index', absolute: false), 'tone' => $credential['expired'] ? 'red' : 'amber'];
        }
        $claims = $me['tiles']['claims'] ?? null;
        if (is_array($claims) && $claims['text'] !== 'No claim is waiting.') {
            $items[] = ['kind' => 'claim', 'title' => 'Your claims', 'detail' => $claims['text'], 'href' => $claims['href']];
        }

        return array_slice($items, 0, 5);
    }

    /**
     * "My room today": the consultation room the doctor is in today, from the same rule the Queue board uses (their own pick, else
     * today's approved roster). Only for someone who may choose a room; `name` is null when none is set yet.
     *
     * @return array{name: string|null, source: string|null, href: string}|null
     */
    private function room(User $actor): ?array
    {
        $branch = $this->branches->activeBranch($actor);
        if ($branch === null || ! $actor->can(DoctorRoomService::PERMISSION)) {
            return null;
        }
        $current = $this->rooms->resolve($actor->id, $branch, $this->rooms->operationalDate($branch));

        return ['name' => $current['room']?->name, 'source' => $current['source'], 'href' => route('queue.index', absolute: false)];
    }
}
