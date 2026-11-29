<?php

namespace App\Domain\Shared\Services;

use App\Domain\Organisation\Models\Branch;
use App\Domain\Visit\Billing\Models\CoverageAllocation;
use App\Domain\Visit\Billing\Models\Invoice;
use App\Domain\Visit\Billing\Models\Payment;
use App\Domain\Visit\Billing\Models\PaymentMethod;
use App\Domain\Visit\Billing\Models\PaymentRefund;
use App\Domain\Visit\Billing\Services\FinancialLedger;
use App\Domain\Visit\Billing\Services\PostedReceiptProjection;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DailySummaryReportService extends BranchReportService
{
    public function key(): string
    {
        return 'daily_summary';
    }

    public function title(): string
    {
        return 'Daily summary';
    }

    public function basisLines(): array
    {
        return [
            ['label' => 'Receipts', 'text' => 'Cash, Non-cash and Total count money on the day the receipt was taken, not the day the invoice was finalised. Each shows received, reversed and net; a reversed receipt is taken off its own receipt day.'],
            ['label' => 'Panel and Due', 'text' => 'Panel is the Panel\'s approved share and Due is approved pay-later still owed. Both count on the day the invoice was finalised.'],
            ['label' => 'Panel claim adjustments', 'text' => 'Confirmed changes to a Panel share, with + or − for up or down. Each counts on the day it was confirmed, so a past day never changes.'],
            ['label' => null, 'text' => 'Total is net receipts only: Total received (Cash + Non-cash). Panel and Due are not included in Total received, and neither are Panel claim adjustments or refunds.'],
            ['label' => 'Refunds', 'text' => 'Refunds that are waiting or approved (not rejected) count on the day they were paid out, under the refund\'s own payment method. Refunded after completion is the part of Cash and Non-cash refunds paid that gives back money for a completed visit; it is already inside those two columns, so do not add it again.'],
            ['label' => null, 'text' => 'Cash closing = Cash net + Cash reversed, refund recorded − Cash refunds paid.'],
            ['label' => 'Filters and settings', 'text' => 'Payment-method filters apply to receipt columns only, and to refunds by the refund\'s method (refunds paid) or the receipt\'s method (refund recorded). Visit type filters apply to every column; a receipt not linked to an invoice cannot match a visit filter. Each payment method\'s current Cash or Non-cash setting (Not classified counts as Non-cash) is used for every period: if the setting changes, older days change too.'],
            ['label' => 'Notes', 'text' => 'Amounts in MYR, two decimals; days with nothing show zeros. Figures are today\'s records, not a saved copy from the past.'],
        ];
    }

    public function basisSummary(): string
    {
        return 'Receipts count on the day taken; Panel and Due on the day the invoice was finalised; adjustments on the day they were confirmed.';
    }

    protected function project(User $actor, Branch $branch, array $filters): array
    {
        $days = [];
        for ($date = CarbonImmutable::parse($filters['from']); $date->toDateString() <= $filters['to']; $date = $date->addDay()) {
            $days[$date->toDateString()] = array_fill(0, 16, 0);
        }
        $methods = PaymentMethod::query()->where('organisation_id', $actor->organisation_id)->get()->keyBy('code');
        foreach (app(ClinicInsightsReportService::class)->branchReceiptRows($actor, $branch, $filters['from'], $filters['to'], $filters['visit_types']) as $row) {
            $method = $methods->get($row['methodCode']);
            if ($filters['methods'] !== [] && (! $method || ! in_array((string) $method->id, $filters['methods'], true))) {
                continue;
            }
            $offset = $method?->reportClassification() === 'cash' ? 0 : 3;
            foreach (['receiptsSen', 'reversedSen', 'netSen'] as $i => $key) {
                $days[$row['date']][$offset + $i] = ($days[$row['date']][$offset + $i] ?? 0) + $row[$key];
                $days[$row['date']][8 + $i] = ($days[$row['date']][8 + $i] ?? 0) + $row[$key];
            }
        }
        $query = Invoice::query()->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)->where('status', 'finalized')
            ->where('finalized_at', '>=', CarbonImmutable::parse($filters['from'], $branch->timezone)->startOfDay()->utc())
            ->where('finalized_at', '<', CarbonImmutable::parse($filters['to'], $branch->timezone)->addDay()->startOfDay()->utc());
        if ($filters['visit_types'] !== []) {
            $query->whereIn('visit_id', DB::table('visits')->where('organisation_id', $actor->organisation_id)->whereIn('visit_type', $filters['visit_types'])->select('id'));
        }
        // Clean Look Stage 3: the breakdowns behind the Panel and Due columns. They add the same figures the columns add
        // (approved allocations and the ledger's deferred amount per invoice), so each breakdown sums to its total.
        $panels = [];
        $weeks = [];
        $windowStart = CarbonImmutable::parse($filters['from'], $branch->timezone)->startOfDay();
        $query->chunkById(500, function ($invoices) use (&$days, &$panels, &$weeks, $branch, $windowStart): void {
            $states = app(FinancialLedger::class)->states($invoices, withPanelAdjustments: false); // PCA-2: day story, original Panel share.
            foreach ($invoices as $invoice) {
                $date = $invoice->finalized_at?->setTimezone($branch->timezone)->toDateString();
                $state = $states[$invoice->id];
                $days[$date][6] = ($days[$date][6] ?? 0) + $state['panel'];
                $days[$date][7] = ($days[$date][7] ?? 0) + $state['deferred'];
                if ($state['deferred'] > 0) {
                    $week = intdiv((int) $windowStart->diffInDays(CarbonImmutable::parse($date, $branch->timezone)->startOfDay()), 7);
                    $weeks[$week]['bills'] = ($weeks[$week]['bills'] ?? 0) + 1;
                    $weeks[$week]['sen'] = ($weeks[$week]['sen'] ?? 0) + $state['deferred'];
                }
            }
            foreach (CoverageAllocation::query()->whereIn('invoice_id', $invoices->modelKeys())->where('status', 'approved')
                ->selectRaw('invoice_id, panel_name_snapshot, SUM(amount_sen) AS amount')->groupBy('invoice_id', 'panel_name_snapshot')->get() as $allocation) {
                if ((int) $allocation->getAttribute('amount') > 0) {
                    $name = (string) $allocation->panel_name_snapshot;
                    $panels[$name]['invoices'] = ($panels[$name]['invoices'] ?? 0) + 1;
                    $panels[$name]['sen'] = ($panels[$name]['sen'] ?? 0) + (int) $allocation->getAttribute('amount');
                }
            }
        });
        $this->refunds($actor, $branch, $filters, $methods->keyBy('id'), $days);
        // PCA-3: confirmed Panel claim adjustments on their confirmation day (the Panel column keeps the original share).
        $adjustments = InvoiceSalesProjection::confirmedPanelAdjustments($actor->organisation_id)->where('branch_id', $branch->id)
            ->where('confirmed_at', '>=', CarbonImmutable::parse($filters['from'], $branch->timezone)->startOfDay()->utc())
            ->where('confirmed_at', '<', CarbonImmutable::parse($filters['to'], $branch->timezone)->addDay()->startOfDay()->utc());
        if ($filters['visit_types'] !== []) {
            $adjustments->whereIn('invoice_id', DB::table('invoices')->where('organisation_id', $actor->organisation_id)
                ->whereIn('visit_id', DB::table('visits')->where('organisation_id', $actor->organisation_id)->whereIn('visit_type', $filters['visit_types'])->select('id'))->select('id'));
        }
        foreach ($adjustments->get(['confirmed_at', 'amount_sen']) as $adjustment) {
            $date = CarbonImmutable::parse((string) $adjustment->confirmed_at, 'UTC')->setTimezone($branch->timezone)->toDateString();
            $days[$date][15] = ($days[$date][15] ?? 0) + (int) $adjustment->amount_sen;
        }
        $columns = ['Local date', 'Cash original (receipt date, MYR)', 'Cash reversed (receipt date, MYR)', 'Cash net (receipt date, MYR)', 'Non-cash original (receipt date, MYR)', 'Non-cash reversed (receipt date, MYR)', 'Non-cash net (receipt date, MYR)', 'Panel approved (invoice finalisation date, MYR)', 'Due approved pay-later outstanding (invoice finalisation date, MYR)', 'Total original receipts (receipt date, MYR)', 'Total reversed receipts (receipt date, MYR)', 'Total received (Cash + Non-cash) (receipt date, MYR)', 'Cash refunds paid (payout date, MYR)', 'Cash reversed, refund recorded (receipt date, MYR)', 'Non-cash refunds paid (payout date, MYR)', 'Refunded after completion (payout date, MYR)', 'Panel claim adjustments (confirmation date, MYR)'];
        $sums = array_fill(0, 16, 0);
        $rows = [];
        foreach ($days as $date => $values) {
            foreach ($values as $i => $value) {
                $sums[$i] += $value;
            }
            $rows[] = [$date, ...array_map(ReportCsv::money(...), $values)];
        }

        $to = CarbonImmutable::parse($filters['to'], $branch->timezone)->startOfDay();
        uasort($panels, fn (array $a, array $b): int => [$b['sen'], $a['invoices']] <=> [$a['sen'], $b['invoices']]);
        ksort($weeks);

        return [
            'columns' => $columns, 'rows' => $rows, 'totals' => array_combine(array_slice($columns, 1), array_map(ReportCsv::money(...), $sums)),
            'breakdowns' => [
                'panel' => array_map(fn (string $name): array => ['name' => $name, 'invoices' => $panels[$name]['invoices'], 'amount' => ReportCsv::money($panels[$name]['sen'])], array_keys($panels)),
                'due' => array_map(function (int $week) use ($weeks, $windowStart, $to): array {
                    $start = $windowStart->addDays($week * 7);
                    $end = $start->addDays(6)->min($to);

                    return ['label' => $start->equalTo($end) ? $start->format('j M') : $start->format('j M').' – '.$end->format('j M'), 'bills' => $weeks[$week]['bills'], 'amount' => ReportCsv::money($weeks[$week]['sen'])];
                }, array_keys($weeks)),
            ],
        ];
    }

    /**
     * BIL-6b: refunds that are waiting or approved (rejected ones never happened). Paid-out amounts go by payout date
     * and the refund's own method; the reversed Cash receipts they refund go by receipt date, so that
     * Cash net + Cash reversed, refund recorded - Cash refunds paid equals the daily cash closing expected figure.
     *
     * @param  array<string, mixed>  $filters  the validated report filters (from, to, methods, visit_types)
     * @param  Collection<int, PaymentMethod>  $methods
     * @param  array<string, array<int, int>>  $days
     */
    private function refunds(User $actor, Branch $branch, array $filters, Collection $methods, array &$days): void
    {
        $start = CarbonImmutable::parse($filters['from'], $branch->timezone)->startOfDay()->utc();
        $end = CarbonImmutable::parse($filters['to'], $branch->timezone)->addDay()->startOfDay()->utc();
        $open = function () use ($actor, $branch, $filters) {
            $query = PaymentRefund::query()->where('payment_refunds.organisation_id', $actor->organisation_id)
                ->where('payment_refunds.branch_id', $branch->id)
                ->whereDoesntHave('decision', fn ($decision) => $decision->where('decision', 'rejected'));
            if ($filters['visit_types'] !== []) {
                $query->whereIn('payment_refunds.payment_id', PostedReceiptProjection::filterVisitTypes(
                    Payment::query()->where('organisation_id', $actor->organisation_id)->select('payments.id'),
                    $actor->organisation_id,
                    $filters['visit_types'],
                ));
            }

            return $query;
        };
        $wanted = fn (int $methodId): bool => $filters['methods'] === [] || in_array((string) $methodId, $filters['methods'], true);
        $cash = fn (int $methodId): bool => $methods->get($methodId)?->reportClassification() === 'cash';

        foreach ($open()->where('paid_out_at', '>=', $start)->where('paid_out_at', '<', $end)->get(['payment_method_id', 'amount_sen', 'paid_out_at', 'kind']) as $refund) {
            if (! $wanted((int) $refund->payment_method_id)) {
                continue;
            }
            $date = $refund->paid_out_at->setTimezone($branch->timezone)->toDateString();
            $days[$date][$cash((int) $refund->payment_method_id) ? 11 : 13] += (int) $refund->amount_sen;
            if ($refund->kind === PaymentRefund::KIND_AFTER_COMPLETION) {
                // BIL-10 (decision C): an "of which" breakdown of the two refund-paid columns.
                $days[$date][14] += (int) $refund->amount_sen;
            }
        }

        $receipts = $open()->join('payments', 'payments.id', '=', 'payment_refunds.payment_id')
            ->where('payments.status', 'reversed')
            ->where('payments.received_at', '>=', $start)->where('payments.received_at', '<', $end)
            ->get(['payments.payment_method_id as receipt_method_id', 'payments.received_at as receipt_received_at', 'payments.amount_sen as receipt_amount_sen']);
        foreach ($receipts as $refund) {
            $methodId = (int) $refund->getAttribute('receipt_method_id');
            if (! $wanted($methodId) || ! $cash($methodId)) {
                continue;
            }
            $date = CarbonImmutable::parse((string) $refund->getAttribute('receipt_received_at'), 'UTC')->setTimezone($branch->timezone)->toDateString();
            $days[$date][12] += (int) $refund->getAttribute('receipt_amount_sen'); // The receipt amount, as cash closing counts it.
        }
    }
}
