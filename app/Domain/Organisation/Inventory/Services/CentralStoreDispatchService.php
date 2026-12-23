<?php

namespace App\Domain\Organisation\Inventory\Services;

use App\Domain\Audit\AuditRecorder;
use App\Domain\Organisation\Inventory\Models\InventoryBatch;
use App\Domain\Organisation\Inventory\Models\InventoryLocation;
use App\Domain\Organisation\Inventory\Models\InventorySku;
use App\Domain\Organisation\Inventory\Models\StockRequest;
use App\Domain\Organisation\Inventory\Models\StockRequestLine;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Page 10 (owner, 23 Dec 2026, "yes buat"): the Central store makes a transfer DO to a branch in one step, as the prototype's
 * "Create DO for <branch>", "+ New transfer DO" and "Approve" (approve and send a waiting store request). A DO is a stock
 * request from the Central store, recorded already approved and dispatched by the sender, so the branch receives and counts it
 * exactly as before. Only someone who holds the warehouse permission and the dispatch permission (and, to approve a waiting
 * request, the approve permission) may send; each line takes the first-expiring usable batch that holds the whole quantity.
 */
final class CentralStoreDispatchService
{
    public function __construct(
        private InventoryAuthorityService $authority,
        private InventoryMovementService $movements,
        private AuditRecorder $audit,
        private InventoryBatchEligibility $eligibility,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes  branch_id, lines [{sku_public_id, quantity}], idempotency_key; with a request: request_public_id, lock_version
     */
    public function send(User $actor, array $attributes): StockRequest
    {
        $data = validator($attributes, [
            'branch_id' => ['required', 'integer'],
            'request_public_id' => ['nullable', 'uuid'],
            'lock_version' => ['nullable', 'integer'],
            'idempotency_key' => ['required', 'uuid'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.sku_public_id' => ['required', 'uuid', 'distinct'],
            'lines.*.quantity' => ['required', 'regex:/^\d{1,12}(?:\.\d{1,3})?$/'],
        ])->validate();
        $key = Str::lower($data['idempotency_key']);
        $lines = [];
        foreach ($data['lines'] as $line) {
            $quantity = StockUnitQuantity::scaled((string) $line['quantity'], true);
            if ($quantity > 0) {
                $lines[$line['sku_public_id']] = $quantity;
            }
        }
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'Enter at least one quantity above 0.']);
        }

        return DB::transaction(function () use ($actor, $data, $key, $lines): StockRequest {
            $locked = $this->authority->lockForOrganisation($actor, StockRequestService::DISPATCH_PERMISSION);
            if (! $locked->can(StockRequestService::WAREHOUSE_PERMISSION)) {
                throw new AuthorizationException('Only the Central store sends transfer DOs.');
            }
            $earlier = StockRequest::query()->where('organisation_id', $locked->organisation_id)->where('dispatch_idempotency_key', $key)->first();
            if ($earlier !== null) {
                abort_unless((int) $earlier->dispatched_by_user_id === $locked->id, 409);

                return $earlier->load('lines');
            }
            $branch = Branch::query()->whereKey((int) $data['branch_id'])->where('organisation_id', $locked->organisation_id)->where('is_active', true)->firstOrFail();
            $request = ($data['request_public_id'] ?? null) === null ? null
                : StockRequest::query()->where('public_id', $data['request_public_id'])->where('organisation_id', $locked->organisation_id)->lockForUpdate()->firstOrFail();
            if ($request !== null) {
                [$source, $destination] = $this->requestLocations($locked, $request, $branch, $data);
            } else {
                $source = InventoryLocation::query()->where('organisation_id', $locked->organisation_id)->whereNull('branch_id')->where('is_active', true)
                    ->where('type', '<>', InventoryLocation::TYPE_DISPENSARY_RETURNS)->orderBy('name')->orderBy('id')->lockForUpdate()->first();
                // shortcut: a new DO goes to the branch's own store, else its dispensary; add a location picker if branches ask for another.
                $destination = InventoryLocation::query()->where('organisation_id', $locked->organisation_id)->where('branch_id', $branch->id)->where('is_active', true)
                    ->whereIn('type', [InventoryLocation::TYPE_BRANCH_STORE, InventoryLocation::TYPE_DISPENSARY])
                    ->orderByRaw('CASE WHEN type = ? THEN 0 ELSE 1 END', [InventoryLocation::TYPE_BRANCH_STORE])->orderBy('id')->lockForUpdate()->first();
                if ($source === null || $destination === null) {
                    throw ValidationException::withMessages(['branch_id' => $source === null ? 'There is no Central store location.' : $branch->name.' has no store or dispensary location to receive into.']);
                }
            }
            $skus = InventorySku::query()->where('organisation_id', $locked->organisation_id)->where('is_active', true)
                ->whereIn('public_id', array_keys($lines))->orderBy('id')->lockForUpdate()->get()->keyBy('public_id');
            abort_unless($skus->count() === count($lines), 404);

            $now = now()->utc();
            if ($request === null) {
                $request = new StockRequest;
                $request->forceFill([
                    'public_id' => (string) Str::uuid(), 'organisation_id' => $locked->organisation_id, 'requesting_branch_id' => $branch->id,
                    'source_location_id' => $source->id, 'destination_location_id' => $destination->id,
                    'request_number' => InventoryNumbers::next('SR', $locked->organisation_id), 'status' => StockRequest::STATUS_APPROVED,
                    'lock_version' => 1, 'requested_by_user_id' => $locked->id, 'requested_at' => $now, 'decided_by_user_id' => $locked->id, 'decided_at' => $now,
                ])->save();
                foreach ($skus as $sku) {
                    (new StockRequestLine)->forceFill(['public_id' => (string) Str::uuid(), 'organisation_id' => $locked->organisation_id, 'stock_request_id' => $request->id,
                        'inventory_sku_id' => $sku->id, 'requested_quantity' => StockUnitQuantity::format($lines[$sku->public_id])])->save();
                }
            } elseif ($request->status === StockRequest::STATUS_REQUESTED) {
                $request->forceFill(['status' => StockRequest::STATUS_APPROVED, 'decided_by_user_id' => $locked->id, 'decided_at' => $now, 'lock_version' => $request->lock_version + 1])->save();
                $this->audit->record('inventory.stock_request.approved', $request, ['from' => StockRequest::STATUS_REQUESTED, 'to' => StockRequest::STATUS_APPROVED, 'by' => 'central_store'], $locked, $branch);
            }

            // Every line of the request is sent in full, in part or not at all; anything less than asked carries a reason.
            $requestLines = StockRequestLine::query()->where('stock_request_id', $request->id)->orderBy('inventory_sku_id')->orderBy('id')->lockForUpdate()->get();
            $skuIds = $requestLines->pluck('inventory_sku_id')->all();
            foreach ($skus as $sku) {
                if (! in_array($sku->id, $skuIds, true)) {
                    throw ValidationException::withMessages(['lines' => $sku->sku_code.' is not on '.$request->request_number.'. Send it on a new transfer DO.']);
                }
            }
            $byId = $skus->keyBy('id');
            $changed = 0;
            foreach ($requestLines as $line) {
                $sku = $byId->get($line->inventory_sku_id);
                $sent = $sku === null ? 0 : $lines[$sku->public_id];
                $asked = StockUnitQuantity::scaled((string) $line->requested_quantity);
                if ($sent > $asked) {
                    throw ValidationException::withMessages(['lines' => 'You can send the quantity asked or less, never more.']);
                }
                if ($sent === 0) {
                    $line->forceFill(['dispatched_quantity' => '0.000', 'dispatch_reason' => 'other', 'dispatch_note' => 'Not sent by the Central store'])->save();
                    $changed++;

                    continue;
                }
                $sku ??= InventorySku::query()->findOrFail($line->inventory_sku_id);
                $batch = $this->firstExpiringBatch($locked, $branch, $source, $sku, $sent);
                $quantity = StockUnitQuantity::format($sent);
                $this->movements->recordTransferDispatch($locked, $source, $sku, $batch, $quantity, $request->public_id);
                $short = $sent < $asked;
                $changed += $short ? 1 : 0;
                $line->forceFill(['inventory_batch_id' => $batch->id, 'dispatched_quantity' => $quantity,
                    'dispatch_reason' => $short ? 'other' : null, 'dispatch_note' => $short ? 'Quantity changed by the Central store' : null])->save();
            }
            $request->forceFill(['status' => StockRequest::STATUS_DISPATCHED, 'dispatched_by_user_id' => $locked->id, 'dispatched_at' => $now,
                'dispatch_idempotency_key' => $key, 'lock_version' => $request->lock_version + 1])->save();
            $this->audit->record('inventory.stock_request.dispatched', $request, ['line_count' => $requestLines->count(), 'from' => 'central_store',
                'new_transfer' => $request->wasRecentlyCreated, 'destination_branch_id' => $branch->id, ...($changed === 0 ? [] : ['changed_line_count' => $changed])], $locked, $branch);

            return $request->refresh()->load('lines');
        }, 3);
    }

    /**
     * A store request being approved and sent: it must come from this branch, to the Central store, and still be open.
     *
     * @param  array<string, mixed>  $data
     * @return array{InventoryLocation, InventoryLocation}
     */
    private function requestLocations(User $actor, StockRequest $request, Branch $branch, array $data): array
    {
        abort_unless($request->requesting_branch_id === $branch->id, 404);
        if ((int) ($data['lock_version'] ?? 0) !== $request->lock_version) {
            throw ValidationException::withMessages(['lock_version' => 'The Stock Request changed. Review and retry.']);
        }
        if (! in_array($request->status, [StockRequest::STATUS_REQUESTED, StockRequest::STATUS_APPROVED], true)) {
            throw ValidationException::withMessages(['stock_request' => 'This request was already sent or closed.']);
        }
        if ($request->status === StockRequest::STATUS_REQUESTED) {
            if (! $actor->can(StockRequestService::APPROVE_PERMISSION)) {
                throw new AuthorizationException('You may not approve stock requests.');
            }
            // STK-41: a request prepared from a suggestion this person approved still needs someone else.
            if ($request->ai_proposal_id !== null && (int) $request->requested_by_user_id === $actor->id) {
                throw new AuthorizationException('This request was prepared from a suggestion you approved, so someone else must approve it.');
            }
        }
        $locations = InventoryLocation::query()->where('organisation_id', $actor->organisation_id)->where('is_active', true)
            ->whereIn('id', [$request->source_location_id, $request->destination_location_id])->orderBy('id')->lockForUpdate()->get();
        $source = $locations->firstWhere('id', $request->source_location_id);
        $destination = $locations->firstWhere('id', $request->destination_location_id);
        abort_unless($source && $destination && $source->branch_id === null && $destination->type !== InventoryLocation::TYPE_DISPENSARY_RETURNS, 404);

        return [$source, $destination];
    }

    /** The first-expiring usable batch at the store that holds the whole quantity (dispensing's STK-2 rule decides usable). */
    private function firstExpiringBatch(User $actor, Branch $branch, InventoryLocation $source, InventorySku $sku, int $quantity): InventoryBatch
    {
        $candidates = DB::table('inventory_stock_balances as balance')
            ->join('inventory_batches as b', fn ($j) => $j->on('b.id', '=', 'balance.inventory_batch_id')->on('b.organisation_id', '=', 'balance.organisation_id'))
            ->where('balance.organisation_id', $actor->organisation_id)->where('balance.inventory_location_id', $source->id)
            ->where('balance.inventory_sku_id', $sku->id)->where('balance.quantity', '>', 0)
            ->orderByRaw('b.expiry_date NULLS LAST')->orderBy('b.id')->get(['b.id', 'balance.quantity']);
        $most = 0;
        foreach ($candidates as $candidate) {
            if ($this->eligibility->problem($actor->organisation_id, $branch, (int) $candidate->id, false) !== null) {
                continue;
            }
            $has = StockUnitQuantity::scaled((string) $candidate->quantity, true);
            if ($has >= $quantity) {
                return InventoryBatch::query()->whereKey((int) $candidate->id)->where('organisation_id', $actor->organisation_id)->lockForUpdate()->firstOrFail();
            }
            $most = max($most, $has);
        }
        throw ValidationException::withMessages(['lines' => $most === 0
            ? $sku->sku_code.': the Central store has no usable stock of this item.'
            : $sku->sku_code.': no single batch has '.StockUnitQuantity::format($quantity).'. The most one batch has is '.StockUnitQuantity::format($most).'. Lower it, or send the rest on another DO.']);
    }
}
