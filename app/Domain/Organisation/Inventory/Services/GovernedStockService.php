<?php

namespace App\Domain\Organisation\Inventory\Services;

use App\Domain\Access\BranchAccessService;
use App\Domain\Access\StaffAccessService;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Organisation\Inventory\Models\InventoryBatch;
use App\Domain\Organisation\Inventory\Models\InventoryLocation;
use App\Domain\Organisation\Inventory\Models\InventorySku;
use App\Domain\Organisation\Inventory\Models\StockMovement;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use stdClass;

final class GovernedStockService
{
    public const APPROVE = 'inventory.variances.approve.branch';

    public const REASONS = ['expired', 'damaged', 'contaminated', 'other_approved'];

    /** STK-61: why an approver sends a waiting case back. "other" needs a note. */
    public const RETURN_REASONS = ['wrong_quantity', 'wrong_batch_or_location', 'wrong_reason', 'not_needed', 'other'];

    /** STK-45: a count case is open while its latest state is one of these. */
    public const OPEN_STATES = ['awaiting_count', 'awaiting_recount', 'awaiting_approval'];

    public const LEGACY_LIMIT = 'Legacy stocktake and manual adjustment are closed. Use the governed Stock count or Write-off workflow; independent approval is required.';

    /** @param array<string,mixed> $input */
    public function propose(User $actor, string $kind, array $input): int
    {
        abort_unless(in_array($kind, ['count', 'writeoff', 'reversal'], true), 404);
        $data = Validator::make($input, [
            'expected_branch_id' => ['required', 'integer'], 'lock_version' => ['required', 'integer', 'in:0'], 'retry_key' => ['required', 'uuid'],
            'balance_id' => ['required', 'integer', 'min:1'], 'balance_version' => ['required', 'integer', 'min:1'], 'unit' => ['required', 'string', 'max:100'],
            'quantity' => [$kind === 'writeoff' ? 'required' : 'prohibited'], 'reason' => [$kind === 'writeoff' ? 'required' : 'prohibited', Rule::in(self::REASONS)],
            'disposal_reference' => [$kind === 'writeoff' ? 'required' : 'prohibited', 'string', 'max:200', 'not_regex:/[\p{Cc}\p{Cf}<>]/u'],
            'reverses_case_id' => [$kind === 'reversal' ? 'required' : 'prohibited', 'integer'],
        ])->validate();
        if ($kind === 'writeoff') {
            $data['disposal_reference'] = trim($data['disposal_reference']);
            if ($data['disposal_reference'] === '') {
                $this->refuse('disposal_reference', 'Enter a disposal document or log reference. This does not prove disposal.');
            }
        }
        $authority = app(InventoryAuthorityService::class);
        $branch = $authority->activeBranch($actor, $data);
        $hash = $this->fingerprint([$kind, $data]);

        return DB::transaction(function () use ($actor, $authority, $branch, $kind, $data, $hash): int {
            // Slice 6: a holder of the Central store permission alone proposes on Central store stock only (checked below).
            $centralOnly = $kind !== 'count' && ! $actor->can(InventoryControlService::ADJUST_PERMISSION) && $actor->can(InventoryControlService::CENTRAL_ADJUST_PERMISSION);
            $actor = $authority->lockForBranch($actor, $branch, $kind === 'count' ? InventoryControlService::STOCKTAKE_PERMISSION : ($centralOnly ? InventoryControlService::CENTRAL_ADJUST_PERMISSION : InventoryControlService::ADJUST_PERMISSION));
            $retry = $this->retry($actor, $data['retry_key'], $hash);
            if ($retry !== null) {
                return $retry;
            }
            // Case locks always precede SKU/batch/balance locks, including a reversal's original.
            $original = null;
            if ($kind === 'reversal') {
                $original = DB::table('inventory_governed_cases')->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)->where('id', $data['reverses_case_id'])->lockForUpdate()->first();
                abort_unless($original !== null && $original->kind !== 'reversal', 404);
            }
            [$sku, $batch, $location, $balance] = $this->lockSource($actor, $branch, (int) $data['balance_id'], self::mayUseCentral($actor));
            if ($centralOnly && $location->branch_id !== null) {
                throw new AuthorizationException('You may adjust Central store stock only.');
            }
            if ($balance->lock_version !== (int) $data['balance_version']) {
                $this->refuse('balance_version', 'Stock changed. Reload before taking a new snapshot.');
            }
            StockUnitQuantity::base('1', $sku->stock_unit, $data['unit']);
            $quantity = $kind === 'writeoff' ? StockUnitQuantity::base($data['quantity'], $sku->stock_unit, $data['unit']) : null;
            if ($kind === 'reversal') {
                abort_unless($original->balance_id === $balance->id, 404);
                $posted = DB::table('inventory_governed_actions')->where('case_id', $original->id)->where('action', 'approved')->first();
                // STK-61: a returned reversal is closed, so a correction can be proposed again.
                $live = DB::table('inventory_governed_cases as r')->where('r.reverses_case_id', $original->id)
                    ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('inventory_governed_actions as a')->whereColumn('a.case_id', 'r.id')->where('a.action', 'returned'))->exists();
                if ($posted === null || $live) {
                    $this->refuse('reverses_case_id', 'Only one reversal proposal may reference an approved original.');
                }
                $quantity = $posted->quantity;
            }
            if ($kind === 'writeoff' && StockUnitQuantity::scaled($quantity) > StockUnitQuantity::scaled($balance->quantity, true)) {
                $this->refuse('quantity', 'Write-off cannot exceed the stock on hand.');
            }
            if ($kind === 'writeoff' && $data['reason'] === 'expired' && (string) $batch->getRawOriginal('expiry_date') > app(InventoryBatchEligibility::class)->localDate($branch)) {
                $this->refuse('reason', 'This batch has not expired at this branch.');
            }
            $id = DB::table('inventory_governed_cases')->insertGetId(['public_id' => (string) Str::uuid(), 'organisation_id' => $actor->organisation_id, 'branch_id' => $branch->id, 'inventory_sku_id' => $sku->id, 'inventory_batch_id' => $batch->id, 'inventory_location_id' => $location->id, 'balance_id' => $balance->id, 'kind' => $kind, 'base_unit' => $sku->stock_unit, 'reason' => $kind === 'count' ? 'count_variance' : ($kind === 'reversal' ? 'correction' : $data['reason']), 'expected_quantity' => $balance->quantity, 'expected_balance_version' => $balance->lock_version, 'quantity' => $quantity, 'disposal_reference' => $data['disposal_reference'] ?? null, 'proposer_user_id' => $actor->id, 'reverses_case_id' => $original?->id, 'created_at' => now()->utc()]);
            $this->append($actor, $branch, $id, 'created', $kind === 'count' ? 'awaiting_count' : 'awaiting_approval', 1, $data['retry_key'], $hash, null, null);

            return $id;
        }, 3);
    }

    /** @param array<string,mixed> $input */
    public function act(User $actor, int $caseId, string $action, array $input): int
    {
        abort_unless(in_array($action, ['counted', 'recounted', 'approved', 'returned', 'stale'], true), 404);
        $decides = in_array($action, ['approved', 'returned'], true);
        $noQuantity = $decides || $action === 'stale';
        $data = Validator::make($input, ['expected_branch_id' => ['required', 'integer'], 'lock_version' => ['required', 'integer', 'min:1'], 'retry_key' => ['required', 'uuid'], 'quantity' => [$noQuantity ? 'prohibited' : 'required'], 'unit' => [$noQuantity ? 'prohibited' : 'required', 'string', 'max:100'],
            'return_reason' => [$action === 'returned' ? 'required' : 'prohibited', Rule::in(self::RETURN_REASONS)],
            'return_note' => [$action === 'returned' && ($input['return_reason'] ?? null) === 'other' ? 'required' : 'prohibited', 'string', 'max:200', 'not_regex:/[\p{Cc}\p{Cf}<>]/u'], 'batch_public_id' => ['prohibited'], 'sku_public_id' => ['prohibited'], 'location_public_id' => ['prohibited'], 'sku_id' => ['prohibited'], 'inventory_batch_id' => ['prohibited'], 'inventory_sku_id' => ['prohibited'], 'location_id' => ['prohibited'], 'batch_id' => ['prohibited'], 'balance_id' => ['prohibited'], 'lines' => ['prohibited']])->validate();
        $authority = app(InventoryAuthorityService::class);
        $branch = $authority->activeBranch($actor, $data);
        $hash = $this->fingerprint([$caseId, $action, $data]);

        return DB::transaction(function () use ($actor, $caseId, $action, $data, $authority, $branch, $hash, $decides): int {
            $actor = $authority->lockForBranch($actor, $branch, $decides ? self::APPROVE : InventoryControlService::STOCKTAKE_PERMISSION);
            $retry = $this->retry($actor, $data['retry_key'], $hash);
            if ($retry !== null) {
                return $retry;
            }
            $case = DB::table('inventory_governed_cases')->where('id', $caseId)->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)->lockForUpdate()->first();
            abort_unless($case !== null, 404);
            $previous = DB::table('inventory_governed_actions')->where('case_id', $caseId)->orderByDesc('lock_version')->first();
            if ($previous === null || $previous->lock_version !== (int) $data['lock_version']) {
                $this->refuse('lock_version', 'This case changed. Reload before continuing.');
            }
            if ($action === 'stale') {
                // Run test fix (21 Dec 2026): a count whose snapshot no longer matches the stock can never be counted, and it
                // blocks a new count of that batch. A counter closes it as "stock changed"; nothing moves in stock.
                if ($case->kind !== 'count' || ! in_array($previous->state, ['awaiting_count', 'awaiting_recount'], true)) {
                    $this->refuse('state', 'Only an open count can be closed this way.');
                }
                $balance = DB::table('inventory_stock_balances')->where('id', $case->balance_id)->lockForUpdate()->first(['lock_version', 'quantity']);
                if ($balance !== null && $balance->lock_version === $case->expected_balance_version && $balance->quantity === $case->expected_quantity) {
                    $this->refuse('snapshot', 'The stock has not changed since the snapshot. Count it instead.');
                }
                $this->append($actor, $branch, $caseId, 'returned', 'returned', $previous->lock_version + 1, $data['retry_key'], $hash, null, null, 'stock_changed');

                return $caseId;
            }
            if ($action === 'returned') {
                // STK-61: Return moves no stock, so it needs no stock lock and works on a stale snapshot too.
                if ($previous->state !== 'awaiting_approval') {
                    $this->refuse('state', 'Only a case waiting for approval can be returned.');
                }
                $this->assertIndependent($actor, $case, $caseId, 'return');
                $note = $data['return_reason'] === 'other' ? trim($data['return_note']) : null;
                if ($note === '') {
                    $this->refuse('return_note', 'Write a short note for "Other".');
                }
                $this->append($actor, $branch, $caseId, 'returned', 'returned', $previous->lock_version + 1, $data['retry_key'], $hash, null, null, $data['return_reason'], $note === null ? null : Crypt::encryptString($note));

                return $caseId;
            }
            // A Central store case was authorised when it was proposed and is filed under this branch (slice 6).
            [$sku, $batch, $location, $balance] = $this->lockSource($actor, $branch, $case->balance_id, true);
            if ($sku->stock_unit !== $case->base_unit || $balance->lock_version !== $case->expected_balance_version || $balance->quantity !== $case->expected_quantity) {
                $this->refuse('snapshot', 'Stock changed after the snapshot. Take a new snapshot; no adjustment was posted.');
            }
            if ($action !== 'approved') {
                $required = $action === 'counted' ? 'awaiting_count' : 'awaiting_recount';
                if ($case->kind !== 'count' || $previous->state !== $required) {
                    $this->refuse('state', 'This case is not awaiting that count action.');
                }
                abort_if($action === 'recounted' && $previous->actor_user_id === $actor->id, 403, 'A different person must recount this stock.');
                abort_if($this->reported($caseId, $actor->id), 403, 'You reported a difference on this stock, so another person has to count it.');
                StockUnitQuantity::base('1', $sku->stock_unit, $data['unit']);
                $quantity = StockUnitQuantity::format(StockUnitQuantity::scaled($data['quantity'], true));
                $state = $quantity === $case->expected_quantity ? 'closed_zero' : ($action === 'counted' ? 'awaiting_recount' : 'awaiting_approval');
                $this->append($actor, $branch, $caseId, $action, $state, $previous->lock_version + 1, $data['retry_key'], $hash, $quantity, null);

                return $caseId;
            }
            if ($previous->state !== 'awaiting_approval') {
                $this->refuse('state', 'Only an independently recounted variance or a pending write-off can be approved.');
            }
            $this->assertIndependent($actor, $case, $caseId, 'approve');
            if ($case->kind === 'count') {
                $delta = StockUnitQuantity::scaled($previous->quantity, true) - StockUnitQuantity::scaled($case->expected_quantity, true);
                $quantity = StockUnitQuantity::format(abs($delta));
                $type = $delta > 0 ? StockMovement::TYPE_STOCKTAKE_GAIN : StockMovement::TYPE_STOCKTAKE_LOSS;
            } elseif ($case->kind === 'writeoff') {
                $quantity = $case->quantity;
                $type = $case->reason === 'expired' ? StockMovement::TYPE_EXPIRY_WRITEOFF : StockMovement::TYPE_STOCK_WRITEOFF;
            } else {
                $quantity = $case->quantity;
                $original = DB::table('inventory_governed_actions as a')->join('stock_movements as m', 'm.id', '=', 'a.movement_id')->where('a.case_id', $case->reverses_case_id)->where('a.action', 'approved')->sole(['m.source_location_id']);
                $type = $original->source_location_id !== null ? StockMovement::TYPE_ADJUSTMENT_IN : StockMovement::TYPE_ADJUSTMENT_OUT;
            }
            $movement = app(InventoryMovementService::class)->recordGovernedChange($actor, $location, $sku, $batch, $quantity, $type, $case->public_id);
            $this->append($actor, $branch, $caseId, 'approved', 'posted', $previous->lock_version + 1, $data['retry_key'], $hash, $quantity, $movement->id);

            return $caseId;
        }, 3);
    }

    /**
     * STK-45: the newest live count case per balance at a branch. Live means open (latest state in OPEN_STATES) with a
     * snapshot that still matches the balance and the SKU's stock unit: the same checks act() makes before counting.
     *
     * @param  list<int>  $balanceIds
     * @return array<int,int> balance id => case id
     */
    public function newestLiveCountIds(int $organisationId, int $branchId, array $balanceIds): array
    {
        if ($balanceIds === []) {
            return [];
        }
        // Only the actions of count cases on these balances, not the whole actions table (Mei Ling's review).
        $cases = DB::table('inventory_governed_cases')->where('organisation_id', $organisationId)->where('branch_id', $branchId)->whereIn('balance_id', $balanceIds)->where('kind', 'count')->select('id');
        $latest = DB::table('inventory_governed_actions')->whereIn('case_id', $cases)->select('case_id')->selectRaw('MAX(lock_version) as version')->groupBy('case_id');

        return DB::table('inventory_governed_cases as c')->joinSub($latest, 'latest', 'latest.case_id', '=', 'c.id')
            ->join('inventory_governed_actions as a', fn ($j) => $j->on('a.case_id', '=', 'c.id')->on('a.lock_version', '=', 'latest.version'))
            ->join('inventory_stock_balances as b', 'b.id', '=', 'c.balance_id')->join('inventory_skus as s', 's.id', '=', 'b.inventory_sku_id')
            ->where('c.organisation_id', $organisationId)->where('c.branch_id', $branchId)->whereIn('c.balance_id', $balanceIds)->where('c.kind', 'count')
            ->whereIn('a.state', self::OPEN_STATES)->whereColumn('b.lock_version', 'c.expected_balance_version')->whereColumn('b.quantity', 'c.expected_quantity')->whereColumn('s.stock_unit', 'c.base_unit')
            ->groupBy('c.balance_id')->selectRaw('c.balance_id, MAX(c.id) as case_id')->pluck('case_id', 'balance_id')
            ->mapWithKeys(fn ($case, $balance): array => [(int) $balance => (int) $case])->all();
    }

    public function newestLiveCountId(int $organisationId, int $branchId, int $balanceId): ?int
    {
        return $this->newestLiveCountIds($organisationId, $branchId, [$balanceId])[$balanceId] ?? null;
    }

    /**
     * STK-45: lock the balance's SKU, batch and balance in the STK-5 order, for a report. The caller has already locked
     * any case it will join.
     *
     * @return array{InventorySku,InventoryBatch,InventoryLocation,stdClass}
     */
    public function lockReportSource(User $actor, Branch $branch, int $balanceId): array
    {
        return $this->lockSource($actor, $branch, $balanceId);
    }

    /**
     * STK-45: open a count case for a difference report, inside the caller's transaction after it locked the source.
     * The report (P10) is the permission; everything else is as in propose(). The reporter is the case's proposer, which
     * STK-5's case trigger requires of the creation action. Only DifferenceReportService::report() calls this, after
     * lockForBranch(P10) and lockReportSource(); it re-checks the permission and the branch assignment as a backstop.
     */
    public function openCountForReport(User $actor, Branch $branch, InventorySku $sku, InventoryBatch $batch, InventoryLocation $location, stdClass $balance, string $retryKey, string $hash): int
    {
        abort_unless(DB::transactionLevel() > 0 && $actor->can(DifferenceReportService::PERMISSION) && $branch->organisation_id === $actor->organisation_id && app(BranchAccessService::class)->hasEffectiveAssignment($actor, $branch), 403);
        $id = DB::table('inventory_governed_cases')->insertGetId(['public_id' => (string) Str::uuid(), 'organisation_id' => $actor->organisation_id, 'branch_id' => $branch->id, 'inventory_sku_id' => $sku->id, 'inventory_batch_id' => $batch->id, 'inventory_location_id' => $location->id, 'balance_id' => $balance->id, 'kind' => 'count', 'base_unit' => $sku->stock_unit, 'reason' => 'count_variance', 'expected_quantity' => $balance->quantity, 'expected_balance_version' => $balance->lock_version, 'quantity' => null, 'disposal_reference' => null, 'proposer_user_id' => $actor->id, 'reverses_case_id' => null, 'created_at' => now()->utc()]);
        $this->append($actor, $branch, $id, 'created', 'awaiting_count', 1, $retryKey, $hash, null, null);

        return $id;
    }

    /** Slice 6 (owner, 17 Dec 2026): who may count or adjust Central store stock (locations with no branch). */
    public static function mayUseCentral(User $actor): bool
    {
        return $actor->can(InventoryControlService::WAREHOUSE_PERMISSION) || $actor->can(InventoryControlService::CENTRAL_ADJUST_PERMISSION);
    }

    /**
     * @return array{InventorySku,InventoryBatch,InventoryLocation,stdClass}
     */
    private function lockSource(User $actor, Branch $branch, int $balanceId, bool $central = false): array
    {
        $at = fn ($q, string $column) => $q->where(fn ($w) => $w->where($column, $branch->id)->when($central, fn ($c) => $c->orWhereNull($column)));
        $candidate = DB::table('inventory_stock_balances as b')->join('inventory_locations as l', 'l.id', '=', 'b.inventory_location_id')->where('b.id', $balanceId)->where('b.organisation_id', $actor->organisation_id)->where('l.organisation_id', $actor->organisation_id)->tap(fn ($q) => $at($q, 'l.branch_id'))->first(['b.*']);
        abort_unless($candidate !== null, 404);
        $sku = InventorySku::query()->whereKey($candidate->inventory_sku_id)->where('organisation_id', $actor->organisation_id)->where('is_active', true)->lockForUpdate()->firstOrFail();
        $batch = InventoryBatch::query()->whereKey($candidate->inventory_batch_id)->where('organisation_id', $actor->organisation_id)->where('inventory_sku_id', $sku->id)->lockForUpdate()->firstOrFail();
        $balance = DB::table('inventory_stock_balances')->where('id', $balanceId)->lockForUpdate()->sole();
        $location = InventoryLocation::query()->whereKey($candidate->inventory_location_id)->where('organisation_id', $actor->organisation_id)->tap(fn ($q) => $at($q, 'branch_id'))->where('is_active', true)->firstOrFail();

        return [$sku, $batch, $location, $balance];
    }

    /** Approve and Return (STK-61): never the counter, recounter or proposer (of this case or the reversed one), nor a reporter. */
    private function assertIndependent(User $actor, stdClass $case, int $caseId, string $verb): void
    {
        $involved = DB::table('inventory_governed_actions')->whereIn('case_id', array_filter([$caseId, $case->reverses_case_id]))->whereIn('action', ['counted', 'recounted'])->pluck('actor_user_id')->all();
        $proposers = DB::table('inventory_governed_cases')->whereIn('id', array_filter([$caseId, $case->reverses_case_id]))->pluck('proposer_user_id')->all();
        if ($verb === 'approve') {
            abort_if(in_array($actor->id, [...$involved, ...$proposers], true), 403, 'The approver must differ from the counter, recounter and proposer.');
            abort_if($this->reported($caseId, $actor->id), 403, 'You reported a difference on this stock, so another person has to approve it.');

            return;
        }
        abort_if(in_array($actor->id, $involved, true), 403, 'You counted this case, so someone else decides.');
        abort_if(in_array($actor->id, $proposers, true) || $this->reported($caseId, $actor->id), 403, 'You proposed or reported this case, so someone else decides.');
    }

    private function reported(int $caseId, int $userId): bool
    {
        return DB::table('inventory_difference_reports')->where('case_id', $caseId)->where('reporter_user_id', $userId)->exists();
    }

    /** @param array<mixed> $payload */
    private function fingerprint(array $payload): string
    {
        foreach ($payload as &$part) {
            if (is_array($part)) {
                ksort($part);
            }
        } unset($part);

        return hash_hmac('sha256', json_encode($payload, JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

    private function retry(User $actor, string $key, string $hash): ?int
    {
        $retry = DB::table('inventory_governed_actions')->where('organisation_id', $actor->organisation_id)->where('actor_user_id', $actor->id)->where('retry_key', $key)->first();
        if ($retry === null) {
            return null;
        }
        if (! hash_equals($retry->payload_hash, $hash)) {
            $this->refuse('retry_key', 'This retry key was used for different stock evidence.');
        }

        return $retry->case_id;
    }

    private function append(User $actor, Branch $branch, int $caseId, string $action, string $state, int $version, string $key, string $hash, ?string $quantity, ?int $movementId, ?string $returnReason = null, ?string $returnNoteEncrypted = null): void
    {
        $id = DB::table('inventory_governed_actions')->insertGetId(['organisation_id' => $actor->organisation_id, 'case_id' => $caseId, 'actor_user_id' => $actor->id, 'action' => $action, 'state' => $state, 'quantity' => $quantity, 'movement_id' => $movementId, 'lock_version' => $version, 'retry_key' => $key, 'payload_hash' => $hash, 'return_reason' => $returnReason, 'return_note_encrypted' => $returnNoteEncrypted, 'created_at' => now()->utc()]);
        // STK-61: the return reason is a code; its note never reaches audit.
        abort_if(app(AuditRecorder::class)->record('inventory.governed_stock.'.$action, null, ['case_id' => $caseId, 'action_id' => $id, 'lock_version' => $version, 'state' => $state, ...($returnReason === null ? [] : ['return_reason' => $returnReason])], $actor, $branch) === null, 503, 'The stock action could not be audited. Nothing was saved or posted.');
    }

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function page(User $actor, string $mode, array $input): array
    {
        $actor = $actor->fresh()?->load(['roles.permissions', 'permissions']);
        abort_unless($actor && $actor->is_active && $actor->can('inventory.view.branch'), 403);
        $branch = app(BranchAccessService::class)->activeBranch($actor);
        abort_unless($branch && app(BranchAccessService::class)->hasEffectiveAssignment($actor, $branch), 403);
        $data = Validator::make($input, ['q' => ['nullable', 'string', 'max:100'], 'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'], 'targets_page' => ['sometimes', 'integer', 'min:1', 'max:1000000'], 'state' => ['nullable', Rule::in(['awaiting_count', 'awaiting_recount', 'awaiting_approval', 'closed_zero', 'posted', 'returned'])]])->validate();
        $latest = DB::table('inventory_governed_actions')->select('case_id')->selectRaw('MAX(lock_version) as version')->groupBy('case_id');
        $query = DB::table('inventory_governed_cases as c')->joinSub($latest, 'latest', 'latest.case_id', '=', 'c.id')->join('inventory_governed_actions as a', fn ($j) => $j->on('a.case_id', '=', 'c.id')->on('a.lock_version', '=', 'latest.version'))
            ->join('inventory_stock_balances as current', 'current.id', '=', 'c.balance_id')->join('inventory_skus as s', 's.id', '=', 'c.inventory_sku_id')->join('inventory_items as i', 'i.id', '=', 's.inventory_item_id')->join('inventory_batches as b', 'b.id', '=', 'c.inventory_batch_id')->join('inventory_locations as l', 'l.id', '=', 'c.inventory_location_id')
            ->where('c.organisation_id', $actor->organisation_id)->where('c.branch_id', $branch->id)->where(fn ($q) => $mode === 'count' ? $q->where('c.kind', 'count') : $q->whereIn('c.kind', ['writeoff', 'reversal']))
            ->when(filled($data['state'] ?? null), fn ($q) => $q->where('a.state', $data['state']));
        $this->search($query, $data['q'] ?? '');
        $p = $query->orderByDesc('c.id')->paginate(25, ['c.*', 'current.lock_version as current_balance_version', 'a.state', 'a.lock_version', 'a.quantity as last_quantity', 's.sku_code', 'i.generic_name as item', 'c.base_unit as stock_unit', 'b.batch_number', 'b.expiry_date', 'l.name as location', 'l.branch_id as location_branch_id'], 'page', (int) ($data['page'] ?? 1));
        $histories = DB::table('inventory_governed_actions')->whereIn('case_id', $p->pluck('id'))->orderBy('lock_version')->get(['id', 'case_id', 'action', 'state', 'actor_user_id', 'quantity', 'lock_version', 'movement_id', 'created_at'])->groupBy('case_id');
        $originalIds = $p->pluck('reverses_case_id')->filter()->all();
        $involved = DB::table('inventory_governed_actions')->whereIn('case_id', $originalIds)->whereIn('action', ['created', 'counted', 'recounted'])->get(['case_id', 'actor_user_id'])->groupBy('case_id');
        $reversed = DB::table('inventory_governed_cases as r')->whereIn('r.reverses_case_id', $p->pluck('id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('inventory_governed_actions as a')->whereColumn('a.case_id', 'r.id')->where('a.action', 'returned'))->pluck('r.reverses_case_id')->all();
        // STK-61: the return on each returned case. Its note reaches only the proposer and approvers.
        $returns = DB::table('inventory_governed_actions')->whereIn('case_id', $p->pluck('id'))->where('action', 'returned')->get(['case_id', 'actor_user_id', 'return_reason', 'return_note_encrypted', 'created_at'])->keyBy('case_id');
        // STK-45: difference reports on these cases. Reporters never count, recount or approve; the rough count and note
        // reach only someone who may approve, and only once the counts are done (the count stays blind).
        $reports = DB::table('inventory_difference_reports')->whereIn('case_id', $p->pluck('id'))->orderBy('id')->get(['case_id', 'reporter_user_id', 'observed', 'rough_quantity', 'note_encrypted'])->groupBy('case_id');
        $reporterName = app(InventoryStaffNames::class)->resolver($actor, $reports->flatten()->pluck('reporter_user_id')->unique()->values()->all());
        // CL3 (demo "Who does what"): the people behind each case, in words, by the same staff-directory rule as the
        // reporters above. Names only; no quantity, so a blind count stays blind.
        // One directory lookup per page whatever the rows hold (the page keeps a fixed query count), then the
        // InventoryStaffNames rule: "You", the visible name, or "Staff member".
        $peopleIds = collect([...$p->pluck('proposer_user_id')->all(), ...$histories->flatten()->pluck('actor_user_id')->all(), ...$returns->pluck('actor_user_id')->all()])->filter()->map(fn ($id): int => (int) $id)->unique()->values()->all();
        $visibleNames = app(StaffAccessService::class)->visibleUsers($actor)->whereIn('id', $peopleIds)->pluck('name', 'id');
        $personName = fn (mixed $id): ?string => $id === null || (int) $id <= 0 ? null : ((int) $id === $actor->id ? 'You' : (string) ($visibleNames[(int) $id] ?? 'Staff member'));
        $numbers = self::writeoffNumbers((int) $actor->organisation_id, $p->pluck('id')->map(fn (mixed $id): int => (int) $id)->all());
        $rows = [];
        foreach ($p->items() as $row) {
            $history = $histories->get($row->id, collect());
            $caseReports = $reports->get($row->id, collect());
            $reporters = $caseReports->pluck('reporter_user_id')->map(fn ($id): int => (int) $id)->all();
            $excluded = [$row->proposer_user_id, ...$history->whereIn('action', ['counted', 'recounted'])->pluck('actor_user_id')->all(), ...$involved->get($row->reverses_case_id, collect())->pluck('actor_user_id')->all(), ...$reporters];
            $showReportDetail = $row->state === 'awaiting_approval' && $actor->can(self::APPROVE);
            $reportRows = $caseReports->map(fn (object $report): array => [
                'reporter' => $reporterName($report->reporter_user_id) ?? 'Staff member', 'observed' => $report->observed,
                ...($showReportDetail ? ['roughQuantity' => $report->rough_quantity, 'note' => $report->note_encrypted === null ? null : Crypt::decryptString($report->note_encrypted)] : []),
            ])->values()->all();
            $values = (array) $row;
            // Owner pick A (28 Dec 2026): each history line says who, by the same staff-directory rule as the people above.
            $historyRows = array_map(function (object $entry) use ($personName): object {
                $copy = clone $entry;
                $copy->by = $personName($entry->actor_user_id);

                return $copy;
            }, $history->all());
            // STK-23 blind counts: while a count or recount waits, no quantity for that case leaves the server for
            // anyone (snapshot, first count or history), so the counter and recounter count without being steered.
            if ($row->kind === 'count' && in_array($row->state, ['awaiting_count', 'awaiting_recount'], true)) {
                unset($values['expected_quantity'], $values['last_quantity'], $values['quantity']);
                $historyRows = array_map(function (object $entry): object {
                    $copy = clone $entry;
                    unset($copy->quantity);

                    return $copy;
                }, $historyRows);
            }
            $people = ['proposer' => $personName($row->proposer_user_id), 'counter' => $personName($history->firstWhere('action', 'counted')?->actor_user_id), 'recounter' => $personName($history->firstWhere('action', 'recounted')?->actor_user_id), 'approver' => $personName($history->firstWhere('action', 'approved')?->actor_user_id)];
            $counted = in_array($actor->id, [...$history->whereIn('action', ['counted', 'recounted'])->pluck('actor_user_id')->all(), ...$involved->get($row->reverses_case_id, collect())->whereIn('action', ['counted', 'recounted'])->pluck('actor_user_id')->all()], true);
            $mayDecide = $actor->can(self::APPROVE) && $row->state === 'awaiting_approval';
            $return = $returns->get($row->id);
            $returned = $return === null ? null : [
                'reason' => $return->return_reason, 'by' => $personName($return->actor_user_id), 'at' => $return->created_at,
                ...($return->return_note_encrypted !== null && ($actor->id === (int) $row->proposer_user_id || $actor->can(self::APPROVE)) ? ['note' => Crypt::decryptString($return->return_note_encrypted)] : []),
            ];
            $rows[] = [...$values, 'people' => $people, 'returned' => $returned, 'number' => $numbers[(int) $row->id] ?? null, 'recordedAt' => CarbonImmutable::parse((string) $row->created_at, 'UTC')->toIso8601String(),
                'place' => $row->location_branch_id === null ? 'Central store (HQ)' : $branch->name,
                'canReturn' => $mayDecide && ! in_array($actor->id, $excluded, true),
                'decideHint' => $mayDecide && in_array($actor->id, $excluded, true) ? ($counted ? 'You counted this case, so someone else decides.' : 'You proposed or reported this case, so someone else decides.') : null, 'blind' => $row->kind === 'count' && in_array($row->state, ['awaiting_count', 'awaiting_recount'], true), 'history' => $historyRows, 'reports' => $reportRows, 'canCount' => $actor->can(InventoryControlService::STOCKTAKE_PERMISSION) && in_array($row->state, ['awaiting_count', 'awaiting_recount'], true) && ($row->state !== 'awaiting_recount' || $history->firstWhere('action', 'counted')?->actor_user_id !== $actor->id) && ! in_array($actor->id, $reporters, true), 'canApprove' => $actor->can(self::APPROVE) && $row->state === 'awaiting_approval' && ! in_array($actor->id, $excluded, true), 'canReverse' => ($actor->can(InventoryControlService::ADJUST_PERMISSION) || ($row->location_branch_id === null && $actor->can(InventoryControlService::CENTRAL_ADJUST_PERMISSION))) && $row->state === 'posted' && $row->kind !== 'reversal' && ! in_array($row->id, $reversed, true)];
        }
        $centralRows = self::mayUseCentral($actor) && ($mode === 'count' ? $actor->can(InventoryControlService::STOCKTAKE_PERMISSION) : ($actor->can(InventoryControlService::ADJUST_PERMISSION) || $actor->can(InventoryControlService::CENTRAL_ADJUST_PERMISSION)));
        $branchRows = ! $centralRows || $mode === 'count' || $actor->can(InventoryControlService::ADJUST_PERMISSION);
        $targets = DB::table('inventory_stock_balances as r')->join('inventory_locations as l', 'l.id', '=', 'r.inventory_location_id')->join('inventory_skus as s', 's.id', '=', 'r.inventory_sku_id')->join('inventory_items as i', 'i.id', '=', 's.inventory_item_id')->join('inventory_batches as b', 'b.id', '=', 'r.inventory_batch_id')
            ->where('r.organisation_id', $actor->organisation_id)->where('l.is_active', true)->where('s.is_active', true)->where('i.is_active', true)
            // Slice 6: Central store stock for those who may count or adjust it; a Central-store-only adjuster sees only it.
            ->where(fn ($q) => $q->when($branchRows, fn ($w) => $w->where('l.branch_id', $branch->id))->when($centralRows, fn ($w) => $w->orWhereNull('l.branch_id')));
        $this->search($targets, $data['q'] ?? '');
        // STK-23: in count mode the list to count from carries no on-hand quantity (blind counts). Each row and case
        // also names its item (read only), so the sheets can say "40 tablets of Paracetamol".
        $t = $targets->orderBy('s.sku_code')->orderBy('b.expiry_date')->orderBy('r.id')->paginate(25, [...($mode === 'count' ? [] : ['r.quantity']), 'r.id', 'r.lock_version', 's.sku_code', 'i.generic_name as item', 's.stock_unit', 'b.batch_number', 'b.expiry_date', 'l.name as location'], 'targets_page', (int) ($data['targets_page'] ?? 1));

        return ['branchId' => $branch->id, 'branchName' => $branch->name, 'mode' => $mode, 'q' => $data['q'] ?? '', 'state' => $data['state'] ?? '', 'legacyLimit' => self::LEGACY_LIMIT, 'canPropose' => $mode === 'count' ? $actor->can(InventoryControlService::STOCKTAKE_PERMISSION) : ($actor->can(InventoryControlService::ADJUST_PERMISSION) || $actor->can(InventoryControlService::CENTRAL_ADJUST_PERMISSION)), 'cases' => ['rows' => $rows, 'total' => $p->total(), 'page' => $p->currentPage(), 'lastPage' => $p->lastPage()], 'targets' => ['rows' => $t->items(), 'total' => $t->total(), 'page' => $t->currentPage(), 'lastPage' => $t->lastPage()]];
    }

    /**
     * Run test (owner, 21 Dec 2026, prototype "Stock adjustment" pop-up): the batches of one SKU that this person may
     * write off, by the same place rule as the write-off targets (their branch, and the central store for those who may
     * adjust it). Read only.
     *
     * @return array<int, array<string, mixed>>
     */
    public function adjustableBatches(User $actor, Branch $branch, string $skuPublicId, bool $usage = false): array
    {
        $adjust = $actor->can(InventoryControlService::ADJUST_PERMISSION);
        // Stock adjustment pop-up (owner, 22 Dec 2026): a treatment-room recorder sees this branch's batches too.
        $branchRows = $adjust || $usage;
        $central = self::mayUseCentral($actor) && ($adjust || $actor->can(InventoryControlService::CENTRAL_ADJUST_PERMISSION));
        if (! $branchRows && ! $central) {
            return [];
        }

        return DB::table('inventory_stock_balances as r')->join('inventory_locations as l', 'l.id', '=', 'r.inventory_location_id')->join('inventory_skus as s', 's.id', '=', 'r.inventory_sku_id')
            ->join('inventory_batches as b', 'b.id', '=', 'r.inventory_batch_id')
            ->where('r.organisation_id', $actor->organisation_id)->where('s.public_id', strtolower($skuPublicId))->where('l.is_active', true)->where('s.is_active', true)->where('r.quantity', '>', 0)
            ->where(fn ($q) => $q->when($branchRows, fn ($w) => $w->where('l.branch_id', $branch->id))->when($central, fn ($w) => $w->orWhereNull('l.branch_id')))
            ->orderByRaw('l.branch_id IS NULL')->orderBy('b.expiry_date')->orderBy('r.id')
            ->get(['r.id', 'r.lock_version', 'r.quantity', 's.stock_unit', 's.public_id as sku_public_id', 'b.id as batch_id', 'b.public_id as batch_public_id', 'b.batch_number', 'b.expiry_date', 'l.id as location_id', 'l.public_id as location_public_id', 'l.name as location', 'l.branch_id'])
            ->map(fn (object $row): array => ['balanceId' => (int) $row->id, 'balanceVersion' => (int) $row->lock_version, 'quantity' => (string) $row->quantity, 'unit' => (string) $row->stock_unit,
                'batch' => (string) $row->batch_number, 'expiry' => (string) $row->expiry_date, 'location' => (string) $row->location,
                'batchId' => (int) $row->batch_id, 'batchPublicId' => (string) $row->batch_public_id, 'skuPublicId' => (string) $row->sku_public_id,
                'locationId' => (int) $row->location_id, 'locationPublicId' => (string) $row->location_public_id, 'central' => $row->branch_id === null,
                'place' => $row->branch_id === null ? 'Central store (HQ)' : (string) $branch->name])->values()->all();
    }

    /**
     * Run test (owner, 21 Dec 2026): the prototype's write-off number, WO-2612-004, the organisation's fourth write-off
     * of December 2026 (Kuala Lumpur months). Display only; nothing is stored.
     *
     * @param  array<int, int>  $caseIds
     * @return array<int, string>
     */
    public static function writeoffNumbers(int $organisationId, array $caseIds): array
    {
        if ($caseIds === []) {
            return [];
        }
        $month = "to_char(created_at AT TIME ZONE 'UTC' AT TIME ZONE 'Asia/Kuala_Lumpur', 'YYMM')";
        $ranked = DB::table('inventory_governed_cases')->where('organisation_id', $organisationId)->where('kind', 'writeoff')
            ->selectRaw("id, {$month} as month, ROW_NUMBER() OVER (PARTITION BY {$month} ORDER BY id) as seq");

        return DB::query()->fromSub($ranked, 'w')->whereIn('id', $caseIds)->get()
            ->mapWithKeys(fn (object $row): array => [(int) $row->id => 'WO-'.$row->month.'-'.str_pad((string) $row->seq, 3, '0', STR_PAD_LEFT)])->all();
    }

    private function search(Builder $query, string $text): void
    {
        if ($text === '') {
            return;
        }
        $needle = '%'.addcslashes($text, '%_\\').'%';
        $query->where(fn ($q) => $q->where('s.sku_code', 'ilike', $needle)->orWhere('b.batch_number', 'ilike', $needle)->orWhere('l.name', 'ilike', $needle));
    }

    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
