<?php

namespace App\Domain\Visit\Billing\Services;

use App\Domain\Access\BillingWorkAccess;
use App\Domain\Access\BranchAccessService;
use App\Domain\Access\TransactionalActorAuthority;
use App\Domain\HR\Roster\Services\RosterRules;
use App\Domain\Visit\Billing\Models\Invoice;
use App\Domain\Visit\Models\Visit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class BillingWorkDirectoryService
{
    public function __construct(private BranchAccessService $branches, private TransactionalActorAuthority $authority, private BillingWorkAccess $access, private FinancialLedger $ledger) {}

    /** Fixed server modes; browser filters cannot choose authority or branch scope.
     * @return array<string, mixed>
     */
    public function search(User $actor, bool $panel, int $page, string $view = 'waiting'): array
    {
        return DB::transaction(function () use ($actor, $panel, $page, $view): array {
            $branch = $this->branches->activeBranch($actor);
            abort_unless($branch && $branch->organisation_id === $actor->organisation_id, 404);
            $actor = $this->authority->lock($actor, $branch, $actor->can('billing.summary.branch') ? 'billing.summary.branch' : 'billing.view.branch');
            abort_unless($panel ? $this->access->panel($actor) : $this->access->finance($actor), 403);

            $query = Invoice::query()->join('visits as v', 'v.id', '=', 'invoices.visit_id')
                ->join('patients as p', 'p.id', '=', 'invoices.patient_id')
                ->where('invoices.organisation_id', $actor->organisation_id)->where('invoices.branch_id', $branch->id)
                ->where('v.organisation_id', $actor->organisation_id)->where('v.branch_id', $branch->id)
                ->where('p.organisation_id', $actor->organisation_id)->whereColumn('v.patient_id', 'p.id')
                ->whereColumn('invoices.current_visit_guard', 'v.id')->where('invoices.status', 'finalized')
                ->select(['invoices.id', 'invoices.invoice_number', 'invoices.status', 'invoices.total_sen', 'invoices.subtotal_sen', 'v.visit_number', 'p.full_name as patient_name']);
            // Billing page 2 (prototype): the Panel's name, who proposed the share and what an in-list Approve needs.
            // Display only; the approval itself still runs every check in ResponsibilityService::approve.
            if ($panel) {
                $query->join('coverage_allocations as c', 'c.current_invoice_guard', '=', 'invoices.id')
                    ->whereColumn('c.invoice_id', 'invoices.id')->where('c.organisation_id', $actor->organisation_id)
                    ->where('c.branch_id', $branch->id)->whereIn('c.status', ['proposed', 'approved'])
                    // PCA-2: an approved share shows its effective amount (confirmed Panel claim adjustments included).
                    ->leftJoin('users as ru', 'ru.id', '=', 'c.requested_by_user_id')
                    ->addSelect([DB::raw("CASE WHEN c.status = 'approved' THEN kpone_panel_effective(invoices.id) ELSE c.amount_sen END as panel_amount"), 'c.status as panel_status', 'c.created_at as requested_at',
                        'c.panel_name_snapshot as panel_name', 'ru.name as requested_by_name', 'c.requested_by_user_id', 'c.public_id as proposal_id', 'c.lock_version as proposal_lock_version',
                        'invoices.public_id as invoice_public_id', 'invoices.lock_version as invoice_lock_version', 'v.status as visit_status']);
            }
            // Billing page 2 idea 1 (owner OK 24 Dec): Waiting | Approved | All pills; waiting is oldest first, the rest newest first.
            $counts = [];
            if ($panel) {
                $counts = (clone $query)->toBase()->select(DB::raw("count(*) filter (where c.status = 'proposed') as waiting, count(*) filter (where c.status = 'approved') as approved"))->first();
                $counts = ['waiting' => (int) $counts->waiting, 'approved' => (int) $counts->approved];
                if ($view !== 'all') {
                    $query->where('c.status', $view === 'approved' ? 'approved' : 'proposed');
                }
                $view === 'waiting' ? $query->orderBy('c.created_at')->orderBy('invoices.id') : $query->orderByDesc('invoices.id');
            } else {
                $query->orderByDesc('invoices.id');
            }
            $results = $query->paginate(25, page: $page);
            // Read-only: the actor's own existing Panel approval limit (BP-01) at this branch; null when none is set.
            // Display only: approval rules and the limit check at approval are unchanged.
            $limitSen = $panel
                ? DB::table('billing_approval_limits')
                    ->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)
                    ->where('user_id', $actor->id)->where('capability', 'panel')->value('limit_sen')
                : null;
            $limitSen = $limitSen === null ? null : (int) $limitSen;
            $canApprove = $panel && $actor->can('coverage.approve.branch');
            $roles = $panel ? DB::table('model_has_roles as mr')->join('roles as r', 'r.id', '=', 'mr.role_id')
                ->whereIn('mr.model_id', $results->getCollection()->pluck('requested_by_user_id')->filter()->unique()->all())
                ->where('mr.model_type', User::class)->get(['mr.model_id', 'r.name'])->groupBy('model_id') : collect();

            return ['mode' => $panel ? 'panel' : 'finance', 'branch' => $branch->name,
                ...($panel ? ['approvalLimitSen' => $limitSen, 'view' => $view, 'counts' => $counts] : []),
                'data' => $results->getCollection()->map(function (Invoice $invoice) use ($panel, $branch, $limitSen, $actor, $canApprove, $roles): array {
                    $row = ['invoiceNumber' => $invoice->invoice_number, 'visitNumber' => $invoice->getAttribute('visit_number'),
                        'patientName' => $invoice->getAttribute('patient_name'), 'branch' => $branch->name,
                        'status' => $panel ? $invoice->getAttribute('panel_status') : $invoice->status,
                        'reviewUrl' => route('billing.show', $invoice->getAttribute('visit_number'))];

                    if (! $panel) {
                        return [...$row, 'state' => $this->ledger->state($invoice)];
                    }
                    $amount = (int) $invoice->getAttribute('panel_amount');
                    $proposer = $invoice->getAttribute('requested_by_user_id');
                    $role = collect(RosterRules::ROLE_LABELS)->first(fn (string $label, string $name): bool => ($roles->get($proposer) ?? collect())->contains('name', $name));
                    // Idea of 22 Dec (owner OK): a share within the reader's own limit, proposed by someone else, is approved from the list.
                    $approve = $canApprove && $row['status'] === 'proposed' && $limitSen !== null && $amount <= $limitSen
                        && (int) $proposer !== $actor->id && $invoice->getAttribute('visit_status') === Visit::STATUS_REGISTERED;

                    return [...$row, 'amountSen' => $amount, 'totalSen' => (int) $invoice->total_sen, 'panelName' => $invoice->getAttribute('panel_name'),
                        'proposedBy' => $invoice->getAttribute('requested_by_name') === null ? null : $invoice->getAttribute('requested_by_name').($role ? " ({$role})" : ''),
                        'requestedAt' => CarbonImmutable::parse($invoice->getAttribute('requested_at'))->setTimezone($branch->timezone)->format('j M Y, g:i A'),
                        'requestedShort' => ($at = CarbonImmutable::parse($invoice->getAttribute('requested_at'))->setTimezone($branch->timezone))->isSameDay(CarbonImmutable::now($branch->timezone)) ? $at->format('g:i A') : $at->format('j M, g:i A'),
                        'ownProposal' => $row['status'] === 'proposed' && (int) $proposer === $actor->id,
                        'overLimit' => $row['status'] === 'proposed' && $limitSen !== null && $amount > $limitSen,
                        'approve' => $approve ? ['url' => route('billing.approve', [$invoice->getAttribute('visit_number'), $invoice->getAttribute('invoice_public_id'), 'panel', $invoice->getAttribute('proposal_id')]),
                            'lockVersion' => (int) $invoice->getAttribute('invoice_lock_version'), 'proposalLockVersion' => (int) $invoice->getAttribute('proposal_lock_version'), 'branchId' => $branch->id] : null];
                })->all(), 'total' => $results->total(), 'currentPage' => $results->currentPage(), 'lastPage' => $results->lastPage()];
        });
    }
}
