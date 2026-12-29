<?php

namespace App\Domain\Visit\Billing\Services;

use App\Domain\Organisation\Models\Branch;
use App\Domain\Visit\Billing\Models\PaymentMethod;
use App\Domain\Visit\Billing\Models\PaymentReconciliation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Card Terminal Reconciliation page data, read only: one branch-day's terminal closes beside the KPJaya receipts per
 * payment method. Billing page 4 (owner, 24 Dec 2026): shown on End of day under the cash closing, and on its own page.
 */
final class TerminalReconciliationPage
{
    public function __construct(private TerminalReconciliationDaysService $days) {}

    /** @return array<string, mixed> */
    public function data(User $actor, Branch $branch, CarbonImmutable $localDate): array
    {
        $businessDate = $localDate->format('Y-m-d');
        $days = $this->days;
        $start = $localDate->startOfDay()->utc();
        $end = $localDate->addDay()->startOfDay()->utc();

        $methods = PaymentMethod::query()
            ->where('organisation_id', $actor->organisation_id)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
        $methodNames = $methods->pluck('name', 'id');
        $totals = DB::table('payments')
            ->where('organisation_id', $actor->organisation_id)
            ->where('branch_id', $branch->id)
            ->whereIn('payment_method_id', $methods->pluck('id'))
            ->whereIn('status', ['posted', 'reversed'])
            ->where('received_at', '>=', $start)
            ->where('received_at', '<', $end)
            ->selectRaw('payment_method_id, status, COUNT(*) as payment_count, COALESCE(SUM(amount_sen), 0) as payment_total_sen')
            ->groupBy('payment_method_id', 'status')
            ->get()
            ->keyBy(fn (object $row): string => $row->payment_method_id.':'.$row->status);
        $reconciliations = PaymentReconciliation::query()
            ->where('organisation_id', $actor->organisation_id)
            ->where('branch_id', $branch->id)
            ->whereDate('business_date', $businessDate)
            ->orderByDesc('revision')
            ->limit(30)
            ->get()
            ->map(fn (PaymentReconciliation $reconciliation): array => [
                'publicId' => $reconciliation->public_id,
                'method' => $methodNames->get($reconciliation->payment_method_id, 'Unavailable method'),
                'revision' => $reconciliation->revision,
                'businessDate' => $reconciliation->business_date->toDateString(),
                'terminalSalesCount' => $reconciliation->terminal_sales_count,
                'terminalSalesSen' => $reconciliation->terminal_sales_sen,
                'terminalRefundsCount' => $reconciliation->terminal_refunds_count,
                'terminalRefundsSen' => $reconciliation->terminal_refunds_sen,
                'terminalVoidsCount' => $reconciliation->terminal_voids_count,
                'terminalVoidsSen' => $reconciliation->terminal_voids_sen,
                'kponePaymentCount' => $reconciliation->kpone_payment_count,
                'kponePaymentTotalSen' => $reconciliation->kpone_payment_total_sen,
                'paymentCountVariance' => $reconciliation->payment_count_variance,
                'paymentTotalVarianceSen' => $reconciliation->payment_total_variance_sen,
                'terminalBatchReference' => $reconciliation->terminal_batch_reference,
                'varianceReason' => $reconciliation->variance_reason,
                'notes' => $reconciliation->notes,
                'reconciledAt' => $reconciliation->reconciled_at->setTimezone($branch->timezone)->format('Y-m-d H:i'),
            ]);

        return [
            'branch' => ['name' => $branch->name, 'timezone' => $branch->timezone],
            'branchId' => $branch->id,
            'businessDate' => $businessDate,
            'methods' => $methods->map(fn (PaymentMethod $method): array => [
                'id' => $method->id,
                'name' => $method->name,
                'code' => $method->code,
                'isActive' => $method->is_active,
                'requiresReference' => $method->requires_reference,
                // CL3: cash is counted on Daily cash closing, so the day table leaves it out unless it was closed here.
                'isCash' => $method->classification === 'cash',
            ])->values(),
            'paymentsByMethod' => $methods->mapWithKeys(fn (PaymentMethod $method): array => [
                $method->id => [
                    'postedCount' => (int) ($totals->get($method->id.':posted')->payment_count ?? 0),
                    'postedTotalSen' => (int) ($totals->get($method->id.':posted')->payment_total_sen ?? 0),
                    'reversedCount' => (int) ($totals->get($method->id.':reversed')->payment_count ?? 0),
                    'reversedTotalSen' => (int) ($totals->get($method->id.':reversed')->payment_total_sen ?? 0),
                ],
            ]),
            'reconciliations' => $reconciliations,
            // CL3 (demo TerminalCheck): the month's days and whether each was closed (same permission and branch).
            'days' => $days->days($branch, $localDate),
        ];
    }
}
