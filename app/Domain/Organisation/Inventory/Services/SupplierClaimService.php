<?php

namespace App\Domain\Organisation\Inventory\Services;

use App\Domain\Audit\AuditRecorder;
use App\Domain\Organisation\Inventory\Models\PurchaseOrder;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;
use stdClass;

/**
 * STK-74 (owner, 16 Dec 2026, "Finance, open to settled"): the Finance Officer opens a claim from a supplier bill when the
 * delivery or the bill is wrong, and follows it: Open, Sent (outside KPOne, the date only), Credit note received (the
 * supplier's reference and amount), Closed. Open or Sent may close with a reason, for example the supplier refused. KPOne
 * sends nothing. Same permission as Hold the bill and Paid in Bukku; no new permission. Opening a claim on a bill that
 * can be held may hold it in the same step, through the STK-64 hold service, so the bill leaves the unpaid list.
 */
final class SupplierClaimService
{
    public const PERMISSION = SupplierBillHoldService::PERMISSION;

    public const REASONS = ['short_delivery', 'damaged', 'wrong_item', 'over_charged', 'other'];

    public const CLOSE_REASONS = ['supplier_refused', 'settled_another_way', 'opened_by_mistake'];

    public const STEPS = ['sent', 'credit_note', 'close'];

    /** The claim reason the STK-64 hold records when a claim holds the bill. */
    private const HOLD_REASON = ['short_delivery' => 'short_delivery', 'damaged' => 'damaged', 'over_charged' => 'wrong_price', 'wrong_item' => 'credit_note_awaited', 'other' => 'credit_note_awaited'];

    public function __construct(private InventoryAuthorityService $authority, private AuditRecorder $audit, private SupplierBillHoldService $holds) {}

    /** @param array<string, mixed> $input */
    public function open(User $actor, string $invoicePublicId, array $input): string
    {
        $data = Validator::make($input, [
            'expected_branch_id' => ['required', 'integer'], 'idempotency_key' => ['required', 'uuid'],
            'reason' => ['required', Rule::in(self::REASONS)], 'note' => ['nullable', 'string', 'max:200', 'not_regex:/[\p{Cc}\p{Cf}<>]/u'],
            'claimed' => ['required', 'string', 'max:20'], 'hold' => ['sometimes', 'boolean'],
            'lines' => ['required', 'array', 'min:1', 'max:200'], 'lines.*.line_id' => ['required', 'integer', 'distinct'],
            'lines.*.quantity' => ['nullable', 'string', 'max:20'], 'lines.*.amount' => ['nullable', 'string', 'max:20'],
        ], ['reason.required' => 'Pick a reason to continue.', 'reason.in' => 'Pick a reason to continue.', 'lines.required' => 'Pick at least one bill line.',
            'note.not_regex' => 'Use plain text for the note.', 'claimed.required' => 'Enter the amount you are claiming.'])->validate();
        $note = trim((string) ($data['note'] ?? ''));
        if ($data['reason'] === 'other' && $note === '') {
            throw ValidationException::withMessages(['note' => 'Add a note to explain why.']);
        }
        $claimed = $this->sen((string) $data['claimed'], 'claimed');
        $lines = [];
        foreach ($data['lines'] as $index => $line) {
            $quantity = trim((string) ($line['quantity'] ?? ''));
            $amount = trim((string) ($line['amount'] ?? ''));
            if ($quantity === '' && $amount === '') {
                throw ValidationException::withMessages(["lines.{$index}.quantity" => 'Enter a quantity or an amount for this line.']);
            }
            try {
                $scaled = $quantity === '' ? null : StockUnitQuantity::scaled($quantity);
            } catch (ValidationException $e) {
                throw ValidationException::withMessages(["lines.{$index}.quantity" => collect($e->errors())->flatten()->first() ?? 'Enter an exact quantity.']);
            }
            $lines[(int) $line['line_id']] = ['quantity' => $scaled, 'amount' => $amount === '' ? null : $this->sen($amount, "lines.{$index}.amount")];
        }
        ksort($lines);
        $hold = (bool) ($data['hold'] ?? false);
        $branch = $this->authority->activeBranch($actor, $data);
        $key = strtolower((string) $data['idempotency_key']);
        $hash = hash('sha256', json_encode([strtolower($invoicePublicId), $data['reason'], $note, $claimed, $lines, $hold], JSON_THROW_ON_ERROR));

        try {
            return DB::transaction(function () use ($actor, $branch, $invoicePublicId, $data, $note, $claimed, $lines, $hold, $key, $hash): string {
                $actor = $this->authority->lockForBranch($actor, $branch, self::PERMISSION);
                // Bill first, then its records: the same order as Hold the bill and Paid in Bukku.
                $invoice = DB::table('inventory_supplier_invoices')->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)
                    ->where('public_id', strtolower($invoicePublicId))->lockForUpdate()->first();
                abort_unless($invoice !== null, 404);
                $earlier = DB::table('inventory_supplier_claims')->where('organisation_id', $actor->organisation_id)->where('idempotency_key', $key)->first();
                if ($earlier !== null) {
                    if ((int) $earlier->supplier_invoice_id !== (int) $invoice->id || (int) $earlier->opened_by_user_id !== $actor->id || ! hash_equals((string) $earlier->request_hash, $hash)) {
                        throw ValidationException::withMessages(['idempotency_key' => 'This form was already used for a different claim. Reload the page and try again.']);
                    }

                    return (string) $earlier->public_id;
                }
                if ($invoice->status === 'rejected') {
                    throw ValidationException::withMessages(['status' => 'A rejected bill has no claim. Record the corrected bill first.']);
                }
                if (DB::table('inventory_supplier_claims')->where('supplier_invoice_id', $invoice->id)->where('status', '<>', 'closed')->exists()) {
                    throw ValidationException::withMessages(['status' => 'This bill already has an open claim. Reload the page.']);
                }
                $billLines = DB::table('inventory_supplier_invoice_lines')->where('supplier_invoice_id', $invoice->id)->get(['id', 'received_quantity', 'invoiced_quantity', 'invoiced_total_sen'])->keyBy('id');
                $index = 0;
                foreach ($lines as $lineId => $line) {
                    $billLine = $billLines->get($lineId);
                    if (! $billLine instanceof stdClass) {
                        throw ValidationException::withMessages(['lines' => 'Pick lines from this bill only. Reload the page.']);
                    }
                    // A claim never asks for more than was billed or received on the line.
                    $most = max(StockUnitQuantity::scaled((string) $billLine->received_quantity, true), StockUnitQuantity::scaled((string) $billLine->invoiced_quantity, true));
                    if ($line['quantity'] !== null && $line['quantity'] > $most) {
                        throw ValidationException::withMessages(["lines.{$index}.quantity" => 'The quantity is more than was billed or received on this line.']);
                    }
                    if ($line['amount'] !== null && $line['amount'] > (int) $billLine->invoiced_total_sen) {
                        throw ValidationException::withMessages(["lines.{$index}.amount" => 'The amount is more than this line on the bill.']);
                    }
                    $index++;
                }
                if ($claimed > (int) $invoice->lines_total_sen) {
                    throw ValidationException::withMessages(['claimed' => 'The claim is more than the bill total.']);
                }
                if ($hold) {
                    // STK-64 in the same transaction: a key derived from this form, so a retry holds nothing twice.
                    $this->holds->hold($actor, (string) $invoice->public_id, ['expected_branch_id' => $branch->id,
                        'idempotency_key' => Uuid::uuid5(Uuid::NAMESPACE_URL, 'kpone:stk74-hold:'.$key)->toString(), 'reason' => self::HOLD_REASON[$data['reason']]]);
                }
                $publicId = (string) Str::uuid();
                $now = now()->utc();
                $id = DB::table('inventory_supplier_claims')->insertGetId([
                    'public_id' => $publicId, 'organisation_id' => $actor->organisation_id, 'branch_id' => $branch->id, 'supplier_invoice_id' => $invoice->id,
                    'supplier_id' => $invoice->supplier_id, 'reason' => $data['reason'], 'note' => $note === '' ? null : Crypt::encryptString($note), 'claimed_sen' => $claimed,
                    'status' => 'open', 'opened_by_user_id' => $actor->id, 'opened_at' => $now, 'updated_by_user_id' => $actor->id, 'updated_at' => $now,
                    'lock_version' => 1, 'idempotency_key' => $key, 'request_hash' => $hash,
                ]);
                DB::table('inventory_supplier_claim_lines')->insert(array_map(fn (int $lineId, array $line): array => ['supplier_claim_id' => $id, 'supplier_invoice_line_id' => $lineId,
                    'quantity' => $line['quantity'] === null ? null : StockUnitQuantity::format($line['quantity']), 'amount_sen' => $line['amount']], array_keys($lines), $lines));
                // Ids, codes and amounts only: never the note.
                abort_if($this->audit->record('inventory.supplier_claim.opened', $this->order($invoice), ['supplier_invoice_id' => (int) $invoice->id, 'claim_id' => $id,
                    'reason' => $data['reason'], 'claimed_sen' => $claimed, 'line_count' => count($lines), 'held' => $hold], $actor, $branch) === null,
                    503, 'The claim could not be recorded, so nothing was saved.');

                return $publicId;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            $keyUsed = DB::table('inventory_supplier_claims')->where('organisation_id', $actor->organisation_id)->where('idempotency_key', $key)->exists();
            throw ValidationException::withMessages($keyUsed
                ? ['idempotency_key' => 'This form was already used for a different claim. Reload the page and try again.']
                : ['status' => 'This bill already has an open claim. Reload the page.']);
        }
    }

    /**
     * One status step: sent (Open to Sent, with the date sent), credit_note (Sent to Credit note received, with the
     * supplier's reference and amount) or close (Credit note received to Closed, or Open or Sent to Closed with a reason).
     *
     * @param  array<string, mixed>  $input
     */
    public function step(User $actor, string $claimPublicId, string $step, array $input): void
    {
        abort_unless(in_array($step, self::STEPS, true), 404);
        $data = Validator::make($input, [
            'expected_branch_id' => ['required', 'integer'], 'idempotency_key' => ['required', 'uuid'], 'lock_version' => ['required', 'integer', 'min:1'],
            ...match ($step) {
                'sent' => ['sent_on' => ['required', 'date_format:Y-m-d']],
                'credit_note' => ['credit_note_reference' => ['required', 'string', 'max:60', 'not_regex:/[\p{Cc}\p{Cf}<>]/u'], 'credit_note_amount' => ['required', 'string', 'max:20']],
                default => ['closed_reason' => ['nullable', Rule::in(self::CLOSE_REASONS)]],
            },
        ], ['sent_on.required' => 'Enter the date you sent the claim.', 'credit_note_reference.required' => 'Enter the credit note number.',
            'credit_note_amount.required' => 'Enter the credit note amount.', 'closed_reason.in' => 'Pick a reason to continue.'])->validate();
        $branch = $this->authority->activeBranch($actor, $data);
        $key = strtolower((string) $data['idempotency_key']);
        $creditSen = $step === 'credit_note' ? $this->sen((string) $data['credit_note_amount'], 'credit_note_amount') : null;
        $reference = $step === 'credit_note' ? trim((string) $data['credit_note_reference']) : null;
        if ($reference === '') {
            throw ValidationException::withMessages(['credit_note_reference' => 'Enter the credit note number.']);
        }

        try {
            DB::transaction(function () use ($actor, $branch, $claimPublicId, $step, $data, $key, $creditSen, $reference): void {
                $actor = $this->authority->lockForBranch($actor, $branch, self::PERMISSION);
                $found = DB::table('inventory_supplier_claims')->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)
                    ->where('public_id', strtolower($claimPublicId))->first(['supplier_invoice_id']);
                abort_unless($found !== null, 404);
                $invoice = DB::table('inventory_supplier_invoices')->where('id', $found->supplier_invoice_id)->lockForUpdate()->first();
                $claim = DB::table('inventory_supplier_claims')->where('public_id', strtolower($claimPublicId))->lockForUpdate()->first();
                abort_unless($invoice !== null && $claim !== null, 404);
                if ($claim->step_idempotency_key === $key) {
                    // The same press again returns quietly.
                    if ((int) $claim->updated_by_user_id !== $actor->id) {
                        throw ValidationException::withMessages(['idempotency_key' => 'This form was already used. Reload the page and try again.']);
                    }

                    return;
                }
                if ((int) $claim->lock_version !== (int) $data['lock_version']) {
                    throw ValidationException::withMessages(['lock_version' => 'This claim changed. Reload the page.']);
                }
                $status = (string) $claim->status;
                $closeReason = $data['closed_reason'] ?? null;
                $change = match (true) {
                    $step === 'sent' && $status === 'open' => ['status' => 'sent', 'sent_on' => $this->sentOn($claim, (string) $data['sent_on'], $branch->timezone)],
                    $step === 'credit_note' && $status === 'sent' => ['status' => 'credit_note_received', 'credit_note_reference' => $reference, 'credit_note_sen' => $creditSen],
                    $step === 'close' && $status === 'credit_note_received' => ['status' => 'closed'],
                    $step === 'close' && in_array($status, ['open', 'sent'], true) => ['status' => 'closed', 'closed_reason' => $closeReason
                        ?? throw ValidationException::withMessages(['closed_reason' => 'Pick a reason to continue.'])],
                    default => throw ValidationException::withMessages(['status' => 'This step does not follow from the claim\'s status. Reload the page.']),
                };
                DB::table('inventory_supplier_claims')->where('id', $claim->id)->update([...$change, 'updated_by_user_id' => $actor->id, 'updated_at' => now()->utc(),
                    'step_idempotency_key' => $key, 'lock_version' => (int) $claim->lock_version + 1]);
                $event = ['sent' => 'sent', 'credit_note' => 'credit_note_received', 'close' => 'closed'][$step];
                abort_if($this->audit->record('inventory.supplier_claim.'.$event, $this->order($invoice), ['supplier_invoice_id' => (int) $invoice->id, 'claim_id' => (int) $claim->id,
                    ...(isset($change['credit_note_sen']) ? ['credit_note_sen' => $change['credit_note_sen']] : []),
                    ...(isset($change['closed_reason']) ? ['closed_reason' => $change['closed_reason']] : [])], $actor, $branch) === null,
                    503, 'The change could not be recorded, so nothing was saved.');
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['idempotency_key' => 'This form was already used. Reload the page and try again.']);
        }
    }

    /**
     * The claims on the given bills, newest first. Amounts only for cost holders; the note and the credit note number
     * only for the people who work on bills (record or decision permission), like the hold note and the Bukku reference.
     *
     * @param  list<int>  $invoiceIds
     * @param  Collection<int|string, mixed>  $names
     * @return array<int, list<array<string, mixed>>>
     */
    public function forInvoices(array $invoiceIds, bool $amounts, bool $details, Collection $names, string $timezone): array
    {
        if ($invoiceIds === []) {
            return [];
        }
        $claims = DB::table('inventory_supplier_claims')->whereIn('supplier_invoice_id', $invoiceIds)->orderByDesc('opened_at')->orderByDesc('id')->get();
        $lines = DB::table('inventory_supplier_claim_lines as c')->join('inventory_supplier_invoice_lines as l', 'l.id', '=', 'c.supplier_invoice_line_id')
            ->join('inventory_purchase_order_lines as pol', 'pol.id', '=', 'l.purchase_order_line_id')->join('inventory_skus as sku', 'sku.id', '=', 'pol.inventory_sku_id')
            ->join('inventory_items as item', 'item.id', '=', 'sku.inventory_item_id')
            ->whereIn('c.supplier_claim_id', $claims->pluck('id')->all() ?: [0])->orderBy('c.id')
            ->get(['c.supplier_claim_id', 'item.generic_name as item', 'sku.stock_unit', 'c.quantity', 'c.amount_sen'])->groupBy('supplier_claim_id');
        $on = fn (string $value): string => CarbonImmutable::parse($value, 'UTC')->setTimezone($timezone)->format('j M Y');
        $result = [];
        foreach ($claims as $claim) {
            $result[(int) $claim->supplier_invoice_id][] = [
                'publicId' => $claim->public_id, 'reason' => $claim->reason, 'status' => $claim->status, 'lockVersion' => (int) $claim->lock_version,
                'note' => $details && $claim->note !== null ? Crypt::decryptString((string) $claim->note) : null,
                'openedOn' => $on((string) $claim->opened_at), 'openedIso' => CarbonImmutable::parse((string) $claim->opened_at, 'UTC')->setTimezone($timezone)->toDateString(),
                'openedBy' => $names->get((int) $claim->opened_by_user_id, 'Staff member'),
                'sentOn' => $claim->sent_on === null ? null : CarbonImmutable::parse((string) $claim->sent_on)->format('j M Y'),
                'creditNoteReference' => $details ? $claim->credit_note_reference : null, 'closedReason' => $claim->closed_reason,
                ...($amounts ? ['claimedSen' => (int) $claim->claimed_sen, 'creditNoteSen' => $claim->credit_note_sen === null ? null : (int) $claim->credit_note_sen] : []),
                'lines' => collect($lines->get($claim->id, []))->map(fn (stdClass $line): array => ['item' => $line->item, 'stockUnit' => $line->stock_unit,
                    'quantity' => $line->quantity === null ? null : (string) $line->quantity, ...($amounts ? ['amountSen' => $line->amount_sen === null ? null : (int) $line->amount_sen] : [])])->values()->all(),
            ];
        }

        return $result;
    }

    /**
     * @param  list<int>  $invoiceIds
     * @return array<int, int> the people named on these bills' claims
     */
    public function people(array $invoiceIds): array
    {
        return $invoiceIds === [] ? [] : DB::table('inventory_supplier_claims')->whereIn('supplier_invoice_id', $invoiceIds)->pluck('opened_by_user_id')->map(fn (mixed $id): int => (int) $id)->all();
    }

    /** The date sent, in the branch's own dates: not before the claim was opened and not in the future. */
    private function sentOn(stdClass $claim, string $date, string $timezone): string
    {
        $opened = CarbonImmutable::parse((string) $claim->opened_at, 'UTC')->setTimezone($timezone)->toDateString();
        if ($date < $opened || $date > CarbonImmutable::now($timezone)->toDateString()) {
            throw ValidationException::withMessages(['sent_on' => 'Pick a date between the day the claim was opened and today.']);
        }

        return $date;
    }

    private function order(stdClass $invoice): PurchaseOrder
    {
        return PurchaseOrder::query()->whereKey((int) $invoice->purchase_order_id)->firstOrFail();
    }

    /** Ringgit text ("1,234.50" or "1234.5") to whole sen, with no float maths; the same rule as the bill form. */
    private function sen(string $value, string $field): int
    {
        $clean = str_replace([',', ' '], '', trim($value));
        if (preg_match('/^(\d{1,9})(?:\.(\d{1,2}))?$/', $clean, $match) !== 1) {
            throw ValidationException::withMessages([$field => 'Enter an amount in ringgit, for example 125.50.']);
        }

        return (int) $match[1] * 100 + (int) str_pad($match[2] ?? '', 2, '0');
    }
}
