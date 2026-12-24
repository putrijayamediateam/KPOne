<?php

namespace App\Domain\Agents\Proposals;

use App\Domain\Access\BranchAccessService;
use App\Domain\Agents\AgentPermissions;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Read model for the approval inbox page: the proposals of the viewer's active branch (where the viewer
 * has an effective assignment), by tab, with
 * catalogue names resolved for display. No patient or staff personal data (the decider is shown as
 * "You" or a staff number).
 */
final class ProposalInbox
{
    public const TABS = ['pending', 'approved', 'rejected'];

    public const PER_PAGE = 20;

    public function __construct(private BranchAccessService $branches, private ProposalService $proposals) {}

    /**
     * @param  array<string, mixed>  $input  `tab`, `page`
     * @return array<string, mixed>
     */
    public function page(User $actor, array $input): array
    {
        $actor = User::query()->whereKey($actor->id)->with(['roles.permissions', 'permissions'])->first();
        abort_unless($actor && $actor->is_active && $actor->can(AgentPermissions::PROPOSALS_VIEW), 403);
        $branch = $this->branches->activeBranch($actor);
        // `.branch` permission: the inbox of a branch where the viewer has an effective assignment (contract section 4).
        abort_unless($branch && $branch->organisation_id === $actor->organisation_id && $this->branches->hasEffectiveAssignment($actor, $branch), 403);
        $data = Validator::make($input, ['tab' => ['sometimes', 'in:'.implode(',', self::TABS)], 'page' => ['sometimes', 'integer', 'min:1', 'max:100000']])->validate();
        $tab = $data['tab'] ?? 'pending';
        $assigned = true;

        $base = AiProposal::query()->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id);
        $counts = (clone $base)->whereIn('status', self::TABS)->groupBy('status')->selectRaw('status, count(*) as aggregate')->pluck('aggregate', 'status');
        $page = (clone $base)->where('status', $tab)->with(['agent:id,display_name,job_title', 'run:id,requested_by_user_id'])
            ->orderByDesc('id')->paginate(self::PER_PAGE, ['*'], 'page', (int) ($data['page'] ?? 1));
        $names = $this->names($actor->organisation_id, array_values(array_map(fn (AiProposal $p): array => $p->payload, $page->items())));

        return [
            'branch' => ['code' => $branch->code, 'label' => $branch->name],
            'tab' => $tab,
            'counts' => collect(self::TABS)->mapWithKeys(fn (string $t): array => [$t => (int) ($counts[$t] ?? 0)])->all(),
            'proposals' => collect($page->items())->map(fn (AiProposal $p): array => [
                'id' => $p->id,
                'type' => $p->type,
                'typeLabel' => ProposalTypes::get($p->type)['label'],
                'agent' => $p->agent?->display_name,
                'agentTitle' => $p->agent?->job_title,
                'status' => $p->status,
                'createdAt' => $p->created_at?->utc()->format('Y-m-d\TH:i:s\Z'),
                'decidedAt' => $p->decided_at?->utc()->format('Y-m-d\TH:i:s\Z'),
                'decidedBy' => $p->decided_by_user_id === null ? null : ($p->decided_by_user_id === $actor->id ? 'You' : 'Staff #'.$p->decided_by_user_id),
                'reason' => $p->decision_reason,
                'lockVersion' => $p->lock_version,
                'lines' => $this->lines($p, $names),
                'canDecide' => $this->proposals->canDecide($actor, $p, $assigned),
                'prepare' => $this->prepare($actor, $p),
                'prepared' => $this->prepared($p),
            ])->values()->all(),
            'pagination' => ['page' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total()],
        ];
    }

    /**
     * Prototype parity (owner, 22 Dec 2026): the "Agent proposal: restock" card on Suggested order. The active branch's pending
     * restock suggestions, one row per agent run, for someone who may see the inbox. Read only; the buttons post to the inbox's
     * own approve and reject routes, which keep every check. Null when the viewer may not see proposals or nothing is pending.
     *
     * @return list<array<string, mixed>>|null
     */
    public function restockCard(User $actor, Branch $branch): ?array
    {
        if (! $actor->can(AgentPermissions::PROPOSALS_VIEW) || $branch->organisation_id !== $actor->organisation_id) {
            return null;
        }
        $pending = AiProposal::query()->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)
            ->where('type', 'inventory.restock_suggestion')->where('status', 'pending')->with('run:id,requested_by_user_id')
            ->orderByDesc('id')->limit(50)->get();
        if ($pending->isEmpty()) {
            return null;
        }
        $names = DB::table('inventory_skus as s')->join('inventory_items as i', 'i.id', '=', 's.inventory_item_id')
            ->where('s.organisation_id', $actor->organisation_id)
            ->whereIn('s.public_id', $pending->map(fn (AiProposal $p): string => (string) ($p->payload['sku_public_id'] ?? ''))->filter()->unique()->values()->all())
            ->pluck('i.generic_name', 's.public_id');

        return array_values($pending->groupBy('ai_agent_run_id')->map(function ($group) use ($actor, $branch, $names): array {
            $first = $group->first();
            $reasons = $group->map(function (AiProposal $p) use ($actor): ?string {
                $offer = $this->proposals->prepareOffer($actor, $p);

                return $this->proposals->cannotDecideReason($actor, $p, true)
                    ?? ($offer === null ? 'Making a store request from a suggestion is switched off.' : $offer['cannotPrepareReason']);
            })->filter()->unique()->values();

            return [
                'key' => (string) $first->ai_agent_run_id,
                'date' => $first->created_at?->setTimezone($branch->timezone)->format('j M'),
                'items' => $group->map(fn (AiProposal $p): string => (string) ($names[(string) ($p->payload['sku_public_id'] ?? '')] ?? 'Item no longer available'))->unique()->values()->all(),
                'proposals' => $group->map(fn (AiProposal $p): array => ['id' => $p->id, 'lockVersion' => $p->lock_version])->values()->all(),
                // Every suggestion in the run must be decidable and preparable here, or the buttons stay off with the reason.
                'cannotReason' => $reasons->first(),
            ];
        })->all());
    }

    /**
     * The "Approve and create ..." offer for a pending proposal (null when approval is decision only), with, for a transfer, the
     * quantity the approver may lower and the usable locations at each end, preselected from the proposal.
     *
     * @return array<string, mixed>|null
     */
    private function prepare(User $actor, AiProposal $proposal): ?array
    {
        $offer = $this->proposals->prepareOffer($actor, $proposal);
        if ($offer === null) {
            return null;
        }
        if ($proposal->type !== 'inventory.transfer_suggestion') {
            return [...$offer, 'edits' => null];
        }
        $p = $proposal->payload;
        $receiver = DB::table('branches')->where('organisation_id', $proposal->organisation_id)->where('code', (string) $p['to_branch_code'])->value('id');

        return [...$offer, 'edits' => [
            'maxQuantity' => (string) $p['quantity'],
            'source' => (string) $p['source_location_public_id'],
            'destination' => (string) $p['destination_location_public_id'],
            'sourceLocations' => $this->usableLocations($proposal->organisation_id, (int) $proposal->branch_id),
            'destinationLocations' => $receiver === null ? [] : $this->usableLocations($proposal->organisation_id, (int) $receiver),
        ]];
    }

    /** @return list<array{id: string, name: string}> */
    private function usableLocations(int $organisationId, int $branchId): array
    {
        $rows = DB::table('inventory_locations')->where('organisation_id', $organisationId)->where('branch_id', $branchId)->where('is_active', true)
            ->where('type', '<>', 'dispensary_returns')->orderBy('name')->orderBy('id')->get(['public_id', 'name']);

        $locations = [];
        foreach ($rows as $row) {
            $locations[] = ['id' => (string) $row->public_id, 'name' => (string) $row->name];
        }

        return $locations;
    }

    /**
     * The work an approval prepared, for the approved tab: "Stock request SR-... created".
     *
     * @return array{kind: string, label: string, text: string}|null
     */
    private function prepared(AiProposal $proposal): ?array
    {
        if ($proposal->prepared_record_type === null) {
            return null;
        }
        $kind = $proposal->prepared_record_type === 'inventory.stock_request' ? 'Stock request' : 'Purchase request';

        return ['kind' => $kind, 'label' => (string) $proposal->prepared_record_label, 'text' => $kind.' '.$proposal->prepared_record_label.' created'];
    }

    /**
     * @param  list<array<string, mixed>>  $payloads
     * @return array{skus: array<string, array{code: string, name: string, unit: string}>, locations: array<string, string>, batches: array<string, string>}
     */
    private function names(int $organisationId, array $payloads): array
    {
        $ids = fn (string $key): array => array_values(array_unique(array_filter(array_column($payloads, $key))));

        return [
            'skus' => DB::table('inventory_skus as s')->join('inventory_items as i', 'i.id', '=', 's.inventory_item_id')->where('s.organisation_id', $organisationId)
                ->whereIn('s.public_id', $ids('sku_public_id'))->get(['s.public_id', 's.sku_code', 'i.generic_name', 's.stock_unit'])
                ->mapWithKeys(fn (\stdClass $row): array => [(string) $row->public_id => ['code' => (string) $row->sku_code, 'name' => (string) $row->generic_name, 'unit' => (string) $row->stock_unit]])->all(),
            'locations' => DB::table('inventory_locations')->where('organisation_id', $organisationId)->whereIn('public_id', [...$ids('location_public_id'), ...$ids('source_location_public_id'), ...$ids('destination_location_public_id')])->pluck('name', 'public_id')->all(),
            'batches' => DB::table('inventory_batches')->where('organisation_id', $organisationId)->whereIn('public_id', $ids('batch_public_id'))->pluck('batch_number', 'public_id')->all(),
        ];
    }

    /**
     * The restock "Suggested order" line: the quantity with its unit in the plural ("22 tablets"), and, when the location has
     * a maximum, why that quantity ("22 tablets, to bring stock up to the maximum of 25"). Only this line is worded this way.
     */
    private function orderLine(string $quantity, ?string $unit, ?string $maximum): string
    {
        $line = $quantity.($unit === null ? '' : ' '.($quantity === '1' ? $unit : $this->plural($unit)));

        return $maximum === null ? $line : $line.', to bring stock up to the maximum of '.$maximum;
    }

    /** A unit name in the plural: "tablet" to "tablets", "box" to "boxes", "strip" to "strips"; a name already ending in "s" is kept. */
    private function plural(string $unit): string
    {
        $lower = strtolower($unit);

        return match (true) {
            str_ends_with($lower, 's') => $unit,
            (bool) preg_match('/(x|z|ch|sh)$/', $lower) => $unit.'es',
            (bool) preg_match('/[^aeiou]y$/', $lower) => substr($unit, 0, -1).'ies',
            default => $unit.'s',
        };
    }

    /**
     * @param  array{skus: array<string, array{code: string, name: string, unit: string}>, locations: array<string, string>, batches: array<string, string>}  $names
     * @return list<array{label: string, value: string}>
     */
    private function lines(AiProposal $proposal, array $names): array
    {
        $p = $proposal->payload;
        $sku = $names['skus'][$p['sku_public_id']] ?? null;
        $unit = $sku ? ' '.$sku['unit'] : '';
        $qty = function (string $key) use ($p): string {
            $value = (string) $p[$key];

            return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
        };
        $lines = [['label' => 'Item', 'value' => $sku ? $sku['name'].' ('.$sku['code'].')' : 'Unknown item']];
        $location = fn (): array => ['label' => 'Location', 'value' => $names['locations'][$p['location_public_id']] ?? 'Unknown location'];

        return match ($proposal->type) {
            'inventory.restock_suggestion' => [...$lines, $location(),
                ['label' => 'Now in stock', 'value' => $qty('current_quantity').$unit], ['label' => 'Reorder level', 'value' => $qty('reorder_level').$unit],
                ['label' => 'Suggested order', 'value' => $this->orderLine($qty('suggested_quantity'), $sku['unit'] ?? null, isset($p['max_level']) ? $qty('max_level') : null)]],
            'inventory.expiry_warning' => [...$lines, $location(), ['label' => 'Batch', 'value' => $names['batches'][$p['batch_public_id']] ?? 'Unknown batch'],
                ['label' => 'Quantity', 'value' => $qty('quantity').$unit], ['label' => 'Expires', 'value' => (string) $p['expiry_date']],
                ['label' => 'Days left', 'value' => (string) $p['days_left']],
                ['label' => 'Suggested action', 'value' => $p['suggested_action'] === 'use_first' ? 'Use this batch first' : 'Review for write-off']],
            'inventory.transfer_suggestion' => [...$lines, ['label' => 'From', 'value' => (string) $p['from_branch_code']], ['label' => 'To', 'value' => (string) $p['to_branch_code']],
                ['label' => 'Quantity', 'value' => $qty('quantity').$unit],
                ['label' => 'Sending location', 'value' => $names['locations'][$p['source_location_public_id'] ?? ''] ?? 'Unknown location'],
                ['label' => 'Receiving location', 'value' => $names['locations'][$p['destination_location_public_id'] ?? ''] ?? 'Unknown location'],
                ['label' => 'Sender stock / reorder level', 'value' => $qty('from_current_quantity').' / '.$qty('from_reorder_level').$unit],
                ['label' => 'Receiver stock / reorder level', 'value' => $qty('to_current_quantity').' / '.$qty('to_reorder_level').$unit]],
            default => [...$lines, $location(), ['label' => 'Quantity', 'value' => $qty('quantity').$unit],
                ['label' => 'Last dispensed', 'value' => $p['last_dispensed_date'] ?? 'Never'], ['label' => 'Days without dispensing', 'value' => (string) $p['days_without_dispensing']],
                ['label' => 'Suggested action', 'value' => $p['suggested_action'] === 'stop_reordering' ? 'Stop reordering' : 'Review']],
        };
    }
}
