<?php

namespace App\Domain\DepartmentSpace;

use App\Domain\Access\BranchAccessService;
use App\Domain\Access\TransactionalActorAuthority;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Shared\Services\InvoiceSalesProjection;
use App\Domain\Shared\Services\PanelSummaryReportService;
use App\Domain\Visit\Billing\Models\SalesTarget;
use App\Domain\Visit\Billing\Overview\DirectorOverviewService;
use App\Domain\Visit\Billing\Services\PostedReceiptProjection;
use App\Domain\Visit\Billing\Services\SalesTargetService;
use App\Domain\Visit\Models\Visit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Clean Look Director home (also the Finance Officer, who holds the same organisation overview permission): the owner's "Overview"
 * dashboard on My day. Read only, never cached, every figure from the code or table behind the page it links to:
 *
 * - Money in = posted receipts by receipt date (`PostedReceiptProjection`, the Daily summary's own cohort, net of reversals because a
 *   reversed receipt leaves the posted state), integer sen.
 * - Visits = registered, not cancelled visits (the same count as the branch "Visits today" tile).
 * - Daily need = the sales target's own "needed per day" (`SalesTargetService::progress`) against today's net sales
 *   (`InvoiceSalesProjection`); no target set means no ring, never an invented number.
 * - Returning and new = a patient with an earlier registered visit before the window is returning, else new.
 * - Panels = the Panel summary report's own totals (not yet decided, accepted not paid, not yet claimed) and the part over 90 days.
 *
 * The scope (all branches or one) and the period (day, month, year) come from the query string and only narrow the figures. It stands
 * behind `insights.overview.view.organisation` like the overview page. Not here, for lack of a source: claims over 30 days (the report
 * ages in 90-day steps).
 */
final class DirectorHome
{
    public const PERIODS = ['day', 'month', 'year'];

    public function __construct(
        private BranchAccessService $branches,
        private TransactionalActorAuthority $authority,
        private SalesTargetService $targets,
        private PanelSummaryReportService $panel,
        private RoleHomeClinic $clinic,
    ) {}

    /** @return array<string, mixed>|null */
    public function for(User $actor): ?array
    {
        $active = $this->branches->activeBranch($actor);
        if ($active === null || ! $actor->is_active || ! $actor->can(DirectorOverviewService::PERMISSION) || ! $this->authority->wouldAllow($actor, $active, DirectorOverviewService::PERMISSION)) {
            return null;
        }
        $org = $actor->organisation_id;
        $all = Branch::query()->where('organisation_id', $org)->where('is_active', true)->orderBy('code')->get();
        $scope = (string) request()->query('scope', 'all');
        $period = (string) request()->query('period', 'day');
        $period = in_array($period, self::PERIODS, true) ? $period : 'day';
        $selected = $scope === 'all' ? $all : $all->where('code', $scope)->values();
        if ($selected->isEmpty()) {
            $scope = 'all';
            $selected = $all;
        }

        $money = $this->sum($selected, fn (Branch $b): array => [$this->receipts($org, $b, $this->window($b, $period)), $this->receipts($org, $b, $this->previous($b, $period))]);
        $visits = $this->sum($selected, fn (Branch $b): array => [$this->visits($org, $b, $this->window($b, $period)), $this->visits($org, $b, $this->previous($b, $period))]);
        $clinic = $this->clinic->for($actor);
        $queueRows = collect($clinic['branches'] ?? [])->keyBy('name');
        $waiting = $clinic === null ? null : (int) $selected->sum(fn (Branch $b): int => (int) ($queueRows[$b->name]['waiting'] ?? 0));
        $waits = $selected->map(fn (Branch $b) => $queueRows[$b->name]['averageWait'] ?? null)->filter(fn ($v): bool => $v !== null);

        $mix = $selected->map(fn (Branch $b): array => ['name' => $b->name] + $this->mix($org, $b, $period))->values()->all();
        $newTotal = array_sum(array_column($mix, 'new'));
        $returningTotal = array_sum(array_column($mix, 'returning'));

        $panel = ['claimsSen' => 0, 'unclaimedSen' => 0, 'over90Sen' => 0];
        $panelRows = [];
        foreach ($selected as $b) {
            $t = $this->panel->totals($org, $b);
            $open = $t['awaitingDecisionSen'] + $t['acceptedOutstandingSen'];
            $over = $t['awaitingDecisionOver90Sen'] + $t['acceptedOutstandingOver90Sen'] + $t['unclaimedOver90Sen'];
            $panel['claimsSen'] += $open;
            $panel['unclaimedSen'] += $t['unclaimedSen'];
            $panel['over90Sen'] += $over;
            $panelRows[] = ['name' => $b->name, 'openText' => SpaceDisplay::rm($open), 'unclaimedText' => SpaceDisplay::rm($t['unclaimedSen']), 'over90Text' => SpaceDisplay::rm($over)];
        }

        return [
            'scope' => $scope,
            'period' => $period,
            'branches' => $all->map(fn (Branch $b): array => ['code' => $b->code, 'name' => $b->name])->values()->all(),
            'asOf' => CarbonImmutable::now($active->timezone)->format('g:i A'),
            'money' => ['text' => SpaceDisplay::rm($money[0]), 'previousText' => SpaceDisplay::rm($money[1]), 'changePercent' => $this->change($money[0], $money[1])],
            'visits' => ['count' => $visits[0], 'previous' => $visits[1], 'changePercent' => $this->change($visits[0], $visits[1]), 'usual' => $period === 'day' ? $this->usual($org, $selected, $visits[0]) : null],
            'queue' => ['waiting' => $waiting, 'averageWait' => $waits->isEmpty() ? null : (int) round($waits->avg())],
            'intraday' => $period === 'day' ? $this->intraday($org, $selected) : null,
            'need' => $this->need($actor, $org, $selected),
            'mix' => ['new' => $newTotal, 'returning' => $returningTotal, 'branches' => $mix],
            'panel' => ['stillText' => SpaceDisplay::rm($panel['claimsSen'] + $panel['unclaimedSen']), 'claimsText' => SpaceDisplay::rm($panel['claimsSen']), 'unclaimedText' => SpaceDisplay::rm($panel['unclaimedSen']), 'claimsPercent' => ($panel['claimsSen'] + $panel['unclaimedSen']) > 0 ? (int) round($panel['claimsSen'] * 100 / ($panel['claimsSen'] + $panel['unclaimedSen'])) : 0, 'rows' => $panelRows, 'over90Text' => $panel['over90Sen'] > 0 ? SpaceDisplay::rm($panel['over90Sen']) : null, 'href' => $actor->can('reports.panel_summary.view.branch') ? route('reports.panel-summary.index', absolute: false) : null],
            'cards' => $all->map(fn (Branch $b): array => $this->card($org, $b, $period))->values()->all(),
            'links' => $this->links($actor),
        ];
    }

    /** @return array{start: CarbonImmutable, end: CarbonImmutable} */
    private function window(Branch $branch, string $period): array
    {
        $now = CarbonImmutable::now($branch->timezone);

        $start = match ($period) {
            'month' => $now->startOfMonth(),
            'year' => $now->startOfYear(),
            default => $now->startOfDay(),
        };

        return ['start' => $start, 'end' => $now];
    }

    /**
     * The same stretch of the previous day, month or year: the same elapsed time, so "same time yesterday" is a fair comparison.
     *
     * @return array{start: CarbonImmutable, end: CarbonImmutable}
     */
    private function previous(Branch $branch, string $period): array
    {
        $w = $this->window($branch, $period);
        $shift = fn (CarbonImmutable $d): CarbonImmutable => match ($period) {
            'month' => $d->subMonthNoOverflow(),
            'year' => $d->subYearNoOverflow(),
            default => $d->subDay(),
        };

        return ['start' => $shift($w['start']), 'end' => $shift($w['end'])];
    }

    /** @param array{start: CarbonImmutable, end: CarbonImmutable} $w */
    private function receipts(int $org, Branch $branch, array $w): int
    {
        return (int) PostedReceiptProjection::query($org, $branch->id, $w['start']->utc(), $w['end']->utc())->sum('amount_sen');
    }

    /** @param array{start: CarbonImmutable, end: CarbonImmutable} $w */
    private function visits(int $org, Branch $branch, array $w): int
    {
        return Visit::query()->where('organisation_id', $org)->where('branch_id', $branch->id)->whereNull('cancelled_at')
            ->where('registered_at', '>=', $w['start']->utc())->where('registered_at', '<=', $w['end']->utc())->count();
    }

    /**
     * @param  Collection<int, Branch>  $branches
     * @param  callable(Branch): array{0: int, 1: int}  $each
     * @return array{0: int, 1: int}
     */
    private function sum(Collection $branches, callable $each): array
    {
        $a = 0;
        $b = 0;
        foreach ($branches as $branch) {
            [$x, $y] = $each($branch);
            $a += $x;
            $b += $y;
        }

        return [$a, $b];
    }

    private function change(int $now, int $before): ?int
    {
        return $before === 0 ? null : (int) round(($now - $before) * 100 / $before);
    }

    /**
     * Busy-ness against a usual weekday: the average of this weekday's last four, up to the same time of day.
     *
     * @param  Collection<int, Branch>  $branches
     * @return array{average: int, percent: int}|null
     */
    private function usual(int $org, Collection $branches, int $today): ?array
    {
        $total = 0;
        foreach ($branches as $branch) {
            $w = $this->window($branch, 'day');
            for ($i = 1; $i <= 4; $i++) {
                $total += $this->visits($org, $branch, ['start' => $w['start']->subDays(7 * $i), 'end' => $w['end']->subDays(7 * $i)]);
            }
        }
        $average = (int) round($total / 4);

        return $average === 0 ? null : ['average' => $average, 'percent' => (int) round($today * 100 / $average)];
    }

    /**
     * Cumulative receipts by local hour, today (up to now) against yesterday (the whole day), in sen.
     *
     * @param  Collection<int, Branch>  $branches
     * @return array{today: list<int>, yesterday: list<int>, hour: int}
     */
    private function intraday(int $org, Collection $branches): array
    {
        $today = array_fill(0, 24, 0);
        $yesterday = array_fill(0, 24, 0);
        $hour = 0;
        foreach ($branches as $branch) {
            $w = $this->window($branch, 'day');
            $hour = max($hour, (int) $w['end']->format('G'));
            $this->byHour($org, $branch, $w['start'], $w['end'], $today);
            $this->byHour($org, $branch, $w['start']->subDay(), $w['start'], $yesterday);
        }
        /** @var \Closure(array<int, int>, int): list<int> $cumulate */
        $cumulate = static function (array $hours, int $upTo): array {
            $out = [];
            $running = 0;
            for ($i = 0; $i <= $upTo; $i++) {
                $running += $hours[$i];
                $out[] = $running;
            }

            return $out;
        };

        return ['today' => $cumulate($today, $hour), 'yesterday' => $cumulate($yesterday, 23), 'hour' => $hour];
    }

    /** @param array<int, int> $bucket */
    private function byHour(int $org, Branch $branch, CarbonImmutable $from, CarbonImmutable $to, array &$bucket): void
    {
        $rows = PostedReceiptProjection::query($org, $branch->id, $from->utc(), $to->utc())->get(['received_at', 'amount_sen']);
        foreach ($rows as $row) {
            $bucket[(int) $row->received_at->setTimezone($branch->timezone)->format('G')] += (int) $row->amount_sen;
        }
    }

    /**
     * Today's net sales against the sales targets' own "needed per day". Null target for any chosen branch means no ring.
     *
     * @param  Collection<int, Branch>  $branches
     * @return array{state: string, percent: int|null, todayText: string|null, neededText: string|null, href: string|null}
     */
    private function need(User $actor, int $org, Collection $branches): array
    {
        $href = $actor->can(SalesTargetService::MANAGE) ? route('sales-targets.index', absolute: false) : null;
        $needed = 0;
        $today = 0;
        $reached = true;
        foreach ($branches as $branch) {
            $now = CarbonImmutable::now($branch->timezone);
            $first = $now->startOfMonth();
            $target = SalesTarget::query()->where('organisation_id', $org)->where('branch_id', $branch->id)->whereDate('month', $first->toDateString())->whereNull('doctor_user_id')->first();
            if ($target === null) {
                return ['state' => 'none', 'percent' => null, 'todayText' => null, 'neededText' => null, 'href' => $href];
            }
            $month = InvoiceSalesProjection::netSales($org, [$branch->id => ['start' => $first->utc(), 'end' => $now->utc()]])['netSen'];
            $progress = $this->targets->progress($branch, $first, (int) $target->amount_sen, $month);
            $today += InvoiceSalesProjection::netSales($org, [$branch->id => ['start' => $now->startOfDay()->utc(), 'end' => $now->utc()]])['netSen'];
            if (! $progress['reached']) {
                $reached = false;
                $needed += (int) ($progress['neededPerDaySen'] ?? 0);
            }
        }
        if ($reached) {
            return ['state' => 'reached', 'percent' => 100, 'todayText' => SpaceDisplay::rm($today), 'neededText' => null, 'href' => $href];
        }

        return ['state' => 'set', 'percent' => $needed > 0 ? min(100, intdiv($today * 100, $needed)) : 0, 'todayText' => SpaceDisplay::rm($today), 'neededText' => SpaceDisplay::rm($needed), 'href' => $href];
    }

    /** @return array{new: int, returning: int} */
    private function mix(int $org, Branch $branch, string $period): array
    {
        $w = $this->window($branch, $period);
        $ids = Visit::query()->where('organisation_id', $org)->where('branch_id', $branch->id)->whereNull('cancelled_at')
            ->where('registered_at', '>=', $w['start']->utc())->where('registered_at', '<=', $w['end']->utc())->distinct()->pluck('patient_id');
        if ($ids->isEmpty()) {
            return ['new' => 0, 'returning' => 0];
        }
        $before = Visit::query()->where('organisation_id', $org)->whereNull('cancelled_at')->whereIn('patient_id', $ids)
            ->where('registered_at', '<', $w['start']->utc())->distinct()->pluck('patient_id');

        return ['new' => $ids->count() - $before->count(), 'returning' => $before->count()];
    }

    /** @return array<string, mixed> */
    private function card(int $org, Branch $branch, string $period): array
    {
        $mix = $this->mix($org, $branch, $period);
        $seen = $mix['new'] + $mix['returning'];
        $now = CarbonImmutable::now($branch->timezone);
        $first = $now->startOfMonth();
        $target = SalesTarget::query()->where('organisation_id', $org)->where('branch_id', $branch->id)->whereDate('month', $first->toDateString())->whereNull('doctor_user_id')->first();
        $month = InvoiceSalesProjection::netSales($org, [$branch->id => ['start' => $first->utc(), 'end' => $now->utc()]])['netSen'];

        return [
            'code' => $branch->code,
            'name' => $branch->name,
            'moneyText' => SpaceDisplay::rm($this->receipts($org, $branch, $this->window($branch, $period))),
            'visits' => $this->visits($org, $branch, $this->window($branch, $period)),
            'returningPercent' => $seen === 0 ? null : (int) round($mix['returning'] * 100 / $seen),
            'salesText' => SpaceDisplay::rm($month),
            'targetPercent' => $target === null ? null : (int) floor(max(0, $month) * 100 / max(1, (int) $target->amount_sen)),
        ];
    }

    /** @return list<array{title: string, href: string}> */
    private function links(User $actor): array
    {
        $rows = [
            [$actor->can('reports.daily_summary.view.branch'), 'Daily summary', route('reports.daily-summary.index', absolute: false)],
            [$actor->canAny(['payments.reconcile.branch', 'payments.cash_closing.view.branch']), 'Cash closing', route('cash-closings.index', absolute: false)],
            [$actor->can('visits.view.branch'), 'Registration board', route('registration.index', absolute: false)],
            [$actor->can('queue.view.branch'), 'Queue board', route('queue.index', absolute: false)],
            [$actor->can('insights.overview.view.organisation'), 'Reports', route('insights.overview', absolute: false)],
        ];

        return array_values(array_map(static fn (array $r): array => ['title' => $r[1], 'href' => $r[2]], array_filter($rows, static fn (array $r): bool => $r[0])));
    }
}
