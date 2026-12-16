<?php

namespace App\Domain\Organisation\Inventory\Services;

use App\Domain\Audit\AuditRecorder;
use App\Domain\Organisation\Inventory\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use stdClass;

/**
 * STK-64 (owner, 11 Dec 2026, inventory prototype review answer 8): "Hold the bill" while a claim with the supplier is
 * open. A held bill leaves the unpaid and overdue lists and cannot be marked paid until it is released. The record sits
 * beside the bill and is kept, released or not. Same permission as Paid in Bukku (the Finance Officer only); no new
 * permission. KPJaya sends nothing to the supplier.
 */
final class SupplierBillHoldService
{
    public const PERMISSION = SupplierBillPaymentService::PERMISSION;

    public const REASONS = ['short_delivery', 'wrong_price', 'damaged', 'credit_note_awaited', 'other'];

    public function __construct(private InventoryAuthorityService $authority, private AuditRecorder $audit) {}

    /** @param array<string, mixed> $input */
    public function hold(User $actor, string $invoicePublicId, array $input): string
    {
        $data = Validator::make($input, [
            'expected_branch_id' => ['required', 'integer'], 'idempotency_key' => ['required', 'uuid'],
            'reason' => ['required', Rule::in(self::REASONS)], 'note' => ['nullable', 'string', 'max:200', 'not_regex:/[\p{Cc}\p{Cf}<>]/u'],
        ], ['reason.required' => 'Pick a reason to continue.', 'reason.in' => 'Pick a reason to continue.', 'note.max' => 'The note may be at most 200 characters.',
            'note.not_regex' => 'Use plain text for the note.'])->validate();
        $note = trim((string) ($data['note'] ?? ''));
        if ($data['reason'] === 'other' && $note === '') {
            throw ValidationException::withMessages(['note' => 'Add a note to explain why.']);
        }
        $branch = $this->authority->activeBranch($actor, $data);
        $key = strtolower((string) $data['idempotency_key']);
        $hash = hash('sha256', json_encode([strtolower($invoicePublicId), $data['reason'], $note], JSON_THROW_ON_ERROR));

        try {
            return DB::transaction(function () use ($actor, $branch, $invoicePublicId, $data, $note, $key, $hash): string {
                $actor = $this->authority->lockForBranch($actor, $branch, self::PERMISSION);
                // Bill first, then its records: the same order as Paid in Bukku.
                $invoice = DB::table('inventory_supplier_invoices')->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)
                    ->where('public_id', strtolower($invoicePublicId))->lockForUpdate()->first();
                abort_unless($invoice !== null, 404);
                $earlier = DB::table('inventory_supplier_invoice_holds')->where('organisation_id', $actor->organisation_id)->where('idempotency_key', $key)->first();
                if ($earlier !== null) {
                    if ((int) $earlier->supplier_invoice_id !== (int) $invoice->id || (int) $earlier->held_by_user_id !== $actor->id || ! hash_equals((string) $earlier->request_hash, $hash)) {
                        throw ValidationException::withMessages(['idempotency_key' => 'This form was already used for a different bill. Reload the page and try again.']);
                    }

                    return (string) $earlier->public_id;
                }
                if (! in_array($invoice->status, SupplierInvoiceService::PAYABLE, true)) {
                    throw ValidationException::withMessages(['status' => 'Only a matched or accepted bill can be held.']);
                }
                if (DB::table('inventory_supplier_invoice_payments')->where('supplier_invoice_id', $invoice->id)->whereNull('undone_at')->exists()) {
                    throw ValidationException::withMessages(['status' => 'This bill is already marked paid in Bukku. Undo paid first.']);
                }
                if (DB::table('inventory_supplier_invoice_holds')->where('supplier_invoice_id', $invoice->id)->whereNull('released_at')->exists()) {
                    throw ValidationException::withMessages(['status' => 'This bill is already on hold. Reload the page.']);
                }
                $publicId = (string) Str::uuid();
                $id = DB::table('inventory_supplier_invoice_holds')->insertGetId([
                    'public_id' => $publicId, 'organisation_id' => $actor->organisation_id, 'branch_id' => $branch->id, 'supplier_invoice_id' => $invoice->id,
                    'reason' => $data['reason'], 'note' => $note === '' ? null : Crypt::encryptString($note), 'held_by_user_id' => $actor->id, 'held_at' => now()->utc(),
                    'idempotency_key' => $key, 'request_hash' => $hash, 'lock_version' => 1,
                ]);
                // Ids and the reason code only: never the note.
                abort_if($this->audit->record('inventory.supplier_invoice.held', $this->order($invoice), ['supplier_invoice_id' => (int) $invoice->id, 'hold_id' => $id,
                    'reason' => $data['reason']], $actor, $branch) === null, 503, 'The hold could not be recorded, so nothing was saved.');

                return $publicId;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            $keyUsed = DB::table('inventory_supplier_invoice_holds')->where('organisation_id', $actor->organisation_id)->where('idempotency_key', $key)->exists();
            throw ValidationException::withMessages($keyUsed
                ? ['idempotency_key' => 'This form was already used for a different bill. Reload the page and try again.']
                : ['status' => 'This bill is already on hold. Reload the page.']);
        }
    }

    /** @param array<string, mixed> $input */
    public function release(User $actor, string $holdPublicId, array $input): void
    {
        $data = Validator::make($input, [
            'expected_branch_id' => ['required', 'integer'], 'idempotency_key' => ['required', 'uuid'], 'lock_version' => ['required', 'integer', 'min:1'],
        ])->validate();
        $branch = $this->authority->activeBranch($actor, $data);
        $key = strtolower((string) $data['idempotency_key']);

        try {
            DB::transaction(function () use ($actor, $branch, $holdPublicId, $data, $key): void {
                $actor = $this->authority->lockForBranch($actor, $branch, self::PERMISSION);
                $found = DB::table('inventory_supplier_invoice_holds')->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)
                    ->where('public_id', strtolower($holdPublicId))->first(['supplier_invoice_id']);
                abort_unless($found !== null, 404);
                $invoice = DB::table('inventory_supplier_invoices')->where('id', $found->supplier_invoice_id)->lockForUpdate()->first();
                abort_unless($invoice !== null, 404);
                $hold = DB::table('inventory_supplier_invoice_holds')->where('public_id', strtolower($holdPublicId))->lockForUpdate()->first();
                abort_unless($hold !== null, 404);
                if ($hold->released_at !== null && $hold->release_idempotency_key === $key) {
                    // The same press again returns quietly.
                    if ((int) $hold->released_by_user_id !== $actor->id) {
                        throw ValidationException::withMessages(['idempotency_key' => 'This form was already used. Reload the page and try again.']);
                    }

                    return;
                }
                if ((int) $hold->lock_version !== (int) $data['lock_version'] || $hold->released_at !== null) {
                    throw ValidationException::withMessages(['lock_version' => 'This hold changed. Reload the page.']);
                }
                DB::table('inventory_supplier_invoice_holds')->where('id', $hold->id)->update([
                    'released_by_user_id' => $actor->id, 'released_at' => now()->utc(), 'release_idempotency_key' => $key, 'lock_version' => (int) $hold->lock_version + 1,
                ]);
                abort_if($this->audit->record('inventory.supplier_invoice.hold_released', $this->order($invoice), ['supplier_invoice_id' => (int) $invoice->id, 'hold_id' => (int) $hold->id],
                    $actor, $branch) === null, 503, 'The release could not be recorded, so nothing was saved.');
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['idempotency_key' => 'This form was already used. Reload the page and try again.']);
        }
    }

    private function order(stdClass $invoice): PurchaseOrder
    {
        return PurchaseOrder::query()->whereKey((int) $invoice->purchase_order_id)->firstOrFail();
    }
}
