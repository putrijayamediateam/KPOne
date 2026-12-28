<?php

namespace App\Domain\Organisation\Inventory\Services;

use App\Domain\Access\BranchAccessService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use stdClass;

/**
 * Inventory rebuild, Menu 3 (owner pick C, 15 Dec 2026): the Purchasing "Suppliers" list, read only. Everyone who views
 * Inventory sees the suppliers, their payment terms and how many price-list items they have; a person with cost view
 * also sees each supplier's credit limit, this month's spend and the amount owed, across every branch.
 *
 * Spend this month = matched or accepted bills dated in the current month (branch-local). Owed = matched or accepted
 * bills with no Paid in Bukku record, held bills included (a hold pauses payment, the money is still owed); overdue is
 * the part of that past its due date. KPJaya pays nothing: these figures only read the bills already recorded.
 */
final class SupplierAccountService
{
    public const PER_PAGE = 25;

    /** @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function page(User $actor, array $query): array
    {
        $actor = $actor->fresh()?->load(['roles.permissions', 'permissions']);
        abort_unless($actor && $actor->is_active && $actor->can('inventory.view.branch'), 403);
        $branches = app(BranchAccessService::class);
        $branch = $branches->activeBranch($actor);
        abort_unless($branch && $branches->hasEffectiveAssignment($actor, $branch), 403);
        $data = Validator::make($query, [
            'q' => ['nullable', 'string', 'max:100'],
            'show' => ['nullable', 'in:active,unset,inactive'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
        ])->validate();
        $cost = $actor->can(SupplierTermsService::COST_PERMISSION);
        $organisationId = (int) $actor->organisation_id;
        $show = $data['show'] ?? 'active';

        $matching = DB::table('inventory_suppliers')->where('organisation_id', $organisationId)
            ->when(filled($data['q'] ?? null), fn ($q) => $q->where('name', 'ilike', '%'.addcslashes((string) $data['q'], '%_\\').'%'));
        $counts = (clone $matching)->selectRaw('COUNT(*) FILTER (WHERE is_active) AS active,
            COUNT(*) FILTER (WHERE is_active AND payment_terms_days IS NULL) AS unset, COUNT(*) FILTER (WHERE NOT is_active) AS inactive')->first();
        $suppliers = $matching->where('is_active', $show !== 'inactive')
            ->when($show === 'unset', fn ($q) => $q->whereNull('payment_terms_days'))
            ->orderBy('name')->orderBy('id')
            ->paginate(self::PER_PAGE, ['id', 'public_id', 'code', 'name', 'is_active', 'lock_version', 'payment_terms_days', 'credit_limit_sen'], 'page', (int) ($data['page'] ?? 1));
        /** @var list<stdClass> $rows */
        $rows = $suppliers->items();
        $ids = array_map(fn (stdClass $row): int => (int) $row->id, $rows);
        $items = $ids === [] ? collect() : DB::table('inventory_supplier_sku_terms')->where('organisation_id', $organisationId)
            ->whereIn('inventory_supplier_id', $ids)->where('is_active', true)
            ->groupBy('inventory_supplier_id')->selectRaw('inventory_supplier_id, count(*) as total, min(lead_time_days) as fastest, max(lead_time_days) as slowest')->get()->keyBy('inventory_supplier_id');
        $money = $cost ? $this->money($organisationId, $branch->timezone, $ids) : [];

        return [
            'expectedBranchId' => $branch->id,
            'canSeeMoney' => $cost,
            // The credit limit is saved through the supplier settings update, which checks both permissions again.
            'canEditLimit' => $cost && $actor->can(SupplierAdministrationService::PERMISSION) && $actor->can(SupplierSettingsService::PERMISSION),
            // Page 14 (24 Dec 2026): the prototype's small Edit terms pop-up saves through the same supplier settings update.
            'canEditTerms' => $actor->can(SupplierAdministrationService::PERMISSION) && $actor->can(SupplierSettingsService::PERMISSION),
            'month' => CarbonImmutable::now($branch->timezone)->format('M Y'),
            'filters' => ['q' => $data['q'] ?? '', 'show' => $show],
            'counts' => ['active' => (int) $counts?->active, 'unset' => (int) $counts?->unset, 'inactive' => (int) $counts?->inactive],
            'rows' => array_map(function (stdClass $row) use ($items, $money, $cost): array {
                $base = [
                    'publicId' => $row->public_id,
                    'name' => $row->name,
                    'active' => (bool) $row->is_active,
                    'lockVersion' => (int) $row->lock_version,
                    'paymentTermsDays' => $row->payment_terms_days === null ? null : (int) $row->payment_terms_days,
                    'priceListItems' => (int) ($items[$row->id]->total ?? 0),
                    // UI parity (prototype "Code" and "Lead time"): the lead time from the supplier's active price list rows.
                    'code' => (string) $row->code,
                    'leadTime' => isset($items[$row->id]) ? ((int) $items[$row->id]->fastest === (int) $items[$row->id]->slowest
                        ? $items[$row->id]->fastest.' days' : $items[$row->id]->fastest.' to '.$items[$row->id]->slowest.' days') : null,
                ];
                if (! $cost) {
                    return $base;
                }
                $figures = $money[(int) $row->id] ?? ['spend' => 0, 'owed' => 0, 'overdue' => 0];
                $limit = $row->credit_limit_sen === null ? null : (int) $row->credit_limit_sen;

                return [...$base, 'creditLimitSen' => $limit, 'spendThisMonthSen' => $figures['spend'], 'owedSen' => $figures['owed'],
                    'overdueSen' => $figures['overdue'], 'overLimit' => $limit !== null && $figures['owed'] > $limit];
            }, $rows),
            'page' => $suppliers->currentPage(),
            'lastPage' => $suppliers->lastPage(),
            'total' => $suppliers->total(),
        ];
    }

    /**
     * @param  list<int>  $supplierIds
     * @return array<int, array{spend: int, owed: int, overdue: int}>
     */
    public function money(int $organisationId, string $timezone, array $supplierIds): array
    {
        if ($supplierIds === []) {
            return [];
        }
        $today = CarbonImmutable::now($timezone);
        $paid = 'EXISTS (SELECT 1 FROM inventory_supplier_invoice_payments p WHERE p.supplier_invoice_id = i.id AND p.undone_at IS NULL)';
        $figures = [];
        foreach (DB::table('inventory_supplier_invoices as i')->where('i.organisation_id', $organisationId)
            ->whereIn('i.supplier_id', $supplierIds)->whereIn('i.status', SupplierInvoiceService::PAYABLE)
            ->groupBy('i.supplier_id')
            ->selectRaw("i.supplier_id,
                COALESCE(SUM(i.lines_total_sen) FILTER (WHERE i.invoice_date BETWEEN ? AND ?), 0) AS spend,
                COALESCE(SUM(i.lines_total_sen) FILTER (WHERE NOT {$paid}), 0) AS owed,
                COALESCE(SUM(i.lines_total_sen) FILTER (WHERE NOT {$paid} AND i.due_date < ?), 0) AS overdue",
                [$today->startOfMonth()->toDateString(), $today->endOfMonth()->toDateString(), $today->toDateString()])
            ->get() as $row) {
            $figures[(int) $row->supplier_id] = ['spend' => (int) $row->spend, 'owed' => (int) $row->owed, 'overdue' => (int) $row->overdue];
        }

        return $figures;
    }
}
