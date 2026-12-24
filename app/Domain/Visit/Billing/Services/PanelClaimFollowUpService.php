<?php

namespace App\Domain\Visit\Billing\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Access\StaffAccessService;
use App\Domain\Access\TransactionalActorAuthority;
use App\Domain\Visit\Billing\Models\PanelClaim;
use App\Domain\Visit\Billing\Models\PanelClaimPaymentReversal;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * PNL-4: the Follow-up list. An open Panel claim (not paid and not rejected) appears once its Panel's
 * follow-up days (default 30) pass with no new action on it: a claim event (prepared, submitted, query,
 * decision, amount change, note), a recorded payment, an uploaded photo or a reversed payment (PNL-6). Read-only; nothing is changed.
 */
final class PanelClaimFollowUpService
{
    public const PERMISSION = 'panel.claims.manage.branch';

    /** Claims that still wait for the Panel or for money. Paid and rejected claims are finished. */
    public const OPEN = ['prepared', 'submitted', 'queried', 'accepted', 'partially_accepted', 'partially_paid'];

    private const ACTIONS = [
        'prepared' => 'Claim prepared',
        'submitted' => 'Submitted to Panel',
        'queried' => 'Panel query',
        'amount_adjusted' => 'Claim amount changed',
        // PCA-2: Panel claim adjustments.
        'panel_adjusted' => 'Panel amount changed',
        'supplementary_created' => 'Supplementary claim created',
        'cancelled' => 'Cancelled',
        'decision_accepted' => 'Panel accepted claim',
        'decision_partially_accepted' => 'Panel partially accepted claim',
        'decision_rejected' => 'Panel rejected claim',
        'note' => 'Note added',
        'payment' => 'Payment recorded',
        'document' => 'Photo added',
        'reversal' => 'Payment reversed',
    ];

    private const STATUSES = [
        'prepared' => 'Prepared (not yet submitted)',
        'submitted' => 'Submitted',
        'queried' => 'Panel query',
        'accepted' => 'Accepted, unpaid',
        'partially_accepted' => 'Partially accepted, unpaid',
        'partially_paid' => 'Partially paid',
        'cancelled' => 'Cancelled', // PCA-2: never open, so never listed; kept so the word is never lost.
    ];

    public function __construct(
        private BranchAccessService $branches,
        private TransactionalActorAuthority $authority,
        private StaffAccessService $staff,
    ) {}

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function page(User $actor, array $query, int $page = 1): array
    {
        $filters = Validator::make($query, ['panel' => ['sometimes', 'nullable', 'string', 'max:80']])->valid();

        return DB::transaction(function () use ($actor, $filters, $page): array {
            $branch = $this->branches->activeBranch($actor);
            abort_unless($branch && $branch->organisation_id === $actor->organisation_id, 404);
            $actor = $this->authority->lock($actor, $branch, self::PERMISSION);
            $now = CarbonImmutable::now();
            $org = $actor->organisation_id;
            $branchId = $branch->id;

            // Every action on an open claim, from the three append-only evidence tables. Only open claims
            // are read, so paid and rejected history does not slow the page down.
            $open = DB::table('panel_claims')->select('id')->where('organisation_id', $org)->where('branch_id', $branchId)
                ->whereIn('status', self::OPEN);
            $latest = $this->latestActions($org, $branchId, $open);

            $received = '(select coalesce(sum(p.amount_sen), 0) from panel_claim_payments p where p.panel_claim_id = c.id and p.organisation_id = c.organisation_id and p.branch_id = c.branch_id and '.PanelClaimPaymentReversal::NOT_REVERSED_P.')';
            $base = DB::table('panel_claims as c')
                ->join('panels as pn', function ($join): void {
                    $join->on('pn.id', '=', 'c.panel_id')->on('pn.organisation_id', '=', 'c.organisation_id');
                })
                ->joinSub($latest, 'l', 'l.panel_claim_id', '=', 'c.id')
                ->where('c.organisation_id', $org)->where('c.branch_id', $branchId)
                ->whereIn('c.status', self::OPEN)
                // PNL-28a: a Prepared claim that was never submitted is on the Overdue tab, not here.
                ->whereRaw("not (c.status = 'prepared' and not exists (select 1 from panel_claim_events se where se.panel_claim_id = c.id and se.event_type = 'submitted'))")
                ->whereRaw('l.acted_at <= CAST(? AS timestamp) - make_interval(days => pn.claim_follow_up_days)', [$now->utc()->toDateTimeString()]);
            if (($filters['panel'] ?? '') !== '') {
                $base->where('pn.code', (string) $filters['panel']);
            }

            $rows = (clone $base)
                ->select(['c.id', 'c.public_id', 'c.status', 'c.patient_name_snapshot', 'c.invoice_number', 'c.claim_amount_sen', 'c.parent_claim_id',
                    'c.accepted_amount_sen', 'pn.name as panel_name', 'pn.claim_follow_up_days', 'l.acted_at', 'l.kind', 'l.user_id'])
                ->selectRaw("{$received} as received_sen")
                ->orderBy('l.acted_at')->orderBy('c.id')
                ->paginate(20, ['*'], 'page', $page);
            // Staff names follow the staff-directory visibility rule (owner BIL-2 decision); others read "Staff member".
            $names = $this->staff->visibleUsers($actor)
                ->whereIn('id', $rows->getCollection()->pluck('user_id')->filter()->unique()->values()->all())->pluck('name', 'id');

            return [
                'branch' => ['id' => $branch->id, 'name' => $branch->name],
                'filters' => ['panel' => (string) ($filters['panel'] ?? '')],
                'panels' => DB::table('panels')->where('organisation_id', $org)->orderBy('name')
                    ->get(['code', 'name', 'claim_follow_up_days'])
                    ->map(static fn ($row): array => ['code' => (string) $row->code, 'name' => (string) $row->name, 'followUpDays' => (int) $row->claim_follow_up_days])->all(),
                'claims' => [
                    'data' => $rows->getCollection()->map(function ($row) use ($branch, $now, $names): array {
                        $actedAt = CarbonImmutable::parse((string) $row->acted_at, 'UTC');
                        // Before a decision nothing is owed yet (as in the Panel summary): show the claimed amount.
                        $decided = $row->accepted_amount_sen !== null;

                        return [
                            'publicId' => (string) $row->public_id,
                            'claimNo' => (string) $row->id,
                            // PCA-2 (Daniel's board): "PCL-00000131 · Supplementary to PCL-00000123".
                            'supplementaryTo' => $row->parent_claim_id === null ? null : PanelAdjustmentView::number((int) $row->parent_claim_id),
                            'patientName' => (string) $row->patient_name_snapshot,
                            'invoiceNumber' => (string) $row->invoice_number,
                            'panelName' => (string) $row->panel_name,
                            'status' => self::STATUSES[(string) $row->status] ?? 'Open',
                            'amountLabel' => $decided ? 'Unpaid' : 'Claimed, awaiting decision',
                            'amountSen' => $decided ? max(0, (int) $row->accepted_amount_sen - (int) $row->received_sen) : (int) $row->claim_amount_sen,
                            'lastAction' => self::ACTIONS[(string) $row->kind] ?? 'Updated',
                            'lastActionDate' => $actedAt->setTimezone($branch->timezone)->format('j M Y'),
                            'lastActionBy' => $row->user_id === null ? '' : (string) ($names[(int) $row->user_id] ?? 'Staff member'),
                            'daysSinceAction' => (int) $actedAt->diffInDays($now, true),
                            'followUpDays' => (int) $row->claim_follow_up_days,
                            'showUrl' => route('panel-claims.show', ['claim' => (string) $row->public_id]),
                        ];
                    })->all(),
                    'total' => $rows->total(),
                    'currentPage' => $rows->currentPage(),
                    'lastPage' => $rows->lastPage(),
                ],
            ];
        });
    }

    /**
     * The latest action per claim among $claims (a subquery of claim ids or a list of ids): a claim event, a
     * payment, a photo or a reversed payment.
     *
     * @param  Builder|list<int>  $claims
     */
    private function latestActions(int $org, int $branchId, $claims): Builder
    {
        $actions = DB::table('panel_claim_events')
            ->where('organisation_id', $org)->where('branch_id', $branchId)->whereIn('panel_claim_id', $claims)
            ->select(['panel_claim_id', 'occurred_at as acted_at', 'event_type as kind', 'actor_user_id as user_id', DB::raw('0 as source'), 'id'])
            ->unionAll(DB::table('panel_claim_payments')->where('organisation_id', $org)->where('branch_id', $branchId)->whereIn('panel_claim_id', $claims)
                ->select(['panel_claim_id', 'created_at as acted_at', DB::raw("'payment' as kind"), 'recorded_by_user_id as user_id', DB::raw('1 as source'), 'id']))
            ->unionAll(DB::table('panel_claim_documents')->where('organisation_id', $org)->where('branch_id', $branchId)->whereIn('panel_claim_id', $claims)
                ->select(['panel_claim_id', 'created_at as acted_at', DB::raw("'document' as kind"), 'uploaded_by_user_id as user_id', DB::raw('2 as source'), 'id']))
            // PNL-6: reversing a wrong payment is an action too, so the claim's clock restarts from it.
            ->unionAll(DB::table('panel_claim_payment_reversals')->where('organisation_id', $org)->where('branch_id', $branchId)->whereIn('panel_claim_id', $claims)
                ->select(['panel_claim_id', 'created_at as acted_at', DB::raw("'reversal' as kind"), 'reversed_by_user_id as user_id', DB::raw('3 as source'), 'id']));
        // The latest action per claim (PostgreSQL DISTINCT ON). Actions in the same second are ordered as
        // recorded: by id within a table, and a payment or photo after an event.
        $latest = DB::query()->fromSub($actions, 'a')
            ->selectRaw('DISTINCT ON (a.panel_claim_id) a.panel_claim_id, a.acted_at, a.kind, a.user_id')
            ->orderBy('a.panel_claim_id')->orderByDesc('a.acted_at')->orderByDesc('a.source')->orderByDesc('a.id');

        return $latest;
    }

    /**
     * Page 6 (Claims list): for each listed claim, the whole days since its last action and whether its Panel's
     * follow-up days have passed, by the same rule as the Follow-up list. Finished claims get nothing.
     *
     * @param  list<PanelClaim>  $claims
     * @return array<int, array{days: int, due: bool}>
     */
    public function quietDays(int $org, int $branchId, array $claims): array
    {
        $open = array_values(array_filter($claims, static fn ($claim): bool => in_array($claim->status, self::OPEN, true)));
        if ($open === []) {
            return [];
        }
        $ids = array_map(static fn ($claim): int => (int) $claim->id, $open);
        $acted = DB::query()->fromSub($this->latestActions($org, $branchId, $ids), 'l')->pluck('acted_at', 'panel_claim_id');
        $followUpDays = DB::table('panels')->where('organisation_id', $org)
            ->whereIn('id', array_map(static fn ($claim): int => (int) $claim->panel_id, $open))->pluck('claim_follow_up_days', 'id');
        $submitted = DB::table('panel_claim_events')->whereIn('panel_claim_id', $ids)->where('event_type', 'submitted')
            ->distinct()->pluck('panel_claim_id')->map(static fn ($id): int => (int) $id)->all();
        $now = CarbonImmutable::now();
        $result = [];
        foreach ($open as $claim) {
            $at = $acted[$claim->id] ?? null;
            if ($at === null) {
                continue;
            }
            $days = (int) floor(CarbonImmutable::parse((string) $at, 'UTC')->diffInDays($now, true));
            // PNL-28a: a Prepared claim never submitted is overdue on its due date, not a follow-up.
            $neverSent = $claim->status === 'prepared' && ! in_array((int) $claim->id, $submitted, true);
            $result[(int) $claim->id] = ['days' => $days, 'due' => ! $neverSent && $days >= (int) ($followUpDays[$claim->panel_id] ?? 30)];
        }

        return $result;
    }
}
