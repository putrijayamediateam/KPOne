<?php

namespace App\Domain\Organisation\Inventory\Services;

use App\Domain\Audit\AuditRecorder;
use App\Domain\Organisation\Inventory\Models\StockMovement;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Visit\Billing\PanelMedicines\PanelMedicineLimits;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * STK-44: the medicine sales page (owner decision 26; permission P9, Director and Finance Officer). Read only: nothing is
 * written except one audit row each time the page is opened. Figures are KPJaya defaults, not accounting advice
 * (StockValuationReportService::BANNER).
 *
 * Everything follows the invoice, so a line's sale, quantity and cost stay together:
 * - Sales: medicine lines of invoices finalised in the month (each invoice's branch time zone) and still finalised,
 *   before invoice-level adjustments (an adjustment is not split across lines), as STK-28 and Insights do.
 * - Units and cost: the dispensing movements of each line's dispensary item, valued by the STK-27 engine replayed up to
 *   now for those SKUs only. A movement's cost is fixed when it happens, so replaying further changes nothing earlier.
 * - A line at RM 0.00 is "given free": its cost counts, it is not "sold below cost".
 * - A medicine with any uncosted dispensed quantity has "cost not complete": no cost, profit or margin, and it is left
 *   out of the profit and margin totals.
 */
final class MedicineSalesReportService
{
    public const PERMISSION = 'inventory.medicine_sales.view.organisation';

    public const TOP = 25;

    public const PAGE = 25;

    public const MONTHS = 24;

    public const RANKS = ['sales', 'profit'];

    public function __construct(private WeightedAverageCostService $cost, private AuditRecorder $audit) {}

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function report(User $actor, Branch $active, array $query, int $top = self::TOP): array
    {
        abort_unless($actor->can(self::PERMISSION), 403);
        $organisationId = (int) $actor->organisation_id;
        $branches = Branch::query()->where('organisation_id', $organisationId)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'timezone']);
        $zone = (string) ($active->timezone ?: config('app.timezone'));
        $now = CarbonImmutable::now($zone);
        $months = $this->months($now);
        $filters = $this->filters($query, array_values($branches->pluck('id')->map(fn ($id): int => (int) $id)->all()), (int) $active->id, array_keys($months));
        $scope = $filters['branch'];
        // "All branches" reads every branch of the organisation, active or not, so a branch closed later never drops
        // out of past months. The picker offers active branches only.
        $inScope = $scope === 'all'
            ? Branch::query()->where('organisation_id', $organisationId)->orderBy('name')->get(['id', 'name', 'timezone'])
            : $branches->where('id', (int) $scope)->values();

        $range = $filters['from'] !== null && $filters['to'] !== null ? [$filters['from'], $filters['to']] : self::monthRange($filters['month']);
        $lines = $this->lines($organisationId, array_values($inScope->all()), $range);
        // Menu 6 (owner, 15 Dec 2026): who pays, over the last six full months, and a forecast for the next three.
        $history = [];
        foreach (array_reverse(array_slice(array_keys($months), 1, 6)) as $month) {
            $history[] = ['month' => $month, 'label' => $months[$month], ...$this->payerTotals($organisationId, array_values($inScope->all()), $month)];
        }
        $computed = $this->compute($organisationId, $lines);
        $rows = $this->rank($computed['medicines'], $filters['rank']);
        $below = array_values(array_filter($computed['medicines'], fn (array $m): bool => $m['belowLines'] > 0));
        usort($below, fn (array $a, array $b): int => [$b['shortfallSen'], $a['medicine'], $a['id']] <=> [$a['shortfallSen'], $b['medicine'], $b['id']]);
        $belowPages = max(1, (int) ceil(count($below) / self::PAGE));
        // PNL-MED-5: medicines whose cost a unit is above a Panel's price limit, on each Panel's list in force at the end of
        // the month (today for the current month). The clinic loses money on each such Panel claim.
        $monthEnd = min($range[1], $now->toDateString());
        $limits = app(PanelMedicineLimits::class)->onDate($organisationId, array_values(array_filter(array_column($computed['medicines'], 'id'))), $monthEnd);
        $aboveLimit = [];
        foreach ($computed['medicines'] as $m) {
            foreach ($limits[$m['id']] ?? [] as $limit) {
                if ($m['unitCostSen'] !== null && $m['unitCostSen'] > $limit['limitSen']) {
                    $aboveLimit[] = ['id' => $m['id'], 'medicine' => $m['medicine'], 'code' => $m['code'], 'unit' => $m['units'][0]['unit'] ?? '',
                        'panel' => $limit['panel'], 'unitCostSen' => $m['unitCostSen'], 'limitSen' => $limit['limitSen'], 'panelSen' => $m['panelSen']];
                }
            }
        }
        usort($aboveLimit, fn (array $a, array $b): int => [$b['unitCostSen'] - $b['limitSen'], $a['medicine'], $a['panel']] <=> [$a['unitCostSen'] - $a['limitSen'], $b['medicine'], $b['panel']]);
        $belowPage = min($filters['belowPage'], $belowPages);

        abort_if($this->audit->record('inventory.medicine_sales.viewed', null, [
            'month' => $filters['month'], 'from' => $range[0], 'to' => $range[1], 'scope' => $scope === 'all' ? 'all' : 'branch', 'branch_id' => $scope === 'all' ? null : (int) $scope, 'rank' => $filters['rank'],
        ], $actor, $active) === null, 503, 'The page could not be recorded, so it was not shown.');

        return [
            'banner' => StockValuationReportService::BANNER,
            'filters' => ['month' => $filters['month'], 'from' => $range[0], 'to' => $range[1], 'branch' => $scope === 'all' ? 'all' : (string) $scope, 'rank' => $filters['rank'], 'belowPage' => $belowPage],
            'months' => array_map(fn (string $value, string $label): array => ['value' => $value, 'label' => $label], array_keys($months), array_values($months)),
            'monthLabel' => $months[$filters['month']],
            'branches' => $branches->map(fn (Branch $b): array => ['id' => (string) $b->id, 'name' => (string) $b->name])->values()->all(),
            'scopeLabel' => $scope === 'all' ? 'All branches' : (string) $inScope->first()?->name,
            'generatedAt' => $now->format('j M Y, g:i A'),
            'summary' => $computed['summary'],
            'rows' => array_slice($rows, 0, $top),
            'medicineCount' => count($rows),
            'payerHistory' => $history,
            // The forecast starts with the current month, so the chart runs on from the last full month with no gap.
            'forecast' => self::forecast($history, $now->startOfMonth()->subMonthNoOverflow()),
            // Self pay vs panel follow-up (owner, 15 Dec 2026): Panel sales per Panel company, last full month and the one before.
            'panelCompanies' => self::panelCompanies(
                $this->panelTotals($organisationId, array_values($inScope->all()), $history[count($history) - 1]['month']),
                $this->panelTotals($organisationId, array_values($inScope->all()), $history[count($history) - 2]['month']),
            ),
            'aboveLimit' => array_slice($aboveLimit, 0, self::PAGE),
            'aboveLimitTotal' => count($aboveLimit),
            // Owner, 21 Dec 2026 (card A): the prototype's "Medicine sales checks" table, over every medicine of the period.
            'checks' => [
                'belowLines' => $computed['summary']['belowLines'],
                'shortfallSen' => array_sum(array_column($below, 'shortfallSen')),
                'aboveLimit' => count($aboveLimit),
                'aboveLimitSen' => array_sum(array_map(fn (array $a): int => $a['unitCostSen'] - $a['limitSen'], $aboveLimit)),
                'freeLines' => $computed['summary']['freeLines'],
            ],
            'below' => ['rows' => array_slice($below, ($belowPage - 1) * self::PAGE, self::PAGE), 'page' => $belowPage, 'lastPage' => $belowPages, 'total' => count($below)],
        ];
    }

    /** @return array<string, string> month value (Y-m) => label, newest first; the current month is "(to date)" */
    private function months(CarbonImmutable $now): array
    {
        $months = [];
        $first = $now->startOfMonth();
        for ($i = 0; $i < self::MONTHS; $i++) {
            $m = $first->subMonthsNoOverflow($i);
            $months[$m->format('Y-m')] = $m->format('F Y').($i === 0 ? ' (to date)' : '');
        }

        return $months;
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  list<int>  $branchIds
     * @param  list<string>  $months
     * @return array{month: string, branch: string, rank: string, belowPage: int, from: ?string, to: ?string}
     */
    private function filters(array $query, array $branchIds, int $active, array $months): array
    {
        $data = Validator::make($query, [
            'month' => ['nullable', 'string', Rule::in($months)],
            'branch' => ['nullable', 'string', 'max:20'],
            'rank' => ['nullable', 'string', Rule::in(self::RANKS)],
            'below_page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], [
            'month.in' => 'Choose one of the last '.self::MONTHS.' months.',
            'rank.in' => 'Rank by Sales or Gross profit.',
        ])->validate();
        $scope = (string) ($data['branch'] ?? $active);
        if ($scope !== 'all' && ! in_array((int) $scope, $branchIds, true)) {
            throw ValidationException::withMessages(['branch' => 'Choose a branch, or All branches.']);
        }

        return [
            'month' => (string) ($data['month'] ?? $months[0]),
            'branch' => $scope === 'all' ? 'all' : (string) (int) $scope,
            'rank' => (string) ($data['rank'] ?? 'sales'),
            'belowPage' => (int) ($data['below_page'] ?? 1),
            // Owner, 21 Dec 2026 (card A): the prototype's period filter; From and To (both given) replace the month.
            'from' => isset($data['from'], $data['to']) ? (string) $data['from'] : null,
            'to' => isset($data['from'], $data['to']) ? (string) $data['to'] : null,
        ];
    }

    /**
     * Medicine lines of invoices finalised in the month, still finalised, each cut in its own branch's time zone.
     *
     * @param  list<Branch>  $branches
     * @param  array{0: string, 1: string}  $range
     * @return list<\stdClass>
     */
    private function lines(int $organisationId, array $branches, array $range): array
    {
        if ($branches === []) {
            return [];
        }

        $rows = $this->scoped($organisationId, $branches, $range)
            ->orderBy('l.id')
            // PKG-4c: an item sold inside a package counts at its share of the package price, not RM 0.00.
            ->get(['l.id', DB::raw('coalesce(l.package_share_sen, l.line_total_sen) as line_total_sen'), DB::raw('l.catalogue_package_id is not null as in_package'), 'l.dispensary_item_id', 'd.medicine_catalogue_item_id', 'v.coverage_type as payer', 'l.invoice_id'])->all();

        return array_values($rows);
    }

    /**
     * @param  list<\stdClass>  $lines
     * @return array{medicines: list<array<string, mixed>>, summary: array<string, mixed>}
     */
    private function compute(int $organisationId, array $lines): array
    {
        $items = array_values(array_unique(array_map(fn (\stdClass $l): int => (int) $l->dispensary_item_id, $lines)));
        // One query: every dispensing movement of those dispensary items, through their batch allocations.
        $movements = $items === [] ? collect() : DB::table('stock_movements as m')
            ->join('dispensary_item_batch_allocations as a', 'a.id', '=', 'm.dispensary_item_batch_allocation_id')
            ->join('inventory_skus as s', 's.id', '=', 'm.inventory_sku_id')
            ->where('m.organisation_id', $organisationId)->where('m.movement_type', StockMovement::TYPE_DISPENSE)
            ->whereIn('a.dispensary_item_id', $items)
            ->get(['m.id', 'm.inventory_sku_id', 'a.dispensary_item_id', 's.stock_unit']);
        $skuIds = array_values(array_unique($movements->pluck('inventory_sku_id')->map(fn ($id): int => (int) $id)->all()));
        $replay = $skuIds === [] ? ['movements' => []] : $this->cost->replay($organisationId, null, $skuIds);

        /** @var array<int, array{milliSen: int, uncosted: int, estimate: bool, units: array<string, int>}> $byItem */
        $byItem = [];
        foreach ($movements as $row) {
            $m = $replay['movements'][(int) $row->id] ?? null;
            $item = (int) $row->dispensary_item_id;
            $entry = $byItem[$item] ?? ['milliSen' => 0, 'uncosted' => 0, 'estimate' => false, 'units' => []];
            if ($m === null) {
                // Not replayed (should not happen): treat the whole line as uncosted rather than free.
                $entry['uncosted']++;
            } else {
                $entry['milliSen'] += (int) $m['value_milli_sen'];
                $entry['uncosted'] += (int) $m['uncosted_quantity'];
                $entry['estimate'] = $entry['estimate'] || (bool) $m['estimate'];
                $unit = (string) $row->stock_unit;
                $entry['units'][$unit] = ($entry['units'][$unit] ?? 0) + (int) $m['quantity'];
            }
            $byItem[$item] = $entry;
        }

        /** @var array<int, array<string, mixed>> $medicines */
        $medicines = [];
        // Menu 6 (owner, 15 Dec 2026): the same lines split by who pays for the visit. A line with no visit is "other".
        $payers = [];
        foreach ($lines as $line) {
            $id = (int) $line->medicine_catalogue_item_id;
            $c = $byItem[(int) $line->dispensary_item_id] ?? ['milliSen' => 0, 'uncosted' => 0, 'estimate' => false, 'units' => []];
            $sales = (int) $line->line_total_sen;
            $med = $medicines[$id] ?? ['id' => $id, 'salesSen' => 0, 'costMilliSen' => 0, 'uncosted' => false, 'estimate' => false, 'units' => [], 'belowLines' => 0, 'shortfallMilliSen' => 0, 'freeLines' => 0, 'packageLines' => 0, 'selfPaySen' => 0, 'panelSen' => 0, 'invoices' => []];
            $med['salesSen'] += $sales;
            $med['invoices'][(int) ($line->invoice_id ?? 0)] = true;
            $med['packageLines'] += (bool) ($line->in_package ?? false) ? 1 : 0;
            $med['costMilliSen'] += $c['milliSen'];
            // A line with no dispensing movement at all has no cost to show.
            $lineUncosted = $c['uncosted'] > 0 || $c['units'] === [];
            $payer = in_array($line->payer ?? null, ['self_pay', 'panel'], true) ? (string) $line->payer : 'other';
            $p = $payers[$payer] ?? ['payer' => $payer, 'salesSen' => 0, 'lines' => 0, 'completeSalesSen' => 0, 'costMilliSen' => 0, 'incompleteLines' => 0];
            $p['salesSen'] += $sales;
            $p['lines']++;
            if ($lineUncosted) {
                $p['incompleteLines']++;
            } else {
                $p['completeSalesSen'] += $sales;
                $p['costMilliSen'] += $c['milliSen'];
            }
            $payers[$payer] = $p;
            // PNL-MED-5: each medicine's own split by who pays.
            if ($payer !== 'other') {
                $med[$payer === 'self_pay' ? 'selfPaySen' : 'panelSen'] += $sales;
            }
            $med['uncosted'] = $med['uncosted'] || $lineUncosted;
            $med['estimate'] = $med['estimate'] || $c['estimate'];
            foreach ($c['units'] as $unit => $qty) {
                $med['units'][$unit] = ($med['units'][$unit] ?? 0) + $qty;
            }
            if ($sales === 0) {
                $med['freeLines']++;
            } elseif (! $lineUncosted && $sales * 1000 < $c['milliSen']) {
                $med['belowLines']++;
                $med['shortfallMilliSen'] += $c['milliSen'] - $sales * 1000;
            }
            $medicines[$id] = $med;
        }

        $names = $medicines === [] ? [] : DB::table('medicine_catalogue_items')->where('organisation_id', $organisationId)
            ->whereIn('id', array_keys($medicines))->get(['id', 'display_name', 'code'])->keyBy('id')->all();
        $out = [];
        $totals = ['salesSen' => 0, 'costMilliSen' => 0, 'completeSalesSen' => 0, 'completeCostMilliSen' => 0, 'incomplete' => 0, 'belowLines' => 0, 'freeLines' => 0, 'packageLines' => 0, 'estimate' => false];
        foreach ($medicines as $id => $med) {
            $complete = ! $med['uncosted'];
            $costSen = WeightedAverageCostService::sen($med['costMilliSen']);
            $profitSen = $complete ? $med['salesSen'] - $costSen : null;
            $units = $med['units'];
            ksort($units);
            $out[] = [
                'id' => $id,
                // Defensive only: dispensary_items.medicine_catalogue_item_id is NOT NULL (2026_09_04_000100), so 0 can't occur.
                'medicine' => $id === 0 ? 'Dispensed without a medicine link' : (string) ($names[$id]->display_name ?? 'Medicine'),
                'code' => (string) ($names[$id]->code ?? ''),
                'units' => array_map(fn (int|string $unit, int $milli): array => ['unit' => (string) $unit, 'quantity' => self::quantity($milli)], array_keys($units), array_values($units)),
                'salesSen' => $med['salesSen'],
                'costSen' => $complete ? $costSen : null,
                'profitSen' => $profitSen,
                'marginPercent' => $profitSen !== null && $med['salesSen'] > 0 ? round($profitSen / $med['salesSen'] * 100, 1) : null,
                'costComplete' => $complete,
                'estimate' => $complete && $med['estimate'],
                'belowLines' => $med['belowLines'],
                'shortfallSen' => WeightedAverageCostService::sen($med['shortfallMilliSen']),
                'freeLines' => $med['freeLines'],
                'selfPaySen' => $med['selfPaySen'],
                'panelSen' => $med['panelSen'],
                // PNL-MED-5: our cost a unit, only when the cost is complete and every unit dispensed is the same stock unit.
                'unitCostSen' => $complete && count($units) === 1 && array_sum($units) > 0 ? (int) round($med['costMilliSen'] / array_sum($units)) : null,
                'packageLines' => $med['packageLines'],
                // Owner, 21 Dec 2026 (card A): the prototype's Bills column, invoices with this medicine.
                'bills' => count($med['invoices']),
            ];
            $totals['salesSen'] += $med['salesSen'];
            $totals['belowLines'] += $med['belowLines'];
            $totals['freeLines'] += $med['freeLines'];
            $totals['packageLines'] += $med['packageLines'];
            if ($complete) {
                $totals['completeSalesSen'] += $med['salesSen'];
                $totals['completeCostMilliSen'] += $med['costMilliSen'];
                $totals['estimate'] = $totals['estimate'] || $med['estimate'];
            } else {
                $totals['incomplete']++;
            }
        }
        $profit = $totals['completeSalesSen'] - WeightedAverageCostService::sen($totals['completeCostMilliSen']);
        $payerRows = [];
        foreach (['self_pay', 'panel', 'other'] as $key) {
            if (isset($payers[$key])) {
                $p = $payers[$key];
                $cost = WeightedAverageCostService::sen($p['costMilliSen']);
                // Profit only over lines with a complete cost, as for the medicines above.
                $payerRows[] = ['payer' => $key, 'salesSen' => $p['salesSen'], 'lines' => $p['lines'], 'costSen' => $cost, 'profitSen' => $p['completeSalesSen'] - $cost, 'incompleteLines' => $p['incompleteLines']];
            }
        }

        return [
            'medicines' => $out,
            'summary' => [
                'salesSen' => $totals['salesSen'],
                'costSen' => WeightedAverageCostService::sen($totals['completeCostMilliSen']),
                'profitSen' => $profit,
                // The margin's denominator is the sales of medicines whose cost is complete only.
                'marginPercent' => $totals['completeSalesSen'] > 0 ? round($profit / $totals['completeSalesSen'] * 100, 1) : null,
                'estimate' => $totals['estimate'],
                'incompleteMedicines' => $totals['incomplete'],
                'belowLines' => $totals['belowLines'],
                'freeLines' => $totals['freeLines'],
                'packageLines' => $totals['packageLines'],
                'lineCount' => count($lines),
                'payers' => $payerRows,
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $medicines
     * @return list<array<string, mixed>>
     */
    private function rank(array $medicines, string $rank): array
    {
        usort($medicines, function (array $a, array $b) use ($rank): int {
            if ($rank === 'profit') {
                // Complete costs first, by profit; incomplete ones after, by sales.
                $ka = [$a['profitSen'] === null ? 1 : 0, $a['profitSen'] === null ? -$a['salesSen'] : -$a['profitSen']];
                $kb = [$b['profitSen'] === null ? 1 : 0, $b['profitSen'] === null ? -$b['salesSen'] : -$b['profitSen']];
            } else {
                $ka = [0, -$a['salesSen']];
                $kb = [0, -$b['salesSen']];
            }

            return [...$ka, $a['medicine'], $a['id']] <=> [...$kb, $b['medicine'], $b['id']];
        });
        foreach ($medicines as $i => $m) {
            $medicines[$i]['rank'] = $i + 1;
        }

        return $medicines;
    }

    private static function quantity(int $milli): string
    {
        $whole = intdiv($milli, 1000);
        $fraction = $milli % 1000;

        return number_format($whole).($fraction === 0 ? '' : rtrim('.'.str_pad((string) $fraction, 3, '0', STR_PAD_LEFT), '0'));
    }

    /**
     * Medicine lines of invoices finalised in the month and still finalised, each branch cut in its own time zone.
     *
     * @param  list<Branch>  $branches
     */
    /** @return array{0: string, 1: string} the first and last day (Y-m-d) of a month (Y-m) */
    private static function monthRange(string $month): array
    {
        $first = CarbonImmutable::parse($month.'-01');

        return [$first->toDateString(), $first->endOfMonth()->toDateString()];
    }

    /**
     * @param  list<Branch>  $branches
     * @param  string|array{0: string, 1: string}  $range
     */
    private function scoped(int $organisationId, array $branches, string|array $range): Builder
    {
        return DB::table('invoice_lines as l')->join('invoices as i', 'i.id', '=', 'l.invoice_id')->join('dispensary_items as d', 'd.id', '=', 'l.dispensary_item_id')->leftJoin('visits as v', 'v.id', '=', 'i.visit_id')
            ->where('l.organisation_id', $organisationId)->where('i.organisation_id', $organisationId)
            ->where('l.line_type', 'medicine')->where('i.status', 'finalized')
            ->where(function ($q) use ($branches, $range): void {
                [$from, $to] = is_array($range) ? $range : self::monthRange($range);
                foreach ($branches as $branch) {
                    $zone = (string) ($branch->timezone ?: config('app.timezone'));
                    $start = CarbonImmutable::parse($from.' 00:00:00', $zone);
                    $end = CarbonImmutable::parse($to.' 00:00:00', $zone)->addDay();
                    $q->orWhere(fn ($b) => $b->where('i.branch_id', $branch->id)
                        ->where('i.finalized_at', '>=', $start->utc()->toDateTimeString())
                        ->where('i.finalized_at', '<', $end->utc()->toDateTimeString()));
                }
            });
    }

    /**
     * Medicine sales of one month by who pays for the visit (self_pay, panel, other), in sen.
     *
     * @param  list<Branch>  $branches
     * @return array{self_pay: int, panel: int, other: int}
     */
    private function payerTotals(int $organisationId, array $branches, string $month): array
    {
        $totals = ['self_pay' => 0, 'panel' => 0, 'other' => 0];
        if ($branches === []) {
            return $totals;
        }
        $rows = $this->scoped($organisationId, $branches, $month)
            ->groupBy('v.coverage_type')->selectRaw('v.coverage_type as payer, sum(coalesce(l.package_share_sen, l.line_total_sen)) as sen')->get();
        foreach ($rows as $row) {
            $payer = in_array($row->payer, ['self_pay', 'panel'], true) ? (string) $row->payer : 'other';
            $totals[$payer] += (int) $row->sen;
        }

        return $totals;
    }

    /**
     * Medicine sales of Panel visits in one month, per Panel company, in sen.
     *
     * @param  list<Branch>  $branches
     * @return array<int, array{name: string, sen: int}> panel id => name and sales
     */
    private function panelTotals(int $organisationId, array $branches, string $month): array
    {
        if ($branches === []) {
            return [];
        }
        $rows = $this->scoped($organisationId, $branches, $month)->where('v.coverage_type', 'panel')
            ->leftJoin('panels as p', 'p.id', '=', 'v.panel_id')
            ->groupBy('v.panel_id')->selectRaw('v.panel_id, max(coalesce(p.name, v.coverage_panel_name_snapshot)) as name, sum(coalesce(l.package_share_sen, l.line_total_sen)) as sen')->get();
        $totals = [];
        foreach ($rows as $row) {
            $totals[(int) $row->panel_id] = ['name' => (string) $row->name, 'sen' => (int) $row->sen];
        }

        return $totals;
    }

    /**
     * One row per Panel company with sales in either month, biggest last month first: its sales, the change from the month
     * before (null when it had none) and its share of all Panel sales last month.
     *
     * @param  array<int, array{name: string, sen: int}>  $last
     * @param  array<int, array{name: string, sen: int}>  $before
     * @return list<array{panel: string, lastSen: int, beforeSen: int, changePercent: float|null, sharePercent: int}>
     */
    public static function panelCompanies(array $last, array $before): array
    {
        $total = array_sum(array_column($last, 'sen'));
        $rows = [];
        foreach (array_unique([...array_keys($last), ...array_keys($before)]) as $id) {
            $now = $last[$id]['sen'] ?? 0;
            $was = $before[$id]['sen'] ?? 0;
            $rows[] = [
                'panel' => $last[$id]['name'] ?? $before[$id]['name'],
                'lastSen' => $now,
                'beforeSen' => $was,
                'changePercent' => $was > 0 ? round(($now - $was) * 100 / $was, 1) : null,
                'sharePercent' => $total > 0 ? (int) round($now * 100 / $total) : 0,
            ];
        }
        usort($rows, fn (array $a, array $b): int => [$b['lastSen'], $a['panel']] <=> [$a['lastSen'], $b['panel']]);

        return $rows;
    }

    /**
     * Menu 6: the forecast for the three months after the last full month, per payer. The base is the average of the last three full
     * months; it grows by the change from the three months before, held within 15% either way and spread evenly
     * over the three months ahead. A guide, not a promise.
     *
     * @param  list<array{month: string, label: string, self_pay: int, panel: int, other: int}>  $history
     * @return array{growthPercent: array{self_pay: float, panel: float}, months: list<array{label: string, self_pay: int, panel: int}>}
     */
    public static function forecast(array $history, CarbonImmutable $lastFullMonth): array
    {
        $growth = [];
        $base = [];
        foreach (['self_pay', 'panel'] as $payer) {
            $values = array_column($history, $payer);
            $recent = array_sum(array_slice($values, -3)) / 3;
            $before = array_sum(array_slice($values, -6, 3)) / 3;
            $growth[$payer] = $before > 0 ? max(-0.15, min(0.15, ($recent - $before) / $before)) : 0.0;
            $base[$payer] = $recent;
        }
        $months = [];
        for ($n = 1; $n <= 3; $n++) {
            $months[] = ['label' => $lastFullMonth->addMonthsNoOverflow($n)->format('F Y')]
                + array_map(fn (string $payer): int => (int) round($base[$payer] * (1 + $growth[$payer] * $n / 3)), ['self_pay' => 'self_pay', 'panel' => 'panel']);
        }

        return ['growthPercent' => ['self_pay' => round($growth['self_pay'] * 100, 1), 'panel' => round($growth['panel'] * 100, 1)], 'months' => $months];
    }
}
