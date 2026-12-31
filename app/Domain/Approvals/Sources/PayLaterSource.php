<?php

namespace App\Domain\Approvals\Sources;

use App\Domain\Approvals\ApprovalRequest;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Visit\Models\Visit;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** A bill the patient asks to pay later, proposed by someone else and within this person's own limit. */
final class PayLaterSource extends WaitingRowsSource
{
    public function key(): string
    {
        return 'pay_later';
    }

    public function label(): string
    {
        return 'Pay later to approve';
    }

    public function area(): string
    {
        return 'Money';
    }

    public function permissions(): array
    {
        return ['outstanding.approve.branch'];
    }

    public function branchScoped(): bool
    {
        return true;
    }

    public function route(): string
    {
        return 'billing.work';
    }

    protected function since(): string
    {
        return 'p.created_at';
    }

    protected function waiting(User $actor, ?Branch $branch): Builder
    {
        return DB::table('patient_receivables as p')->join('invoices as n', 'n.id', '=', 'p.current_invoice_guard')->join('visits as v', 'v.id', '=', 'n.current_visit_guard')
            // The person's own limit at this branch, as the approval itself reads it.
            ->join('billing_approval_limits as a', fn ($j) => $j->on('a.branch_id', '=', 'p.branch_id')->where('a.user_id', $actor->id)->where('a.capability', 'deferment')->on('a.limit_sen', '>=', 'p.amount_sen'))
            ->where('p.organisation_id', $actor->organisation_id)->where('p.branch_id', $branch?->id)->where('p.status', 'proposed')
            ->whereColumn('p.expected_invoice_version', 'n.lock_version')->where('n.status', 'finalized')->where('v.status', Visit::STATUS_REGISTERED)
            ->where('p.requested_by_user_id', '<>', $actor->id);
    }

    public function requests(User $actor, ?Branch $branch): array
    {
        if ($branch === null) {
            return [];
        }
        $rows = $this->waiting($actor, $branch)->orderBy('p.created_at')->orderBy('p.id')
            ->get(['p.public_id', 'p.amount_sen', 'p.lock_version', 'p.requested_by_user_id', 'p.created_at', 'p.reason', 'p.due_date', 'n.public_id as invoice_id', 'n.invoice_number', 'n.total_sen', 'n.lock_version as invoice_version', 'v.visit_number']);
        $name = self::people($actor, $rows->pluck('requested_by_user_id'));

        return array_values($rows->map(function (\stdClass $r) use ($branch, $name): ApprovalRequest {
            $amount = self::rm((int) $r->amount_sen);

            return new ApprovalRequest('later-'.$r->public_id, 'Pay later', 'Money', 'Pay later '.$amount, 'Bill '.$r->invoice_number, $branch->name, self::at($r->created_at), $amount,
                array_values(array_filter([['Bill', (string) $r->invoice_number], ['Bill total', self::rm((int) $r->total_sen)], ['Pay later', $amount], $r->due_date === null ? null : ['Due date', self::day($r->due_date)], $r->reason ? ['Reason', (string) $r->reason] : null, ['Asked by', $name($r->requested_by_user_id)]])),
                ['label' => 'Billing', 'href' => route('billing.show', $r->visit_number, false)],
                self::send('Approve', route('billing.approve', [$r->visit_number, $r->invoice_id, 'deferment', $r->public_id], false),
                    ['expected_branch_id' => $branch->id, 'lock_version' => (int) $r->invoice_version, 'proposal_lock_version' => (int) $r->lock_version], [], null), null);
        })->all());
    }
}
