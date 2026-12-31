<?php

namespace App\Domain\Approvals\Sources;

use App\Domain\Approvals\ApprovalItem;
use App\Domain\Approvals\ApprovalRequest;
use App\Domain\Approvals\ListsRequests;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Visit\Billing\Models\PaymentRefund;
use App\Domain\Visit\Billing\Services\RefundService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * BIL-6: a refund waits for someone other than its recorder to approve or reject it, where the receipt's money was handed back. The
 * decision is made on the visit's Manage payments page (there is no list page), so each item links to it, and only for a person who
 * may open that page; anyone else sees the count with the Cash closing page, which also carries the day's refunds. A row's reference
 * is the visit number: no name and no amount.
 */
final class PaymentRefundSource implements ListsRequests
{
    use BuildsRequests;

    public function key(): string
    {
        return 'payment_refund';
    }

    public function label(): string
    {
        return 'Refunds to approve';
    }

    public function area(): string
    {
        return 'Money';
    }

    public function kind(): string
    {
        return self::APPROVAL;
    }

    public function permissions(): array
    {
        return [RefundService::APPROVE_PERMISSION];
    }

    public function branchScoped(): bool
    {
        return true;
    }

    public function route(): string
    {
        return 'cash-closings.index';
    }

    public function routeParameters(): array
    {
        return [];
    }

    public function hasReferences(): bool
    {
        return true;
    }

    /** Refunds at the branch that nobody has decided yet (the same "open and undecided" rule as the Billing page), not recorded by this person. */
    public static function waitingFor(User $actor, Branch $branch): Builder
    {
        return DB::table('payment_refunds as rf')->where('rf.organisation_id', $actor->organisation_id)->where('rf.branch_id', $branch->id)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('payment_refund_decisions as d')->whereColumn('d.payment_refund_id', 'rf.id'))
            ->where('rf.recorded_by_user_id', '<>', $actor->id);
    }

    public function count(User $actor, ?Branch $branch): int
    {
        return $branch === null ? 0 : self::waitingFor($actor, $branch)->count();
    }

    public function oldest(User $actor, ?Branch $branch): ?CarbonImmutable
    {
        $at = $branch === null ? null : self::waitingFor($actor, $branch)->min('rf.created_at');

        return $at === null ? null : CarbonImmutable::parse((string) $at, 'UTC');
    }

    public function items(User $actor, ?Branch $branch, int $limit): array
    {
        if ($branch === null) {
            return [];
        }
        $canOpen = $actor->canAny(['billing.view.branch', 'billing.summary.branch']);
        $fallback = route($this->route(), absolute: false);
        $items = [];
        foreach (self::waitingFor($actor, $branch)->orderBy('rf.created_at')->orderBy('rf.id')->limit($limit)->get(['rf.id', 'rf.payment_id', 'rf.created_at']) as $row) {
            $number = DB::table('payment_allocations as pa')->join('invoices as inv', 'inv.id', '=', 'pa.invoice_id')->join('visits as v', 'v.id', '=', 'inv.visit_id')
                ->where('pa.payment_id', $row->payment_id)->orderBy('v.id')->value('v.visit_number');
            $items[] = new ApprovalItem(
                $number === null ? 'Refund' : (string) $number,
                CarbonImmutable::parse((string) $row->created_at, 'UTC'),
                $canOpen && $number !== null ? route('billing.payments', ['visit' => $number], absolute: false) : $fallback,
            );
        }

        return $items;
    }

    public function requests(User $actor, ?Branch $branch): array
    {
        if ($branch === null) {
            return [];
        }
        $rows = self::waitingFor($actor, $branch)->join('payments as p', 'p.id', '=', 'rf.payment_id')
            ->joinLateral(DB::table('payment_allocations as pa')->join('invoices as inv', 'inv.id', '=', 'pa.invoice_id')->join('visits as v', 'v.id', '=', 'inv.visit_id')
                ->whereColumn('pa.payment_id', 'rf.payment_id')->orderBy('v.id')->limit(1)->select('v.visit_number'), 'bill')
            ->orderBy('rf.created_at')->orderBy('rf.id')
            ->get(['rf.public_id', 'rf.amount_sen', 'rf.reason_code', 'rf.recorded_by_user_id', 'rf.created_at', 'rf.method_snapshot', 'p.receipt_number', 'p.method_snapshot as paid_by', 'p.received_at', 'bill.visit_number']);
        $name = self::people($actor, $rows->pluck('recorded_by_user_id'));
        $reasons = PaymentRefund::REASONS + PaymentRefund::AFTER_COMPLETION_REASONS;
        $canOpen = $actor->canAny(['billing.view.branch', 'billing.summary.branch']);

        return array_values($rows->map(function (\stdClass $r) use ($branch, $name, $reasons, $canOpen): ApprovalRequest {
            $body = ['expected_branch_id' => $branch->id];
            $amount = self::rm((int) $r->amount_sen);

            return new ApprovalRequest('refund-'.$r->public_id, 'Refund', 'Money', 'Refund '.$amount, 'Receipt '.$r->receipt_number, $branch->name, self::at($r->created_at), $amount,
                [['Receipt', (string) $r->receipt_number], ['Paid by', $r->paid_by.', '.self::day($r->received_at, $branch->timezone)], ['Refund by', (string) $r->method_snapshot],
                    ['Asked by', $name($r->recorded_by_user_id)], ['Reason', $reasons[$r->reason_code] ?? 'Other']],
                $canOpen ? ['label' => 'Payments', 'href' => route('billing.payments', $r->visit_number, false)] : ['label' => 'Daily cash closing', 'href' => $this->href()],
                self::send('Approve', route('billing.refund.decide', [$r->visit_number, $r->public_id, 'approved'], false), $body),
                self::send('Reject', route('billing.refund.decide', [$r->visit_number, $r->public_id, 'rejected'], false), $body, [self::choice(PaymentRefund::REJECT_REASONS, 'Reason', 'reason_code')]));
        })->all());
    }
}
