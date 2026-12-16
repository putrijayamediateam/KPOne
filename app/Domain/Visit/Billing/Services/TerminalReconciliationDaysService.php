<?php

namespace App\Domain\Visit\Billing\Services;

use App\Domain\Organisation\Models\Branch;
use App\Domain\Visit\Billing\Models\PaymentMethod;
use App\Domain\Visit\Billing\Models\PaymentReconciliation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * CL3 (demo TerminalCheck): the days of a month beside Card Terminal Reconciliation, read only. For each day up to today,
 * whether every non-cash method that took receipts has a terminal close, and whether the latest close of a method
 * differs from KPJaya. Cash is counted on Daily cash closing, so a cash method counts here only when a close was
 * recorded for it. The caller has already checked the page permission and the active branch.
 */
final class TerminalReconciliationDaysService
{
    /**
     * @return array{month: string, rows: list<array{date: string, status: string, closedMethods: int, methodsWithReceipts: int}>}
     */
    public function days(Branch $branch, CarbonImmutable $date): array
    {
        $today = CarbonImmutable::now($branch->timezone)->startOfDay();
        $first = $date->setTimezone($branch->timezone)->startOfMonth()->startOfDay();
        $monthEnd = $first->endOfMonth()->startOfDay();
        $last = $monthEnd->lessThan($today) ? $monthEnd : $today;

        $nonCash = PaymentMethod::query()->where('organisation_id', $branch->organisation_id)
            // Anything not marked Cash, as Daily cash closing counts only methods marked Cash.
            ->where(fn ($q) => $q->whereNull('classification')->orWhere('classification', '!=', 'cash'))->pluck('id');
        // Posted receipts per branch-local day and non-cash method. received_at is stored as UTC without a zone.
        $receipts = DB::table('payments')
            ->where('organisation_id', $branch->organisation_id)->where('branch_id', $branch->id)
            ->whereIn('payment_method_id', $nonCash)->where('status', 'posted')
            ->where('received_at', '>=', $first->utc())->where('received_at', '<', $last->addDay()->utc())
            ->selectRaw("((received_at at time zone 'UTC') at time zone ?)::date as day, payment_method_id", [$branch->timezone])
            ->distinct()->get()
            ->groupBy(fn (object $row): string => (string) $row->day)
            ->map(fn ($rows) => $rows->pluck('payment_method_id')->map(fn ($id): int => (int) $id)->unique()->values());
        // The latest revision of each method's close per day decides that method's state.
        $latest = PaymentReconciliation::query()
            ->where('organisation_id', $branch->organisation_id)->where('branch_id', $branch->id)
            ->whereDate('business_date', '>=', $first->toDateString())->whereDate('business_date', '<=', $last->toDateString())
            ->orderByDesc('revision')->get()
            ->groupBy(fn (PaymentReconciliation $r): string => $r->business_date->toDateString())
            ->map(fn ($rows) => $rows->unique('payment_method_id')->values());

        $rows = [];
        for ($day = $last; $day->greaterThanOrEqualTo($first); $day = $day->subDay()) {
            $key = $day->toDateString();
            $withReceipts = $receipts->get($key, collect());
            $closes = $latest->get($key, collect());
            $closed = $closes->pluck('payment_method_id')->map(fn ($id): int => (int) $id);
            $missing = $withReceipts->diff($closed)->isNotEmpty();
            $differs = $closes->contains(fn (PaymentReconciliation $r): bool => $r->payment_total_variance_sen !== 0 || $r->payment_count_variance !== 0);
            $status = match (true) {
                $missing => $day->equalTo($today) ? 'open' : 'not_recorded',
                $differs => 'difference',
                $closes->isNotEmpty() => 'recorded',
                default => 'nothing',
            };
            $rows[] = ['date' => $key, 'status' => $status, 'closedMethods' => $closes->count(), 'methodsWithReceipts' => $withReceipts->count()];
        }

        return ['month' => $first->format('Y-m'), 'rows' => $rows];
    }
}
