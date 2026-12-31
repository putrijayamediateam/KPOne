<?php

namespace App\Domain\DepartmentSpace;

use App\Domain\Access\BranchAccessService;
use App\Domain\Approvals\ApprovalInbox;
use App\Domain\Clinical\TreatmentRoom\TreatmentRoomPermissions;
use App\Domain\HR\Applications\ApplicationPermissions;
use App\Domain\HR\Attendance\ClockPermissions;
use App\Domain\HR\Attendance\Models\ClockSession;
use App\Domain\HR\Dashboard\HrPriorityActions;
use App\Domain\HR\Leave\LeavePermissions;
use App\Domain\HR\Leave\Models\LeaveRequest;
use App\Domain\HR\Roster\Models\RosterVersion;
use App\Domain\HR\Roster\Models\RosterWeek;
use App\Domain\HR\Roster\OnDutyShift;
use App\Domain\HR\Roster\RosterPermissions;
use App\Domain\HR\Roster\Services\RosterOnDuty;
use App\Domain\Organisation\Compliance\Services\FridgePageService;
use App\Domain\Organisation\Inventory\Models\PurchaseOrder;
use App\Domain\Organisation\Inventory\Services\SupplierInvoiceService;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Visit\Billing\Services\CashClosingService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * My day design A (owner, 31 Dec 2026): one "To do now" list and one "<branch> now" card. It reads the blocks MyDayPage already worked
 * out, each behind its own permission, plus the few lists that had no block (rosters, fridge readings, deliveries). Read only: a
 * patient is a queue number and a short name, an approval is a count only, and nothing is decided here.
 *
 * @phpstan-type Todo array{key: string, icon: string, title: string, detail: string, button: string, href: string, late: bool}
 * @phpstan-type Part array{label: string, value: string, n: int, href: string|null, note: string|null}
 * @phpstan-type Now array{title: string, lead: string, leadLabel: string, note: string|null, parts: list<Part>, facts: list<array{label: string, value: string, href: string|null}>}
 */
final class MyDayList
{
    /** At most this many patients of one kind; the card below carries the full counts. */
    private const PATIENTS = 5;

    private const FLOOR = ['ca', 'ca_supervisor', 'medical_assistant', 'branch_manager'];

    private const AREAS = ['Money' => 'Billing', 'Stock' => 'Inventory', 'Patients and clinical' => 'Patients'];

    public function __construct(
        private BranchAccessService $branches,
        private ApprovalInbox $inbox,
        private ConsultationSpace $consultation,
        private FridgePageService $fridges,
        private SupplierInvoiceService $supplierBills,
        private HrPriorityActions $hrActions,
        private RosterOnDuty $onDuty,
        private HrSpace $hr,
    ) {}

    /**
     * @param  array<string, mixed>  $p  the blocks of MyDayPage
     * @param  array<string, mixed>|null  $flow  RoleHomeFrontDesk for this person
     * @return array{todo: list<Todo>, now: Now|null}
     */
    public function for(User $actor, array $p, ?array $flow): array
    {
        $branch = $this->branches->activeBranch($actor);
        $own = $actor->hasRole('resident_doctor') ? $this->consultation->snapshot($actor) : null;
        $approve = $this->approvals($actor);
        if ($branch === null) {
            return ['todo' => $approve, 'now' => null];
        }
        $director = $actor->hasRole('director');
        $rest = [
            ...($director ? [] : [...$this->cash($actor, $p), ...$this->fridge($actor, $branch), ...$this->money($p), ...$this->store($actor, $branch, $p)]),
            ...$this->people($actor, $branch),
            ...$this->ownCredentials($p),
            ...($director ? [] : [...$this->frontDesk($flow), ...($actor->hasAnyRole(['ca', 'medical_assistant']) ? [] : $this->stock($p))]),
        ];
        // What is late comes before what can wait; within each, the order above.
        usort($rest, static fn (array $a, array $b): int => $b['late'] <=> $a['late']);

        return [
            'todo' => [...$this->patients($actor, $flow, $own), ...$approve, ...$rest],
            'now' => $this->now($actor, $branch, $p, $flow, $own),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $flow
     * @param  array<string, mixed>|null  $own
     * @return list<Todo>
     */
    private function patients(User $actor, ?array $flow, ?array $own): array
    {
        $rows = [];
        if ($own !== null) {
            foreach (array_slice($own['waiting'], 0, self::PATIENTS) as $r) {
                $words = array_filter([$r['urgent'] ? 'Urgent' : null, $r['triage']['zone'] ?? null ? ucfirst((string) $r['triage']['zone']).' zone' : null]);
                $rows[] = $r['notReady'] !== null
                    ? $this->notReady($r)
                    : $this->row('consult-'.$r['queueNumber'], 'wait', $r['queueNumber'].' '.$r['patient'], implode(', ', [...$words, 'waiting '.SpaceDisplay::duration((int) $r['minutes'])]),
                        'Call in', route('queue.index', absolute: false), $r['urgent'] || $r['minutes'] >= SpaceDisplay::WAIT_LONG_MINUTES);
            }
            foreach (array_slice($own['held'], 0, self::PATIENTS) as $r) {
                $rows[] = $this->row('held-'.$r['queueNumber'], 'wait', $r['queueNumber'].' '.$r['patient'], strtok($r['heldText'], '.') ?: 'On hold', 'Open', $r['href'], $r['tooLong']);
            }

            return $rows;
        }
        if ($flow === null || ! $actor->hasAnyRole(self::FLOOR)) {
            return [];
        }
        if ($actor->can(TreatmentRoomPermissions::RECORD_BRANCH)) {
            foreach (array_slice($flow['inTreatment']['rows'] ?? [], 0, self::PATIENTS) as $r) {
                if ($r['href'] !== null) {
                    $rows[] = $this->row('treat-'.$r['queueNumber'].'-'.$r['step'], 'treat', $r['queueNumber'].' '.$r['patient'], $r['step'].', started '.SpaceDisplay::duration($r['minutes']).' ago', 'Open', $r['href']);
                }
            }
        }
        foreach ($flow['dispensary']['rows'] ?? [] as $r) {
            $rows[] = $this->row('dispense-'.$r['visitNumber'], 'drug', trim(($r['queueNumber'] ?? '').' '.$r['patient']), 'Medicine to dispense, '.SpaceDisplay::duration((int) $r['minutes']),
                'Dispense', $r['href'], $r['minutes'] >= SpaceDisplay::WAIT_LONG_MINUTES);
        }
        foreach (array_slice($flow['toPay']['rows'] ?? [], 0, self::PATIENTS) as $i => $r) {
            if ($r['href'] !== null) {
                $rows[] = $this->row('pay-'.$i.'-'.$r['queueNumber'], 'pay', trim($r['queueNumber'].' '.$r['patient']), 'Ready to pay'.($r['minutes'] === null ? '' : ', '.SpaceDisplay::duration($r['minutes'])),
                    'Take payment', (string) $r['href'], ($r['minutes'] ?? 0) >= SpaceDisplay::WAIT_LONG_MINUTES);
            }
        }
        $waiting = array_filter($flow['waiting']['rows'] ?? [], static fn (array $r): bool => $r['notReady'] !== null || $r['minutes'] >= SpaceDisplay::WAIT_LONG_MINUTES);
        foreach (array_slice($waiting, 0, self::PATIENTS) as $r) {
            $rows[] = $r['notReady'] !== null ? $this->notReady($r)
                : $this->row('wait-'.$r['queueNumber'], 'wait', trim($r['queueNumber'].' '.$r['patient']), 'Waiting '.SpaceDisplay::duration($r['minutes']), 'Open', $r['href'], true);
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $r
     * @return Todo
     */
    private function notReady(array $r): array
    {
        return $this->row('notready-'.$r['queueNumber'], 'wait', trim($r['queueNumber'].' '.$r['patient']), 'Not ready: '.lcfirst((string) $r['notReady']).', '.SpaceDisplay::duration((int) $r['minutes']), 'Open', $r['href'], true);
    }

    /** @return list<Todo> one row for everything this person may decide; the Approvals page lists it */
    private function approvals(User $actor): array
    {
        if (! $this->inbox->summary($actor)['showNumber']) {
            return [];
        }
        $areas = [];
        $oldest = 0;
        foreach ($this->inbox->page($actor)['sections'] as $section) {
            foreach ($section['kind'] === 'approval' ? $section['areas'] : [] as $area) {
                foreach ($area['sources'] as $source) {
                    $name = self::AREAS[$area['area']] ?? $area['area'];
                    $areas[$name] = ($areas[$name] ?? 0) + $source['count'];
                    $oldest = max($oldest, (int) preg_replace('/\D/', '', (string) $source['oldest']));
                }
            }
        }
        $n = array_sum($areas);
        if ($n === 0) {
            return [];
        }
        $detail = count($areas) > 1 ? implode(', ', array_map(static fn (string $k, int $v): string => $k.' '.$v, array_keys($areas), $areas))
            : ($oldest === 0 ? 'The oldest came today' : 'The oldest has waited '.$this->count($oldest, 'day'));

        return [$this->row('approvals', 'ok', $this->count($n, 'request').' to approve', $detail, 'Open', route('approvals.index', absolute: false))];
    }

    /**
     * @param  array<string, mixed>  $p
     * @return list<Todo>
     */
    private function cash(User $actor, array $p): array
    {
        $names = array_column(array_filter($p['financeHome']['branches'] ?? [], static fn (array $b): bool => $b['cashNotCounted']), 'name');
        $cash = $p['branchToday']['cashYesterday'] ?? null;
        if ($names === [] && ! ($cash['due'] ?? false)) {
            return [];
        }
        $date = CarbonImmutable::parse($cash['date'] ?? 'yesterday')->format('j M');

        return [$this->row('cash', 'cash', ($cash['status'] ?? '') === 'returned' ? 'Cash to count again' : 'Cash not counted', $names === [] ? 'Yesterday, '.$date : implode(', ', $names).', '.$date,
            $actor->can(CashClosingService::COUNT_PERMISSION) && ($cash['due'] ?? false) ? 'Count' : 'Open', $cash['href'] ?? route('cash-closings.index', absolute: false), true)];
    }

    /** @return list<Todo> */
    private function fridge(User $actor, Branch $branch): array
    {
        return array_map(fn (array $f): array => $this->row('fridge-'.$f['name'], 'fridge', 'Vaccine fridge log', $f['name'].($f['taken'] === 0 ? ', no reading today' : ', '.$f['taken'].' of '.$f['needed'].' readings today'),
            'Record', route('clinic-compliance.index', ['tab' => 'fridge'], false), true), $this->fridges->readingsDue($actor, $branch));
    }

    /**
     * @param  array<string, mixed>  $p
     * @return list<Todo>
     */
    private function money(array $p): array
    {
        $rows = [];
        $later = $p['financeHome']['payLater'] ?? null;
        if (($later['overdueCount'] ?? 0) > 0) {
            $rows[] = $this->row('paylater', 'pay', 'Pay later overdue', $this->count($later['overdueCount'], 'bill').', '.$later['overdueText'], 'Open', $later['href'], true);
        }
        $claims = $p['panelHome']['work'] ?? null;
        foreach ($claims === null ? [] : [['overdue', 'claim', 'Panel claims overdue', 'bill', true], ['toClaim', 'claim', 'Panel claims to submit', 'bill', false], ['followUp', 'follow', 'Panel claims to follow up', 'claim', false]] as [$key, $icon, $title, $unit, $late]) {
            if (($claims[$key]['count'] ?? 0) > 0) {
                $rows[] = $this->row('claims-'.$key, $icon, $title, $this->count($claims[$key]['count'], $unit), 'Open', $claims[$key]['href'], $late);
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $p
     * @return list<Todo>
     */
    private function store(User $actor, Branch $branch, array $p): array
    {
        $rows = [];
        if ($actor->can('inventory.receiving.branch')) {
            $n = PurchaseOrder::query()->where('organisation_id', $actor->organisation_id)->whereIn('status', [PurchaseOrder::STATUS_APPROVED, PurchaseOrder::STATUS_PARTIALLY_RECEIVED])
                ->whereIn('destination_location_id', DB::table('inventory_locations')->where('branch_id', $branch->id)->select('id'))->count();
            $rows[] = $n === 0 ? null : $this->row('receive', 'box', 'Deliveries to receive', $this->count($n, 'order').' on the way', 'Receive', route('inventory.purchase-orders', absolute: false));
        }
        $n = $p['storeHome']['requests']['count'] ?? 0;
        $rows[] = $n === 0 ? null : $this->row('requests', 'box', 'Store requests to prepare', $this->count($n, 'request'), 'Open', $actor->can('inventory.warehouse.organisation') ? route('inventory.central-store', absolute: false) : $p['storeHome']['requests']['href']);
        // The recorder's own page needs the stock view permission too.
        if ($actor->can(SupplierInvoiceService::RECORD) && $actor->can('inventory.view.branch')) {
            $n = count($this->supplierBills->invoiceableOrders($actor, $branch));
            $rows[] = $n === 0 ? null : $this->row('bills', 'bill', 'Supplier bills to record', $n === 1 ? '1 delivery without a bill' : $n.' deliveries without a bill', 'Record', route('inventory.supplier-invoices', absolute: false));
        }
        $day = $p['storeReminder'] ?? null;
        $rows[] = $day === null ? null : $this->row('storeday', 'cal', 'Store request', $day['message'], 'Open', $day['href']);

        return array_values(array_filter($rows));
    }

    /** @return list<Todo> rosters, credentials and applications, for the people who manage them */
    private function people(User $actor, Branch $branch): array
    {
        $rows = [];
        if ($actor->can(RosterPermissions::MANAGE)) {
            $monday = CarbonImmutable::now($branch->timezone)->startOfWeek(CarbonImmutable::MONDAY)->addWeek();
            $planned = RosterVersion::query()->where('organisation_id', $actor->organisation_id)->whereIn('status', ['submitted', 'approved'])
                ->whereIn('roster_week_id', RosterWeek::query()->select('id')->whereDate('week_start', $monday->toDateString()))->with('week')->get()->pluck('week.branch_id')->all();
            $names = Branch::query()->where('organisation_id', $actor->organisation_id)->where('is_active', true)->whereNotIn('id', $planned)->orderBy('name')->pluck('name')->all();
            if ($names !== []) {
                $rows[] = $this->row('roster', 'roster', 'Roster not planned', implode(', ', $names).', '.$monday->format('j M').' to '.$monday->addDays(6)->format('j M'), 'Plan',
                    route('hr.roster.index', ['tab' => 'planner', 'week' => $monday->toDateString()], false), true);
            }
        }
        $due = $this->hr->credentialsDue($actor) ?? [];
        if ($due !== []) {
            $rows[] = $this->row('credentials', 'badge', $this->count(count($due), 'credential').' expiring', $due[0]['name'].', '.$due[0]['credential'].', '.lcfirst($due[0]['expires']), 'Open', route('hr.credentials.index', absolute: false), true);
        }
        foreach ($actor->can(ApplicationPermissions::MANAGE) && ! $actor->hasRole('director') ? $this->hrActions->applications($actor) : [] as $line) {
            $rows[] = $this->row('applications', 'people', $line['what'], $line['details'], 'Open', $line['href']);
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $p
     * @return list<Todo>
     */
    private function ownCredentials(array $p): array
    {
        return array_map(fn (array $c): array => $this->row('own-'.$c['name'], 'badge', 'Your '.lcfirst($c['name']), $c['words'], 'Open', route('hr.credentials.index', absolute: false), true), array_values($p['today']['credentials']['rows'] ?? []));
    }

    /**
     * @param  array<string, mixed>|null  $flow
     * @return list<Todo>
     */
    private function frontDesk(?array $flow): array
    {
        $rows = [];
        if (($flow['toTriage']['count'] ?? 0) > 0) {
            $rows[] = $this->row('triage', 'treat', 'Triage', $this->count($flow['toTriage']['count'], 'patient').' to triage', 'Open', $flow['toTriage']['href']);
        }
        if (($flow['qr']['total'] ?? 0) > 0) {
            $rows[] = $this->row('qr', 'qr', 'Online check-ins', $flow['qr']['total'].' to review', 'Review', $flow['qr']['href']);
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $p
     * @return list<Todo>
     */
    private function stock(array $p): array
    {
        $rows = [];
        $low = $p['branchMoney']['reorder'] ?? null;
        if (($low['count'] ?? 0) > 0) {
            $rows[] = $this->row('low', 'box', 'Low stock', $this->count($low['count'], 'item').' to reorder', 'Open', $low['href']);
        }
        $expiring = $p['branchMoney']['expiring'] ?? null;
        if (($expiring['count'] ?? 0) > 0) {
            $rows[] = $this->row('expiring', 'expiry', 'Expiring in '.$expiring['windowDays'].' days', $expiring['count'] === 1 ? '1 batch' : $expiring['count'].' batches', 'Open', $expiring['href']);
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $p
     * @param  array<string, mixed>|null  $flow
     * @param  array<string, mixed>|null  $own
     * @return Now|null
     */
    private function now(User $actor, Branch $branch, array $p, ?array $flow, ?array $own): ?array
    {
        return match (true) {
            $actor->hasRole('director') => $this->clinics($actor, $p),
            $actor->hasRole('hr_manager') => $this->staff($actor, $branch, $p),
            $actor->hasRole('finance_officer') => $this->salesToday($p),
            $actor->hasRole('administrator') => $this->salesMonth($p),
            $actor->hasAnyRole(['panel_officer', 'account_assistant']) => $this->panelMoney($p),
            $own !== null => $this->doctor($branch, $p, $flow, $own),
            $actor->hasAnyRole(self::FLOOR) => $this->flow($actor, $branch, $p, $flow),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $p
     * @return Now|null
     */
    private function clinics(User $actor, array $p): ?array
    {
        $t = $p['clinicHome']['totals'] ?? null;
        if ($t === null) {
            return null;
        }
        $queue = $p['clinicHome']['queueHref'];
        $facts = $t['staffOnShift'] === null ? [] : [$this->fact('On shift now', (string) $t['staffOnShift'], $p['clinicHome']['rosterHref'])];
        if ($actor->can(LeavePermissions::MANAGE)) {
            $today = CarbonImmutable::now($this->branches->activeBranch($actor)->timezone)->toDateString();
            $away = LeaveRequest::query()->where('organisation_id', $actor->organisation_id)->where('status', 'approved')->whereDate('start_date', '<=', $today)->whereDate('end_date', '>=', $today)
                ->whereIn('user_id', User::query()->select('id')->where('is_active', true))->distinct()->count('user_id');
            $facts[] = $this->fact('Away today', (string) $away, route('hr.leave.index', ['tab' => 'calendar'], false));
        }

        return $this->card('All branches now', (string) ($t['waiting'] + $t['withDoctor']), $this->patientWord($t['waiting'] + $t['withDoctor']).' in the clinics', $this->longest($t['longestWait']), [
            $this->part('Waiting', $t['waiting'], $queue), $this->part('With a doctor', $t['withDoctor'], $queue),
        ], $facts);
    }

    /**
     * @param  array<string, mixed>  $p
     * @return Now|null
     */
    private function staff(User $actor, Branch $branch, array $p): ?array
    {
        if (! $actor->can(RosterPermissions::MANAGE) || ! $actor->can(ClockPermissions::REVIEW)) {
            return null;
        }
        $now = CarbonImmutable::now($branch->timezone);
        $in = ClockSession::query()->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)->whereDate('local_date', $now->toDateString())->distinct()->pluck('user_id');
        $missing = collect($this->onDuty->onDutyOn($branch, $now))->reject(fn (OnDutyShift $s): bool => $in->contains($s->userId))->unique('userId');
        $late = $missing->filter(fn (OnDutyShift $s): bool => $s->startsAt->lessThanOrEqualTo($now))->count();
        $away = (int) ($p['hrHome']['awayToday']['count'] ?? 0);
        $later = $missing->count() - $late;
        $attendance = route('hr.attendance.index', absolute: false);
        $total = $in->count() + $missing->count() + $away;

        return $this->card($branch->name.' now', (string) $total, 'staff today', null, [
            $this->part('Clocked in', $in->count(), $attendance), $this->part('Not clocked in', $late, $attendance),
            ...($later === 0 ? [] : [$this->part('Shift later', $later, route('hr.roster.index', absolute: false))]),
            $this->part('Away', $away, route('hr.leave.index', ['tab' => 'calendar'], false)),
        ]);
    }

    /**
     * @param  array<string, mixed>  $p
     * @return Now|null
     */
    private function salesToday(array $p): ?array
    {
        $home = $p['financeHome'];
        if ($home === null) {
            return null;
        }
        $money = $home['money'];
        $href = $money['salesToday']['href'];

        return $this->card('Sales', $money['salesToday']['text'], 'sales today', null,
            array_values(array_map(fn (array $b): array => $this->part($b['name'], $b['todaySen'], $href, $b['todayText'], $b['monthText'].' this month'), $home['branches'])),
            [
                $this->fact('Sales this month', $money['salesMonth']['text'], $href),
                ...($home['target'] === null ? [] : [$this->fact('Of this month’s target', $home['target']['percent'].'%', $href)]),
                $this->fact('Owed by Panels', $money['panelOwed']['text'], $money['panelOwed']['href']),
            ]);
    }

    /**
     * @param  array<string, mixed>  $p
     * @return Now|null
     */
    private function salesMonth(array $p): ?array
    {
        $t = $p['totalsHome'];

        return $t === null ? null : $this->card('Sales', $t['total'], 'sales this month', null, array_values(array_map(fn (array $b): array => $this->part($b['name'], $b['sen'], $t['href'], $b['text']), $t['branches'])));
    }

    /**
     * @param  array<string, mixed>  $p
     * @return Now|null
     */
    private function panelMoney(array $p): ?array
    {
        $rows = array_column($p['panelHome']['figures']['rows'] ?? [], null, 'key');
        if ($rows === []) {
            return null;
        }
        $parts = array_map(fn (string $key, string $label): array => $this->part($label, $rows[$key]['sen'], $rows[$key]['href'], $rows[$key]['text'], $rows[$key]['over90']),
            ['unclaimed', 'awaiting', 'outstanding'], ['Not claimed yet', 'Pending Panel decision', 'Accepted, not paid']);

        return $this->card('Panel money', SpaceDisplay::rm(array_sum(array_column($parts, 'n'))), 'owed by Panels', null, $parts);
    }

    /**
     * @param  array<string, mixed>  $p
     * @param  array<string, mixed>|null  $flow
     * @param  array<string, mixed>  $own
     * @return Now
     */
    private function doctor(Branch $branch, array $p, ?array $flow, array $own): array
    {
        $queue = route('queue.index', absolute: false);
        $any = $flow['waiting']['anyDoctor'] ?? null;
        $target = $p['next']['sales']['percent'] ?? null;

        return $this->card($branch->name.' now', (string) ($own['waitingTotal'] + (int) $any), $this->patientWord($own['waitingTotal'] + (int) $any).' waiting', $this->longest($own['waiting'] === [] ? null : max(0, ...array_column($own['waiting'], 'minutes'))), [
            $this->part('My patients', $own['waitingTotal'], $queue), ...($any === null ? [] : [$this->part('Any doctor', $any, $queue)]),
        ], [
            ...$this->visits($p),
            ...($target === null ? [] : [$this->fact('Of this month’s target', $target.'%', null)]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $p
     * @param  array<string, mixed>|null  $flow
     * @return Now|null
     */
    private function flow(User $actor, Branch $branch, array $p, ?array $flow): ?array
    {
        if ($flow === null || $flow['waiting'] === null) {
            return null;
        }
        $board = $flow['boardHref'];
        $treat = $flow['inTreatment']['count'] ?? null;
        // A patient in the treatment room is still "serving" on the board: count each person once.
        $parts = [
            $this->part('Waiting', $flow['waiting']['count'], $board),
            $this->part('With a doctor', max(0, (int) $flow['withDoctor']['count'] - (int) $treat), $board),
            ...($treat === null ? [] : [$this->part('In treatment', $treat, $board)]),
            ...($flow['dispensary'] === null ? [] : [$this->part('Dispensary', $flow['dispensary']['count'], route('dispensary.index', absolute: false))]),
            ...($flow['toPay'] === null ? [] : [$this->part('To pay', $flow['toPay']['count'], $board)]),
        ];
        $facts = [];
        if ($actor->hasRole('branch_manager')) {
            $wait = $p['branchToday']['averageWait']['minutes'] ?? null;
            $sales = collect((array) ($p['financeHome']['branches'] ?? []))->firstWhere('active', true);
            $facts = [...$this->visits($p), ...($wait === null ? [] : [$this->fact('Average wait', $wait.' min', route('queue.index', absolute: false))]),
                ...($sales === null ? [] : [$this->fact('Sales this month', $sales['monthText'], $p['financeHome']['money']['salesMonth']['href'])])];
        }

        $total = array_sum(array_column($parts, 'n'));

        return $this->card($branch->name.' now', (string) $total, $this->patientWord($total).' in the clinic', $this->longest($flow['waiting']['longestMinutes']), $parts, $facts);
    }

    /**
     * @param  array<string, mixed>  $p
     * @return list<array{label: string, value: string, href: string|null}>
     */
    private function visits(array $p): array
    {
        $v = $p['branchToday']['patientsToday'] ?? null;

        return $v === null ? [] : [$this->fact('Visits today', (string) $v['today'], $v['href'])];
    }

    private function longest(?int $minutes): ?string
    {
        return $minutes === null ? null : 'Longest wait '.SpaceDisplay::duration($minutes);
    }

    private function patientWord(int $n): string
    {
        return $n === 1 ? 'patient' : 'patients';
    }

    private function count(int $n, string $unit): string
    {
        return $n.' '.$unit.($n === 1 ? '' : 's');
    }

    /** @return Todo */
    private function row(string $key, string $icon, string $title, string $detail, string $button, string $href, bool $late = false): array
    {
        return ['key' => $key, 'icon' => $icon, 'title' => $title, 'detail' => ucfirst($detail), 'button' => $button, 'href' => $href, 'late' => $late];
    }

    /** @return Part */
    private function part(string $label, int $n, ?string $href, ?string $value = null, ?string $note = null): array
    {
        return ['label' => $label, 'value' => $value ?? (string) $n, 'n' => max(0, $n), 'href' => $href, 'note' => $note];
    }

    /** @return array{label: string, value: string, href: string|null} */
    private function fact(string $label, string $value, ?string $href): array
    {
        return ['label' => $label, 'value' => $value, 'href' => $href];
    }

    /**
     * @param  list<Part>  $parts
     * @param  list<array{label: string, value: string, href: string|null}>  $facts
     * @return Now
     */
    private function card(string $title, string $lead, string $leadLabel, ?string $note, array $parts, array $facts = []): array
    {
        return ['title' => $title, 'lead' => $lead, 'leadLabel' => $leadLabel, 'note' => $note, 'parts' => $parts, 'facts' => $facts];
    }
}
