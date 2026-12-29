<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, reactive, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import ReceiptPhotoLinks from '@/components/inventory/ReceiptPhotoLinks.vue';
import SupplierClaims from '@/components/inventory/SupplierClaims.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import { DateField } from '@/components/ui/date-field';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import { EmptyState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import type { Claim } from '@/lib/supplier-claims';
import { claimStatusLabel } from '@/lib/supplier-claims';
import { trimQuantity } from '@/lib/supplier-terms';

type OrderLine = {
    publicId: string;
    item: string;
    sku: string;
    stockUnit: string;
    orderedQuantity: string;
    receivedQuantity: string;
    // STK-72: the quantity on the delivery orders; null when a receipt did not record it.
    deliveryNoteQuantity: string | null;
    // STK-65a: this supplier's own name for the item on its invoices.
    supplierInvoiceName: string | null;
};
type Order = {
    publicId: string;
    number: string;
    status: string;
    supplier: string;
    lines: OrderLine[];
};
type InvoiceLine = {
    lineId: number;
    item: string;
    sku: string;
    stockUnit: string;
    quantityMatches: boolean;
    result?:
        | 'matches'
        | 'quantity_differs'
        | 'price_differs'
        | 'both_differ'
        | 'price_unknown';
    orderedQuantity: string;
    receivedQuantity: string;
    invoicedQuantity: string;
    deliveryNoteQuantity: string | null;
    invoicedSen?: number;
    expectedSen?: number | null;
    priceBasis?: 'receipt' | 'estimate' | 'none';
};
type Invoice = {
    publicId: string;
    number: string;
    invoiceDate: string;
    invoiceIso: string;
    orderNumber: string;
    supplier: string;
    status: BillStatus;
    lockVersion: number;
    recordedBy: string;
    recordedOn: string;
    recordedByYou: boolean;
    decidedBy: string | null;
    decidedOn: string | null;
    decisionReason: string | null;
    decisionNote: string | null;
    // STK-62b: delivery-order photos of the order's receipts.
    photos?: string[];
    totalSen?: number;
    orderSen?: number | null;
    receivedSen?: number | null;
    lines: InvoiceLine[];
    // STK-49: terms and due date frozen when recorded, and the "paid in Bukku" record.
    termsDays: number | null;
    dueDate: string | null;
    due: { state: DueState; days: number | null };
    payment: {
        publicId: string;
        paidOn: string;
        reference: string | null;
        by: string;
        lockVersion: number;
    } | null;
    paymentHistory: {
        paidOn: string;
        by: string;
        undoneOn: string;
        undoneBy: string;
        reason: UndoReason;
    }[];
    // STK-64: the live hold while a claim with the supplier is open, and released holds.
    hold: (HoldLine & { publicId: string; lockVersion: number }) | null;
    holdHistory: (HoldLine & { releasedOn: string; releasedBy: string })[];
    // STK-74: supplier claims on this bill, newest first.
    claims: Claim[];
};
type HoldReason =
    | 'short_delivery'
    | 'wrong_price'
    | 'damaged'
    | 'credit_note_awaited'
    | 'other';
type HoldLine = {
    reason: HoldReason;
    note: string | null;
    heldOn: string;
    heldBy: string;
};
type BillStatus = 'waiting' | 'matched' | 'accepted' | 'rejected';
type Tab = 'all' | BillStatus;
type PayFilter = 'all' | 'unpaid' | 'overdue' | 'paid';
type DueState = 'not_payable' | 'paid' | 'not_set' | 'overdue' | 'due';
type UndoReason = 'ticked_by_mistake' | 'payment_bounced' | 'other';

const props = defineProps<{
    invoices: {
        expectedBranchId: number;
        branchName: string;
        tab: Tab;
        pay: PayFilter;
        payCounts: Record<PayFilter, number>;
        today: string;
        showAmounts: boolean;
        counts: Record<Tab, number>;
        can: { record: boolean; approve: boolean; view: boolean };
        canPay: boolean;
        canHold: boolean;
        // STK-74: Finance opens and follows claims; the filter shows bills with a claim not closed.
        canClaim: boolean;
        claimsOnly: boolean;
        claimCount: number;
        // CSV downloads, first batch (owner, 15 Dec 2026): Finance Officer and Account Assistant.
        canDownload?: boolean;
        invoices: {
            page: number;
            lastPage: number;
            total: number;
            rows: Invoice[];
        };
        orders: Order[];
    };
}>();

const tabs: { value: Tab; label: string }[] = [
    { value: 'all', label: 'All bills' },
    { value: 'waiting', label: 'Waiting for approval' },
    { value: 'matched', label: 'Matched' },
    { value: 'accepted', label: 'Accepted' },
    { value: 'rejected', label: 'Rejected' },
];
const statusLabel: Record<BillStatus, string> = {
    waiting: 'Waiting for approval',
    matched: 'Matched',
    accepted: 'Accepted',
    rejected: 'Rejected',
};
const statusTone: Record<
    BillStatus,
    'warning' | 'success' | 'neutral' | 'danger'
> = {
    waiting: 'warning',
    matched: 'success',
    accepted: 'success',
    rejected: 'danger',
};
const resultLabel: Record<NonNullable<InvoiceLine['result']>, string> = {
    matches: 'Matches',
    quantity_differs: 'Quantity differs',
    price_differs: 'Price differs',
    both_differ: 'Quantity and price differ',
    price_unknown: 'No cost to compare',
};
const basisLabel = {
    receipt: 'cost recorded at receipt',
    estimate: 'order estimate',
    none: 'no cost recorded',
};
const acceptReasons = [
    { value: 'price_agreed', label: 'Price agreed with supplier' },
    { value: 'credit_note_expected', label: 'Credit note expected' },
    { value: 'rounding', label: 'Rounding' },
    { value: 'other', label: 'Other' },
];
const rejectReasons = [
    { value: 'wrong_quantity', label: 'Wrong quantity' },
    { value: 'wrong_price', label: 'Wrong price' },
    { value: 'not_our_order', label: 'Not our order' },
    { value: 'other', label: 'Other' },
];
const reasonLabel = (value: string | null) =>
    [...acceptReasons, ...rejectReasons].find((r) => r.value === value)
        ?.label ?? '';

/** Whole sen to "RM 1,234.50", with a non-breaking space so RM never wraps from its number. */
const money = (sen: number | null | undefined) => `RM\u00a0${rm(sen)}`;
// Amounts are only sent to people who may see cost; everyone else sees the invoice number.
const invoiceHero = (invoice: Invoice | null) =>
    invoice?.totalSen === undefined
        ? {
              label: 'Supplier invoice',
              value: invoice?.number,
              detail: invoice?.supplier,
          }
        : {
              label: 'Supplier invoice',
              value: money(invoice.totalSen),
              detail: `${invoice.number} · ${invoice.supplier}`,
          };
/** Whole sen to "1,234.50". */
const rm = (sen: number | null | undefined) => {
    if (sen === null || sen === undefined) {
        return '—';
    }

    const ringgit = String(Math.trunc(sen / 100)).replace(
        /\B(?=(\d{3})+(?!\d))/g,
        ',',
    );

    return `${ringgit}.${String(sen % 100).padStart(2, '0')}`;
};
/** "RM 0.99 higher" or "RM 0.50 lower" than expected, for cost holders. */
const difference = (line: InvoiceLine) => {
    if (
        line.invoicedSen === undefined ||
        line.expectedSen === null ||
        line.expectedSen === undefined ||
        line.invoicedSen === line.expectedSen
    ) {
        return '';
    }

    const gap = line.invoicedSen - line.expectedSen;

    return `${money(Math.abs(gap))} ${gap > 0 ? 'higher' : 'lower'}`;
};
const quantity = (value: string, unit: string) =>
    `${trimQuantity(value)} ${unit}`;

const page = usePage();
const errors = computed(
    () => (page.props.errors ?? {}) as Record<string, string>,
);
const busy = ref(false);
// Port (demo SupplierInvoices): Record an invoice opens in the middle card; the list picks the invoice shown there.
const recordOpen = ref(false);
const selectedId = ref<string | null>(null);
const current = computed(
    () =>
        props.invoices.invoices.rows.find(
            (invoice) => invoice.publicId === selectedId.value,
        ) ??
        props.invoices.invoices.rows[0] ??
        null,
);
// UI parity (owner, 18 Dec 2026): the prototype's Supplier bills table; Open shows the bill in a centred pop-up.
const billOpen = ref(false);
const pick = (invoice: Invoice) => {
    selectedId.value = invoice.publicId;
    recordOpen.value = false;
    billOpen.value = true;
};
const closePopup = () => {
    billOpen.value = false;
};
const lineGrid =
    'grid grid-cols-[minmax(0,1.25fr)_minmax(0,0.9fr)_minmax(0,1.05fr)_minmax(0,1.6fr)] gap-x-3';

const visit = (
    tab: Tab,
    pageNumber = 1,
    pay: PayFilter = 'all',
    claims = false,
) =>
    router.get(
        '/inventory/supplier-invoices',
        {
            tab,
            page: pageNumber,
            pay: pay === 'all' ? undefined : pay,
            claims: claims ? '1' : undefined,
        },
        { preserveScroll: true, preserveState: true },
    );

// STK-49: the payment filter looks at matched and accepted bills; All keeps the status tabs.
const payFilters: { value: PayFilter; label: string }[] = [
    { value: 'all', label: 'All' },
    { value: 'unpaid', label: 'Unpaid' },
    { value: 'overdue', label: 'Overdue' },
    { value: 'paid', label: 'Paid' },
];
// Owner, 21 Dec 2026 (prototype): the claims not closed on the bills shown, for the Supplier claims card.
const claimRows = computed(() =>
    props.invoices.invoices.rows.flatMap((invoice) =>
        invoice.claims
            .filter((claim) => claim.status !== 'closed')
            .map((claim) => ({ invoice, claim })),
    ),
);
const claimReasons: Record<string, string> = {
    short_delivery: 'Short delivery',
    damaged: 'Damaged goods',
    wrong_item: 'Wrong item',
    over_charged: 'Over-charged',
    other: 'Other',
};
// Page 8 (owner, 23 Dec 2026): the prototype's Check column says how the bill compares, in its chip colours.
const checkChip = (invoice: Invoice): { text: string; tone: string } => {
    const green =
        'bg-[#e9f8ee] text-[#1d7a3a] dark:bg-green-500/15 dark:text-green-300';
    const red =
        'bg-[#fdecec] text-[#c7141f] dark:bg-red-500/15 dark:text-red-300';
    const amber =
        'bg-[#fff4dc] text-[#8a5a00] dark:bg-amber-500/15 dark:text-amber-300';

    if (invoice.status === 'matched') {
        return { text: 'Matches PO and count', tone: green };
    }

    if (invoice.status !== 'waiting') {
        return {
            text: statusLabel[invoice.status],
            tone: invoice.status === 'accepted' ? green : red,
        };
    }

    const gap =
        invoice.totalSen != null && invoice.receivedSen != null
            ? invoice.totalSen - invoice.receivedSen
            : 0;

    return gap === 0
        ? { text: 'Waiting for approval', tone: amber }
        : {
              text: `${money(Math.abs(gap))} ${gap > 0 ? 'more' : 'less'} than received`,
              tone: red,
          };
};
const canDecideRow = (invoice: Invoice) =>
    invoice.status === 'waiting' &&
    props.invoices.can.approve &&
    !invoice.recordedByYou;
const payableRow = (invoice: Invoice) =>
    !invoice.payment &&
    ['due', 'overdue', 'not_set'].includes(invoice.due.state);
const pill =
    'inline-flex min-h-11 items-center rounded-full border border-[rgba(0,122,255,0.35)] bg-card px-3 py-[5px] text-xs font-semibold whitespace-nowrap text-[#006ae0] hover:bg-primary/10 lg:min-h-0';
// "+ Supplier claim": pick a bill on screen, then its claim form opens straight away.
const claimPicker = ref(false);
const claimsBox = ref<{ startOpen: () => void } | null>(null);
const claimable = computed(() =>
    props.invoices.invoices.rows.filter(
        (invoice) => invoice.status !== 'rejected' && !liveClaim(invoice),
    ),
);
const startClaim = (invoice: Invoice) => {
    claimPicker.value = false;
    selectedId.value = invoice.publicId;
    nextTick(() => claimsBox.value?.startOpen());
};
const liveClaim = (invoice: Invoice) =>
    invoice.claims.find((claim) => claim.status !== 'closed') ?? null;
const plural = (n: number, word: string) => `${n} ${word}${n === 1 ? '' : 's'}`;
/** The Due line in words, with its tone: never colour alone, and no money. */
const dueWords = (
    invoice: Invoice,
): {
    text: string;
    tone: 'danger' | 'warning' | 'neutral' | 'success';
} | null => {
    if (invoice.hold) {
        return { text: 'On hold', tone: 'warning' };
    }

    switch (invoice.due.state) {
        case 'paid':
            return {
                text: `Paid on ${invoice.payment?.paidOn ?? ''}`,
                tone: 'success',
            };
        case 'not_set':
            return { text: 'Terms not set', tone: 'neutral' };
        case 'overdue':
            return {
                text: `Overdue by ${plural(invoice.due.days ?? 0, 'day')}`,
                tone: 'danger',
            };
        case 'due':
            return {
                text:
                    invoice.due.days === 0
                        ? 'Due today'
                        : `Due in ${plural(invoice.due.days ?? 0, 'day')}`,
                tone: (invoice.due.days ?? 0) <= 3 ? 'warning' : 'neutral',
            };
        default:
            return null;
    }
};
const undoReasons: { value: UndoReason; label: string }[] = [
    { value: 'ticked_by_mistake', label: 'Ticked by mistake' },
    { value: 'payment_bounced', label: 'Payment bounced' },
    { value: 'other', label: 'Other' },
];
const undoLabel = (value: UndoReason) =>
    undoReasons.find((r) => r.value === value)?.label ?? '';

// Paid in Bukku: the date paid (from the invoice date to today) and an optional reference.
const paying = reactive<{
    invoice: Invoice | null;
    paidOn: string;
    reference: string;
    key: string;
}>({ invoice: null, paidOn: '', reference: '', key: crypto.randomUUID() });
const paidOnError = ref('');
const openPaying = (invoice: Invoice) => {
    Object.assign(paying, {
        invoice,
        paidOn: props.invoices.today,
        reference: '',
        key: crypto.randomUUID(),
    });
    paidOnError.value = '';
};
const submitPaying = () => {
    const invoice = paying.invoice;

    if (!invoice) {
        return;
    }

    paidOnError.value = paying.paidOn ? '' : 'Choose the date you paid it.';

    if (paidOnError.value) {
        return;
    }

    router.post(
        `/inventory/supplier-invoices/${invoice.publicId}/paid`,
        {
            expected_branch_id: props.invoices.expectedBranchId,
            idempotency_key: paying.key,
            paid_on: paying.paidOn,
            reference: paying.reference.trim() || null,
            tab: props.invoices.tab,
            pay: props.invoices.pay,
        },
        {
            preserveScroll: true,
            onStart: () => (busy.value = true),
            onFinish: () => (busy.value = false),
            onSuccess: () => (paying.invoice = null),
        },
    );
};
const payingError = computed(() =>
    paying.invoice
        ? (errors.value.paid_on ??
          errors.value.reference ??
          errors.value.status ??
          errors.value.idempotency_key ??
          '')
        : '',
);

// Undo paid: a fixed reason, and a note for Other. Both records are kept.
const undoing = reactive<{
    invoice: Invoice | null;
    reason: UndoReason | '';
    note: string;
    key: string;
}>({ invoice: null, reason: '', note: '', key: crypto.randomUUID() });
const undoReasonError = ref('');
const undoNoteError = ref('');
const openUndo = (invoice: Invoice) => {
    Object.assign(undoing, {
        invoice,
        reason: '',
        note: '',
        key: crypto.randomUUID(),
    });
    undoReasonError.value = '';
    undoNoteError.value = '';
};
const submitUndo = () => {
    const payment = undoing.invoice?.payment;

    if (!payment) {
        return;
    }

    undoReasonError.value = undoing.reason ? '' : 'Pick a reason to continue.';
    undoNoteError.value =
        undoing.reason === 'other' && undoing.note.trim() === ''
            ? 'Add a note to explain why.'
            : '';

    if (undoReasonError.value || undoNoteError.value) {
        return;
    }

    router.post(
        `/inventory/supplier-invoice-payments/${payment.publicId}/undo`,
        {
            expected_branch_id: props.invoices.expectedBranchId,
            idempotency_key: undoing.key,
            lock_version: payment.lockVersion,
            reason: undoing.reason,
            note: undoing.note.trim() || null,
            tab: props.invoices.tab,
            pay: props.invoices.pay,
        },
        {
            preserveScroll: true,
            onStart: () => (busy.value = true),
            onFinish: () => (busy.value = false),
            onSuccess: () => (undoing.invoice = null),
        },
    );
};
const undoError = computed(() =>
    undoing.invoice
        ? (errors.value.lock_version ??
          errors.value.reason ??
          errors.value.note ??
          errors.value.idempotency_key ??
          '')
        : '',
);

// STK-64: Hold the bill while a claim with the supplier is open; Release puts it back on the unpaid list.
const holdReasons: { value: HoldReason; label: string }[] = [
    { value: 'short_delivery', label: 'Short delivery' },
    { value: 'wrong_price', label: 'Wrong price' },
    { value: 'damaged', label: 'Damaged goods' },
    { value: 'credit_note_awaited', label: 'Waiting for a credit note' },
    { value: 'other', label: 'Other' },
];
const holdLabel = (value: HoldReason) =>
    holdReasons.find((r) => r.value === value)?.label ?? '';
const holding = reactive<{
    invoice: Invoice | null;
    reason: HoldReason | '';
    note: string;
    key: string;
}>({ invoice: null, reason: '', note: '', key: crypto.randomUUID() });
const holdReasonError = ref('');
const holdNoteError = ref('');
const openHold = (invoice: Invoice) => {
    Object.assign(holding, {
        invoice,
        reason: '',
        note: '',
        key: crypto.randomUUID(),
    });
    holdReasonError.value = '';
    holdNoteError.value = '';
};
const submitHold = () => {
    const invoice = holding.invoice;

    if (!invoice) {
        return;
    }

    holdReasonError.value = holding.reason ? '' : 'Pick a reason to continue.';
    holdNoteError.value =
        holding.reason === 'other' && holding.note.trim() === ''
            ? 'Add a note to explain why.'
            : '';

    if (holdReasonError.value || holdNoteError.value) {
        return;
    }

    router.post(
        `/inventory/supplier-invoices/${invoice.publicId}/hold`,
        {
            expected_branch_id: props.invoices.expectedBranchId,
            idempotency_key: holding.key,
            reason: holding.reason,
            note: holding.note.trim() || null,
            tab: props.invoices.tab,
            pay: props.invoices.pay,
        },
        {
            preserveScroll: true,
            onStart: () => (busy.value = true),
            onFinish: () => (busy.value = false),
            onSuccess: () => (holding.invoice = null),
        },
    );
};
const holdError = computed(() =>
    holding.invoice
        ? (errors.value.reason ??
          errors.value.note ??
          errors.value.status ??
          errors.value.idempotency_key ??
          '')
        : '',
);
const releasing = reactive<{ invoice: Invoice | null; key: string }>({
    invoice: null,
    key: crypto.randomUUID(),
});
const openRelease = (invoice: Invoice) =>
    Object.assign(releasing, { invoice, key: crypto.randomUUID() });
const submitRelease = () => {
    const hold = releasing.invoice?.hold;

    if (!hold) {
        return;
    }

    router.post(
        `/inventory/supplier-invoice-holds/${hold.publicId}/release`,
        {
            expected_branch_id: props.invoices.expectedBranchId,
            idempotency_key: releasing.key,
            lock_version: hold.lockVersion,
            tab: props.invoices.tab,
            pay: props.invoices.pay,
        },
        {
            preserveScroll: true,
            onStart: () => (busy.value = true),
            onFinish: () => (busy.value = false),
            onSuccess: () => (releasing.invoice = null),
        },
    );
};
const releaseError = computed(() =>
    releasing.invoice
        ? (errors.value.lock_version ?? errors.value.idempotency_key ?? '')
        : '',
);

// Recording an invoice.
const form = reactive({
    order: '',
    number: '',
    date: '',
    total: '',
    key: crypto.randomUUID(),
    lines: {} as Record<string, { quantity: string; total: string }>,
    // STK-65b: the name printed on the invoice, per line, only when typed.
    names: {} as Record<string, string>,
});
const selectedOrder = computed(() =>
    props.invoices.orders.find((order) => order.publicId === form.order),
);
watch(selectedOrder, (order) => {
    form.lines = Object.fromEntries(
        (order?.lines ?? []).map((line) => [
            line.publicId,
            // Blank: the recorder copies the quantity from the paper invoice.
            { quantity: '', total: '' },
        ]),
    );
    form.names = {};
});
// Checked when Record invoice is pressed: messages under each field, focus on the first one (no browser bubbles).
const clientErrors = reactive<Record<string, string>>({});
const fieldErrors = computed<Record<string, string>>(() => ({
    ...errors.value,
    ...Object.fromEntries(
        Object.entries(clientErrors).filter(([, message]) => message),
    ),
}));
const checkRecordForm = () => {
    for (const key of Object.keys(clientErrors)) {
        delete clientErrors[key];
    }

    if (!form.order) {
        clientErrors.purchase_order_public_id = 'Choose the purchase order.';
    }

    if (!form.number.trim()) {
        clientErrors.invoice_number = 'Enter the invoice number.';
    }

    if (!form.date) {
        clientErrors.invoice_date = 'Enter the invoice date.';
    }

    selectedOrder.value?.lines.forEach((line, index) => {
        const entered = form.lines[line.publicId];

        if (!entered?.quantity.trim()) {
            clientErrors[`lines.${index}.quantity`] = 'Enter the quantity.';
        }

        if (!entered?.total.trim()) {
            clientErrors[`lines.${index}.total`] = 'Enter the line total.';
        }
    });

    return Object.keys(clientErrors).length === 0;
};
const focusFirstError = () =>
    void nextTick(() =>
        document
            .querySelector<HTMLElement>(
                '[data-testid="record-invoice"] [aria-invalid="true"]',
            )
            ?.focus(),
    );
const record = () => {
    if (busy.value) {
        return;
    }

    const order = selectedOrder.value;

    if (!checkRecordForm() || !order) {
        focusFirstError();

        return;
    }

    router.post(
        '/inventory/supplier-invoices',
        {
            expected_branch_id: props.invoices.expectedBranchId,
            idempotency_key: form.key,
            purchase_order_public_id: order.publicId,
            invoice_number: form.number,
            invoice_date: form.date,
            stated_total: form.total,
            lines: order.lines.map((line) => ({
                line_public_id: line.publicId,
                quantity: form.lines[line.publicId]?.quantity ?? '',
                total: form.lines[line.publicId]?.total ?? '',
                // STK-65b: sent only when typed; an unknown name goes to the supplier manager.
                ...(form.names[line.publicId]?.trim()
                    ? { invoice_name: form.names[line.publicId] }
                    : {}),
            })),
        },
        {
            preserveScroll: true,
            onStart: () => (busy.value = true),
            onFinish: () => (busy.value = false),
            onError: () => focusFirstError(),
            onSuccess: () => {
                recordOpen.value = false;
                Object.assign(form, {
                    order: '',
                    number: '',
                    date: '',
                    total: '',
                    key: crypto.randomUUID(),
                });
            },
        },
    );
};

// Accepting or rejecting a mismatch.
const decision = reactive<{
    invoice: Invoice | null;
    kind: 'accepted' | 'rejected';
    reason: string;
    note: string;
}>({ invoice: null, kind: 'accepted', reason: '', note: '' });
const reasonError = ref('');
const noteError = ref('');
const openDecision = (invoice: Invoice, kind: 'accepted' | 'rejected') => {
    Object.assign(decision, { invoice, kind, reason: '', note: '' });
    reasonError.value = '';
    noteError.value = '';
};
const submitDecision = () => {
    const invoice = decision.invoice;

    if (!invoice) {
        return;
    }

    reasonError.value = decision.reason ? '' : 'Pick a reason to continue.';
    noteError.value =
        decision.reason === 'other' && decision.note.trim() === ''
            ? 'Add a note to explain why.'
            : '';

    if (reasonError.value || noteError.value) {
        void nextTick(() =>
            document
                .getElementById(
                    reasonError.value ? 'decision-reason' : 'decision-note',
                )
                ?.focus(),
        );

        return;
    }

    router.post(
        `/inventory/supplier-invoices/${invoice.publicId}/${decision.kind}`,
        {
            expected_branch_id: props.invoices.expectedBranchId,
            lock_version: invoice.lockVersion,
            reason: decision.reason,
            note: decision.note.trim(),
        },
        {
            preserveScroll: true,
            onStart: () => (busy.value = true),
            onFinish: () => (busy.value = false),
            onSuccess: () => (decision.invoice = null),
        },
    );
};
const decisionError = computed(() =>
    decision.invoice
        ? (errors.value.status ??
          errors.value.lock_version ??
          errors.value.reason ??
          errors.value.note ??
          '')
        : '',
);
</script>

<template>
    <Head title="Supplier invoices" />
    <main
        class="flex w-full flex-col gap-4 px-4 py-4 text-sm sm:px-6 lg:px-8 lg:py-6"
    >
        <PageHeader
            class="text-base"
            title="Inventory"
            hide-branch
            :description="invoices.branchName"
        >
            <template #actions>
                <Button
                    v-if="invoices.canDownload"
                    as-child
                    variant="outline"
                    class="min-h-11 w-full rounded-full sm:w-auto lg:min-h-9"
                    ><a
                        :href="`/inventory/supplier-invoices/download?tab=${invoices.tab}&pay=${invoices.pay}`"
                        download
                        data-testid="bills-download"
                        >Download CSV</a
                    ></Button
                >
                <template v-if="invoices.can.record">
                    <Button
                        v-if="!recordOpen"
                        type="button"
                        class="min-h-11 w-full rounded-full sm:w-auto lg:min-h-9"
                        data-testid="record-invoice-open"
                        @click="recordOpen = true"
                        >Record an invoice</Button
                    >
                    <Button
                        v-else
                        type="submit"
                        form="record-invoice-body"
                        class="min-h-11 w-full rounded-full sm:w-auto lg:min-h-9"
                        :disabled="busy"
                        >Record invoice</Button
                    >
                </template>
            </template>
        </PageHeader>
        <InventoryHubTabs hub="purchasing" current="bills" />
        <EmptyState
            v-if="!invoices.can.view"
            title="You cannot open supplier invoices"
            description="Supplier invoices are recorded by an Account Assistant or Finance Officer and approved by a Finance Officer."
            data-testid="no-invoice-access"
        />

        <!-- Page review 65 (owner pick 9 Dec 2026, layout B): list | the invoice, with its decision and payment inside it. -->
        <div v-else class="flex flex-col gap-4">
            <!-- Owner, 21 Dec 2026 (prototype): Supplier claims first, then the bills table with PO, Received and Bill. -->
            <section
                class="flex w-full min-w-0 flex-col gap-2.5 rounded-[18px] bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                aria-labelledby="claims-title"
                data-testid="claims-card"
            >
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0 flex-1">
                        <h2 id="claims-title" class="text-base font-bold">
                            Supplier claims
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            A claim to the supplier for short or damaged stock
                            on a bill (credit note expected). Finance follows it
                            up; it does not change stock.
                        </p>
                    </div>
                    <button
                        v-if="invoices.canClaim"
                        type="button"
                        :class="pill"
                        data-testid="claim-new"
                        @click="claimPicker = true"
                    >
                        + Supplier claim
                    </button>
                </div>
                <p
                    v-if="claimRows.length === 0"
                    class="py-2 text-[13px] text-muted-foreground"
                >
                    No open claim on the bills shown.
                </p>
                <div v-else class="overflow-x-auto">
                    <table
                        class="w-full min-w-[640px] border-collapse text-[13px]"
                    >
                        <thead>
                            <tr
                                class="text-left text-[13px] text-[#6e6e73] dark:text-muted-foreground"
                            >
                                <th class="px-1.5 py-[9px] font-medium">
                                    Bill
                                </th>
                                <th class="px-1.5 py-[9px] font-medium">
                                    What
                                </th>
                                <th class="px-1.5 py-[9px] font-medium">
                                    Opened
                                </th>
                                <th class="px-1.5 py-[9px] font-medium">
                                    Status
                                </th>
                                <th class="px-1.5 py-[9px]">
                                    <span class="sr-only">Open</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in claimRows"
                                :key="row.claim.publicId"
                                class="align-top [&>td]:border-t [&>td]:border-black/[0.07] dark:[&>td]:border-white/10"
                            >
                                <td class="py-[9px].5 px-1.5 font-semibold">
                                    {{ row.invoice.number }}
                                </td>
                                <td class="py-[9px].5 px-1.5">
                                    {{ claimReasons[row.claim.reason] }}:
                                    {{
                                        row.claim.lines
                                            .map((line) =>
                                                line.quantity
                                                    ? `${line.quantity} ${line.stockUnit} ${line.item}`
                                                    : line.item,
                                            )
                                            .join(', ')
                                    }}
                                </td>
                                <td class="py-[9px].5 px-1.5 whitespace-nowrap">
                                    {{ row.claim.openedOn }}
                                    <span
                                        class="block text-xs text-muted-foreground"
                                        >{{ row.claim.openedBy }}</span
                                    >
                                </td>
                                <td class="py-[9px].5 px-1.5">
                                    <span
                                        class="rounded-full bg-[#fff4dc] px-2 py-0.5 text-xs font-semibold text-[#8a5a00] dark:bg-amber-950/40 dark:text-amber-300"
                                        >{{
                                            claimStatusLabel[row.claim.status]
                                        }}</span
                                    >
                                </td>
                                <td class="py-[9px].5 px-1.5 text-right">
                                    <button
                                        type="button"
                                        :class="pill"
                                        :aria-label="`Open ${row.invoice.number}`"
                                        @click="pick(row.invoice)"
                                    >
                                        Open
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
            <section
                class="flex w-full min-w-0 flex-col gap-2.5 rounded-[18px] bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                aria-label="Invoices"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-base font-bold">Supplier bills</h2>
                    <div
                        class="flex flex-wrap items-center gap-2"
                        data-testid="bill-filters"
                    >
                        <label class="sr-only" for="bill-status"
                            >Invoice status</label
                        >
                        <select
                            id="bill-status"
                            :value="invoices.tab"
                            class="h-9 rounded-full border border-input bg-card px-3 text-[13px]"
                            data-testid="invoice-tabs"
                            @change="
                                (event) =>
                                    visit(
                                        (event.target as HTMLSelectElement)
                                            .value as Tab,
                                    )
                            "
                        >
                            <option
                                v-for="tab in tabs"
                                :key="tab.value"
                                :value="tab.value"
                            >
                                {{ tab.label }} ·
                                {{ invoices.counts[tab.value] }}
                            </option>
                        </select>
                        <label class="sr-only" for="bill-pay">Payment</label>
                        <select
                            id="bill-pay"
                            :value="invoices.pay"
                            class="h-9 rounded-full border border-input bg-card px-3 text-[13px]"
                            data-testid="pay-filter"
                            title="Overdue = unpaid and past the due date."
                            @change="
                                (event) =>
                                    visit(
                                        invoices.tab,
                                        1,
                                        (event.target as HTMLSelectElement)
                                            .value as PayFilter,
                                    )
                            "
                        >
                            <option
                                v-for="filter in payFilters"
                                :key="filter.value"
                                :value="filter.value"
                            >
                                {{ filter.label }} ·
                                {{ invoices.payCounts[filter.value] }}
                            </option>
                        </select>
                        <button
                            type="button"
                            class="inline-flex h-9 items-center rounded-full border border-input px-3 text-[13px] hover:bg-accent"
                            :class="
                                invoices.claimsOnly
                                    ? 'bg-primary/10 font-semibold text-primary'
                                    : ''
                            "
                            :aria-pressed="invoices.claimsOnly"
                            data-testid="claims-filter"
                            @click="
                                visit(
                                    invoices.tab,
                                    1,
                                    'all',
                                    !invoices.claimsOnly,
                                )
                            "
                        >
                            Open claims {{ invoices.claimCount }}
                        </button>
                    </div>
                </div>
                <p
                    v-if="!invoices.showAmounts"
                    class="text-[12.5px] text-muted-foreground"
                    data-testid="amounts-hidden-note"
                >
                    Invoice amounts are shown only to a Director or Finance
                    Officer.
                </p>
                <p
                    v-if="invoices.invoices.rows.length === 0"
                    class="text-muted-foreground"
                >
                    No invoices here.
                </p>
                <div v-else class="overflow-x-auto">
                    <table
                        class="w-full min-w-[820px] border-collapse text-[13px]"
                    >
                        <thead>
                            <tr
                                class="text-left text-[13px] text-[#6e6e73] dark:text-muted-foreground"
                            >
                                <th class="px-1.5 py-[9px] font-medium">
                                    Bill
                                </th>
                                <th class="px-1.5 py-[9px] font-medium">PO</th>
                                <th class="px-1.5 py-[9px] font-medium">
                                    Supplier
                                </th>
                                <template v-if="invoices.showAmounts">
                                    <th
                                        class="px-1.5 py-[9px] text-right font-medium"
                                    >
                                        PO
                                    </th>
                                    <th
                                        class="px-1.5 py-[9px] text-right font-medium"
                                    >
                                        Received
                                    </th>
                                    <th
                                        class="px-1.5 py-[9px] text-right font-medium"
                                    >
                                        Bill
                                    </th>
                                </template>
                                <th class="px-1.5 py-[9px] font-medium">
                                    Check
                                </th>
                                <th class="px-1.5 py-[9px] font-medium">Due</th>
                                <th class="px-1.5 py-[9px]">
                                    <span class="sr-only">Open</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="invoice in invoices.invoices.rows"
                                :key="invoice.publicId"
                                class="align-top [&>td]:border-t [&>td]:border-black/[0.07] dark:[&>td]:border-white/10"
                                :data-testid="`invoice-${invoice.number}`"
                            >
                                <td class="px-1.5 py-[9px] whitespace-nowrap">
                                    <span class="font-semibold">{{
                                        invoice.number
                                    }}</span>
                                    <span
                                        class="block text-xs text-muted-foreground"
                                        >{{ invoice.invoiceDate }}</span
                                    >
                                </td>
                                <td class="px-1.5 py-[9px] whitespace-nowrap">
                                    {{ invoice.orderNumber }}
                                </td>
                                <td class="px-1.5 py-[9px]">
                                    {{ invoice.supplier }}
                                </td>
                                <template v-if="invoices.showAmounts">
                                    <td
                                        class="px-1.5 py-[9px] text-right whitespace-nowrap tabular-nums"
                                    >
                                        {{
                                            invoice.orderSen == null
                                                ? '—'
                                                : money(invoice.orderSen)
                                        }}
                                    </td>
                                    <td
                                        class="px-1.5 py-[9px] text-right whitespace-nowrap tabular-nums"
                                    >
                                        {{
                                            invoice.receivedSen == null
                                                ? '—'
                                                : money(invoice.receivedSen)
                                        }}
                                    </td>
                                    <td
                                        class="px-1.5 py-[9px] text-right font-semibold whitespace-nowrap tabular-nums"
                                    >
                                        {{ money(invoice.totalSen) }}
                                    </td>
                                </template>
                                <td class="px-1.5 py-[9px]">
                                    <span class="flex flex-wrap gap-1">
                                        <span
                                            class="rounded-full px-2 py-0.5 text-xs font-semibold"
                                            :class="checkChip(invoice).tone"
                                            :data-status="invoice.status"
                                            >{{ checkChip(invoice).text }}</span
                                        >
                                        <StatusBadge
                                            v-if="liveClaim(invoice)"
                                            status="claim"
                                            :label="
                                                claimStatusLabel[
                                                    liveClaim(invoice)!.status
                                                ]
                                            "
                                            tone="warning"
                                            dot
                                            data-testid="claim-chip"
                                        />
                                    </span>
                                </td>
                                <td class="px-1.5 py-[9px]">
                                    <StatusBadge
                                        v-if="dueWords(invoice)"
                                        status="due"
                                        :label="dueWords(invoice)?.text ?? ''"
                                        :tone="dueWords(invoice)?.tone"
                                        dot
                                    />
                                    <span v-else class="text-muted-foreground"
                                        >—</span
                                    >
                                </td>
                                <td class="px-1.5 py-[9px] text-right">
                                    <div
                                        class="flex flex-wrap justify-end gap-1.5"
                                        data-testid="bill-row-actions"
                                    >
                                        <template v-if="canDecideRow(invoice)">
                                            <button
                                                type="button"
                                                :class="pill"
                                                @click="
                                                    openDecision(
                                                        invoice,
                                                        'accepted',
                                                    )
                                                "
                                            >
                                                Accept
                                            </button>
                                            <button
                                                v-if="
                                                    invoices.canClaim &&
                                                    !liveClaim(invoice)
                                                "
                                                type="button"
                                                :class="pill"
                                                @click="startClaim(invoice)"
                                            >
                                                Ask for credit note
                                            </button>
                                            <button
                                                type="button"
                                                :class="pill"
                                                @click="
                                                    openDecision(
                                                        invoice,
                                                        'rejected',
                                                    )
                                                "
                                            >
                                                Reject bill
                                            </button>
                                        </template>
                                        <template
                                            v-else-if="payableRow(invoice)"
                                        >
                                            <button
                                                v-if="invoices.canPay"
                                                type="button"
                                                :class="pill"
                                                @click="openPaying(invoice)"
                                            >
                                                Paid in Bukku
                                            </button>
                                            <button
                                                v-if="
                                                    invoices.canHold &&
                                                    !invoice.hold
                                                "
                                                type="button"
                                                :class="pill"
                                                @click="openHold(invoice)"
                                            >
                                                Hold
                                            </button>
                                        </template>
                                        <button
                                            type="button"
                                            :class="pill"
                                            :aria-label="`Open ${invoice.number}`"
                                            @click="pick(invoice)"
                                        >
                                            Open
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="text-xs text-muted-foreground">
                    Bill, PO and what was counted are checked together. Payment
                    happens in Bukku, not in KPJaya.
                </p>
                <CompactPagination
                    v-if="invoices.invoices.total > 0"
                    :current-page="invoices.invoices.page"
                    :last-page="invoices.invoices.lastPage"
                    :total="invoices.invoices.total"
                    @change="
                        (n) =>
                            visit(
                                invoices.tab,
                                n,
                                invoices.pay,
                                invoices.claimsOnly,
                            )
                    "
                />
            </section>

            <Dialog v-model:open="recordOpen">
                <DialogContent
                    class="confirm-card form-card sm:max-w-[860px]"
                    data-testid="record-invoice-popup"
                >
                    <DialogTitle>Record an invoice</DialogTitle>
                    <DialogDescription class="sr-only"
                        >Checked against the order and the
                        delivery.</DialogDescription
                    >
                    <ConfirmHero
                        label="Supplier bill"
                        :value="form.number.trim() || 'New invoice'"
                        detail="Checked against the order and the delivery"
                    />
                    <div class="form-panel">
                        <p
                            v-if="invoices.orders.length === 0"
                            class="text-sm text-muted-foreground"
                        >
                            No order at this branch has received stock waiting
                            for an invoice.
                        </p>
                        <form
                            v-else
                            id="record-invoice-body"
                            class="space-y-3"
                            data-testid="record-invoice"
                            novalidate
                            @submit.prevent="record"
                        >
                            <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                                <label
                                    class="grid min-w-0 gap-2 text-[13px] font-medium"
                                    for="invoice-order"
                                    ><span>Purchase order (required)</span>
                                    <select
                                        id="invoice-order"
                                        v-model="form.order"
                                        class="h-11 w-full min-w-0 rounded-[10px] border border-input bg-field-fill px-3 text-foreground lg:h-9"
                                        :aria-invalid="
                                            !!fieldErrors.purchase_order_public_id
                                        "
                                        aria-describedby="invoice-order-error"
                                    >
                                        <option value="" disabled>
                                            Choose an order
                                        </option>
                                        <option
                                            v-for="order in invoices.orders"
                                            :key="order.publicId"
                                            :value="order.publicId"
                                        >
                                            {{ order.number }} ·
                                            {{ order.supplier }}
                                        </option>
                                    </select>
                                    <InputError
                                        id="invoice-order-error"
                                        :message="
                                            fieldErrors.purchase_order_public_id
                                        "
                                    />
                                </label>
                                <label
                                    class="grid min-w-0 gap-2 text-[13px] font-medium"
                                    for="invoice-number"
                                    ><span>Invoice number (required)</span>
                                    <Input
                                        id="invoice-number"
                                        v-model="form.number"
                                        maxlength="60"
                                        class="h-11 lg:h-9"
                                        :aria-invalid="
                                            !!fieldErrors.invoice_number
                                        "
                                        aria-describedby="invoice-number-error"
                                    />
                                    <InputError
                                        id="invoice-number-error"
                                        :message="fieldErrors.invoice_number"
                                    />
                                </label>
                                <div
                                    class="grid min-w-0 gap-2 text-[13px] font-medium"
                                >
                                    <span id="invoice-date-label"
                                        >Invoice date (required)</span
                                    >
                                    <DateField
                                        v-model="form.date"
                                        aria-labelledby="invoice-date-label"
                                        aria-describedby="invoice-date-error"
                                        :aria-invalid="
                                            !!fieldErrors.invoice_date
                                        "
                                        calendar-label="Invoice date"
                                    />
                                    <InputError
                                        id="invoice-date-error"
                                        :message="fieldErrors.invoice_date"
                                    />
                                </div>
                                <label
                                    class="grid min-w-0 gap-2 text-[13px] font-medium"
                                    for="invoice-total"
                                    ><span>Invoice total, RM (optional)</span>
                                    <Input
                                        id="invoice-total"
                                        v-model="form.total"
                                        inputmode="decimal"
                                        maxlength="20"
                                        class="h-11 lg:h-9"
                                        :aria-invalid="
                                            !!fieldErrors.stated_total
                                        "
                                        aria-describedby="invoice-total-help invoice-total-error"
                                    />
                                    <span
                                        id="invoice-total-help"
                                        class="text-[12.5px] text-muted-foreground"
                                        >Checked against the sum of the
                                        lines.</span
                                    >
                                    <InputError
                                        id="invoice-total-error"
                                        :message="fieldErrors.stated_total"
                                    />
                                </label>
                            </div>
                            <fieldset
                                v-if="selectedOrder"
                                class="space-y-2"
                                data-testid="invoice-lines"
                            >
                                <legend class="text-sm font-medium">
                                    Each line as on the invoice. Use 0 for a
                                    line that is not on it.
                                </legend>
                                <div
                                    v-for="(line, index) in selectedOrder.lines"
                                    :key="line.publicId"
                                    class="grid gap-2 rounded-[10px] bg-card-quiet p-3 md:grid-cols-[1fr_10rem_10rem]"
                                >
                                    <p class="text-sm">
                                        <span class="font-medium">{{
                                            line.item
                                        }}</span>
                                        <span class="text-muted-foreground">
                                            · {{ line.sku }}</span
                                        >
                                        <span
                                            v-if="line.supplierInvoiceName"
                                            class="block text-[12.5px] text-muted-foreground"
                                            data-testid="supplier-invoice-name"
                                            >On the invoice as
                                            {{ line.supplierInvoiceName }}</span
                                        >
                                        <span
                                            class="block text-[12.5px] text-muted-foreground"
                                            >Received
                                            {{
                                                quantity(
                                                    line.receivedQuantity,
                                                    line.stockUnit,
                                                )
                                            }}
                                            of
                                            {{
                                                quantity(
                                                    line.orderedQuantity,
                                                    line.stockUnit,
                                                )
                                            }}<template
                                                v-if="
                                                    line.deliveryNoteQuantity !==
                                                    null
                                                "
                                            >
                                                · On the DO
                                                {{
                                                    quantity(
                                                        line.deliveryNoteQuantity,
                                                        line.stockUnit,
                                                    )
                                                }}</template
                                            ></span
                                        >
                                    </p>
                                    <label
                                        class="grid gap-2 text-[13px] font-medium"
                                        ><span
                                            >Invoiced quantity ({{
                                                line.stockUnit
                                            }})</span
                                        >
                                        <Input
                                            :id="`invoice-line-${index}-quantity`"
                                            v-model="
                                                form.lines[line.publicId]
                                                    .quantity
                                            "
                                            inputmode="decimal"
                                            class="h-11 lg:h-9"
                                            :aria-invalid="
                                                !!fieldErrors[
                                                    `lines.${index}.quantity`
                                                ]
                                            "
                                            :aria-describedby="`invoice-line-${index}-quantity-error`"
                                        />
                                        <InputError
                                            :id="`invoice-line-${index}-quantity-error`"
                                            :message="
                                                fieldErrors[
                                                    `lines.${index}.quantity`
                                                ]
                                            "
                                        />
                                    </label>
                                    <label
                                        class="grid gap-2 text-[13px] font-medium"
                                        ><span>Line total, RM</span>
                                        <Input
                                            :id="`invoice-line-${index}-total`"
                                            v-model="
                                                form.lines[line.publicId].total
                                            "
                                            inputmode="decimal"
                                            class="h-11 lg:h-9"
                                            :aria-invalid="
                                                !!fieldErrors[
                                                    `lines.${index}.total`
                                                ]
                                            "
                                            :aria-describedby="`invoice-line-${index}-total-error`"
                                        />
                                        <InputError
                                            :id="`invoice-line-${index}-total-error`"
                                            :message="
                                                fieldErrors[
                                                    `lines.${index}.total`
                                                ]
                                            "
                                        />
                                    </label>
                                    <label
                                        class="grid gap-2 text-[13px] font-medium md:col-span-3"
                                        data-testid="invoice-line-name"
                                        >Name on the invoice
                                        <span
                                            class="text-[12.5px] font-normal text-muted-foreground"
                                            >Only if it differs from
                                            {{
                                                line.supplierInvoiceName ??
                                                'the saved name'
                                            }}. A new name goes to the supplier
                                            manager to check.</span
                                        >
                                        <Input
                                            :id="`invoice-line-${index}-name`"
                                            v-model="form.names[line.publicId]"
                                            maxlength="120"
                                            class="h-11 lg:h-9"
                                            :aria-invalid="
                                                !!fieldErrors[
                                                    `lines.${index}.invoice_name`
                                                ]
                                            "
                                        />
                                        <InputError
                                            :message="
                                                fieldErrors[
                                                    `lines.${index}.invoice_name`
                                                ]
                                            "
                                        />
                                    </label>
                                </div>
                                <InputError :message="fieldErrors.lines" />
                            </fieldset>
                            <InputError
                                :message="
                                    fieldErrors.idempotency_key ??
                                    fieldErrors.expected_branch_id ??
                                    fieldErrors.price
                                "
                            />
                            <p class="text-sm text-muted-foreground">
                                Amounts you enter are visible to a Director or
                                Finance Officer only.
                            </p>
                        </form>
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            @click="recordOpen = false"
                            >Cancel</Button
                        ><Button
                            v-if="invoices.orders.length"
                            type="submit"
                            form="record-invoice-body"
                            :disabled="busy"
                            >Record invoice</Button
                        >
                    </div>
                </DialogContent>
            </Dialog>

            <!-- UI parity: the bill opens in a centred pop-up; its content keeps its indentation. -->
            <!-- prettier-ignore -->
            <div v-show="billOpen" class="fixed inset-0 z-50 overflow-y-auto bg-black/40 p-4 sm:p-8" role="dialog" aria-modal="true" aria-label="Supplier bill" data-testid="bill-popup" @keydown.esc="closePopup" @click.self="closePopup"><div class="mx-auto flex min-h-full max-w-4xl flex-col justify-center gap-2"><div class="flex justify-end"><Button type="button" variant="outline" size="sm" class="min-h-11 rounded-full bg-card lg:min-h-8" @click="closePopup">Close</Button></div>
            <section
                class="flex min-w-0 flex-col gap-2 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                aria-label="Invoice"
            >
                <template v-if="current">
                    <div
                        class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"
                    >
                        <div class="min-w-0 space-y-1">
                            <div class="flex flex-wrap items-center gap-2.5">
                                <h2 class="text-[17px] font-semibold">
                                    Invoice {{ current.number }}
                                </h2>
                                <StatusBadge
                                    :status="current.status"
                                    :label="statusLabel[current.status]"
                                    :tone="statusTone[current.status]"
                                />
                            </div>
                            <p class="text-[12.5px] text-muted-foreground">
                                {{ current.supplier }} · invoice date
                                {{ current.invoiceDate }} · Order
                                {{ current.orderNumber
                                }}<template v-if="invoices.showAmounts">
                                    · total
                                    {{ money(current.totalSen) }}</template
                                >
                            </p>
                            <ReceiptPhotoLinks :photos="current.photos" />
                        </div>
                        <div
                            v-if="current.status === 'waiting'"
                            class="flex min-w-0 flex-col gap-2 sm:max-w-[320px] sm:items-end sm:text-right"
                            data-testid="invoice-decision"
                        >
                            <template
                                v-if="
                                    current &&
                                    current.status === 'waiting' &&
                                    invoices.can.approve
                                "
                            >
                                <template v-if="!current.recordedByYou">
                                    <p class="text-[12.5px]">
                                        A difference is waiting. Accept it
                                        (ready to pay outside KPJaya) or send
                                        the invoice back to the supplier. Stock
                                        does not change either way.
                                    </p>
                                    <div class="flex flex-wrap gap-2">
                                        <Button
                                            class="h-11 rounded-full px-[22px] font-semibold lg:h-9"
                                            data-testid="decide-accept"
                                            @click="
                                                openDecision(
                                                    current,
                                                    'accepted',
                                                )
                                            "
                                            >Accept</Button
                                        >
                                        <Button
                                            variant="secondary"
                                            class="h-11 rounded-full border-0 bg-destructive/10 text-destructive hover:bg-destructive/20 lg:h-9"
                                            @click="
                                                openDecision(
                                                    current,
                                                    'rejected',
                                                )
                                            "
                                            >Reject</Button
                                        >
                                    </div>
                                </template>
                                <p v-else class="text-[12.5px]">
                                    You recorded this invoice, so a different
                                    Finance Officer must decide it.
                                </p>
                            </template>
                            <p
                                v-else-if="
                                    current &&
                                    current.status === 'waiting'
                                "
                                class="text-[12.5px] text-muted-foreground"
                                data-testid="read-only-decision"
                            >
                                A Finance Officer who did not record this
                                invoice decides it. You can see it, but not
                                accept or reject it.
                            </p>
                        </div>
                    </div>
                    <p
                        class="flex flex-wrap items-center gap-2 text-[12.5px] text-muted-foreground"
                        data-testid="invoice-due"
                    >
                        <span>{{
                            current.termsDays === null
                                ? 'Terms not set'
                                : current.termsDays === 0
                                  ? `Cash on delivery · due ${current.dueDate}`
                                  : `${current.termsDays}-day terms · due ${current.dueDate}`
                        }}</span>
                        <StatusBadge
                            v-if="
                                dueWords(current) &&
                                current.due.state !== 'not_set'
                            "
                            status="due"
                            :label="dueWords(current)?.text ?? ''"
                            :tone="dueWords(current)?.tone"
                            dot
                        />
                    </p>
                    <ul
                        class="divide-y sm:hidden"
                        :aria-label="`Lines of invoice ${current.number}`"
                        data-testid="invoice-line-cards"
                    >
                        <li
                            v-for="(line, index) in current.lines"
                            :key="index"
                            class="space-y-1.5 py-3"
                        >
                            <p class="font-medium">{{ line.item }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ line.sku }}
                            </p>
                            <p class="text-[13px] tabular-nums">
                                Ordered {{ trimQuantity(line.orderedQuantity) }}
                                <template
                                    v-if="line.deliveryNoteQuantity !== null"
                                    >· On the DO
                                    {{
                                        trimQuantity(line.deliveryNoteQuantity)
                                    }}
                                </template>
                                · Received
                                {{ trimQuantity(line.receivedQuantity) }} ·
                                Invoiced
                                {{ trimQuantity(line.invoicedQuantity) }}
                            </p>
                            <p
                                v-if="invoices.showAmounts"
                                class="text-[13px] tabular-nums"
                            >
                                Invoiced {{ money(line.invoicedSen) }} ·
                                Expected {{ money(line.expectedSen) }}
                            </p>
                            <div class="flex flex-wrap items-center gap-2">
                                <StatusBadge
                                    v-if="line.result"
                                    :status="line.result"
                                    :label="resultLabel[line.result]"
                                    :tone="
                                        line.result === 'matches'
                                            ? 'success'
                                            : 'warning'
                                    "
                                />
                                <StatusBadge
                                    v-else
                                    status="quantity"
                                    :label="
                                        line.quantityMatches
                                            ? 'Quantity matches'
                                            : 'Quantity differs'
                                    "
                                    :tone="
                                        line.quantityMatches
                                            ? 'success'
                                            : 'warning'
                                    "
                                />
                                <span
                                    v-if="
                                        invoices.showAmounts && difference(line)
                                    "
                                    class="text-xs text-muted-foreground"
                                    >{{ difference(line) }}</span
                                >
                            </div>
                        </li>
                    </ul>
                    <!-- Owner rule (30 Nov): no table scrolls sideways at 1366 px. Related figures share one cell. -->
                    <div class="hidden sm:block">
                        <div
                            class="hidden px-2.5 pb-1.5 text-xs font-medium text-muted-foreground sm:grid"
                            :class="lineGrid"
                            aria-hidden="true"
                        >
                            <span>Line</span><span>Quantity</span
                            ><span>Amount</span><span>Result</span>
                        </div>
                        <ul
                            class="divide-y"
                            :aria-label="`Lines of invoice ${current.number}`"
                        >
                            <li
                                v-for="(line, index) in current.lines"
                                :key="index"
                                class="min-h-[52px] items-start px-2.5 py-2 tabular-nums"
                                :class="lineGrid"
                            >
                                <span class="min-w-0">
                                    <span class="block font-medium">{{
                                        line.item
                                    }}</span>
                                    <span
                                        class="block truncate text-xs text-muted-foreground"
                                        >{{ line.sku }}</span
                                    >
                                </span>
                                <span class="min-w-0 text-[13px]">
                                    <span class="block"
                                        ><span class="text-muted-foreground"
                                            >Ordered</span
                                        >
                                        {{
                                            trimQuantity(line.orderedQuantity)
                                        }}</span
                                    >
                                    <span
                                        class="block"
                                        data-testid="line-delivery-note"
                                        ><span class="text-muted-foreground"
                                            >On the DO</span
                                        >
                                        {{
                                            line.deliveryNoteQuantity === null
                                                ? 'Not recorded'
                                                : trimQuantity(
                                                      line.deliveryNoteQuantity,
                                                  )
                                        }}</span
                                    >
                                    <span class="block"
                                        ><span class="text-muted-foreground"
                                            >Received</span
                                        >
                                        {{
                                            trimQuantity(line.receivedQuantity)
                                        }}</span
                                    >
                                    <span class="block"
                                        ><span class="text-muted-foreground"
                                            >Invoiced</span
                                        >
                                        {{
                                            trimQuantity(line.invoicedQuantity)
                                        }}</span
                                    >
                                </span>
                                <span class="min-w-0 text-[13px]">
                                    <span class="block"
                                        ><span class="text-muted-foreground"
                                            >Invoiced</span
                                        >
                                        {{
                                            invoices.showAmounts
                                                ? money(line.invoicedSen)
                                                : '—'
                                        }}</span
                                    >
                                    <span class="block"
                                        ><span class="text-muted-foreground"
                                            >Expected</span
                                        >
                                        {{
                                            invoices.showAmounts
                                                ? money(line.expectedSen)
                                                : '—'
                                        }}</span
                                    >
                                    <span
                                        v-if="invoices.showAmounts"
                                        class="block text-xs text-muted-foreground"
                                        data-testid="expected-basis"
                                        >From
                                        {{
                                            basisLabel[
                                                line.priceBasis ?? 'none'
                                            ]
                                        }}</span
                                    >
                                </span>
                                <span class="min-w-0">
                                    <StatusBadge
                                        v-if="line.result"
                                        class="!whitespace-normal"
                                        :status="line.result"
                                        :label="resultLabel[line.result]"
                                        :tone="
                                            line.result === 'matches'
                                                ? 'success'
                                                : 'warning'
                                        "
                                    />
                                    <StatusBadge
                                        v-else
                                        class="!whitespace-normal"
                                        status="quantity"
                                        :label="
                                            line.quantityMatches
                                                ? 'Quantity matches'
                                                : 'Quantity differs'
                                        "
                                        :tone="
                                            line.quantityMatches
                                                ? 'success'
                                                : 'warning'
                                        "
                                    />
                                    <span
                                        v-if="
                                            invoices.showAmounts &&
                                            difference(line)
                                        "
                                        class="block text-xs text-muted-foreground"
                                        >{{ difference(line) }}</span
                                    >
                                </span>
                            </li>
                        </ul>
                    </div>
                    <p class="px-1 text-[12.5px] text-muted-foreground">
                        Recorded by {{ current.recordedBy }} on
                        {{ current.recordedOn }}
                        <template v-if="current.decidedBy">
                            · {{ statusLabel[current.status] }} by
                            {{ current.decidedBy }} on {{ current.decidedOn }}:
                            {{ reasonLabel(current.decisionReason)
                            }}<template v-if="current.decisionNote">
                                · {{ current.decisionNote }}</template
                            ></template
                        >
                    </p>
                    <!-- STK-49: paid in Bukku. KPJaya pays nothing; Finance records that it was paid there. -->
                    <div
                        v-if="current.due.state !== 'not_payable'"
                        class="mt-2 flex flex-col gap-2 rounded-xl bg-muted/50 p-3"
                        data-testid="invoice-payment"
                    >
                        <h3 class="text-[13px] font-semibold">Payment</h3>
                        <template v-if="current.payment">
                            <p class="text-[12.5px]">
                                Paid in Bukku on {{ current.payment.paidOn }} ·
                                recorded by {{ current.payment.by
                                }}<template v-if="current.payment.reference">
                                    · ref
                                    {{ current.payment.reference }}</template
                                >
                            </p>
                            <button
                                v-if="invoices.canPay"
                                type="button"
                                class="inline-flex min-h-11 items-center justify-center self-start rounded-full border border-input px-3 text-sm font-medium whitespace-nowrap hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                                data-testid="undo-paid"
                                @click="openUndo(current)"
                            >
                                Undo paid
                            </button>
                        </template>
                        <template v-else-if="current.hold">
                            <p class="text-[12.5px]" data-testid="invoice-hold">
                                On hold since {{ current.hold.heldOn }} by
                                {{ current.hold.heldBy }}:
                                {{ holdLabel(current.hold.reason).toLowerCase()
                                }}<template v-if="current.hold.note">
                                    · {{ current.hold.note }}</template
                                >. It is off the unpaid list until released.
                            </p>
                            <Button
                                v-if="invoices.canHold"
                                type="button"
                                variant="outline"
                                class="min-h-11 self-start rounded-full lg:min-h-9"
                                data-testid="release-hold"
                                @click="openRelease(current)"
                                >Release hold</Button
                            >
                        </template>
                        <template v-else>
                            <p class="text-[12.5px] text-muted-foreground">
                                Not marked paid. Pay the supplier in Bukku, then
                                record it here.
                            </p>
                            <div class="flex flex-wrap gap-2">
                                <Button
                                    v-if="invoices.canPay"
                                    type="button"
                                    variant="outline"
                                    class="min-h-11 rounded-full lg:min-h-9"
                                    data-testid="mark-paid"
                                    @click="openPaying(current)"
                                    >Paid in Bukku</Button
                                >
                                <Button
                                    v-if="invoices.canHold"
                                    type="button"
                                    variant="outline"
                                    class="min-h-11 rounded-full lg:min-h-9"
                                    data-testid="hold-bill"
                                    @click="openHold(current)"
                                    >Hold the bill</Button
                                >
                            </div>
                        </template>
                        <ul
                            v-if="current.holdHistory.length"
                            class="space-y-1 text-[12px] text-muted-foreground"
                            aria-label="Hold history"
                        >
                            <li
                                v-for="(entry, index) in current.holdHistory"
                                :key="index"
                            >
                                Held {{ entry.heldOn }} by
                                {{ entry.heldBy }} ({{
                                    holdLabel(entry.reason).toLowerCase()
                                }}), released {{ entry.releasedOn }} by
                                {{ entry.releasedBy }}
                            </li>
                        </ul>
                        <ul
                            v-if="current.paymentHistory.length"
                            class="space-y-1 text-[12px] text-muted-foreground"
                            aria-label="Payment history"
                        >
                            <li
                                v-for="(entry, index) in current.paymentHistory"
                                :key="index"
                            >
                                Paid {{ entry.paidOn }} by {{ entry.by }},
                                undone {{ entry.undoneOn }} by
                                {{ entry.undoneBy }}:
                                {{ undoLabel(entry.reason).toLowerCase() }}
                            </li>
                        </ul>
                    </div>
                    <SupplierClaims
                        ref="claimsBox"
                        :bill="current"
                        :holdable="
                            invoices.canHold &&
                            !current.hold &&
                            ['due', 'overdue', 'not_set'].includes(
                                current.due.state,
                            )
                        "
                        :can-claim="invoices.canClaim"
                        :show-amounts="invoices.showAmounts"
                        :expected-branch-id="invoices.expectedBranchId"
                        :today="invoices.today"
                        :back="{
                            tab: invoices.tab,
                            pay: invoices.pay,
                            claims: invoices.claimsOnly ? '1' : undefined,
                        }"
                    />
                </template>
                <p v-else class="text-muted-foreground">
                    No invoice is selected.
                </p>
            </section>
            </div></div>
        </div>

        <Dialog v-model:open="claimPicker">
            <DialogContent
                class="max-h-[90vh] gap-3 overflow-y-auto sm:max-w-[600px]"
                aria-labelledby="claim-pick-heading"
                data-testid="claim-picker"
            >
                <div>
                    <h2 id="claim-pick-heading" class="text-[17px] font-bold">
                        Supplier claim
                    </h2>
                    <p
                        class="text-[13px] text-[#6e6e73] dark:text-muted-foreground"
                    >
                        Which bill is short, damaged or over-charged? Pick it,
                        then fill in the claim.
                    </p>
                </div>
                <p
                    v-if="claimable.length === 0"
                    class="text-[13px] text-muted-foreground"
                >
                    No bill shown here can take a new claim. Change the filter
                    to see other bills.
                </p>
                <table v-else class="w-full border-collapse text-[13px]">
                    <thead>
                        <tr
                            class="text-left text-[13px] text-[#6e6e73] dark:text-muted-foreground"
                        >
                            <th class="px-1.5 py-[9px] font-medium">Bill</th>
                            <th class="px-1.5 py-[9px] font-medium">
                                Supplier
                            </th>
                            <th
                                v-if="invoices.showAmounts"
                                class="px-1.5 py-[9px] text-right font-medium"
                            >
                                Bill
                            </th>
                            <th class="px-1.5 py-[9px]">
                                <span class="sr-only">Pick</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="invoice in claimable"
                            :key="invoice.publicId"
                            class="align-top [&>td]:border-t [&>td]:border-black/[0.07] dark:[&>td]:border-white/10"
                        >
                            <td class="px-1.5 py-[9px] font-semibold">
                                {{ invoice.number }}
                                <span
                                    class="block text-xs font-normal text-[#6e6e73] dark:text-muted-foreground"
                                    >{{ invoice.orderNumber }} ·
                                    {{ invoice.invoiceDate }}</span
                                >
                            </td>
                            <td class="px-1.5 py-[9px]">
                                {{ invoice.supplier }}
                            </td>
                            <td
                                v-if="invoices.showAmounts"
                                class="px-1.5 py-[9px] text-right whitespace-nowrap tabular-nums"
                            >
                                {{ money(invoice.totalSen) }}
                            </td>
                            <td class="px-1.5 py-[9px] text-right">
                                <button
                                    type="button"
                                    :class="pill"
                                    @click="startClaim(invoice)"
                                >
                                    Claim
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </DialogContent>
        </Dialog>

        <OperationalConfirmDialog
            :open="decision.invoice !== null"
            :title="
                decision.kind === 'accepted'
                    ? 'Accept this invoice?'
                    : 'Reject this invoice?'
            "
            :description="
                decision.kind === 'accepted'
                    ? 'The difference is accepted and the invoice is ready to pay outside KPJaya. Stock does not change. This cannot be undone.'
                    : 'The invoice goes back to the supplier. A corrected copy can be recorded under the same number. Stock does not change.'
            "
            :hero="invoiceHero(decision.invoice)"
            :confirm-label="
                decision.kind === 'accepted'
                    ? 'Accept invoice'
                    : 'Reject invoice'
            "
            :destructive="decision.kind === 'rejected'"
            :processing="busy"
            :error="decisionError"
            @update:open="(open) => !open && (decision.invoice = null)"
            @confirm="submitDecision"
        >
            <div class="space-y-3" data-testid="decision-form">
                <fieldset
                    class="space-y-1"
                    :aria-invalid="reasonError !== ''"
                    :aria-describedby="
                        reasonError ? 'decision-reason-error' : undefined
                    "
                >
                    <legend class="mb-1 text-sm font-medium">
                        Reason (required)
                    </legend>
                    <label
                        v-for="(reason, index) in decision.kind === 'accepted'
                            ? acceptReasons
                            : rejectReasons"
                        :key="reason.value"
                        class="flex min-h-11 items-center gap-2 text-sm lg:min-h-9"
                    >
                        <input
                            :id="index === 0 ? 'decision-reason' : undefined"
                            v-model="decision.reason"
                            type="radio"
                            name="decision-reason"
                            :value="reason.value"
                            required
                            class="size-4"
                            @change="reasonError = ''"
                        />
                        {{ reason.label }}
                    </label>
                    <p
                        v-if="reasonError"
                        id="decision-reason-error"
                        role="alert"
                        class="text-sm text-destructive"
                    >
                        {{ reasonError }}
                    </p>
                    <p
                        v-else-if="!decision.reason"
                        class="text-sm text-muted-foreground"
                        data-testid="pick-reason-hint"
                    >
                        Pick a reason to continue.
                    </p>
                </fieldset>
                <label
                    class="grid gap-2 text-[13px] font-medium"
                    for="decision-note"
                >
                    <span
                        >Note{{
                            decision.reason === 'other'
                                ? ' (required)'
                                : ' (optional)'
                        }}</span
                    >
                    <Input
                        id="decision-note"
                        v-model="decision.note"
                        maxlength="200"
                        :required="decision.reason === 'other'"
                        :aria-invalid="noteError !== ''"
                        :aria-describedby="
                            noteError
                                ? 'decision-note-error decision-note-help'
                                : 'decision-note-help'
                        "
                        class="h-11 lg:h-9"
                        @input="noteError = ''"
                    />
                    <span
                        id="decision-note-help"
                        class="text-[12.5px] text-muted-foreground"
                        >Up to 200 characters.</span
                    >
                    <span
                        v-if="noteError"
                        id="decision-note-error"
                        role="alert"
                        class="text-sm text-destructive"
                        >{{ noteError }}</span
                    >
                </label>
            </div>
        </OperationalConfirmDialog>

        <OperationalConfirmDialog
            :open="paying.invoice !== null"
            title="Record this invoice as paid?"
            description="This only records that you paid it in Bukku. KPJaya does not pay or send anything."
            :hero="invoiceHero(paying.invoice)"
            confirm-label="Record as paid"
            :processing="busy"
            :error="payingError"
            @update:open="(open) => !open && (paying.invoice = null)"
            @confirm="submitPaying"
        >
            <div class="space-y-3" data-testid="paid-form">
                <div class="grid gap-1.5">
                    <label for="paid-on" class="text-[13px] font-medium"
                        >Date paid (required)</label
                    >
                    <DateField
                        id="paid-on"
                        v-model="paying.paidOn"
                        :min="paying.invoice?.invoiceIso"
                        :max="invoices.today"
                        :aria-invalid="paidOnError !== '' || undefined"
                    />
                    <span class="text-[12.5px] text-muted-foreground"
                        >Between the invoice date
                        {{ paying.invoice?.invoiceDate }} and today.</span
                    >
                    <InputError :message="paidOnError || errors.paid_on" />
                </div>
                <label
                    class="grid gap-1.5 text-[13px] font-medium"
                    for="paid-reference"
                    ><span>Bukku reference (optional)</span>
                    <Input
                        id="paid-reference"
                        v-model="paying.reference"
                        maxlength="60"
                        class="h-11 lg:h-9"
                    />
                    <span
                        class="text-[12.5px] font-normal text-muted-foreground"
                        >{{ paying.reference.length }} / 60</span
                    >
                </label>
            </div>
        </OperationalConfirmDialog>

        <OperationalConfirmDialog
            :open="undoing.invoice !== null"
            title="Undo paid for this invoice?"
            description="The paid record stays in the history with your reason. The bill shows as unpaid again."
            :hero="invoiceHero(undoing.invoice)"
            confirm-label="Undo paid"
            :processing="busy"
            :error="undoError"
            @update:open="(open) => !open && (undoing.invoice = null)"
            @confirm="submitUndo"
        >
            <div class="space-y-3" data-testid="undo-paid-form">
                <fieldset class="space-y-1">
                    <legend class="mb-1 text-sm font-medium">
                        Reason (required)
                    </legend>
                    <label
                        v-for="reason in undoReasons"
                        :key="reason.value"
                        class="flex min-h-11 items-center gap-2 text-sm lg:min-h-9"
                    >
                        <input
                            v-model="undoing.reason"
                            type="radio"
                            name="undo-reason"
                            :value="reason.value"
                            class="size-4"
                            @change="undoReasonError = ''"
                        />
                        {{ reason.label }}
                    </label>
                    <p
                        v-if="undoReasonError"
                        role="alert"
                        class="text-sm text-destructive"
                    >
                        {{ undoReasonError }}
                    </p>
                    <p
                        v-else-if="!undoing.reason"
                        class="text-sm text-muted-foreground"
                    >
                        Pick a reason to continue.
                    </p>
                </fieldset>
                <label
                    class="grid gap-1.5 text-[13px] font-medium"
                    for="undo-note"
                    ><span
                        >Note{{
                            undoing.reason === 'other'
                                ? ' (required)'
                                : ' (optional)'
                        }}</span
                    >
                    <Input
                        id="undo-note"
                        v-model="undoing.note"
                        maxlength="200"
                        class="h-11 lg:h-9"
                        @input="undoNoteError = ''"
                    />
                    <span
                        class="text-[12.5px] font-normal text-muted-foreground"
                        >{{ undoing.note.length }} / 200 · no patient
                        details</span
                    >
                    <InputError :message="undoNoteError" />
                </label>
            </div>
        </OperationalConfirmDialog>

        <OperationalConfirmDialog
            :open="holding.invoice !== null"
            title="Hold this invoice?"
            description="The bill leaves the unpaid and overdue lists and cannot be marked paid until you release the hold. KPJaya sends nothing to the supplier."
            :hero="invoiceHero(holding.invoice)"
            confirm-label="Hold the bill"
            :processing="busy"
            :error="holdError"
            @update:open="(open) => !open && (holding.invoice = null)"
            @confirm="submitHold"
        >
            <div class="space-y-3" data-testid="hold-form">
                <fieldset class="space-y-1">
                    <legend class="mb-1 text-sm font-medium">
                        Reason (required)
                    </legend>
                    <label
                        v-for="reason in holdReasons"
                        :key="reason.value"
                        class="flex min-h-11 items-center gap-2 text-sm lg:min-h-9"
                    >
                        <input
                            v-model="holding.reason"
                            type="radio"
                            name="hold-reason"
                            :value="reason.value"
                            class="size-4"
                            @change="holdReasonError = ''"
                        />
                        {{ reason.label }}
                    </label>
                    <p
                        v-if="holdReasonError"
                        role="alert"
                        class="text-sm text-destructive"
                    >
                        {{ holdReasonError }}
                    </p>
                </fieldset>
                <label
                    class="grid gap-1.5 text-[13px] font-medium"
                    for="hold-note"
                    ><span
                        >Note{{
                            holding.reason === 'other'
                                ? ' (required)'
                                : ' (optional)'
                        }}</span
                    >
                    <Input
                        id="hold-note"
                        v-model="holding.note"
                        maxlength="200"
                        class="h-11 lg:h-9"
                        @input="holdNoteError = ''"
                    />
                    <span
                        class="text-[12.5px] font-normal text-muted-foreground"
                        >{{ holding.note.length }} / 200 · no patient
                        details</span
                    >
                    <InputError :message="holdNoteError" />
                </label>
            </div>
        </OperationalConfirmDialog>

        <OperationalConfirmDialog
            :open="releasing.invoice !== null"
            title="Release this hold?"
            description="The bill goes back on the unpaid list with its due date. The hold stays in the history."
            :hero="invoiceHero(releasing.invoice)"
            confirm-label="Release hold"
            :processing="busy"
            :error="releaseError"
            @update:open="(open) => !open && (releasing.invoice = null)"
            @confirm="submitRelease"
        />
    </main>
</template>
