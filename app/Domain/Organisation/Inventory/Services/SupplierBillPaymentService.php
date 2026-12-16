<?php

namespace App\Domain\Organisation\Inventory\Services;

use App\Domain\Audit\AuditRecorder;
use App\Domain\Organisation\Inventory\Models\PurchaseOrder;
use App\Domain\Organisation\Models\Branch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use stdClass;

/**
 * STK-49 (owner decision 23; design note STK-49-DESIGN.md revision 2): Finance records that a matched or accepted
 * supplier bill was paid in Bukku, and may undo a wrong tick with a reason. KPJaya pays nothing and sends nothing to
 * Bukku. The permission is the bill decision permission, which after STK-51 only the Finance Officer holds; no second
 * person is needed (owner, 25 Nov 2026). Every record is kept: an undone tick stays as history.
 */
final class SupplierBillPaymentService
{
    public const PERMISSION = SupplierInvoiceService::APPROVE;

    public const UNDO_REASONS = ['ticked_by_mistake', 'payment_bounced', 'other'];

    public function __construct(private InventoryAuthorityService $authority, private AuditRecorder $audit) {}

    /** @param array<string, mixed> $input */
    public function markPaid(User $actor, string $invoicePublicId, array $input): string
    {
        $data = Validator::make($input, [
            'expected_branch_id' => ['required', 'integer'], 'idempotency_key' => ['required', 'uuid'],
            'paid_on' => ['required', 'date_format:Y-m-d'], 'reference' => ['nullable', 'string', 'max:60', 'not_regex:/[\p{Cc}\p{Cf}<>]/u'],
        ], [
            'paid_on.required' => 'Choose the date you paid it.', 'paid_on.date_format' => 'Choose the date you paid it.',
            'reference.max' => 'The reference may be at most 60 characters.', 'reference.not_regex' => 'Use plain text for the reference.',
        ])->validate();
        $branch = $this->authority->activeBranch($actor, $data);
        if ((string) $data['paid_on'] > CarbonImmutable::now($branch->timezone)->toDateString()) {
            throw ValidationException::withMessages(['paid_on' => 'The date paid cannot be in the future.']);
        }
        $reference = trim((string) ($data['reference'] ?? ''));
        $key = strtolower((string) $data['idempotency_key']);
        $hash = hash('sha256', json_encode([strtolower($invoicePublicId), $data['paid_on'], $reference], JSON_THROW_ON_ERROR));

        try {
            return $this->markPaidLocked($actor, $branch, $invoicePublicId, (string) $data['paid_on'], $reference, $key, $hash);
        } catch (UniqueConstraintViolationException) {
            // Two first uses at once: the same form on another bill, or a second tick on this bill.
            $keyUsed = DB::table('inventory_supplier_invoice_payments')->where('organisation_id', $actor->organisation_id)->where('idempotency_key', $key)->exists();
            throw ValidationException::withMessages($keyUsed
                ? ['idempotency_key' => 'This form was already used for a different bill. Reload the page and try again.']
                : ['status' => 'This bill is already marked paid in Bukku. Reload the page.']);
        }
    }

    private function markPaidLocked(User $actor, Branch $branch, string $invoicePublicId, string $paidOn, string $reference, string $key, string $hash): string
    {
        return DB::transaction(function () use ($actor, $branch, $invoicePublicId, $paidOn, $reference, $key, $hash): string {
            $actor = $this->authority->lockForBranch($actor, $branch, self::PERMISSION);
            $invoice = $this->lockInvoice($actor, $branch, $invoicePublicId);
            $earlier = DB::table('inventory_supplier_invoice_payments')->where('organisation_id', $actor->organisation_id)->where('idempotency_key', $key)->first();
            if ($earlier !== null) {
                if ((int) $earlier->supplier_invoice_id !== (int) $invoice->id || (int) $earlier->recorded_by_user_id !== $actor->id || ! hash_equals((string) $earlier->request_hash, $hash)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'This form was already used for a different bill. Reload the page and try again.']);
                }

                return (string) $earlier->public_id;
            }
            if (! in_array($invoice->status, SupplierInvoiceService::PAYABLE, true)) {
                throw ValidationException::withMessages(['status' => 'Only a matched or accepted bill can be marked paid.']);
            }
            if ($paidOn < substr((string) $invoice->invoice_date, 0, 10)) {
                throw ValidationException::withMessages(['paid_on' => 'The date paid cannot be before the invoice date.']);
            }
            if (DB::table('inventory_supplier_invoice_payments')->where('supplier_invoice_id', $invoice->id)->whereNull('undone_at')->exists()) {
                throw ValidationException::withMessages(['status' => 'This bill is already marked paid in Bukku. Reload the page.']);
            }
            // STK-64: a held bill is released first.
            if (DB::table('inventory_supplier_invoice_holds')->where('supplier_invoice_id', $invoice->id)->whereNull('released_at')->exists()) {
                throw ValidationException::withMessages(['status' => 'This bill is on hold. Release the hold first.']);
            }
            $publicId = (string) Str::uuid();
            $id = DB::table('inventory_supplier_invoice_payments')->insertGetId([
                'public_id' => $publicId, 'organisation_id' => $actor->organisation_id, 'branch_id' => $branch->id, 'supplier_invoice_id' => $invoice->id,
                'paid_on' => $paidOn, 'reference' => $reference === '' ? null : $reference, 'recorded_by_user_id' => $actor->id, 'recorded_at' => now()->utc(),
                'idempotency_key' => $key, 'request_hash' => $hash, 'lock_version' => 1,
            ]);
            // Ids and the date only: never the reference.
            abort_if($this->audit->record('inventory.supplier_invoice.paid_in_bukku', $this->order($invoice), ['supplier_invoice_id' => (int) $invoice->id, 'payment_id' => $id,
                'paid_on' => $paidOn], $actor, $branch) === null, 503, 'The payment could not be recorded, so nothing was saved.');

            return $publicId;
        }, 3);
    }

    /** @param array<string, mixed> $input */
    public function undo(User $actor, string $paymentPublicId, array $input): void
    {
        $data = Validator::make($input, [
            'expected_branch_id' => ['required', 'integer'], 'idempotency_key' => ['required', 'uuid'], 'lock_version' => ['required', 'integer', 'min:1'],
            'reason' => ['required', Rule::in(self::UNDO_REASONS)], 'note' => ['nullable', 'string', 'max:200', 'not_regex:/[\p{Cc}\p{Cf}<>]/u'],
        ], ['reason.required' => 'Pick a reason to continue.', 'reason.in' => 'Pick a reason to continue.', 'note.max' => 'The note may be at most 200 characters.'])->validate();
        $note = trim((string) ($data['note'] ?? ''));
        if ($data['reason'] === 'other' && $note === '') {
            throw ValidationException::withMessages(['note' => 'Add a note to explain why.']);
        }
        $branch = $this->authority->activeBranch($actor, $data);
        $key = strtolower((string) $data['idempotency_key']);

        try {
            DB::transaction(function () use ($actor, $branch, $paymentPublicId, $data, $note, $key): void {
                $actor = $this->authority->lockForBranch($actor, $branch, self::PERMISSION);
                $found = DB::table('inventory_supplier_invoice_payments')->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)
                    ->where('public_id', strtolower($paymentPublicId))->first(['supplier_invoice_id']);
                abort_unless($found !== null, 404);
                // Bill, then its payment record: the same order as marking it paid.
                $invoice = DB::table('inventory_supplier_invoices')->where('id', $found->supplier_invoice_id)->lockForUpdate()->first();
                abort_unless($invoice !== null, 404);
                $payment = DB::table('inventory_supplier_invoice_payments')->where('public_id', strtolower($paymentPublicId))->lockForUpdate()->first();
                abort_unless($payment !== null, 404);
                if ($payment->undone_at !== null && $payment->undo_idempotency_key === $key) {
                    // The same press again returns quietly; the same form with other details is refused.
                    $sameNote = ($payment->undo_note === null ? '' : Crypt::decryptString((string) $payment->undo_note)) === $note;
                    if ((int) $payment->undone_by_user_id !== $actor->id || $payment->undo_reason !== $data['reason'] || ! $sameNote) {
                        throw ValidationException::withMessages(['idempotency_key' => 'This form was already used. Reload the page and try again.']);
                    }

                    return;
                }
                if ((int) $payment->lock_version !== (int) $data['lock_version'] || $payment->undone_at !== null) {
                    throw ValidationException::withMessages(['lock_version' => 'This payment record changed. Reload the page.']);
                }
                DB::table('inventory_supplier_invoice_payments')->where('id', $payment->id)->update([
                    'undone_by_user_id' => $actor->id, 'undone_at' => now()->utc(), 'undo_reason' => $data['reason'],
                    'undo_note' => $note === '' ? null : Crypt::encryptString($note), 'undo_idempotency_key' => $key, 'lock_version' => (int) $payment->lock_version + 1,
                ]);
                // Ids and the reason code only: never the note.
                abort_if($this->audit->record('inventory.supplier_invoice.payment_undone', $this->order($invoice), ['supplier_invoice_id' => (int) $invoice->id, 'payment_id' => (int) $payment->id,
                    'reason' => $data['reason']], $actor, $branch) === null, 503, 'The change could not be recorded, so nothing was saved.');
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['idempotency_key' => 'This form was already used. Reload the page and try again.']);
        }
    }

    private function lockInvoice(User $actor, Branch $branch, string $publicId): stdClass
    {
        $invoice = DB::table('inventory_supplier_invoices')->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)
            ->where('public_id', strtolower($publicId))->lockForUpdate()->first();
        abort_unless($invoice !== null, 404);

        return $invoice;
    }

    private function order(stdClass $invoice): PurchaseOrder
    {
        return PurchaseOrder::query()->whereKey((int) $invoice->purchase_order_id)->firstOrFail();
    }
}
