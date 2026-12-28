<?php

namespace App\Domain\Organisation\Inventory\Services;

use App\Domain\Access\StaffAccessService;
use App\Domain\Audit\AuditRecorder;
use App\Domain\Organisation\Inventory\Models\PurchaseOrder;
use App\Domain\Organisation\Models\Branch;
use App\Domain\Shared\Services\ReportCsv;
use App\Domain\Visit\Billing\Services\ExactMoney;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use stdClass;

/**
 * STK-22 (approved by B.E.R.N.I.S.S for the owner, 2026-11-11): three-way match of a supplier invoice. An Account
 * Assistant or Finance Officer records the invoice against one purchase order; each line is compared with what was received
 * (quantity, exact) and with the cost recorded at receipt, or the order's estimate when no actual cost was recorded
 * (price, to the sen; zero tolerance in v1). Every line matching makes the invoice Matched; anything else waits for a
 * Finance Officer who did not record it to accept or reject it (STK-51: Finance only; the Director sees the list read
 * only). KPJaya pays nothing.
 */
final class SupplierInvoiceService
{
    public const RECORD = 'inventory.supplier_invoices.record.branch';

    public const APPROVE = 'inventory.supplier_invoices.approve.branch';

    /** STK-49: bills that can be paid outside KPJaya, and the payment filter on the page. */
    public const PAYABLE = ['matched', 'accepted'];

    public const PAY_FILTERS = ['all', 'unpaid', 'overdue', 'paid'];

    /** STK-51 (owner, 3 Dec 2026): the Director, who no longer decides, still sees the list read only. */
    public const VIEW = 'finance.work.view.branch';

    /** CSV downloads, first batch (owner, 15 Dec 2026): the Finance Officer and the Account Assistant. */
    public const EXPORT = 'inventory.supplier_invoices.export.branch';

    public const ACCEPT_REASONS = ['price_agreed', 'credit_note_expected', 'rounding', 'other'];

    public const REJECT_REASONS = ['wrong_quantity', 'wrong_price', 'not_our_order', 'other'];

    /**
     * v1 invoices an order once nothing more can arrive on it: one live invoice per order, so an order still
     * receiving would leave later deliveries with no invoice.
     */
    private const INVOICEABLE = [PurchaseOrder::STATUS_FULLY_RECEIVED, PurchaseOrder::STATUS_CLOSED];

    private const PAGE_SIZE = 25;

    public function __construct(private InventoryAuthorityService $authority, private AuditRecorder $audit, private StaffAccessService $staff) {}

    /** @param array<string, mixed> $input */
    public function record(User $actor, array $input): string
    {
        $data = Validator::make($input, [
            'expected_branch_id' => ['required', 'integer'], 'idempotency_key' => ['required', 'uuid'], 'purchase_order_public_id' => ['required', 'uuid'],
            'invoice_number' => ['required', 'string', 'max:60', 'not_regex:/[\p{Cc}\p{Cf}<>]/u'], 'invoice_date' => ['required', 'date_format:Y-m-d'],
            'stated_total' => ['nullable', 'string', 'max:20'], 'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.line_public_id' => ['required', 'uuid', 'distinct'], 'lines.*.quantity' => ['required'], 'lines.*.total' => ['required', 'string', 'max:20'],
            // STK-65b: the name printed on the invoice for this line, only when it differs from the saved one.
            'lines.*.invoice_name' => ['sometimes', 'nullable', 'string', 'max:120', 'not_regex:/[\p{Cc}\p{Cf}<>]/u'],
        ], [], ['invoice_number' => 'invoice number', 'invoice_date' => 'invoice date', 'stated_total' => 'invoice total'])->validate();
        $number = trim((string) $data['invoice_number']);
        if ($number === '') {
            throw ValidationException::withMessages(['invoice_number' => 'Enter the invoice number.']);
        }
        $branch = $this->authority->activeBranch($actor, $data);
        $today = now()->setTimezone($branch->timezone)->toDateString();
        if ((string) $data['invoice_date'] > $today) {
            throw ValidationException::withMessages(['invoice_date' => 'The invoice date cannot be in the future.']);
        }
        $entered = [];
        $names = [];
        foreach ($data['lines'] as $index => $line) {
            try {
                $quantity = StockUnitQuantity::scaled((string) $line['quantity'], true);
            } catch (ValidationException $e) {
                // Re-keyed so the message sits under that line's field.
                throw ValidationException::withMessages(["lines.{$index}.quantity" => collect($e->errors())->flatten()->first() ?? 'Enter an exact quantity.']);
            }
            $entered[strtolower((string) $line['line_public_id'])] = ['quantity' => $quantity, 'total' => $this->sen((string) $line['total'], "lines.{$index}.total")];
            $name = trim((string) preg_replace('/\s+/u', ' ', (string) ($line['invoice_name'] ?? '')));
            if ($name !== '') {
                $names[strtolower((string) $line['line_public_id'])] = $name;
            }
        }
        $stated = isset($data['stated_total']) && trim((string) $data['stated_total']) !== '' ? $this->sen((string) $data['stated_total'], 'stated_total') : null;
        $key = strtolower((string) $data['idempotency_key']);
        // Names join the hash only when typed, so a retry from a page without them still matches.
        $hash = hash('sha256', json_encode([strtolower((string) $data['purchase_order_public_id']), $number, $data['invoice_date'], $stated, $entered, ...($names === [] ? [] : [$names])], JSON_THROW_ON_ERROR));

        try {
            return $this->recordLocked($actor, $branch, $data, $number, $entered, $stated, $key, $hash, $names);
        } catch (UniqueConstraintViolationException) {
            // Two people recording the same supplier number (or order) at the same moment: the database keeps one.
            throw ValidationException::withMessages(['invoice_number' => 'This invoice or order was just recorded by someone else. Reload to see it.']);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, array{quantity: int, total: int}>  $entered
     * @param  array<string, string>  $names
     */
    private function recordLocked(User $actor, Branch $branch, array $data, string $number, array $entered, ?int $stated, string $key, string $hash, array $names = []): string
    {
        return DB::transaction(function () use ($actor, $branch, $data, $number, $entered, $stated, $key, $hash, $names): string {
            $actor = $this->authority->lockForBranch($actor, $branch, self::RECORD);
            $order = PurchaseOrder::query()->where('organisation_id', $actor->organisation_id)->where('public_id', strtolower((string) $data['purchase_order_public_id']))->lockForUpdate()->first();
            abort_unless($order !== null && (int) DB::table('inventory_locations')->where('id', $order->destination_location_id)->value('branch_id') === $branch->id, 404);
            $existing = DB::table('inventory_supplier_invoices')->where('organisation_id', $actor->organisation_id)->where('idempotency_key', $key)->first(['public_id', 'request_hash', 'recorded_by_user_id']);
            if ($existing !== null) {
                if ($existing->request_hash !== $hash || (int) $existing->recorded_by_user_id !== $actor->id) {
                    throw ValidationException::withMessages(['idempotency_key' => 'This page was already used for a different invoice. Reload and try again.']);
                }

                return (string) $existing->public_id;
            }
            if (! in_array($order->status, self::INVOICEABLE, true)) {
                throw ValidationException::withMessages(['purchase_order_public_id' => 'Record an invoice once the order is fully received or closed.']);
            }
            $invoiceKey = Str::upper($number);
            $live = DB::table('inventory_supplier_invoices')->where('organisation_id', $actor->organisation_id)->where('status', '<>', 'rejected');
            if ((clone $live)->where('supplier_id', $order->supplier_id)->where('invoice_key', $invoiceKey)->exists()) {
                throw ValidationException::withMessages(['invoice_number' => 'This supplier invoice number is already recorded. Reject the earlier one first to record a corrected copy.']);
            }
            if ((clone $live)->where('purchase_order_id', $order->id)->exists()) {
                throw ValidationException::withMessages(['purchase_order_public_id' => 'This order already has an invoice. Reject it first to record a corrected one.']);
            }
            $lines = DB::table('inventory_purchase_order_lines')->where('purchase_order_id', $order->id)->orderBy('id')->lockForUpdate()->get(['id', 'public_id', 'inventory_sku_id', 'ordered_quantity', 'received_quantity', 'estimated_unit_cost_sen']);
            if (array_diff(array_keys($entered), $lines->pluck('public_id')->map(fn (mixed $id): string => strtolower((string) $id))->all()) !== [] || count($entered) !== $lines->count()) {
                throw ValidationException::withMessages(['lines' => 'Enter every line of the order, using 0 for a line that is not on this invoice.']);
            }
            $linesTotal = array_sum(array_column($entered, 'total'));
            if ($stated !== null && $stated !== $linesTotal) {
                throw ValidationException::withMessages(['stated_total' => 'The invoice total does not equal the sum of its lines. Check the figures.']);
            }
            $actual = $this->actualReceiptCosts(array_values(array_map(fn (stdClass $line): int => (int) $line->id, $lines->all())));
            $rows = [];
            $matched = true;
            foreach ($lines as $line) {
                $received = StockUnitQuantity::scaled((string) $line->received_quantity, true);
                $input = $entered[strtolower((string) $line->public_id)];
                [$expected, $basis] = $this->expected($received, $actual[(int) $line->id] ?? null, $line->estimated_unit_cost_sen === null ? null : (int) $line->estimated_unit_cost_sen);
                $quantityOk = $input['quantity'] === $received;
                // With nothing to compare against, only a zero line total can match.
                $priceOk = $expected === null ? $input['total'] === 0 : $input['total'] === $expected;
                $result = match (true) {
                    $quantityOk && $priceOk => 'matches',
                    $quantityOk && $expected === null => 'price_unknown',
                    $quantityOk => 'price_differs',
                    $priceOk => 'quantity_differs',
                    default => 'both_differ',
                };
                $matched = $matched && $result === 'matches';
                $rows[] = ['purchase_order_line_id' => $line->id, 'ordered_quantity' => $line->ordered_quantity, 'received_quantity' => StockUnitQuantity::format($received),
                    'invoiced_quantity' => StockUnitQuantity::format($input['quantity']), 'invoiced_total_sen' => $input['total'], 'expected_total_sen' => $expected, 'price_basis' => $basis, 'result' => $result];
            }
            $status = $matched ? 'matched' : 'waiting';
            // STK-49: the supplier's payment terms are frozen on the bill with its due date (read under a share lock, so a
            // terms change waits for this bill or comes after it). No terms: no due date, "Terms not set".
            $terms = DB::table('inventory_suppliers')->where('id', $order->supplier_id)->sharedLock()->value('payment_terms_days');
            $terms = $terms === null ? null : (int) $terms;
            $due = $terms === null ? null : CarbonImmutable::parse((string) $data['invoice_date'])->addDays($terms)->toDateString();
            $publicId = (string) Str::uuid();
            $id = DB::table('inventory_supplier_invoices')->insertGetId([
                'public_id' => $publicId, 'organisation_id' => $actor->organisation_id, 'branch_id' => $branch->id, 'purchase_order_id' => $order->id, 'supplier_id' => $order->supplier_id,
                'invoice_number' => $number, 'invoice_key' => $invoiceKey, 'invoice_date' => $data['invoice_date'], 'lines_total_sen' => $linesTotal, 'stated_total_sen' => $stated,
                'status' => $status, 'recorded_by_user_id' => $actor->id, 'recorded_at' => now()->utc(), 'idempotency_key' => $key, 'request_hash' => $hash, 'lock_version' => 1,
                'payment_terms_days' => $terms, 'due_date' => $due,
            ]);
            DB::table('inventory_supplier_invoice_lines')->insert(array_map(fn (array $row): array => ['supplier_invoice_id' => $id, ...$row], $rows));
            // STK-65b: each typed name with the line's SKU, as the suggested item for the supplier manager.
            $typed = [];
            foreach ($lines as $line) {
                if (isset($names[strtolower((string) $line->public_id)])) {
                    $typed[] = ['name' => $names[strtolower((string) $line->public_id)], 'sku_id' => (int) $line->inventory_sku_id];
                }
            }
            $checks = app(InvoiceNameCheckService::class)->open($actor, (int) $order->supplier_id, $id, $typed);
            // Ids and codes only: no amounts, numbers or names in the audit.
            abort_if($this->audit->record('inventory.supplier_invoice.recorded', $order, ['supplier_invoice_id' => $id, 'purchase_order_id' => $order->id, 'status' => $status,
                'lines_differ' => count(array_filter($rows, fn (array $row): bool => $row['result'] !== 'matches')), ...($checks > 0 ? ['names_to_check' => $checks] : [])], $actor, $branch) === null, 503, 'The invoice could not be recorded, so nothing was saved.');

            return $publicId;
        }, 3);
    }

    /** @param array<string, mixed> $input */
    public function decide(User $actor, string $publicId, string $decision, array $input): void
    {
        abort_unless(in_array($decision, ['accepted', 'rejected'], true), 404);
        $reasons = $decision === 'accepted' ? self::ACCEPT_REASONS : self::REJECT_REASONS;
        $data = Validator::make($input, [
            'expected_branch_id' => ['required', 'integer'], 'lock_version' => ['required', 'integer', 'min:1'],
            'reason' => ['required', Rule::in($reasons)], 'note' => ['nullable', 'string', 'max:200', 'not_regex:/[\p{Cc}\p{Cf}<>]/u'],
        ], ['reason.required' => 'Choose a reason.', 'reason.in' => 'Choose a reason.'])->validate();
        $note = trim((string) ($data['note'] ?? ''));
        if ($data['reason'] === 'other' && $note === '') {
            throw ValidationException::withMessages(['note' => 'Add a note to explain why.']);
        }
        $branch = $this->authority->activeBranch($actor, $data);

        DB::transaction(function () use ($actor, $branch, $publicId, $decision, $data, $note): void {
            $actor = $this->authority->lockForBranch($actor, $branch, self::APPROVE);
            $invoice = DB::table('inventory_supplier_invoices')->where('organisation_id', $actor->organisation_id)->where('branch_id', $branch->id)->where('public_id', strtolower($publicId))->lockForUpdate()->first();
            abort_unless($invoice !== null, 404);
            if ((int) $invoice->lock_version !== (int) $data['lock_version']) {
                throw ValidationException::withMessages(['lock_version' => 'This invoice changed. Reload and review it again.']);
            }
            if ($invoice->status !== 'waiting') {
                throw ValidationException::withMessages(['status' => 'Only an invoice waiting for approval can be accepted or rejected.']);
            }
            if ((int) $invoice->recorded_by_user_id === $actor->id) {
                throw new AuthorizationException('You recorded this invoice, so a different Finance Officer must decide it.');
            }
            DB::table('inventory_supplier_invoices')->where('id', $invoice->id)->update(['status' => $decision, 'decided_by_user_id' => $actor->id, 'decided_at' => now()->utc(),
                'decision_reason' => $data['reason'], 'decision_note' => $note === '' ? null : $note, 'lock_version' => (int) $invoice->lock_version + 1]);
            $order = PurchaseOrder::query()->whereKey((int) $invoice->purchase_order_id)->firstOrFail();
            abort_if($this->audit->record('inventory.supplier_invoice.'.$decision, $order, ['supplier_invoice_id' => (int) $invoice->id, 'reason' => $data['reason']], $actor, $branch) === null,
                503, 'The decision could not be recorded, so nothing was changed.');
        }, 3);
    }

    /**
     * The page: invoices at the active branch by tab, orders ready to invoice, and who may do what. Money reaches the
     * page only for holders of the cost permission (owner rule: cost is for the Director and Finance Officer).
     *
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function page(User $actor, Branch $branch, array $query, int $perPage = self::PAGE_SIZE): array
    {
        // Page 8 (owner, 23 Dec 2026): like the prototype, the list opens on every bill; the status tabs still narrow it.
        $tab = in_array($query['tab'] ?? null, ['all', 'waiting', 'matched', 'accepted', 'rejected'], true) ? (string) $query['tab'] : 'all';
        // STK-49: the payment filter looks at payable bills (matched or accepted) only; "all" keeps the status tabs.
        $pay = in_array($query['pay'] ?? null, self::PAY_FILTERS, true) ? (string) $query['pay'] : 'all';
        $can = ['record' => $actor->can(self::RECORD), 'approve' => $actor->can(self::APPROVE)];
        $can['view'] = $can['record'] || $can['approve'] || $actor->can(self::VIEW);
        // Anyone who views Inventory reaches the page from its task row, but only recorders, approvers and finance viewers see invoices.
        if (! $can['view']) {
            return ['expectedBranchId' => $branch->id, 'branchName' => $branch->name, 'tab' => $tab, 'pay' => $pay, 'showAmounts' => false, 'counts' => ['all' => 0, 'waiting' => 0, 'matched' => 0, 'accepted' => 0, 'rejected' => 0],
                'payCounts' => ['all' => 0, 'unpaid' => 0, 'overdue' => 0, 'paid' => 0], 'today' => CarbonImmutable::now($branch->timezone)->toDateString(), 'canPay' => false, 'canHold' => false, 'canClaim' => false, 'claimsOnly' => false, 'claimCount' => 0, 'can' => $can, 'invoices' => ['page' => 1, 'lastPage' => 1, 'total' => 0, 'rows' => []], 'orders' => []];
        }
        $cost = $actor->can(SupplierTermsService::COST_PERMISSION);
        $base = DB::table('inventory_supplier_invoices as i')->join('inventory_purchase_orders as po', 'po.id', '=', 'i.purchase_order_id')->join('inventory_suppliers as s', 's.id', '=', 'i.supplier_id')
            ->where('i.organisation_id', $actor->organisation_id)->where('i.branch_id', $branch->id);
        $counts = (clone $base)->groupBy('i.status')->selectRaw('i.status, count(*) as total')->pluck('total', 'status');
        $today = CarbonImmutable::now($branch->timezone)->toDateString();
        $paid = fn ($q) => $q->selectRaw('1')->from('inventory_supplier_invoice_payments as p')->whereColumn('p.supplier_invoice_id', 'i.id')->whereNull('p.undone_at');
        $payable = fn () => (clone $base)->whereIn('i.status', self::PAYABLE);
        // STK-64: a held bill is off the unpaid and overdue lists; it still shows under All and its status tab.
        $held = fn ($q) => $q->selectRaw('1')->from('inventory_supplier_invoice_holds as h')->whereColumn('h.supplier_invoice_id', 'i.id')->whereNull('h.released_at');
        $unpaid = fn () => $payable()->whereNotExists($paid)->whereNotExists($held);
        $payCounts = ['all' => $payable()->count(), 'unpaid' => $unpaid()->count(),
            'overdue' => $unpaid()->where('i.due_date', '<', $today)->count(), 'paid' => $payable()->whereExists($paid)->count()];
        // STK-74: bills with a claim not yet closed, newest claim first.
        $liveClaim = fn ($q) => $q->selectRaw('1')->from('inventory_supplier_claims as sc')->whereColumn('sc.supplier_invoice_id', 'i.id')->where('sc.status', '<>', 'closed');
        $claimsOnly = ($query['claims'] ?? null) === '1';
        $list = $claimsOnly ? (clone $base)->whereExists($liveClaim)->orderByDesc('i.recorded_at')->orderByDesc('i.id') : match ($pay) {
            // Overdue first, then due soonest; bills with no terms last.
            'unpaid', 'overdue' => $unpaid()->when($pay === 'overdue', fn ($q) => $q->where('i.due_date', '<', $today))
                ->orderByRaw('i.due_date IS NULL')->orderBy('i.due_date')->orderBy('i.id'),
            'paid' => $payable()->whereExists($paid)->orderByDesc(DB::raw('(SELECT max(p.paid_on) FROM inventory_supplier_invoice_payments p WHERE p.supplier_invoice_id = i.id AND p.undone_at IS NULL)'))->orderByDesc('i.id'),
            default => (clone $base)->when($tab !== 'all', fn ($q) => $q->where('i.status', $tab))->orderByDesc('i.recorded_at')->orderByDesc('i.id'),
        };
        $page = $list
            ->paginate($perPage, ['i.id', 'i.public_id', 'i.invoice_number', 'i.invoice_date', 'i.lines_total_sen', 'i.status', 'i.lock_version', 'i.recorded_by_user_id', 'i.recorded_at',
                'i.decided_by_user_id', 'i.decided_at', 'i.decision_reason', 'i.decision_note', 'i.payment_terms_days', 'i.due_date', 'i.purchase_order_id', 'po.order_number', 's.name as supplier'], 'page', max(1, (int) ($query['page'] ?? 1)));
        /** @var list<stdClass> $invoices */
        $invoices = $page->items();
        // STK-62b: delivery-order photos of the order's receipts, for the people who may open them.
        $photos = $actor->canAny(ReceiptPhotoService::VIEW_PERMISSIONS) ? app(ReceiptPhotoService::class)->linksForOrders(array_values(array_unique(array_map(fn (stdClass $row): int => (int) $row->purchase_order_id, $invoices)))) : [];
        $ids = array_map(fn (stdClass $row): int => (int) $row->id, $invoices);
        $lines = DB::table('inventory_supplier_invoice_lines as l')->join('inventory_purchase_order_lines as pol', 'pol.id', '=', 'l.purchase_order_line_id')
            ->join('inventory_skus as sku', 'sku.id', '=', 'pol.inventory_sku_id')->join('inventory_items as item', 'item.id', '=', 'sku.inventory_item_id')
            ->whereIn('l.supplier_invoice_id', $ids === [] ? [0] : $ids)->orderBy('l.id')
            ->get(['l.id', 'l.supplier_invoice_id', 'l.purchase_order_line_id', 'item.generic_name as item', 'sku.sku_code as sku', 'sku.stock_unit', 'l.ordered_quantity', 'l.received_quantity', 'l.invoiced_quantity', 'l.invoiced_total_sen', 'l.expected_total_sen', 'l.price_basis', 'l.result', 'pol.estimated_unit_cost_sen'])
            ->groupBy('supplier_invoice_id');
        $onDeliveryNote = $this->deliveryNoteQuantities($lines->flatten()->map(fn (stdClass $line): int => (int) $line->purchase_order_line_id)->all());
        $payments = DB::table('inventory_supplier_invoice_payments')->whereIn('supplier_invoice_id', $ids === [] ? [0] : $ids)->orderBy('recorded_at')->orderBy('id')
            ->get(['id', 'public_id', 'supplier_invoice_id', 'paid_on', 'reference', 'recorded_by_user_id', 'recorded_at', 'undone_by_user_id', 'undone_at', 'undo_reason', 'lock_version'])
            ->groupBy('supplier_invoice_id');
        $holds = DB::table('inventory_supplier_invoice_holds')->whereIn('supplier_invoice_id', $ids === [] ? [0] : $ids)->orderBy('held_at')->orderBy('id')
            ->get(['public_id', 'supplier_invoice_id', 'reason', 'note', 'held_by_user_id', 'held_at', 'released_by_user_id', 'released_at', 'lock_version'])
            ->groupBy('supplier_invoice_id');
        $payers = $payments->flatten()->flatMap(fn (stdClass $p): array => [(int) $p->recorded_by_user_id, (int) $p->undone_by_user_id])
            ->merge($holds->flatten()->flatMap(fn (stdClass $h): array => [(int) $h->held_by_user_id, (int) $h->released_by_user_id]))
            ->merge(app(SupplierClaimService::class)->people($ids))->all();
        $people = array_values(array_unique(array_filter(array_merge(array_map(fn (stdClass $r): int => (int) $r->recorded_by_user_id, $invoices), array_map(fn (stdClass $r): int => (int) $r->decided_by_user_id, $invoices), $payers))));
        $names = $people === [] ? collect() : $this->staff->visibleUsers($actor)->whereIn('id', $people)->pluck('name', 'id');
        $local = fn (?string $value): ?string => $value === null ? null : CarbonImmutable::parse($value, 'UTC')->setTimezone($branch->timezone)->format('j M Y');
        $claims = app(SupplierClaimService::class)->forInvoices($ids, $cost, $can['record'] || $can['approve'], $names, $branch->timezone);

        return [
            'expectedBranchId' => $branch->id, 'branchName' => $branch->name, 'tab' => $tab, 'pay' => $pay, 'payCounts' => $payCounts, 'today' => $today, 'showAmounts' => $cost,
            // STK-49: Paid in Bukku uses the bill decision permission (Finance Officer only after STK-51).
            'canPay' => $actor->can(SupplierBillPaymentService::PERMISSION),
            // STK-64: Hold the bill uses the same permission.
            'canHold' => $actor->can(SupplierBillHoldService::PERMISSION),
            'canDownload' => $actor->can(self::EXPORT),
            // STK-74: supplier claims use the same permission; others who see bills see claims read only.
            'canClaim' => $actor->can(SupplierClaimService::PERMISSION), 'claimsOnly' => $claimsOnly, 'claimCount' => (clone $base)->whereExists($liveClaim)->count(),
            'counts' => ['all' => (int) $counts->sum(), 'waiting' => (int) ($counts['waiting'] ?? 0), 'matched' => (int) ($counts['matched'] ?? 0), 'accepted' => (int) ($counts['accepted'] ?? 0), 'rejected' => (int) ($counts['rejected'] ?? 0)],
            'can' => $can,
            'invoices' => ['page' => $page->currentPage(), 'lastPage' => $page->lastPage(), 'total' => $page->total(), 'rows' => array_map(fn (stdClass $row): array => [
                'publicId' => $row->public_id, 'number' => $row->invoice_number, 'invoiceDate' => CarbonImmutable::parse((string) $row->invoice_date)->format('j M Y'), 'invoiceIso' => substr((string) $row->invoice_date, 0, 10), 'orderNumber' => $row->order_number,
                'supplier' => $row->supplier, 'status' => $row->status, 'lockVersion' => (int) $row->lock_version,
                'recordedBy' => $names->get((int) $row->recorded_by_user_id, 'Staff member'), 'recordedOn' => $local((string) $row->recorded_at), 'recordedByYou' => (int) $row->recorded_by_user_id === $actor->id,
                'decidedBy' => $row->decided_by_user_id === null ? null : $names->get((int) $row->decided_by_user_id, 'Staff member'), 'decidedOn' => $local($row->decided_at),
                'decisionReason' => $row->decision_reason, 'decisionNote' => $row->decision_note,
                'photos' => $photos[(int) $row->purchase_order_id] ?? [],
                ...$this->dueAndPayment($row, collect($payments->get($row->id, [])), $today, $names, $branch->timezone, $can['record'] || $can['approve']),
                ...$this->holdLines(collect($holds->get($row->id, [])), $names, $branch->timezone, $can['record'] || $can['approve']),
                'claims' => $claims[(int) $row->id] ?? [],
                ...($cost ? ['totalSen' => (int) $row->lines_total_sen, ...self::poAndReceived(collect($lines->get($row->id, [])))] : []),
                'lines' => collect($lines->get($row->id, []))->map(fn (stdClass $line): array => [
                    'lineId' => (int) $line->id, 'item' => $line->item, 'sku' => $line->sku, 'stockUnit' => $line->stock_unit,
                    // Whether the price matched says something about cost, so others see the quantity check only.
                    'quantityMatches' => (string) $line->invoiced_quantity === (string) $line->received_quantity,
                    'orderedQuantity' => (string) $line->ordered_quantity, 'receivedQuantity' => (string) $line->received_quantity, 'invoicedQuantity' => (string) $line->invoiced_quantity,
                    'deliveryNoteQuantity' => $onDeliveryNote[(int) $line->purchase_order_line_id] ?? null,
                    ...($cost ? ['result' => $line->result, 'invoicedSen' => (int) $line->invoiced_total_sen, 'expectedSen' => $line->expected_total_sen === null ? null : (int) $line->expected_total_sen, 'priceBasis' => $line->price_basis] : []),
                ])->values()->all(),
            ], $invoices)],
            'orders' => $actor->can(self::RECORD) ? $this->invoiceableOrders($actor, $branch) : [],
        ];
    }

    /**
     * Owner, 21 Dec 2026 (prototype): the PO and Received amounts beside the bill. PO is the ordered quantity at the PO's
     * estimated price, Received the expected cost of what was counted; null when a line has no price.
     *
     * @param  Collection<int, stdClass>  $lines
     * @return array{orderSen: int|null, receivedSen: int|null}
     */
    private static function poAndReceived(Collection $lines): array
    {
        $order = $lines->every(fn (stdClass $l): bool => $l->estimated_unit_cost_sen !== null)
            ? (int) round($lines->sum(fn (stdClass $l): float => (float) $l->ordered_quantity * (int) $l->estimated_unit_cost_sen)) : null;
        $received = $lines->every(fn (stdClass $l): bool => $l->expected_total_sen !== null) ? (int) $lines->sum(fn (stdClass $l): int => (int) $l->expected_total_sen) : null;

        return ['orderSen' => $lines->isEmpty() ? null : $order, 'receivedSen' => $lines->isEmpty() ? null : $received];
    }

    /**
     * CSV downloads, first batch (owner, 15 Dec 2026): the bills of the tab or payment filter on screen, one row per bill,
     * for Bukku and payment follow-up. The same rows as the page (amounts only for cost viewers), up to 5,000; the audit
     * row keeps the filter and the row count, never the bills.
     *
     * @param  array<string, mixed>  $query
     * @return array{filename:string,csv:string}
     */
    public function csv(User $actor, Branch $branch, array $query): array
    {
        abort_unless($actor->is_active && $actor->can(self::EXPORT), 403);

        return DB::transaction(function () use ($actor, $branch, $query): array {
            $page = $this->page($actor, $branch, [...$query, 'page' => 1], ReportCsv::MAX_ROWS + 1);
            $amounts = $page['showAmounts'] === true;
            $state = ['overdue' => 'Overdue', 'due' => 'Due', 'paid' => 'Paid in Bukku', 'not_set' => 'Terms not set', 'not_payable' => ''];
            $rows = array_values(array_map(fn (array $bill): array => [
                (string) $bill['number'], (string) $bill['invoiceDate'], (string) $bill['supplier'], (string) $bill['orderNumber'], ucfirst((string) $bill['status']),
                ...($amounts ? [ReportCsv::money((int) $bill['totalSen'])] : []),
                $bill['termsDays'] === null ? '' : (string) $bill['termsDays'], (string) ($bill['dueDate'] ?? ''),
                $state[$bill['due']['state']] ?? '', $bill['due']['days'] === null ? '' : (string) $bill['due']['days'],
                (string) ($bill['payment']['paidOn'] ?? ''), (string) ($bill['payment']['reference'] ?? ''),
                ucfirst(str_replace('_', ' ', (string) ($bill['hold']['reason'] ?? ''))),
                (string) $bill['recordedBy'], (string) $bill['recordedOn'], (string) ($bill['decidedBy'] ?? ''), (string) ($bill['decidedOn'] ?? ''),
            ], $page['invoices']['rows']));
            $csv = ReportCsv::encode(
                ['Bill number', 'Bill date', 'Supplier', 'PO number', 'Status', ...($amounts ? ['Total (RM)'] : []), 'Terms (days)', 'Due date',
                    'Payment', 'Days overdue or to due', 'Paid on', 'Bukku reference', 'On hold', 'Recorded by', 'Recorded on', 'Decided by', 'Decided on'],
                $rows,
                [['Supplier bills'], ['Branch', $branch->name], ['List', $page['pay'] === 'all' ? ucfirst((string) $page['tab']) : ucfirst((string) $page['pay'])]],
            );
            $this->audit->record('inventory.supplier_invoices.exported', null, ['row_count' => count($rows), 'tab' => $page['tab'], 'pay' => $page['pay']], $actor, $branch);

            return ['filename' => 'supplier-bills-'.Str::slug($branch->name).'-'.CarbonImmutable::now($branch->timezone)->format('Y-m-d').'.csv', 'csv' => $csv];
        });
    }

    /**
     * STK-49: a bill's frozen terms and due date, its state in words for payable bills (overdue, due, paid, terms not set),
     * the live "paid in Bukku" record and the undone ones as history. Days count in the branch's own dates. No money.
     *
     * @param  Collection<int, stdClass>  $payments
     * @param  Collection<int|string, mixed>  $names
     *                                                The Bukku reference goes only to the people who work in Bukku (owner, 3 Dec 2026: the Finance Officer and their
     *                                                assistant), that is holders of the bill record or decision permission; a read-only viewer sees the date only.
     * @return array<string, mixed>
     */
    private function dueAndPayment(stdClass $row, Collection $payments, string $today, Collection $names, string $timezone, bool $showReference): array
    {
        $date = fn (?string $value): ?string => $value === null ? null : CarbonImmutable::parse($value)->format('j M Y');
        $live = $payments->first(fn (stdClass $p): bool => $p->undone_at === null);
        $due = $row->due_date === null ? null : substr((string) $row->due_date, 0, 10);
        $state = match (true) {
            ! in_array($row->status, self::PAYABLE, true) => 'not_payable',
            $live !== null => 'paid',
            $due === null => 'not_set',
            $due < $today => 'overdue',
            default => 'due',
        };
        $days = $due === null ? null : abs(CarbonImmutable::parse($today)->diffInDays(CarbonImmutable::parse($due), false));

        return [
            'termsDays' => $row->payment_terms_days === null ? null : (int) $row->payment_terms_days, 'dueDate' => $date($due),
            'due' => ['state' => $state, 'days' => in_array($state, ['overdue', 'due'], true) ? (int) $days : null],
            'payment' => $live === null ? null : ['publicId' => $live->public_id, 'paidOn' => $date((string) $live->paid_on), 'reference' => $showReference ? $live->reference : null,
                'by' => $names->get((int) $live->recorded_by_user_id, 'Staff member'), 'lockVersion' => (int) $live->lock_version],
            'paymentHistory' => $payments->filter(fn (stdClass $p): bool => $p->undone_at !== null)->map(fn (stdClass $p): array => [
                'paidOn' => $date((string) $p->paid_on), 'by' => $names->get((int) $p->recorded_by_user_id, 'Staff member'),
                'undoneOn' => CarbonImmutable::parse((string) $p->undone_at, 'UTC')->setTimezone($timezone)->format('j M Y'), 'undoneBy' => $names->get((int) $p->undone_by_user_id, 'Staff member'), 'reason' => $p->undo_reason,
            ])->values()->all(),
        ];
    }

    /**
     * STK-64: the live hold on a bill and released holds as history. The note goes to the people who work on bills (record
     * or decision permission), like the Bukku reference; a read-only viewer sees the reason only.
     *
     * @param  Collection<int, stdClass>  $holds
     * @param  Collection<int|string, mixed>  $names
     * @return array<string, mixed>
     */
    private function holdLines(Collection $holds, Collection $names, string $timezone, bool $showNote): array
    {
        $on = fn (string $value): string => CarbonImmutable::parse($value, 'UTC')->setTimezone($timezone)->format('j M Y');
        $line = fn (stdClass $h): array => ['reason' => $h->reason, 'note' => $showNote && $h->note !== null ? Crypt::decryptString((string) $h->note) : null,
            'heldOn' => $on((string) $h->held_at), 'heldBy' => $names->get((int) $h->held_by_user_id, 'Staff member')];
        $live = $holds->first(fn (stdClass $h): bool => $h->released_at === null);

        return [
            'hold' => $live === null ? null : [...$line($live), 'publicId' => $live->public_id, 'lockVersion' => (int) $live->lock_version],
            'holdHistory' => $holds->filter(fn (stdClass $h): bool => $h->released_at !== null)->map(fn (stdClass $h): array => [...$line($h),
                'releasedOn' => $on((string) $h->released_at), 'releasedBy' => $names->get((int) $h->released_by_user_id, 'Staff member')])->values()->all(),
        ];
    }

    /**
     * Orders at the branch with received stock and no live invoice, each with its lines for the record form. No price
     * is sent: the recorder types the figures from the paper invoice.
     *
     * @return list<array<string, mixed>>
     */
    private function invoiceableOrders(User $actor, Branch $branch): array
    {
        $orders = DB::table('inventory_purchase_orders as po')->join('inventory_locations as loc', 'loc.id', '=', 'po.destination_location_id')->join('inventory_suppliers as s', 's.id', '=', 'po.supplier_id')
            ->where('po.organisation_id', $actor->organisation_id)->where('loc.branch_id', $branch->id)->whereIn('po.status', self::INVOICEABLE)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('inventory_supplier_invoices as i')->whereColumn('i.purchase_order_id', 'po.id')->where('i.status', '<>', 'rejected'))
            ->orderByDesc('po.created_at')->limit(50)->get(['po.id', 'po.public_id', 'po.order_number', 'po.status', 's.name as supplier']);
        $ids = $orders->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
        // STK-65a: the supplier's own invoice name for the line's SKU, from its active price list row, so the recorder can
        // read the paper invoice against the order.
        $lines = DB::table('inventory_purchase_order_lines as l')->join('inventory_skus as sku', 'sku.id', '=', 'l.inventory_sku_id')->join('inventory_items as item', 'item.id', '=', 'sku.inventory_item_id')
            ->join('inventory_purchase_orders as lpo', 'lpo.id', '=', 'l.purchase_order_id')
            ->leftJoin('inventory_supplier_sku_terms as t', fn ($join) => $join->on('t.inventory_supplier_id', '=', 'lpo.supplier_id')->on('t.inventory_sku_id', '=', 'l.inventory_sku_id')->where('t.is_active', true))
            ->whereIn('l.purchase_order_id', $ids === [] ? [0] : $ids)->orderBy('l.id')
            ->get(['l.id', 'l.purchase_order_id', 'l.public_id', 'item.generic_name as item', 'sku.sku_code as sku', 'sku.stock_unit', 'l.ordered_quantity', 'l.received_quantity', 't.supplier_invoice_name'])->groupBy('purchase_order_id');
        $onDeliveryNote = $this->deliveryNoteQuantities($lines->flatten()->map(fn (stdClass $line): int => (int) $line->id)->all());

        return array_values($orders->map(fn (stdClass $order): array => ['publicId' => $order->public_id, 'number' => $order->order_number, 'status' => $order->status, 'supplier' => $order->supplier,
            'lines' => collect($lines->get($order->id, []))->map(fn (stdClass $line): array => ['publicId' => $line->public_id, 'item' => $line->item, 'sku' => $line->sku, 'stockUnit' => $line->stock_unit,
                'orderedQuantity' => (string) $line->ordered_quantity, 'receivedQuantity' => (string) $line->received_quantity,
                'deliveryNoteQuantity' => $onDeliveryNote[(int) $line->id] ?? null,
                'supplierInvoiceName' => $line->supplier_invoice_name])->values()->all()])->all());
    }

    /**
     * STK-72: the quantity on the supplier's delivery orders for each order line, over receipts not reversed. A line
     * appears only when every such receipt recorded it, so a partly recorded total is never shown as the delivery order's.
     *
     * @param  array<int, int>  $lineIds
     * @return array<int, string>
     */
    private function deliveryNoteQuantities(array $lineIds): array
    {
        return DB::table('inventory_receipt_line_evidence as e')->whereIn('e.purchase_order_line_id', $lineIds === [] ? [0] : $lineIds)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('inventory_receipt_corrections as c')->whereColumn('c.goods_receipt_id', 'e.goods_receipt_id'))
            ->groupBy('e.purchase_order_line_id')->havingRaw('count(*) = count(e.delivery_note_quantity)')
            ->selectRaw('e.purchase_order_line_id, sum(e.delivery_note_quantity) as quantity')->get()
            ->mapWithKeys(fn (stdClass $row): array => [(int) $row->purchase_order_line_id => StockUnitQuantity::format(StockUnitQuantity::scaled((string) $row->quantity, true))])->all();
    }

    /**
     * What the received stock on each line actually cost, from receipt lots recorded with an actual cost (STK-10B),
     * leaving out reversed receipts and rejected lots. A line appears only when every counted lot has an actual cost.
     *
     * @param  list<int>  $lineIds
     * @return array<int, array{quantity: int, sen: int}>
     */
    private function actualReceiptCosts(array $lineIds): array
    {
        $lots = DB::table('inventory_receipt_lots as lot')->join('inventory_receipt_line_evidence as e', 'e.id', '=', 'lot.line_evidence_id')
            ->whereIn('e.purchase_order_line_id', $lineIds === [] ? [0] : $lineIds)->where('lot.outcome', '<>', 'rejected')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('inventory_receipt_corrections as c')->whereColumn('c.goods_receipt_id', 'e.goods_receipt_id'))
            ->get(['e.purchase_order_line_id', 'lot.quantity', 'lot.cost_source', 'lot.cost_total_sen', 'lot.unit_cost_sen']);
        $costs = [];
        $unknown = [];
        foreach ($lots as $lot) {
            $line = (int) $lot->purchase_order_line_id;
            $quantity = StockUnitQuantity::scaled((string) $lot->quantity, true);
            $sen = match (true) {
                $lot->cost_source === 'actual' && $lot->cost_total_sen !== null => (int) $lot->cost_total_sen,
                $lot->cost_source === 'actual' && $lot->unit_cost_sen !== null => ExactMoney::line($quantity, (int) $lot->unit_cost_sen),
                default => null,
            };
            if ($sen === null) {
                $unknown[$line] = true;

                continue;
            }
            $costs[$line] = ['quantity' => ($costs[$line]['quantity'] ?? 0) + $quantity, 'sen' => ($costs[$line]['sen'] ?? 0) + $sen];
        }

        return array_diff_key($costs, $unknown);
    }

    /**
     * The expected line total and where it came from: the receipt's actual cost when it covers everything received,
     * otherwise the order's estimate for the received quantity (half up), otherwise nothing to compare with.
     *
     * @param  array{quantity: int, sen: int}|null  $actual
     * @return array{0: int|null, 1: string}
     */
    private function expected(int $received, ?array $actual, ?int $estimateUnitSen): array
    {
        // Nothing received on the line, so by the receipts nothing is owed for it.
        if ($received === 0) {
            return [0, 'receipt'];
        }
        if ($actual !== null && $actual['quantity'] === $received) {
            return [$actual['sen'], 'receipt'];
        }
        // An over-delivery puts more in the lots than counts against the order: the received part's share of the
        // actual cost, rounded half up in whole sen.
        if ($actual !== null && $actual['quantity'] > $received && $actual['sen'] <= intdiv(PHP_INT_MAX - $actual['quantity'], $received * 2)) {
            return [intdiv($actual['sen'] * $received * 2 + $actual['quantity'], $actual['quantity'] * 2), 'receipt'];
        }
        if ($estimateUnitSen !== null) {
            return [ExactMoney::line($received, $estimateUnitSen), 'estimate'];
        }

        return [null, 'none'];
    }

    /** Ringgit text ("1,234.50" or "1234.5") to whole sen, with no float maths. */
    private function sen(string $value, string $field): int
    {
        $clean = str_replace([',', ' '], '', trim($value));
        if (preg_match('/^(\d{1,9})(?:\.(\d{1,2}))?$/', $clean, $match) !== 1) {
            throw ValidationException::withMessages([$field => 'Enter an amount in ringgit, for example 125.50.']);
        }

        return (int) $match[1] * 100 + (int) str_pad($match[2] ?? '', 2, '0');
    }
}
